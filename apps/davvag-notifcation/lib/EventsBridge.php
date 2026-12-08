<?php
namespace davvag_notification;

final class EventsBridge {
    public static function authorizeResend($event,$type,$reference,$input): array {
        $previous=null;foreach($event['jobs'] as $job)if($job['type']===$type&&$job['reference']===$reference)$previous=$job;if(!$previous)return [];
        if(($input['resend']??false)!==true||($input['acknowledgePriorSubmission']??false)!==true)\davvag_events\Support::fail('RESEND_REQUIRED','A previous logical send exists. Review its evidence and explicitly authorize an additional message.',409);
        $reason=\davvag_events\Support::text($input['resendReason']??'',500,true);
        return ['jobId'=>$previous['id'],'notificationId'=>$previous['notificationId']??hash('sha256','legacy-source|'.$event['id'].'|'.$previous['id']),'actor'=>(string)$event['ownerProfile'],'reason'=>$reason,'at'=>time()];
    }
    public static function sourceTransaction($namespaces,$callback){require_once PLUGIN_PATH.'/notifications/notifications.php';try{return \SOSSNotifications::Transaction($namespaces,$callback);}catch(\SOSSNotificationException $e){\davvag_events\Support::fail('NOTIFICATION_POLICY',$e->getMessage(),$e->status);}}
    /** Reserve before source aggregate growth, atomically with its outbox commit. */
    public static function reserveOutbox($event,$expected): void {
        $old=$expected?\davvag_events\Store::load($event['id']):null;$known=[];foreach($old['jobs']??[] as $j)$known[$j['id']]=true;
        foreach($event['jobs'] as $job){if(isset($known[$job['id']])||!in_array($job['type'],['email','greeting_email'],true)||($job['status']??'')!=='queued')continue;$snapshot=self::snapshot($event,$job);$recipient=Policy::identity('email',Support::contact('email',$snapshot['recipient']));if(Policy::suppression($recipient,$job['type']==='email'?'invitation':'greeting'))Support::fail('recipient_suppressed',409);$l=Settings::get()['limits'];$now=time();$minute=intdiv($now,60)*60;$day=intdiv($now,86400)*86400;$ip=Support::digest(gmdate('Y-m-d').'|'.($_SERVER['REMOTE_ADDR']??'cli'));
            Policy::reserve(['outbox-owner|'.$event['ownerProfile'].'|'.$minute=>[1,$l['ownerMinute'],$minute+60],'outbox-owner-day|'.$event['ownerProfile'].'|'.$day=>[1,$l['ownerDay'],$day+86400],'outbox-event|'.$event['id'].'|'.$day=>[1,$l['eventDay'],$day+86400],'outbox-recipient|'.$recipient.'|'.$day=>[1,$l['recipientDay'],$day+86400],'outbox-ip|'.$ip.'|'.$minute=>[1,30,$minute+60],'outbox-tenant|'.$day=>[1,$l['tenantDay'],$day+86400]]);
            $id=hash('sha256','outbox-cooldown|'.$recipient.'|'.$job['type']);$counter=Store::get('counters',$id);if($counter&&$counter['windowEnd']>$now)Support::fail('recipient_cooldown',429);$r=['id'=>$id,'used'=>1,'windowEnd'=>$now+900,'revision'=>($counter['revision']??0)+1];if($counter)Store::cas('counters',$r,['revision'=>$counter['revision']]);else Store::insert('counters',$r);
        }
    }
    public static function lockSource($delivery,$snapshot): void {
        self::recheck($delivery,$snapshot);$e=\davvag_events\Store::load($delivery['sourceReference']);$rev=$e['revision'];$e['revision']++;$e['audit'][]=['id'=>\davvag_events\Support::id(),'actor'=>'notification-worker','action'=>'notification_dispatch_boundary','reference'=>$snapshot['sourceGuard']['jobId'],'at'=>\davvag_events\Support::now()];
        $r=\SOSSData::UpdateIf('davvag_events_events',(object)['id'=>$e['id'],'ownerProfile'=>$e['ownerProfile'],'revision'=>$e['revision'],'state'=>$e],['revision'=>$rev,'ownerProfile'=>$e['ownerProfile']]);Store::checked($r);if(($r->affectedRows??0)!==1)Support::fail('conflict',409);
    }
    public static function snapshot($e,$job): array {try{return self::sourceSnapshot($e,$job);}catch(\davvag_events\Fault $e){Support::fail('event_'.strtolower($e->reason),$e->status);}}
    private static function sourceSnapshot($e,$job): array {
        if(!in_array($job['type'],['email','greeting_email'],true))Support::fail('unsupported_event_job');
        if(in_array($e['status'],['cancelled','archived'],true)||empty($e['published'])||!in_array($e['status'],['published','closed'],true))Support::fail('event_not_published',409);
        $p=\davvag_events\Jobs::deliveryPayload($job);
        if($job['type']==='greeting_email'){
            $delivery=\davvag_events\GreetingRecipients::delivery($e,$job);$r=$delivery['recipient'];$inv=$delivery['invitation'];$scope='greeting';$template='davvag-events-greeting';$variables=['name'=>$r['name'],'title'=>$inv['title'],'sender'=>$inv['sender']??'','message'=>$inv['message'],'url'=>$delivery['url']];$contact=$r['email'];
        }else{
            $r=$e['parties'][\davvag_events\Domain::partyIndex($e,$job['reference'])];$scope='rsvp';$template='davvag-events-invitation';
            // Old jobs without a contact/token snapshot are held for explicit review; never guess their recipient.
            if(empty($p['tokenHash'])||empty($p['email'])||!isset($p['name']))Support::fail('legacy_invitation_snapshot_missing',409);
            if(empty($r['emailConsent'])||$r['email']!==$p['email']||$r['label']!==$p['name'])Support::fail('recipient_changed',409);
            $contact=$r['email'];$variables=['name'=>$r['label'],'title'=>$e['published']['title'],'url'=>$p['url']];
        }
        $token=null;foreach($e['tokens'] as $t)if($t['scope']===$scope&&$t['reference']===$job['reference']&&hash_equals($t['hash'],$p['tokenHash'])&&!$t['revoked']&&$t['expires']>\davvag_events\Support::now())$token=$t;
        if(!$token)Support::fail('credential_revoked',409);
        $base=Support::baseUrl();if(!str_starts_with($variables['url'],$base.'/#/app/davvag-events/invitation?'))Support::fail('untrusted_invitation_url',409);
        if(isset($p['publishedRevision'])&&(int)$p['publishedRevision']!==(int)$e['publishedRevision'])Support::fail('published_content_changed',409);
        return ['recipient'=>$contact,'variables'=>$variables,'template'=>$template,'expiresAt'=>min(strtotime($token['expires']),strtotime($job['runAt'])+604800),'resend'=>$p['resend']??[],'guard'=>['jobId'=>$job['id'],'tokenHash'=>$token['hash'],'contactHash'=>Support::digest($contact),'variablesHash'=>Support::digest($variables)]];
    }
    public static function relay($event,$job): array {
        require_once PLUGIN_PATH.'/notifications/notifications.php';
        $producer=new class($event,$job) implements \SOSSNotificationProducer {
            public function __construct(private array $event,private array $job){}
            public function notificationContext(array $reference): array {return Context::events($this->event,$this->job)->data;}
        };
        try{return \SOSSNotifications::QueueEmail($producer,[],['scheduledAt'=>strtotime($job['runAt'])]);}
        catch(\SOSSNotificationException $f){\davvag_events\Support::fail('NOTIFICATION_POLICY',$f->getMessage(),$f->status);}

    }
    public static function importHistory($event,$job): bool {
        $id=hash('sha256',Support::tenant().'|davvag-events|legacy-history|'.$event['id'].'|'.$job['id']);
        return Store::tx(function()use($event,$job,$id){if(Store::get('deliveries',$id))return false;$at=strtotime($job['runAt'])?:time();$r=['id'=>$id,'tenant'=>Support::tenant(),'sourceApp'=>'davvag-events','owner'=>(string)$event['ownerProfile'],'sourceReference'=>$event['id'],'recipientReference'=>$job['reference'],'purpose'=>$job['type']==='email'?'invitation':'greeting','operationHash'=>hash('sha256',$job['id']),'channel'=>'email','recipientHash'=>hash('sha256','legacy-history|'.$id),'supersedes'=>'','resendAuthorizedBy'=>'','recipientMasked'=>'Legacy recipient snapshot unavailable','template'=>$job['type']==='email'?'davvag-events-invitation':'davvag-events-greeting','templateVersion'=>0,'payload'=>'','payloadHash'=>hash('sha256',$id),'scheduledAt'=>$at,'expiresAt'=>$at,'state'=>'completed','outcome'=>'provider_accepted','createdAt'=>$at,'updatedAt'=>time(),'revision'=>1,'nextAttemptAt'=>0,'attempts'=>(int)$job['attempts'],'maxAttempts'=>0,'leaseToken'=>'','leaseUntil'=>0,'submissionAt'=>0,'attemptId'=>'','providerAccount'=>'legacy-unverified','providerMessageId'=>'','messageId'=>'','lastCode'=>'legacy_smtp_submission_reported','priority'=>2,'capacityReleased'=>true,'ipHash'=>'','facts'=>['legacy_submission_imported'=>time()],'acceptedAt'=>0,'deliveredAt'=>0,'bouncedAt'=>0,'complaintAt'=>0];Store::insert('deliveries',$r);Store::audit('migration','legacy_submission_import',$id,['evidence'=>'Historical sent/done flag only; exact submission timestamp and final delivery unavailable.']);return true;});
    }
    public static function recheck($delivery,$snapshot): void {
        require_once TENANT_RESOURCE_LOCATION.'/apps/davvag-events/lib/bootstrap.php';
        \SOSSData::WithServiceNamespaces(['davvag_events_events'],function()use($delivery,$snapshot){$e=\davvag_events\Store::load($delivery['sourceReference']);$job=null;foreach($e['jobs'] as $j)if($j['id']===($snapshot['sourceGuard']['jobId']??''))$job=$j;
            if(!$job||!in_array($job['status'],['queued','running','relayed'],true))Support::fail('source_job_cancelled',409);
            $current=self::snapshot($e,$job);if(!hash_equals(Support::digest($current['variables']),$snapshot['sourceGuard']['variablesHash'])||!hash_equals(Support::digest($current['recipient']),$snapshot['sourceGuard']['contactHash']))Support::fail('source_snapshot_changed',409);
            if((string)$e['ownerProfile']!==$delivery['owner'])Support::fail('source_owner_changed',409);
        });
    }
    public static function ownerStatus($event,$actor,$offset=0): array {
        \davvag_events\Identity::authorize($event,$actor,'guests');
        return Store::scope(function()use($event,$offset){return array_map([NotificationQueue::class,'projection'],Store::rows('deliveries',[Store::eq('sourceApp','davvag-events'),Store::eq('owner',(string)$event['ownerProfile']),Store::eq('sourceReference',$event['id'])],50,$offset,[['column'=>'createdAt','direction'=>'DESC'],['column'=>'id','direction'=>'ASC']]));});
    }
    /** Owner-scoped email evidence for Events reports; never expose encrypted snapshots. */
    public static function ownerReport($event,$actor): array {
        \davvag_events\Identity::authorize($event,$actor,'reports');
        return Store::scope(function()use($event){
            $jobs=[];foreach($event['jobs'] as $job)if(in_array($job['type'],['email','greeting_email'],true))$jobs[Support::digest($job['id'])]=$job['id'];
            $result=[];$offset=0;
            do{
                $batch=Store::rows('deliveries',[Store::eq('tenant',Support::tenant()),Store::eq('sourceApp','davvag-events'),Store::eq('owner',(string)$event['ownerProfile']),Store::eq('sourceReference',$event['id']),Store::eq('channel','email')],500,$offset);
                foreach($batch as $row){
                    $item=NotificationQueue::projection($row);
                    $item['sourceJobId']=$jobs[$row['operationHash']]??null;
                    // Imported historical sends use a different operation hash.
                    if(!$item['sourceJobId'])foreach($event['jobs'] as $job)if(($job['notificationId']??'')===$row['id']||$row['id']===hash('sha256',Support::tenant().'|davvag-events|legacy-history|'.$event['id'].'|'.$job['id'])){$item['sourceJobId']=$job['id'];break;}
                    $result[]=$item;
                }
                $offset+=500;
            }while(count($batch)===500);
            return $result;
        });
    }
    public static function migrate($apply=false): array {
        require_once TENANT_RESOURCE_LOCATION.'/apps/davvag-events/lib/bootstrap.php';
        return \SOSSData::WithServiceNamespaces(['davvag_events_events','davvag_events_keys'],function()use($apply){$counts=['eligible'=>0,'relayed'=>0,'legacySubmitted'=>0,'legacyImported'=>0,'runningOrUncertain'=>0,'requiresReview'=>0,'invalid'=>0];$offset=0;
            do{$rows=\davvag_events\Store::rows('davvag_events_events',[],50,$offset);foreach($rows as $row){$e=\davvag_events\Store::load($row->id);foreach($e['jobs'] as $i=>$job){if(!in_array($job['type'],['email','greeting_email'],true))continue;if($job['status']==='done'){$counts['legacySubmitted']++;if($apply&&!isset($job['notificationId']))$counts['legacyImported']+=(int)self::importHistory($e,$job);continue;}if(in_array($job['status'],['running','uncertain'],true)){$counts['runningOrUncertain']++;continue;}if($job['status']!=='queued')continue;
                try{$context=Context::events($e,$job);$counts['eligible']++;if($apply){$result=NotificationQueue::enqueue(['channel'=>'email','scheduledAt'=>strtotime($job['runAt'])],$context);$latest=\davvag_events\Store::load($e['id']);foreach($latest['jobs'] as &$target)if($target['id']===$job['id']){if($target['status']!=='queued')Support::fail('source_job_changed',409);$target['status']='relayed';$target['notificationId']=$result['id'];}unset($target);\davvag_events\Store::save($latest,$latest['revision'],'notification-migration','notification_relay',$job['id']);$counts['relayed']++;}}
                catch(Fault $f){$counts[$f->reason==='legacy_invitation_snapshot_missing'?'requiresReview':'invalid']++;}
            }}$offset+=50;}while(count($rows)===50);return $counts;
        });
    }
}
