<?php
namespace davvag_events;

final class Jobs {
    public static function resendDetails($event,$type,$reference,$input) {return self::notificationQueueMode()?\davvag_notification\EventsBridge::authorizeResend($event,$type,$reference,$input):[];}
    /** Events email always uses the common queue, independently of legacy Notify rollout. */
    public static function notificationQueueMode() {
        require_once PLUGIN_PATH.'/notifications/notifications.php';
        try{\SOSSNotifications::Bootstrap();return true;}catch(\SOSSNotificationException $e){Support::fail('NOTIFICATION_SETUP',$e->getMessage(),$e->status);}
    }
    public static function protectDelivery(array $payload): string {
        self::notificationQueueMode();
        try{return \SOSSNotifications::Seal($payload,'davvag-events-delivery');}catch(\SOSSNotificationException $e){Support::fail('NOTIFICATION_SETUP',$e->getMessage(),$e->status);}
    }
    public static function deliveryPayload($job): array {
        $value=$job['payload']['delivery']??'';
        if(!is_string($value)||$value==='')Support::fail('CREDENTIAL','The original delivery snapshot is unavailable. Review before queuing a new send.',409);
        if(!str_starts_with($value,'sossn1:'))return Support::decrypt($value); // Read pre-migration jobs with their original Events key.
        self::notificationQueueMode();
        try{return \SOSSNotifications::Open($value,'davvag-events-delivery');}catch(\SOSSNotificationException $e){Support::fail('NOTIFICATION_SETUP',$e->getMessage(),$e->status);}
    }
    /** Called only after the service has authorized the owner and loaded the aggregate. */
    public static function queueInvitation(&$e,$in): array {
        $p=$e['parties'][Domain::partyIndex($e,$in['partyId']??'')];
        if(!$p['emailConsent']||!$p['email'])Support::fail('CONSENT','A valid email and explicit delivery consent are required.');
        Domain::publicView($e);$op=Support::text($in['operation']??'',80,true);$key='invite-'.$p['id'].'-'.$op;
        foreach($e['jobs'] as $j)if($j['key']===$key)return ['queued'=>true,'jobId'=>$j['id']];
        $resend=self::resendDetails($e,'email',$p['id'],$in);
        foreach($e['tokens'] as &$t)if($t['scope']==='rsvp'&&$t['reference']===$p['id'])$t['revoked']=true;unset($t);
        $secret=Domain::issue($e,'rsvp',$p['id']);$payload=['url'=>Support::publicUrl($e['id'],$secret),'email'=>$p['email'],'name'=>$p['label'],'tokenHash'=>hash('sha256',$secret),'publishedRevision'=>$e['publishedRevision'],'resend'=>$resend];
        $job=self::enqueue($e,'email',$p['id'],$key,['delivery'=>self::protectDelivery($payload)],Support::instant($in['runAt']??Support::now()));
        return ['queued'=>true,'jobId'=>$job];
    }
    public static function enqueue(&$e,$type,$reference,$key,$payload=[],$runAt=null) {
        foreach($e['jobs'] as $j)if($j['key']===$key)return $j['id'];
        $id=Support::id();$e['jobs'][]=['id'=>$id,'type'=>$type,'reference'=>$reference,'key'=>$key,'payload'=>$payload,'status'=>'queued','attempts'=>0,'runAt'=>$runAt??Support::now(),'lease'=>null,'leaseUntil'=>null,'reason'=>''];return $id;
    }
    public static function claim($eventId,$emailOnly=false) {
        for($try=0;$try<3;$try++){
            $e=Store::load($eventId);$rev=$e['revision'];foreach($e['jobs'] as $i=>$j){
                if($emailOnly&&!in_array($j['type'],['email','greeting_email'],true))continue;
                if(($j['status']==='queued'&&$j['runAt']<=Support::now())||($j['status']==='running'&&($j['leaseUntil']??'')<Support::now())){
                    if(in_array($j['type'],['email','greeting_email'],true)&&$j['status']==='running'&&!(self::notificationQueueMode()&&!empty($j['notificationRelay']))){$e['jobs'][$i]['status']='uncertain';$e['jobs'][$i]['reason']='Delivery may have succeeded before the worker stopped. Review before rotating and resending.';if($j['type']==='greeting_email')foreach($e['greetingRecipients']??[] as $n=>$r)if($r['id']===$j['reference'])$e['greetingRecipients'][$n]['delivery']='uncertain';Store::save($e,$rev,'worker','delivery_uncertain');return null;}
                    $e['jobs'][$i]['notificationRelay']=in_array($j['type'],['email','greeting_email'],true)&&self::notificationQueueMode();$e['jobs'][$i]['status']='running';$e['jobs'][$i]['lease']=Support::secret();$e['jobs'][$i]['leaseUntil']=gmdate('Y-m-d\TH:i:s\Z',time()+180);$e['jobs'][$i]['attempts']++;
                    try{Store::save($e,$rev,'worker','job_claim',$j['id']);return ['event'=>$e,'index'=>$i,'lease'=>$e['jobs'][$i]['lease']];}catch(Fault $f){if($f->reason!=='CONFLICT')throw $f;break;}
                }
            }if($e['revision']===$rev)return null;
        }return null;
    }
    private static function persist(&$e,$index,$lease,$modify) {
        $latest=Store::load($e['id']);$j=$latest['jobs'][$index]??null;
        if(!$j||$j['status']!=='running'||!hash_equals($j['lease']??'',$lease)||$j['leaseUntil']<Support::now())Support::fail('JOB_LEASE','Worker lease changed. A later worker will reconcile.',409);
        $rev=$latest['revision'];$modify($latest);Store::save($latest,$rev,'worker','job_progress',$j['id']);$e=$latest;
    }
    public static function execute($claim) {
        $e=$claim['event'];$i=$claim['index'];$lease=$claim['lease'];$job=$e['jobs'][$i];$done=true;
        try{
            if(in_array($job['type'],['email','greeting_email'],true)&&self::notificationQueueMode()){
                $result=\davvag_notification\EventsBridge::relay($e,$job);
                self::persist($e,$i,$lease,function(&$latest)use($i,$result){$latest['jobs'][$i]['status']='relayed';$latest['jobs'][$i]['notificationId']=$result['id'];$latest['jobs'][$i]['lease']=null;$latest['jobs'][$i]['leaseUntil']=null;$latest['jobs'][$i]['reason']='Transferred to shared notifications: '.$result['status'];});
                return 'relayed';
            }
            if($job['type']==='drive'){
                $mi=null;foreach($e['media'] as $n=>$m)if($m['id']===$job['reference'])$mi=$n;if($mi===null)Support::fail('MEDIA','Upload metadata not found.',404);
                $persist=function(&$working)use($i,$lease,$mi){$media=$working['media'][$mi];self::persist($working,$i,$lease,function(&$latest)use($mi,$media){if($latest['media'][$mi]['status']==='cancelled')Support::fail('CANCELLED','Upload was cancelled.',410);$latest['media'][$mi]=$media;});};
                $done=Drive::transfer($e,$mi,$persist);
            }elseif($job['type']==='payment'){
                $oi=null;foreach($e['orders'] as $n=>$o)if($o['id']===$job['reference'])$oi=$n;if($oi===null)Support::fail('ORDER','Order not found.',404);$o=$e['orders'][$oi];
                $account=Stripe::request('GET','/account');if(($account['id']??'')!==getenv('DAVVAG_EVENTS_STRIPE_ACCOUNT'))Support::fail('MERCHANT','Stripe merchant does not match configuration.',503);
                if(empty($o['sessionId']))Support::fail('PAYMENT_PENDING','Checkout creation is still pending.',503);
                $session=Stripe::request('GET','/checkout/sessions/'.rawurlencode($o['sessionId']));
                if(Stripe::verify($session,$e,$o))self::persist($e,$i,$lease,function(&$latest)use($oi,$session){Ticketing::fulfill($latest,$oi,$session['payment_intent']);});
                elseif(($session['status']??'')==='expired')self::persist($e,$i,$lease,function(&$latest)use($oi){if($latest['orders'][$oi]['status']!=='issued')$latest['orders'][$oi]['status']='expired';});
                else Support::fail('PAYMENT_PENDING','Payment is awaiting provider confirmation.',503);
            }elseif($job['type']==='refund'){
                $o=null;foreach($e['orders'] as $row)if($row['id']===$job['reference'])$o=$row;if(!$o||!$o['paymentId']||$o['paymentId']==='free')Support::fail('REFUND','No paid transaction to refund.',409);
                $r=Stripe::request('POST','/refunds',['payment_intent'=>$o['paymentId']],'refund-'.$o['id']);
                if(($r['status']??'')!=='succeeded')Support::fail('REFUND_PENDING','Refund is pending at the provider.',503);
                self::persist($e,$i,$lease,function(&$latest)use($o){Ticketing::revoke($latest,$o['id']);});
            }elseif($job['type']==='cleanup'){
                foreach($e['media'] as $m)if(isset($m['staging'])&&(in_array($m['status'],['uploaded','cancelled'],true)||strtotime($m['createdAt'])<time()-86400)){$path=Media::path($m['staging']);if(is_file($path)&&!unlink($path))Support::fail('CLEANUP','Unable to remove a staged upload.',503);}
                if(!empty($e['deletedAt']))self::persist($e,$i,$lease,function(&$latest){$latest['media']=[];$latest['members']=[];$latest['groups']=[];$latest['tables']=[];$latest['ticketTypes']=[];$latest['draft']['title']='Deleted event';$latest['greetingRecipients']=[];$latest['draft']['hosts']='';$latest['draft']['venue']='';$latest['draft']['address']='';});
            }else Support::fail('JOB','Unknown job type.',409);
            self::persist($e,$i,$lease,function(&$latest)use($i,$done){$latest['jobs'][$i]['status']=$done?'done':'queued';$latest['jobs'][$i]['runAt']=Support::now();$latest['jobs'][$i]['lease']=null;$latest['jobs'][$i]['leaseUntil']=null;$latest['jobs'][$i]['reason']='';if(!$done)$latest['jobs'][$i]['attempts']=max(0,$latest['jobs'][$i]['attempts']-1);});
            return 'processed';
        }catch(Fault $f){
            try{self::persist($e,$i,$lease,function(&$latest)use($i,$f,$job){$j=&$latest['jobs'][$i];$j['status']=$f->reason==='EMAIL_UNCERTAIN'?'uncertain':($j['attempts']>=6||in_array($f->status,[404,409,410],true)?'failed':'queued');$j['reason']=$f->getMessage();$j['runAt']=gmdate('Y-m-d\TH:i:s\Z',time()+min(3600,15*(2**min(8,$j['attempts']))));$j['lease']=null;$j['leaseUntil']=null;if($job['type']==='greeting_email')foreach($latest['greetingRecipients']??[] as $n=>$r)if($r['id']===$job['reference'])$latest['greetingRecipients'][$n]['delivery']=$j['status'];if($job['type']==='drive')foreach($latest['media'] as &$m)if($m['id']===$job['reference']){$m['status']=$j['status']==='failed'?'failed':'queued';$m['reason']=$f->getMessage();}unset($m);});}catch(\Throwable $ignored){}
            return 'deferred';
        }
    }
    public static function sweep(&$e) {
        foreach($e['orders'] as &$o)if(in_array($o['status'],['holding','checkout'],true)&&$o['expires']<Support::now()){$o['status']='expired';if($o['amount']>0&&!empty($o['sessionId']))self::enqueue($e,'payment',$o['id'],'reconcile-'.$o['id']);}unset($o);
        foreach($e['media'] as &$m)if(!in_array($m['status'],['uploaded','cancelled'],true)&&strtotime($m['createdAt'])<time()-86400){$m['status']='cancelled';$m['reason']='Staging retention expired. Upload again.';}unset($m);
        self::enqueue($e,'cleanup',$e['id'],'cleanup-'.gmdate('Y-m-d'));
    }
}
