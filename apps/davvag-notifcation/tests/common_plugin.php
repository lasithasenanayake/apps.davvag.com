<?php
ob_start();require __DIR__.'/bootstrap.php';
require_once PLUGIN_PATH.'/notifications/notifications.php';
require_once TENANT_RESOURCE_LOCATION.'/apps/davvag-events/lib/bootstrap.php';
use davvag_notification\{Store,Support,Defaults,EventsBridge,NotificationQueue,Fault};
$checks=0;$key=getenv('DAVVAG_NOTIFICATION_KEY_FILE');$oldEvents=getenv('DAVVAG_EVENTS_KEY_FILE');$second=null;
function pluginCheck($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks++;echo 'PASS '.$label.PHP_EOL;}
function pluginReject($reason,$fn){try{$fn();}catch(SOSSNotificationException $e){pluginCheck($e->reason===$reason,'plugin rejects '.$reason);return;}throw new RuntimeException('Expected '.$reason);}
function eventReject($reason,$fn){try{$fn();}catch(\davvag_events\Fault $e){pluginCheck($e->reason===$reason,'Events rejects '.$reason);return;}throw new RuntimeException('Expected '.$reason);}
final class PluginFixtureProducer implements SOSSNotificationProducer {
    public function __construct(private string $email,private string $op,public string $message='Fictional recipient'){}
    public function notificationContext(array $reference): array {
        $ctx=testContext($this->email,$this->op,['name'=>$this->message])->data;
        $ctx['sourceApp']='example-service';return $ctx;
    }
}
function pluginEvent($greeting): array {
    $id=\davvag_events\Support::id();$e=['id'=>$id,'slug'=>'common-'.substr($id,0,12),'ownerProfile'=>'plugin-owner','revision'=>0,'status'=>'published','publishedRevision'=>1,'draft'=>['title'=>'Fictional shared greeting','contentType'=>$greeting?'greeting':'event','admissionType'=>'free','attendanceMode'=>'in_person','capacity'=>20,'modules'=>['tickets'=>false],'end'=>'','sender'=>'Fictional sender','message'=>'A private fictional wish','design'=>['sections'=>['message']]],'audit'=>[]];
    foreach(['members','groups','parties','guests','tokens','seatingSections','tables','assignments','greetings','media','ticketTypes','orders','tickets','checkins','jobs','providerEvents','operations','greetingRecipients'] as $name)$e[$name]=[];$e['published']=$e['draft'];return $e;
}
try{
    putenv('DAVVAG_EVENTS_KEY_FILE');
    file_put_contents(TENANT_RESOURCE_LOCATION.'/global/config/notification-rollout.json',json_encode(['mode'=>'legacy','eventsMode'=>'legacy']));
    Store::scope(function()use($key,&$second){
        Store::tx(function(){});Defaults::install('fixture');
        $producer=new PluginFixtureProducer('generic-plugin@example.invalid','generic-operation');$first=SOSSNotifications::QueueEmail($producer,['id'=>'owned-source']);$again=SOSSNotifications::QueueEmail($producer,['id'=>'owned-source']);
        pluginCheck($first['id']===$again['id']&&$first['status']==='queued','generic producer queues one durable email independently of legacy rollout');
        $row=Store::get('deliveries',$first['id']);pluginCheck($row['sourceApp']==='example-service'&&$row['channel']==='email'&&!str_contains($row['payload'],'generic-plugin@example.invalid'),'facade uses tenant backend and encrypted storage');
        $producer->message='Changed content';pluginReject('idempotency_payload_mismatch',fn()=>SOSSNotifications::QueueEmail($producer));
        pluginReject('unsupported_email_option',fn()=>SOSSNotifications::QueueEmail($producer,[],['channel'=>'text']));
        $sourceId=\davvag_events\Support::id();$before=count(Store::rows('deliveries'));
        try{SOSSNotifications::Transaction(['davvag_events_events'],function()use($sourceId){Store::checked(SOSSData::Insert('davvag_events_events',(object)['id'=>$sourceId,'slug'=>'rollback-'.substr($sourceId,0,8),'ownerProfile'=>'plugin-owner','revision'=>1,'state'=>[]]));SOSSNotifications::QueueEmail(new PluginFixtureProducer('rollback-plugin@example.invalid','rollback-operation'));throw new RuntimeException('fixture_rollback');});}catch(RuntimeException $e){if($e->getMessage()!=='fixture_rollback')throw $e;}
        pluginCheck(count(Store::rows('deliveries'))===$before,'outer source transaction rolls back nested email enqueue');
        SOSSData::WithServiceNamespaces(['davvag_events_events'],function()use($sourceId){pluginCheck(\davvag_events\Store::rows('davvag_events_events',[['column'=>'id','operator'=>'=','value'=>$sourceId]],1)===[],'source changes roll back with the queue');});
        $committed=SOSSNotifications::Transaction(['davvag_events_events'],function(){return SOSSNotifications::QueueEmail(new PluginFixtureProducer('committed-plugin@example.invalid','commit-operation'));});
        pluginCheck(Store::get('deliveries',$committed['id'])!==null,'QueueEmail joins the common transaction without nesting datastore transactions');
        $abortId=Support::id();pluginReject('transaction_aborted',function()use($producer,$abortId){SOSSNotifications::Transaction([],function()use($producer,$abortId){Store::insert('audit',['id'=>$abortId,'actor'=>'fixture','action'=>'must_rollback','reference'=>'fixture','at'=>time(),'details'=>[]]);try{SOSSNotifications::QueueEmail($producer);}catch(SOSSNotificationException $ignored){};});});
        pluginCheck(Store::get('audit',$abortId)===null,'caught inner queue failure still prevents a partial source commit');
        $sealed=SOSSNotifications::Seal(['contact'=>'private@example.invalid','url'=>'https://notifications.example.invalid/private'],'example-service-email');
        pluginCheck(str_starts_with($sealed,'sossn1:v1:')&&!str_contains($sealed,'private@example.invalid')&&SOSSNotifications::Open($sealed,'example-service-email')['contact']==='private@example.invalid','shared snapshot seals and opens without app-specific keys');
        pluginReject('outbox_purpose_mismatch',fn()=>SOSSNotifications::Open($sealed,'another-service-email'));
        pluginReject('invalid_outbox_envelope',fn()=>SOSSNotifications::Open('plaintext','example-service-email'));
        $second=tempnam(sys_get_temp_dir(),'dn-plugin-key-');file_put_contents($second,base64_encode(random_bytes(32)));putenv('DAVVAG_NOTIFICATION_KEY_FILE='.$second);putenv('DAVVAG_NOTIFICATION_OLD_KEY_FILES='.$key);
        pluginCheck(SOSSNotifications::Open($sealed,'example-service-email')['contact']==='private@example.invalid','outbox snapshots survive shared encryption rotation using retained keys');
        putenv('DAVVAG_NOTIFICATION_KEY_FILE='.$key);putenv('DAVVAG_NOTIFICATION_OLD_KEY_FILES');
        putenv('DAVVAG_NOTIFICATION_KEY_FILE');pluginReject('notification_setup_required',fn()=>SOSSNotifications::Seal([],'example-service-email'));putenv('DAVVAG_NOTIFICATION_KEY_FILE='.$key);
        SOSSData::WithServiceNamespaces(['davvag_events_events','davvag_events_keys'],function(){
            pluginCheck(\davvag_events\Jobs::notificationQueueMode(),'Events email always selects shared queue even with both legacy gates');
            $e=pluginEvent(true);$recipient=\davvag_events\GreetingRecipients::save($e,['name'=>'Fictional greeting recipient','email'=>'shared-greeting@example.invalid','emailConsent'=>true,'useMainMessage'=>true])['recipient'];
            $in=['recipientId'=>$recipient['id'],'operation'=>'shared-greeting-operation'];$queued=\davvag_events\GreetingRecipients::queue($e,$in);$tokens=$e['tokens'];$again=\davvag_events\GreetingRecipients::queue($e,$in);
            pluginCheck($queued['jobId']===$again['jobId']&&$tokens===$e['tokens']&&count($e['jobs'])===1,'greeting queue retry preserves a single job and original personal token');
            pluginCheck(!getenv('DAVVAG_EVENTS_KEY_FILE')&&str_starts_with($e['jobs'][0]['payload']['delivery'],'sossn1:'),'new greeting email uses shared keys without Events key configuration');
            pluginCheck(\davvag_events\GreetingRecipients::delivery($e,$e['jobs'][0])['invitation']['message']==='A private fictional wish','shared snapshot resolves the published greeting message');
            \davvag_events\Store::save($e,0,'plugin-owner','fixture_shared_queue');$claim=\davvag_events\Jobs::claim($e['id']);
            pluginCheck(!empty($claim['event']['jobs'][0]['notificationRelay'])&&\davvag_events\Jobs::execute($claim)==='relayed','Events worker transfers greeting through common QueueEmail without provider I/O');
            $saved=\davvag_events\Store::load($e['id']);$job=$saved['jobs'][0];$row=Store::get('deliveries',$job['notificationId']);
            pluginCheck($job['status']==='relayed'&&$row['template']==='davvag-events-greeting'&&$row['state']==='pending_review','source records shared ID and honors organizer/recipient moderation');
            $again=EventsBridge::relay($saved,$job);pluginCheck($again['id']===$row['id'],'relay retry cannot duplicate the notification');
            $bad=$saved;$bad['greetingRecipients'][0]['email']='changed@example.invalid';eventReject('CONSENT',fn()=>\davvag_events\GreetingRecipients::delivery($bad,$job));
            $bad=$saved;$bad['tokens'][0]['revoked']=true;try{EventsBridge::snapshot($bad,$job);throw new RuntimeException('Expected revoked source');}catch(Fault $f){pluginCheck($f->reason==='event_credential','revoked source token is rejected before submission');}
            $invite=pluginEvent(false);$party=\davvag_events\Support::id();$invite['parties'][]=['id'=>$party,'label'=>'Fictional invitee','email'=>'shared-invite@example.invalid','emailConsent'=>true,'maxAttendees'=>1,'delivery'=>'not_sent'];
            $input=['partyId'=>$party,'operation'=>'shared-invite-operation'];$q=\davvag_events\Jobs::queueInvitation($invite,$input);$same=\davvag_events\Jobs::queueInvitation($invite,$input);
            pluginCheck($q['jobId']===$same['jobId']&&count($invite['jobs'])===1&&str_starts_with($invite['jobs'][0]['payload']['delivery'],'sossn1:'),'invitations share the same plugin encryption and idempotent outbox path');
            \davvag_events\Store::save($invite,0,'plugin-owner','fixture_invitation');$claim=\davvag_events\Jobs::claim($invite['id']);pluginCheck(\davvag_events\Jobs::execute($claim)==='relayed','invitation worker relays through the common email queue');
            $legacyKey=getenv('DAVVAG_NOTIFICATION_KEY_FILE');putenv('DAVVAG_EVENTS_KEY_FILE='.$legacyKey);$old=\davvag_events\Support::encrypt(['legacy'=>'original snapshot']);putenv('DAVVAG_EVENTS_KEY_FILE='.$legacyKey);
            pluginCheck(\davvag_events\Jobs::deliveryPayload(['payload'=>['delivery'=>$old]])['legacy']==='original snapshot','existing Events-encrypted snapshots remain readable with their original key');putenv('DAVVAG_EVENTS_KEY_FILE');
            // Exercise the actual PHP service method using an isolated tenant, identity, and request.
            $serviceDir=TENANT_RESOURCE_LOCATION.'/apps/davvag-events/services/events';mkdir($serviceDir,0700,true);copy(dirname(__DIR__,3).'/apps/davvag-events/services/events/service.php',$serviceDir.'/service.php');require_once $serviceDir.'/service.php';
            Store::checked(SOSSData::Insert('profile',(object)['id'=>101,'linkeduserid'=>'plugin-http-owner','mainprofileid'=>0,'name'=>'Fictional owner']));Auth::$user=(object)['userid'=>'plugin-http-owner','token'=>'fixture','group'=>'web_user'];
            $_SERVER['SCRIPT_NAME']='/davvag-core/components/index.php';$_SERVER['HTTP_HOST']='notifications.example.invalid';$_SERVER['HTTPS']='on';$_SERVER['HTTP_ORIGIN']='https://notifications.example.invalid';$_SERVER['REQUEST_METHOD']='POST';
            $http=pluginEvent(true);$http['ownerProfile']='101';$r=\davvag_events\GreetingRecipients::save($http,['name'=>'HTTP greeting','email'=>'http-plugin@example.invalid','emailConsent'=>true,'useMainMessage'=>true])['recipient'];\davvag_events\Store::save($http,0,'101','http_fixture');
            $body=['eventId'=>$http['id'],'revision'=>$http['revision'],'recipientId'=>$r['id'],'operation'=>'http-greeting','csrf'=>\davvag_events\Identity::csrfToken()];
            $request=new class($body){public function __construct(public array $body){}public function Body($json=false){return $this->body;}public function Query(){return [];}};
            $response=new class{public $error;public function SetError($e){$this->error=$e;}};$service=new \davvag_events\EventService();$reply=$service->postQueueGreeting($request,$response);
            pluginCheck(!$response->error&&($reply['queued']??false)&&!getenv('DAVVAG_EVENTS_KEY_FILE'),'actual QueueGreeting service succeeds using shared keys with no Events key: '.json_encode($response->error));
            $saved=\davvag_events\Store::load($http['id']);$request->body['csrf']='invalid';$request->body['revision']=$saved['revision'];$denied=new class{public $error;public function SetError($e){$this->error=$e;}};$service->postQueueGreeting($request,$denied);
            pluginCheck(($denied->error['code']??'')==='CSRF'&&count(\davvag_events\Store::load($http['id'])['jobs'])===1,'QueueGreeting still denies invalid CSRF without creating more jobs');
            Auth::$user->userid='unauthorized-fixture';$request->body['csrf']=\davvag_events\Identity::csrfToken();$denied=new class{public $error;public function SetError($e){$this->error=$e;}};$service->postQueueGreeting($request,$denied);
            pluginCheck(($denied->error['code']??'')==='PROFILE_REQUIRED','QueueGreeting still resolves the authenticated owner before queueing');
            Auth::$user->userid='plugin-http-owner';$guestDir=TENANT_RESOURCE_LOCATION.'/apps/davvag-events/services/guests';mkdir($guestDir,0700,true);copy(dirname(__DIR__,3).'/apps/davvag-events/services/guests/service.php',$guestDir.'/service.php');require_once $guestDir.'/service.php';
            $httpInvite=pluginEvent(false);$httpInvite['ownerProfile']='101';$party=\davvag_events\Support::id();$httpInvite['parties'][]=['id'=>$party,'label'=>'HTTP invitee','email'=>'http-invitation@example.invalid','emailConsent'=>true,'maxAttendees'=>1,'delivery'=>'not_sent'];\davvag_events\Store::save($httpInvite,0,'101','http_invitation');
            $request->body=['eventId'=>$httpInvite['id'],'revision'=>$httpInvite['revision'],'partyId'=>$party,'operation'=>'http-invitation','csrf'=>\davvag_events\Identity::csrfToken()];$response=new class{public $error;public function SetError($e){$this->error=$e;}};$reply=(new \davvag_events\GuestService())->postQueueInvitation($request,$response);
            pluginCheck(!$response->error&&($reply['queued']??false)&&!getenv('DAVVAG_EVENTS_KEY_FILE'),'actual QueueInvitation service queues email without Events key or SMTP config');
            $cancelled=pluginEvent(true);$recipient=\davvag_events\GreetingRecipients::save($cancelled,['name'=>'Cancelled fixture','email'=>'cancelled-plugin@example.invalid','emailConsent'=>true,'useMainMessage'=>true])['recipient'];\davvag_events\GreetingRecipients::queue($cancelled,['recipientId'=>$recipient['id'],'operation'=>'cancelled-operation']);\davvag_events\GreetingRecipients::link($cancelled,$recipient['id'],true);
            \davvag_events\Store::save($cancelled,0,'plugin-owner','cancel_before_commit');pluginCheck(\davvag_events\Store::load($cancelled['id'])['jobs'][0]['status']==='failed','source transaction ignores a new job cancelled before its first commit');
        });
    });
    echo 'Verified '.$checks." common email plugin checks; no provider transports used.\n";
}finally{
    try{[$db,$name]=testDb(false);$db->query('DROP DATABASE `'.$name.'`');$db->close();}catch(Throwable $ignored){}
    if($second&&is_file($second))unlink($second);if($key&&is_file($key))unlink($key);putenv($oldEvents===false?'DAVVAG_EVENTS_KEY_FILE':'DAVVAG_EVENTS_KEY_FILE='.$oldEvents);testCleanupTenant();
}
