<?php
ob_start();ini_set('session.save_path',sys_get_temp_dir());if(!session_start())throw new RuntimeException('Unable to start isolated test session.');require dirname(__DIR__,2).'/davvag-notifcation/tests/bootstrap.php';
// Both applications run against a temporary tenant/keyring and an isolated database.
foreach(['events','public'] as $service){$to=TENANT_RESOURCE_LOCATION.'/apps/davvag-events/services/'.$service;mkdir($to,0700,true);copy(dirname(__DIR__).'/services/'.$service.'/service.php',$to.'/service.php');require_once $to.'/service.php';}
$_SERVER['SCRIPT_NAME']='/davvag-core/components/index.php';$_SERVER['HTTP_HOST']='notifications.example.invalid';$_SERVER['HTTPS']='on';
function eventsNamespaces(){return ['davvag_events_events','davvag_events_keys','davvag_events_limits','davvag_events_drive_connections'];}
function testConnection($select=true){return testDb($select);}
function testStorage(){SOSSData::WithServiceNamespaces(eventsNamespaces(),fn()=>SOSSData::Transaction(eventsNamespaces(),function(){}));}
function fixture(){return \davvag_events\Domain::create(['title'=>'Fictional event','contentType'=>'event','occasion'=>'wedding','timezone'=>'UTC','start'=>gmdate('Y-m-d\TH:i:s\Z',time()+3600),'end'=>gmdate('Y-m-d\TH:i:s\Z',time()+21600),'capacity'=>30,'privacy'=>'public'],'101');}

