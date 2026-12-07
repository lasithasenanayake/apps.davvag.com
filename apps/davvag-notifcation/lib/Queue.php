<?php
namespace davvag_notification;

/** Only server producers construct context. Browser request values never become authority. */
interface TrustedProducer {public function notificationContext(array $reference): array;}
final class Context {
    private function __construct(public readonly array $data){}
    public static function events($event,$job): self {
        $v=EventsBridge::snapshot($event,$job);return new self(['sourceApp'=>'davvag-events','owner'=>(string)$event['ownerProfile'],'sourceReference'=>$event['id'],'recipientReference'=>$job['reference'],'recipient'=>$v['recipient'],'variables'=>$v['variables'],'template'=>$v['template'],'purpose'=>$job['type']==='email'?'invitation':'greeting','operation'=>$job['id'],'expiresAt'=>$v['expiresAt'],'priority'=>2,'sourceGuard'=>$v['guard'],'consent'=>'organizer_assertion','supersedes'=>$v['resend']['notificationId']??'','resendAuthorizedBy'=>$v['resend']['actor']??'']);
    }
    /** A server-owned adapter must resolve references and authorization; never pass browser data as context. */
    public static function fromProducer(TrustedProducer $producer,array $reference): self {
        $c=$producer->notificationContext($reference);foreach(['sourceApp','owner','sourceReference','recipientReference','recipient','template','purpose','operation','consent'] as $field)$c[$field]=Support::text($c[$field]??'', $field==='recipient'?254:100,true);foreach(['sourceApp','template','purpose'] as $field)Support::code($c[$field]);$c['priority']=Support::integer($c['priority']??2,0,2);$c['expiresAt']=Support::integer($c['expiresAt']??0,time()+1,time()+2592000);$c['sourceGuard']=$c['sourceGuard']??[];if(!is_array($c['variables']??null)||!is_array($c['sourceGuard']))Support::fail('invalid_producer_context');return new self($c);
    }
    public static function legacy($name,$email,$template,$variables,$purpose,$owner,$ttl,$operation): self {
        return new self(['sourceApp'=>$purpose==='security'?'auth':'legacy','owner'=>$owner,'sourceReference'=>$template,'recipientReference'=>Support::digest($email),'recipient'=>$email,'variables'=>$variables,'template'=>$template,'purpose'=>$purpose,'operation'=>$operation,'expiresAt'=>(intdiv(time(),$ttl)+1)*$ttl,'priority'=>$purpose==='security'?0:1,'sourceGuard'=>[],'consent'=>$purpose==='security'?'system_transactional':'existing_business_relationship']);
    }
    public static function test($recipient,$template,$variables,$owner): self {return new self(['sourceApp'=>'davvag-notifcation','owner'=>$owner,'sourceReference'=>'verified-test','recipientReference'=>Support::digest($recipient),'recipient'=>$recipient,'variables'=>$variables,'template'=>$template,'purpose'=>'test','operation'=>Support::id(),'expiresAt'=>time()+300,'priority'=>1,'sourceGuard'=>[],'consent'=>'admin_verified_test_recipient']);}
}
final class NotificationQueue {
    public static function enqueue(array $request,Context $context): array {
        $c=$context->data;$channel=Support::channel($request['channel']??'email');$request['channel']=$channel;$contact=Support::contact($channel,$c['recipient']);$operation=Support::text($c['operation'],100,true);
        $scheduled=isset($request['scheduledAt'])?Support::integer($request['scheduledAt'],time()-2592000,time()+2592000):time();$expires=Support::integer($c['expiresAt'],time()+1,time()+2592000);
        if($scheduled>=$expires)Support::fail('schedule_after_expiry');
        $scope=[Support::tenant(),$c['sourceApp'],$c['owner'],$c['sourceReference'],$operation,$channel,$contact];$id=hash('sha256',Support::json($scope));
        // The hash excludes dispatch scheduling time defaults, but includes the intended payload and explicit schedule.
        $fingerprint=Support::digest([$c,$channel,$request]);$identity=Policy::identity($channel,$contact);
        return Store::scope(fn()=>Store::retry(fn()=>Store::tx(function()use($request,$c,$channel,$contact,$id,$fingerprint,$identity,$scheduled,$expires){
            $old=Store::get('deliveries',$id);if($old){if(!hash_equals($old['payloadHash'],$fingerprint))Support::fail('idempotency_payload_mismatch',409);return ['id'=>$id,'status'=>$old['state']];}
            $template=Templates::published($c['template'],$channel,$c['purpose']);$rendered=Templates::render($template,$c['variables']);
            $snapshot=['recipient'=>$contact,'template'=>$template,'variables'=>$c['variables'],'rendered'=>$rendered,'sourceGuard'=>$c['sourceGuard'],'consent'=>$c['consent']];
            $row=['id'=>$id,'tenant'=>Support::tenant(),'sourceApp'=>$c['sourceApp'],'owner'=>$c['owner'],'sourceReference'=>$c['sourceReference'],'recipientReference'=>$c['recipientReference'],'purpose'=>$c['purpose'],'operationHash'=>Support::digest($c['operation']),'channel'=>$channel,'recipientHash'=>$identity,'recipientMasked'=>Support::mask($contact),'template'=>$template['template'],'templateVersion'=>$template['version'],'payload'=>Support::encrypt($snapshot),'payloadHash'=>$fingerprint,'scheduledAt'=>$scheduled,'expiresAt'=>$expires,'state'=>'queued','outcome'=>'not_submitted','createdAt'=>time(),'updatedAt'=>time(),'revision'=>1,'nextAttemptAt'=>$scheduled,'attempts'=>0,'maxAttempts'=>5,'leaseToken'=>'','leaseUntil'=>0,'submissionAt'=>0,'attemptId'=>'','providerAccount'=>'','providerMessageId'=>'','messageId'=>'<'.$id.'@notifications.davvag.invalid>','lastCode'=>'','priority'=>$c['priority'],'capacityReleased'=>false,'ipHash'=>Support::digest(gmdate('Y-m-d').'|'.($_SERVER['REMOTE_ADDR']??'cli'))];
            $row['supersedes']=$c['supersedes']??'';$row['resendAuthorizedBy']=$c['resendAuthorizedBy']??'';$row['facts']=[];foreach(['acceptedAt','deliveredAt','bouncedAt','complaintAt'] as $field)$row[$field]=0;
            Policy::enqueueQuotas($row);$state=Policy::evaluate($row,$snapshot);$row['state']=$state;$row['lastCode']=$state==='queued'?'':($state==='pending_review'?Policy::reviewCode($row):$state);
            if(in_array($state,['suppressed','blocked'],true))Policy::release($row);Store::insert('deliveries',$row);Store::audit($c['owner'],'enqueue',$id,['state'=>$state,'consentEvidence'=>$c['consent'],'supersedes'=>$row['supersedes'],'resendAuthorizedBy'=>$row['resendAuthorizedBy']]);return ['id'=>$id,'status'=>$state];
        })));
    }
    /** Upgrade old email review holds in bounded batches, retaining the original delivery IDs. */
    public static function resumeEmailReviews($limit=50): int {
        if(Settings::get()['paused'])return 0;$count=0;
        $where=[Store::eq('sourceApp','davvag-events'),Store::eq('channel','email'),Store::eq('state','pending_review'),Store::eq('nextAttemptAt',time(),'<=')];
        foreach(Store::rows('deliveries',$where,$limit,0,[['column'=>'nextAttemptAt','direction'=>'ASC'],['column'=>'id','direction'=>'ASC']]) as $row){
            $count+=(int)Store::retry(fn()=>Store::tx(function()use($row){
                Policy::globalGate();$d=Store::get('deliveries',$row['id']);if(!$d||$d['state']!=='pending_review')return false;
                if($d['submissionAt']||$d['outcome']!=='not_submitted'){$d['nextAttemptAt']=time()+300;Store::change('deliveries',$d);return false;}
                if($d['expiresAt']<=time())$state='expired';else{try{$state=Policy::evaluate($d,Support::decrypt($d['payload']));}catch(Fault $e){if($e->status>=500)throw $e;$state='blocked';}}
                $d['state']=$state;$d['lastCode']=$state==='queued'?'automatic_email_policy':$state;$d['nextAttemptAt']=max(time(),(int)$d['scheduledAt']);$d['updatedAt']=time();
                if(in_array($state,['blocked','suppressed','expired'],true))Policy::release($d);
                if($state==='pending_review')$d['nextAttemptAt']=time()+300;
                Store::change('deliveries',$d);Store::audit('worker','email_policy_recheck',$d['id'],['state'=>$state]);return $state==='queued';
            }));
        }return $count;
    }
    public static function projection($row): array {return array_intersect_key($row,array_flip(['id','sourceApp','owner','sourceReference','recipientReference','purpose','channel','recipientMasked','template','templateVersion','state','outcome','createdAt','updatedAt','scheduledAt','expiresAt','nextAttemptAt','attempts','maxAttempts','providerAccount','providerMessageId','lastCode','priority','supersedes','resendAuthorizedBy']));}
    public static function cancel($id,$actor): array {
        return Store::tx(function()use($id,$actor){$d=Store::get('deliveries',$id);if(!$d)Support::fail('not_found',404);if(!in_array($d['state'],['queued','retry_wait','pending_review','blocked'],true)||$d['submissionAt'])Support::fail('cannot_cancel_submission',409);Policy::release($d);$d['state']='cancelled';$d['lastCode']='admin_cancelled';$d['updatedAt']=time();$d=Store::change('deliveries',$d);Store::audit($actor,'cancel',$id);return self::projection($d);});
    }
    public static function suppressionSweep($limit=100): int {
        $n=0;foreach(['queued','retry_wait','pending_review'] as $state){foreach(Store::rows('deliveries',[Store::eq('state',$state)],$limit) as $d){if(!Policy::suppression($d['recipientHash'],$d['purpose']))continue;$changed=Store::retry(fn()=>Store::tx(function()use($d){$current=Store::get('deliveries',$d['id']);if(!in_array($current['state'],['queued','retry_wait','pending_review'],true))return false;Policy::release($current);$current['state']='suppressed';$current['lastCode']='suppression';$current['updatedAt']=time();Store::change('deliveries',$current);return true;}));$n+=(int)$changed;}}return $n;
    }
    public static function expire($limit=100): void {
        foreach(['queued','retry_wait','pending_review'] as $state)foreach(Store::rows('deliveries',[Store::eq('state',$state),Store::eq('expiresAt',time(),'<=' )],$limit) as $row)Store::retry(fn()=>Store::tx(function()use($row){$d=Store::get('deliveries',$row['id']);if(!in_array($d['state'],['queued','retry_wait','pending_review'],true)||$d['expiresAt']>time())return;Policy::release($d);$d['state']='expired';$d['lastCode']='expired';$d['updatedAt']=time();Store::change('deliveries',$d);}));
    }
}
