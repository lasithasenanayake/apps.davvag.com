<?php
ob_start();require __DIR__.'/bootstrap.php';
use davvag_notification\{Cron,CronService,AdminService,Service,Settings,Store,Support,Templates,Defaults,NotificationQueue,Fault};
$checks=0;$key=getenv('DAVVAG_NOTIFICATION_KEY_FILE');
function cronCheck($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks++;echo 'PASS '.$label.PHP_EOL;}
function cronRequest($in=[],$raw=null){return new class($in,$raw){public function __construct(private $in,private $raw){}public function Body($json=false,$max=null){$raw=$this->raw??json_encode((object)$this->in);if($max&&strlen($raw)>$max)throw new LengthException();return $json?$this->in:$raw;}public function Query(){return $this->in;}};}
function cronResponse(){return new class{public $error;public function SetError($e){$this->error=$e;}};}
function cronReject($code,$fn){try{$fn();}catch(Fault $e){cronCheck($code===$e->reason,'rejects '.$code);return;}throw new RuntimeException('Expected '.$code);}
function callCron($in=[],$raw=null){$response=cronResponse();$result=(new CronService([],new FakeAdapter()))->getRun(cronRequest($in,$raw),$response);return [$result,$response->error];}
function cronEvent(): array {
    $id=\davvag_events\Support::id();$e=['id'=>$id,'slug'=>'cron-'.substr($id,0,12),'ownerProfile'=>'cron-owner','revision'=>0,'status'=>'published','publishedRevision'=>1,'draft'=>['title'=>'Fictional cron greeting','contentType'=>'greeting','end'=>'','admissionType'=>'free','attendanceMode'=>'in_person','capacity'=>20,'modules'=>['tickets'=>false],'sender'=>'Fictional sender','message'=>'Only a fixture greeting','design'=>['sections'=>['message']]],'audit'=>[]];
    foreach(['members','groups','parties','guests','tokens','seatingSections','tables','assignments','greetings','media','ticketTypes','orders','tickets','checkins','jobs','providerEvents','operations','greetingRecipients'] as $name)$e[$name]=[];$e['published']=$e['draft'];return $e;
}
try{
    $_SERVER['HTTP_HOST']='notifications.example.invalid';$_SERVER['HTTPS']='on';$_SERVER['HTTP_ORIGIN']='https://notifications.example.invalid';$_SERVER['REQUEST_METHOD']='POST';$_SERVER['SCRIPT_NAME']='/components/index.php';
    Store::scope(function(){
        Store::tx(function(){});Defaults::install('fixture');$admin=new AdminService();cronCheck(new CronService([]) instanceof CronService,'cron service supports the framework component-manager constructor');
        $input=['action'=>'generate','revision'=>0];$response=cronResponse();Auth::$user=null;$admin->postCronSettings(cronRequest($input),$response);cronCheck(($response->error['code']??'')==='authentication_required'&&Store::get('settings','cron')===null,'anonymous requests cannot provision cron access');
        Auth::$user=(object)['userid'=>'fixture-admin','token'=>'fixture-session','group'=>'web_user'];$response=cronResponse();$admin->postCronSettings(cronRequest($input),$response);cronCheck(($response->error['code']??'')==='sysadmin_required','only sysadmin can generate cron token');
        Auth::$user->group='sysadmin';$response=cronResponse();$admin->postCronSettings(cronRequest($input),$response);cronCheck(($response->error['code']??'')==='csrf_failed','cron token generation requires session CSRF');
        $input['csrf']=Service::csrfToken();$response=cronResponse();$generated=$admin->postCronSettings(cronRequest($input),$response);$token=$generated['token']??'';
        cronCheck(!$response->error&&preg_match('/^dncron_[a-f0-9]{64}$/D',$token)&&$generated['cron']['enabled'],'web setup generates strong dedicated cron access token');
        $stored=Store::get('settings','cron');$plain=Support::decrypt($stored['content']);cronCheck(!str_contains($stored['content'],$token)&&!str_contains(json_encode($plain),$token)&&hash_equals($plain['tokenHash'],hash('sha256',$token)),'database stores an encrypted token hash, never the raw cron token');
        $session=$admin->getSession(cronRequest(),cronResponse());cronCheck(!str_contains(json_encode($session),$token)&&$session['cron']['configured'],'normal admin session shows status without redisplaying token');
        cronReject('cron_changed_refresh',fn()=>Cron::configure(['action'=>'generate','revision'=>0],'fixture-admin'));
        $_SERVER['REQUEST_METHOD']='GET';unset($_SERVER['HTTP_X_DAVVAG_CRON_KEY']);[$result,$error]=callCron();cronCheck(($error['code']??'')==='cron_authentication_failed'&&FakeAdapter::$calls===0,'public endpoint denies missing cron credential without transport');
        $_SERVER['HTTP_X_DAVVAG_CRON_KEY']='dncron_'.str_repeat('0',64);[$result,$error]=callCron();cronCheck(($error['code']??'')==='cron_authentication_failed','well-formed incorrect token is denied');
        $_SERVER['HTTP_X_DAVVAG_CRON_KEY']=$token;$_SERVER['HTTPS']='off';[$result,$error]=callCron();cronCheck(($error['code']??'')==='https_required_for_cron','remote cron requests require HTTPS');
        $_SERVER['HTTP_HOST']='localhost';$_SERVER['REMOTE_ADDR']='192.0.2.45';[$result,$error]=callCron();cronCheck(($error['code']??'')==='https_required_for_cron','spoofed localhost Host does not permit remote plaintext cron');
        $_SERVER['REMOTE_ADDR']='127.0.0.1';[$result,$error]=callCron();cronCheck(!$error&&$result['paused']&&$result['processed']===0,'same-machine localhost HTTP works and respects paused dispatch');
        $_SERVER['HTTP_HOST']='notifications.example.invalid';$_SERVER['HTTPS']='on';$_SERVER['REQUEST_METHOD']='POST';$response=cronResponse();(new CronService([],new FakeAdapter()))->postRun(cronRequest(),$response);cronCheck(($response->error['code']??'')==='get_required','POST is rejected by the GET-only cron endpoint');$_SERVER['REQUEST_METHOD']='GET';
        [$result,$error]=callCron(['limit'=>101]);cronCheck(($error['code']??'')==='invalid_number','HTTP job count is bounded');
        [$result,$error]=callCron(['maxSeconds'=>26]);cronCheck(($error['code']??'')==='invalid_number','HTTP batch time budget is bounded');
        [$result,$error]=callCron(['recipient'=>'arbitrary@example.invalid']);cronCheck(($error['code']??'')==='invalid_cron_option','cron cannot enqueue arbitrary recipients or configure providers');
        [$result,$error]=callCron(['limit'=>str_repeat('1',2049)]);cronCheck(($error['code']??'')==='query_too_large','cron query size is bounded before work');
        [$result,$error]=callCron(['limit'=>['invalid']]);cronCheck(($error['code']??'')==='invalid_number','array query options cannot start a batch');
        unset($_SERVER['HTTP_X_DAVVAG_CRON_KEY']);[$result,$error]=callCron(['cronKey'=>$token,'limit'=>'1','maxSeconds'=>'1']);cronCheck(!$error&&$result['paused'],'GET query authenticates with the copied Service URL token and string options');$_SERVER['HTTP_X_DAVVAG_CRON_KEY']=$token;[$result,$error]=callCron(['cronKey'=>'dncron_'.str_repeat('0',64)]);cronCheck(($error['code']??'')==='cron_authentication_failed','conflicting header and URL credentials are denied');
        $lease=Cron::acquire();[$result,$error]=callCron();cronCheck(($error['code']??'')==='cron_already_running','overlapping calls cannot start another tenant cron batch');Cron::release($lease);
        $next=Cron::acquire();Cron::release($lease);cronReject('cron_already_running',fn()=>Cron::acquire());Cron::release($next);cronCheck(true,'stale batch release cannot unlock a newer owner');
        Settings::save(['revision'=>0,'paused'=>false],'fixture');$settings=Settings::get();$settings['providers']['email']=['enabled'=>true,'account'=>'fixture-email'];Store::tx(fn()=>Store::cas('settings',['id'=>'tenant','revision'=>$settings['revision']+1,'content'=>Support::encrypt($settings),'updatedAt'=>time()],['revision'=>$settings['revision']]));
        $a=NotificationQueue::enqueue(['channel'=>'email'],testContext('cron-first@example.invalid','cron-first'));$b=NotificationQueue::enqueue(['channel'=>'email'],testContext('cron-second@example.invalid','cron-second'));
        $nonmail=Store::get('deliveries',$b['id']);$nonmail['id']=hash('sha256','non-mail-cron-fixture');$nonmail['channel']='text';Store::tx(fn()=>Store::insert('deliveries',$nonmail));$before=FakeAdapter::$calls;
        Auth::$user=null;[$result,$error]=callCron(['limit'=>1,'maxSeconds'=>1]);cronCheck(!$error&&$result['processed']===1&&FakeAdapter::$calls===$before+1,'authenticated HTTP service processes one bounded batch using the actual worker');
        cronCheck(Store::get('deliveries',$nonmail['id'])['state']==='queued','email cron never claims SMS or other channels');
        [$result,$error]=callCron(['limit'=>1,'maxSeconds'=>1]);cronCheck(!$error&&$result['processed']===1,'next HTTP call continues remaining eligible email');
        require_once TENANT_RESOURCE_LOCATION.'/apps/davvag-events/lib/bootstrap.php';putenv('DAVVAG_EVENTS_KEY_FILE');
        SOSSData::WithServiceNamespaces(['davvag_events_events','davvag_events_keys'],function(){
            $e=cronEvent();\davvag_events\Jobs::enqueue($e,'drive','fixture-media','never-run-drive');$recipient=\davvag_events\GreetingRecipients::save($e,['name'=>'Fictional cron recipient','email'=>'cron-greeting@example.invalid','emailConsent'=>true,'useMainMessage'=>true])['recipient'];\davvag_events\GreetingRecipients::queue($e,['recipientId'=>$recipient['id'],'operation'=>'cron-greeting']);\davvag_events\Store::save($e,0,'cron-owner','fixture');
            $before=FakeAdapter::$calls;[$result,$error]=callCron(['limit'=>5,'maxSeconds'=>5]);$saved=\davvag_events\Store::load($e['id']);
            cronCheck(!$error&&$result['relayed']===1&&$saved['jobs'][1]['status']==='relayed','one HTTP cron call relays Events greeting without its CLI worker');
            cronCheck($saved['jobs'][0]['status']==='queued'&&$saved['jobs'][0]['attempts']===0,'HTTP email cron skips Drive/payment/non-email jobs even when first in the aggregate');
            cronCheck(Store::get('deliveries',$saved['jobs'][1]['notificationId'])['state']==='pending_review'&&FakeAdapter::$calls===$before,'HTTP cron preserves required consent/organizer moderation instead of bypassing review');
        });
        $rotated=Cron::configure(['action'=>'generate','revision'=>Cron::status()['revision']],'fixture-admin');[$result,$error]=callCron();cronCheck(($error['code']??'')==='cron_authentication_failed','rotating cron token immediately rejects the old credential');$_SERVER['HTTP_X_DAVVAG_CRON_KEY']=$rotated['token'];
        [$result,$error]=callCron(['limit'=>1,'maxSeconds'=>1]);cronCheck(!$error,'replacement token can trigger an eligible bounded batch');
        Cron::configure(['action'=>'disable','revision'=>Cron::status()['revision']],'fixture-admin');[$result,$error]=callCron();cronCheck(($error['code']??'')==='cron_authentication_failed'&&!Cron::status()['enabled'],'disable blocks subsequent cron calls without changing email keys');
        cronCheck(!str_contains(json_encode(Store::rows('audit',[],100)),$token),'audit metadata never contains the cron credential');
    });
    echo 'Verified '.$checks." protected HTTP cron checks; fake transports only.\n";
}finally{
    try{[$db,$name]=testDb(false);$db->query('DROP DATABASE `'.$name.'`');$db->close();}catch(Throwable $ignored){}
    if($key&&is_file($key))unlink($key);testCleanupTenant();
}