use davvag_events\{Domain,Store,Support,Fault,GreetingRecipients,EventService,PublicService,Identity,Jobs};
$checks=0;$created=false;$keyPath=null;$oldKey=getenv('DAVVAG_EVENTS_KEY_FILE');putenv('DAVVAG_EVENTS_KEY_FILE');$keyPath=getenv('DAVVAG_NOTIFICATION_KEY_FILE');
function verifyRecipient($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks++;echo 'PASS '.$label.PHP_EOL;}
function rejectsRecipient($code,$fn){try{$fn();}catch(Fault $e){verifyRecipient($e->reason===$code,'Rejects '.$code);return;}throw new RuntimeException('Expected '.$code);}
function recipientRequest($in){return new class($in){private $in;public function __construct($in){$this->in=$in;}public function Body($json){return $this->in;}public function Query(){return $this->in;}};}
function recipientResponse(){return new class {public $error;public function SetError($e){$this->error=$e;}};}
function recipientSecret($url){parse_str(parse_url($url,PHP_URL_FRAGMENT)?explode('?',parse_url($url,PHP_URL_FRAGMENT),2)[1]:'',$params);return $params['credential']??'';}
try{
    $created=true;testStorage();[$db,$name]=testConnection();
    SOSSData::WithServiceNamespaces(eventsNamespaces(),function(){
        foreach([101=>'greeting-owner',202=>'greeting-other'] as $id=>$user)Store::checked('profile',SOSSData::Insert('profile',(object)['id'=>$id,'linkeduserid'=>$user,'mainprofileid'=>0,'name'=>'Fictional greeting profile']));
    });
    $_SESSION['authData']=(object)['userid'=>'greeting-owner','token'=>'fixture','group'=>'web_user'];Auth::$user=&$_SESSION['authData'];$csrf=Identity::csrfToken();
    SOSSData::WithServiceNamespaces(eventsNamespaces(),function()use($csrf,&$keyPath){
        $e=Domain::create(['contentType'=>'greeting','occasion'=>'birthday','title'=>'A card for everyone','sender'=>'Fictional Sender','recipient'=>'Default recipient','message'=>'Main published wish','privacy'=>'public'],'101');Store::save($e,0,'101','fixture');Domain::transition($e,'published');Store::save($e,1,'101','publish');
        $service=new EventService();$public=new PublicService();
        $save=function($input)use($service,$csrf,&$e){$res=recipientResponse();$reply=$service->postSaveGreetingRecipient(recipientRequest(array_merge(['eventId'=>$e['id'],'revision'=>$e['revision'],'csrf'=>$csrf],$input)),$res);if($res->error)throw new RuntimeException(json_encode($res->error));$e=Store::load($e['id']);return $reply['saved']['recipient']??null;};
        $a=$save(['name'=>'Alex <script>','email'=>'alex@example.invalid','useMainMessage'=>false,'message'=>'Only Alex sees this wish.','emailConsent'=>true]);
        $b=$save(['name'=>'Jamie','useMainMessage'=>true,'message'=>'This ignored text must not be stored.']);
        verifyRecipient(count($e['greetingRecipients'])===2&&$b['message']==='','Several recipients persist; inherited messages are not copied into recipient records');
        $linkA=GreetingRecipients::link($e,$a['id']);$linkB=GreetingRecipients::link($e,$b['id']);Store::save($e,$e['revision'],'101','recipient_links');
        $secretA=recipientSecret($linkA['url']);$secretB=recipientSecret($linkB['url']);verifyRecipient(strlen($secretA)>=43&&$secretA!==$secretB&&!str_contains(json_encode($e),$secretA),'Recipient links have independent secrets stored only as hashes');
        $exchange=function($secret)use($public,$csrf,&$e){$res=recipientResponse();$reply=$public->postExchange(recipientRequest(['eventId'=>$e['id'],'credential'=>$secret,'csrf'=>$csrf]),$res);if($res->error)throw new RuntimeException(json_encode($res->error));return $reply;};
        $view=function()use($public,&$e){$res=recipientResponse();$reply=$public->getInvitation(recipientRequest(['eventId'=>$e['id'],'recipientId'=>'untrusted-id']),$res);if($res->error)throw new RuntimeException(json_encode($res->error));return $reply;};
        $exchange($secretA);$v=$view();verifyRecipient($v['invitation']['recipient']===$a['name']&&$v['invitation']['message']===$a['message'],'Public link opens the intended recipient and custom message');
        verifyRecipient(!str_contains(json_encode($v),'example.invalid')&&!isset($v['greetingRecipients'],$v['tokens'],$v['jobs'])&&!str_contains(json_encode($v),'Jamie'),'Public projection excludes contacts, other recipients, jobs and credentials');
        $exchange($secretB);verifyRecipient($view()['invitation']['message']==='Main published wish','Inherited recipient receives the published main message');
        Domain::edit($e,['message'=>'New draft wish']);Store::save($e,$e['revision'],'101','draft_edit');verifyRecipient($view()['invitation']['message']==='Main published wish','Draft message edits do not change sent cards before publication');
        Domain::transition($e,'published');Store::save($e,$e['revision'],'101','republish');verifyRecipient($view()['invitation']['message']==='New draft wish','Inherited recipients follow the new main message after publication');
        $exchange($secretA);verifyRecipient($view()['invitation']['message']==='Only Alex sees this wish.'&&$e['published']['recipient']==='Default recipient','Custom messages and the shared card stay independent');
        unset($_SESSION['davvag_events_caps'][$e['id']]['greeting']);verifyRecipient($view()['invitation']['recipient']==='Default recipient','A guessed recipient ID cannot select another person’s card');
        $res=recipientResponse();$service->postSaveGreetingRecipient(recipientRequest(['eventId'=>$e['id'],'revision'=>$e['revision'],'csrf'=>'wrong','name'=>'Blocked']),$res);verifyRecipient(($res->error['code']??'')==='CSRF','Recipient mutations enforce CSRF');
        $_SESSION['authData']->userid='greeting-other';$res=recipientResponse();$service->postSaveGreetingRecipient(recipientRequest(['eventId'=>$e['id'],'revision'=>$e['revision'],'csrf'=>$csrf,'name'=>'Blocked']),$res);verifyRecipient(($res->error['code']??'')==='FORBIDDEN','Another profile cannot edit greeting recipients');$_SESSION['authData']->userid='greeting-owner';
        $res=recipientResponse();$service->postSaveGreetingRecipient(recipientRequest(['eventId'=>$e['id'],'revision'=>0,'csrf'=>$csrf,'name'=>'Stale']),$res);verifyRecipient(($res->error['code']??'')==='CONFLICT','Stale recipient edits cannot overwrite saved changes');
        rejectsRecipient('VALIDATION',function()use(&$e){GreetingRecipients::save($e,['name'=>'','useMainMessage'=>true]);});
        rejectsRecipient('VALIDATION',function()use(&$e){GreetingRecipients::save($e,['name'=>'No custom message','useMainMessage'=>false,'message'=>'']);});
        rejectsRecipient('EMAIL',function()use(&$e){GreetingRecipients::save($e,['name'=>'Invalid email','email'=>'not-an-email']);});
        $event=fixture();rejectsRecipient('GREETING_ONLY',function()use(&$event){GreetingRecipients::save($event,['name'=>'Event attendee']);});
        rejectsRecipient('TYPE_COMMITMENTS',function()use($e){Domain::edit($e,['contentType'=>'event']);});
        $before=$e;GreetingRecipients::link($e,$a['id'],true);Store::save($e,$e['revision'],'101','revoke');rejectsRecipient('CREDENTIAL',function()use($e,$secretA){Domain::capability($e,'greeting',$secretA);});verifyRecipient(Domain::capability($e,'greeting',$secretB)['reference']===$b['id'],'Revoking one recipient does not revoke another');
        verifyRecipient(!getenv('DAVVAG_EVENTS_KEY_FILE'),'Greeting email uses shared Notifications setup without an Events key');
        rejectsRecipient('CONSENT',function()use(&$e,$b){GreetingRecipients::queue($e,['recipientId'=>$b['id'],'operation'=>'no-consent']);});
        $queued=GreetingRecipients::queue($e,['recipientId'=>$a['id'],'operation'=>'queue-fixture']);$again=GreetingRecipients::queue($e,['recipientId'=>$a['id'],'operation'=>'queue-fixture']);
        verifyRecipient($again['jobId']===$queued['jobId']&&count($e['jobs'])===1,'Email queue retries create one durable job');
        $job=$e['jobs'][0];$delivery=GreetingRecipients::delivery($e,$job);verifyRecipient($delivery['recipient']['email']==='alex@example.invalid'&&$delivery['invitation']['message']===$a['message'],'Email payload resolves only its recipient and custom message');
        verifyRecipient(!str_contains(json_encode($job),'alex@example.invalid')&&!str_contains(json_encode($job),'credential='),'Delivery contacts and personal links are encrypted at rest');
        $changed=$e;$changed['greetingRecipients'][0]['email']='changed@example.invalid';rejectsRecipient('CONSENT',function()use($changed,$job){GreetingRecipients::delivery($changed,$job);});
        GreetingRecipients::link($e,$a['id']);rejectsRecipient('CREDENTIAL',function()use($e,$job){GreetingRecipients::delivery($e,$job);});verifyRecipient($e['jobs'][0]['status']==='failed'&&$e['jobs'][0]['payload']===[],'Replacing a link cancels queued delivery of the revoked link');
        GreetingRecipients::queue($e,['recipientId'=>$a['id'],'operation'=>'interrupted-fixture','resend'=>true,'acknowledgePriorSubmission'=>true,'resendReason'=>'Fictional recipient requested a replacement after local cancellation']);$i=count($e['jobs'])-1;$e['jobs'][$i]['status']='running';$e['jobs'][$i]['leaseUntil']='2000-01-01T00:00:00Z';Store::save($e,$e['revision'],'101','interrupted_job');
        verifyRecipient(Jobs::claim($e['id'])===null&&Store::load($e['id'])['jobs'][$i]['status']==='uncertain','An interrupted greeting email is not automatically sent twice');
        $e=Store::load($e['id']);GreetingRecipients::save($e,['recipientId'=>$b['id'],'remove'=>true]);Store::save($e,$e['revision'],'101','remove');rejectsRecipient('CREDENTIAL',function()use($e,$secretB){Domain::capability($e,'greeting',$secretB);});
        verifyRecipient(count(Store::load($e['id'])['greetingRecipients'])===1,'Recipient removal persists and revokes its links');
    });
    echo $checks.' greeting recipient checks passed. No emails were sent.'.PHP_EOL;
}finally{if($created){SOSSData::Close(DATASTORE_DOMAIN);[$cleanup,$name]=testConnection(false);$cleanup->query('DROP DATABASE IF EXISTS `'.$name.'`');echo 'Isolated database removed.'.PHP_EOL;}if($keyPath&&is_file($keyPath))unlink($keyPath);putenv($oldKey===false?'DAVVAG_EVENTS_KEY_FILE':'DAVVAG_EVENTS_KEY_FILE='.$oldKey);testCleanupTenant();session_destroy();}
