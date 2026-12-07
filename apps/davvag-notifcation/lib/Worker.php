<?php
namespace davvag_notification;

final class Worker {
    const LEASE=180;
    public function __construct(private readonly string $identity,private readonly ?Adapter $fake=null,private readonly ?string $channel=null){}
    public static function options($argv): array {
        $out=['limit'=>50,'max-seconds'=>45];foreach(array_slice($argv,1) as $arg){if(!preg_match('/^--(limit|max-seconds)=([0-9]+)$/D',$arg,$m))Support::fail('usage_--limit=N_--max-seconds=N');$out[$m[1]]=Support::integer($m[2],1,$m[1]==='limit'?1000:300);}return $out;
    }
    public function heartbeat($status,$processed=0): void {
        Store::retry(fn()=>Store::tx(function()use($status,$processed){$id=hash('sha256',$this->identity);$old=Store::get('heartbeats',$id);$row=['id'=>$id,'worker'=>$this->identity,'at'=>time(),'status'=>$status,'processed'=>$processed,'revision'=>($old['revision']??0)+1];if($old)Store::cas('heartbeats',$row,['revision'=>$old['revision']]);else Store::insert('heartbeats',$row);}));
    }
    public function claim(): ?array {
        if(Settings::get()['paused'])return null;
        foreach([0,1,2] as $priority)foreach(['queued','retry_wait'] as $state){$where=[Store::eq('state',$state),Store::eq('priority',$priority),Store::eq('nextAttemptAt',time(),'<=')];if($this->channel!==null)$where[]=Store::eq('channel',$this->channel);$rows=Store::rows('deliveries',$where,50,0,[['column'=>'nextAttemptAt','direction'=>'ASC'],['column'=>'id','direction'=>'ASC']]);
            foreach($rows as $candidate){try{$claimed=Store::tx(function()use($candidate){$d=Store::get('deliveries',$candidate['id']);if(!in_array($d['state'],['queued','retry_wait'],true)||$d['nextAttemptAt']>time())return null;
                if($d['expiresAt']<=time()){Policy::release($d);$d['state']='expired';$d['lastCode']='expired';Store::change('deliveries',$d);return null;}
                $d['state']='processing';$d['leaseToken']=Support::id();$d['leaseUntil']=time()+self::LEASE;$d['submissionAt']=0;$d['updatedAt']=time();return Store::change('deliveries',$d);
            });if($claimed)return $claimed;}catch(Fault $e){if($e->reason!=='conflict')throw $e;}}
        }return null;
    }
    /** Expired pre-boundary claims are retryable; post-boundary claims are never replayed. */
    public function reclaim($limit=100): int {
        $count=0;foreach(Store::rows('deliveries',[Store::eq('state','processing'),Store::eq('leaseUntil',time(),'<')],$limit) as $row){try{Store::tx(function()use($row,&$count){$d=Store::get('deliveries',$row['id']);if($d['state']!=='processing'||$d['leaseUntil']>=time())return;$d['state']=$d['submissionAt']?'uncertain':'queued';$d['outcome']=$d['submissionAt']?'unknown':$d['outcome'];$d['lastCode']=$d['submissionAt']?'lease_expired_after_boundary':'lease_expired_before_boundary';if($d['submissionAt']){Policy::release($d);self::attempt($d,'uncertain','lease_expired_after_boundary');}$d['leaseToken']='';$d['leaseUntil']=0;Store::change('deliveries',$d,['leaseToken'=>$row['leaseToken']]);$count++;});}catch(Fault $e){if($e->reason!=='conflict')throw $e;}}return $count;
    }
    private static function owned($claim): array {
        $d=Store::get('deliveries',$claim['id']);if(!$d||$d['state']!=='processing'||!hash_equals($d['leaseToken'],$claim['leaseToken'])||(int)$d['revision']!==(int)$claim['revision']||$d['leaseUntil']<time()+45)Support::fail('lease_lost',409);return $d;
    }
    public function process($claim): string {
        // Source validation occurs immediately before boundary, using its own public datastore scope.
        try{$snapshot=Support::decrypt($claim['payload']);}
        catch(\Throwable $e){return $this->stop($claim,'blocked',$e instanceof Fault?$e->reason:'source_revoked');}
        try{
            $ready=Store::retry(fn()=>Store::tx(function()use($claim,$snapshot){$d=self::owned($claim);if($d['sourceApp']==='davvag-events')EventsBridge::lockSource($d,$snapshot);if($d['sourceApp']==='auth')Legacy::recheck($d,$snapshot);Policy::globalGate();Policy::gate($d['recipientHash']);$policy=Policy::evaluate($d,$snapshot,true);
                if($d['expiresAt']<=time())$policy='expired';
                if($policy!=='queued'){
                    $d['state']=$policy==='paused'?'retry_wait':$policy;$d['lastCode']=$policy==='pending_review'?Policy::reviewCode($d):$policy;$d['nextAttemptAt']=time()+60;$d['leaseToken']='';$d['leaseUntil']=0;if(in_array($policy,['blocked','suppressed','expired'],true))Policy::release($d);return ['stopped'=>true,'row'=>Store::change('deliveries',$d,['leaseToken'=>$claim['leaseToken']])];
                }
                $provider=Settings::get()['providers'][$d['channel']]??[];$adapter=$this->fake??Providers::adapter($d['channel']);$adapter->validate($d,$snapshot,$provider);Policy::dispatchQuotas($d,$snapshot,$provider);
                $d['attempts']++;$d['attemptId']=Support::id();$d['providerAccount']=$provider['account']??'test';if($d['channel']==='email'&&!empty($provider['verifiedDomain']))$d['messageId']='<'.$d['id'].'@'.$provider['verifiedDomain'].'>';$d['submissionAt']=time();$d['updatedAt']=time();$d=Store::change('deliveries',$d,['leaseToken'=>$claim['leaseToken']]);self::attempt($d,'started','submission_boundary',$this->identity);return ['row'=>$d,'provider'=>$provider,'stopped'=>false];
            },$claim['sourceApp']==='davvag-events'?['davvag_events_events']:($claim['sourceApp']==='auth'&&$claim['template']==='auth-passwordresetcode'?['passwordresets']:[])));
        }catch(Fault $e){if($e->reason==='lease_lost'||$e->reason==='conflict')return 'lease_lost';if($e->status===429)return $this->defer($claim,$e->reason);return $this->stop($claim,'blocked',$e->reason);}
        catch(\davvag_events\Fault $e){if($e->status>=500)throw $e;return $this->stop($claim,'blocked','event_'.strtolower($e->reason));}
        if($ready['stopped'])return $ready['row']['state'];$d=$ready['row'];
        // The lease has >45 seconds remaining; every transport uses <=25s total network timeout.
        if($d['leaseUntil']<time()+45)return 'lease_lost';
        try{$adapter=$this->fake??Providers::adapter($d['channel']);$result=$adapter->send($d,$snapshot,$ready['provider']);}
        catch(\Throwable $e){$result=new Result('ambiguous','transport_exception');}
        $out=$this->finish($d,$result);if($out!=='lease_lost')Settings::resultCircuit($d,$result);return $out;
    }
    public static function attempt($d,$outcome,$code,$worker=''): void {Store::insert('attempts',['id'=>Support::id(),'attemptId'=>$d['attemptId'],'deliveryId'=>$d['id'],'at'=>time(),'worker'=>$worker,'outcome'=>$outcome,'code'=>$code,'providerAccount'=>$d['providerAccount'],'providerMessageId'=>$d['providerMessageId']]);}
    public function finish($claim,Result $result): string {
        return Store::retry(fn()=>Store::tx(function()use($claim,$result){$d=Store::get('deliveries',$claim['id']);if(!$d||$d['state']!=='processing'||!hash_equals($d['leaseToken'],$claim['leaseToken'])||(int)$d['revision']!==(int)$claim['revision']||$d['leaseUntil']<time())return 'lease_lost';
            $d['providerMessageId']=$result->messageId;$d['lastCode']=$result->code;$d['updatedAt']=time();$d['leaseToken']='';$d['leaseUntil']=0;
            switch($result->kind){
                case 'accepted':$d['state']='completed';$d['outcome']='provider_accepted';$d['acceptedAt']=time();$d['facts']['accepted']=time();break;
                case 'permanent':$d['state']='failed';$d['outcome']='rejected';break;
                case 'transient':$delay=self::backoff($d['attempts'],$result->retryAfter);$d['nextAttemptAt']=time()+$delay;$d['submissionAt']=0;$d['state']=$d['attempts']>=$d['maxAttempts']?'failed':($d['nextAttemptAt']>=$d['expiresAt']?'expired':'retry_wait');$d['outcome']='not_submitted';break;
                default:$d['state']='uncertain';$d['outcome']='unknown';break;
            }
            if($d['state']!=='retry_wait')Policy::release($d);self::attempt($d,$result->kind,$result->code,$this->identity);Store::change('deliveries',$d,['leaseToken'=>$claim['leaseToken']]);Store::audit('worker','attempt_result',$d['id'],['kind'=>$result->kind,'code'=>$result->code]);return $d['state'];
        }));
    }
    public static function backoff($attempt,$retryAfter=0): int {return min(86400,max(min(3600,15*(2**min(8,max(0,$attempt-1))))+random_int(0,15),max(0,$retryAfter)));}
    private function defer($claim,$code): string {return Store::tx(function()use($claim,$code){$d=self::owned($claim);$d['state']='retry_wait';$d['lastCode']=$code;$d['nextAttemptAt']=time()+random_int(30,75);$d['leaseToken']='';$d['leaseUntil']=0;Store::change('deliveries',$d,['leaseToken'=>$claim['leaseToken']]);return 'retry_wait';});}
    private function stop($claim,$state,$code): string {try{return Store::tx(function()use($claim,$state,$code){$d=self::owned($claim);$d['state']=$state;$d['lastCode']=$code;$d['leaseToken']='';$d['leaseUntil']=0;Policy::release($d);Store::change('deliveries',$d,['leaseToken'=>$claim['leaseToken']]);return $state;});}catch(Fault $e){if(in_array($e->reason,['lease_lost','conflict'],true))return 'lease_lost';throw $e;}}
    public function run($limit,$seconds): int {
        $start=microtime(true);$n=0;$this->heartbeat('running');$this->reclaim();NotificationQueue::expire();NotificationQueue::suppressionSweep();NotificationQueue::resumeEmailReviews();Webhooks::reconcile(50);
        while($n<$limit&&microtime(true)-$start<$seconds){$claim=$this->claim();if(!$claim)break;$status=$this->process($claim);$n++;$this->heartbeat('running',$n);Support::log('job_processed',$claim['id'],$status);}
        $this->heartbeat('idle',$n);return $n;
    }
}
