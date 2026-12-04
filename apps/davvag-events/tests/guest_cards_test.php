<?php
// Isolated owner/read-projection fixture. No runtime records or providers.
if(PHP_SAPI!=='cli')exit;
ob_start();
class Auth {public static $profile='101';public static function Autendicate(){return (object)['userid'=>'guest-card-fixture','token'=>'fixture','group'=>'sysadmin'];}}
class SOSSData {
    public static $event;
    public static function Query($ns,$query){
        if($ns==='profile')return (object)['success'=>true,'result'=>[(object)['id'=>Auth::$profile]]];
        if($ns==='davvag_events_events')return (object)['success'=>true,'result'=>[(object)['id'=>self::$event['id'],'revision'=>4,'state'=>json_encode(self::$event)]]];
        throw new RuntimeException('Unexpected fixture namespace');
    }
}
require dirname(__DIR__).'/services/guests/service.php';
use davvag_events\{Domain,Seating,GuestService,Support,Csv};
$checks=0;
function guestCheck($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks++;echo 'PASS '.$label.PHP_EOL;}
$e=Domain::create(['occasion'=>'birthday','title'=>'Fictional guest list','start'=>'2027-06-12T10:00:00Z','end'=>'2027-06-12T15:00:00Z','venue'=>'Fictional hall','address'=>'1 Example Lane'],'101');
$p=Domain::addParty($e,['names'=>['Alex Morgan'],'email'=>'alex@example.invalid','whatsapp'=>'+00123456789','group'=>'Family','plusOnes'=>1,'vip'=>true,'emailConsent'=>true]);
$e['guests'][0]['rsvp']='Attending';$e['guests'][0]['dietary']='No nuts';$e['guests'][0]['accessibility']='Step-free access';$e['guests'][0]['accessible']=true;
Seating::saveTable($e,['layoutRevision'=>0,'capacity'=>1,'accessibleSeats'=>[1]]);Seating::assign($e,['layoutRevision'=>$e['layoutRevision'],'guestId'=>$e['guests'][0]['id'],'seatId'=>$e['tables'][0]['seats'][0]['id']]);
$secret=Domain::issue($e,'admission',$e['guests'][0]['id']);$e['checkins'][]=['id'=>Support::id(),'guestId'=>$e['guests'][0]['id'],'at'=>Support::now(),'reversedAt'=>null,'actor'=>'owner-only-actor'];SOSSData::$event=$e;
$req=new class($e['id']){private $id;public function __construct($id){$this->id=$id;}public function Query(){return (object)['eventId'=>$this->id];}};
$res=new class {public $error;public function SetError($e){$this->error=$e;}};
$service=new GuestService();$view=$service->getGuests($req,$res);
guestCheck($view['guests'][0]['rsvp']==='Attending'&&$view['guests'][0]['dietary']==='No nuts'&&$view['guests'][0]['accessible'],'guest cards receive RSVP and personal notes');
guestCheck($view['parties'][0]['whatsapp']==='+00123456789'&&$view['parties'][0]['emailConsent'],'party contacts and consent retain their original values');
guestCheck(count($view['tables'])===1&&count($view['assignments'])===1&&$view['revision']===4,'guest refresh includes current seating and revision');
guestCheck($view['admissions'][0]['guestId']===$e['guests'][0]['id']&&$view['admissions'][0]['status']==='issued','valid free admission is projected without credentials');
guestCheck(!str_contains(json_encode($view),$secret)&&!str_contains(json_encode($view),'hash')&&!isset($view['tokens']),'guest cards never expose capability secrets or hashes');
guestCheck(!isset($view['checkins'][0]['actor'])&&isset($view['checkins'][0]['at']),'check-in projection exposes status timing without audit actor metadata');
SOSSData::$event['tokens'][0]['revoked']=true;$view=$service->getGuests($req,$res);guestCheck(!$view['admissions'],'revoked free admission disappears after guest refresh');
Auth::$profile='202';guestCheck($service->getGuests($req,$res)===null&&$res->error['code']==='FORBIDDEN','sysadmin does not bypass event ownership for guest cards');Auth::$profile='101';
SOSSData::$event['draft']['contentType']='greeting';guestCheck($service->getGuests($req,$res)===null&&$res->error['code']==='GREETING_ACTIVITY','standalone Greeting still rejects the guest endpoint');
$csv="\xEF\xBB\xBFname,email,whatsapp,group,vip,plusOnes,emailConsent\r\n\"Alex, 李\",alex@example.invalid,+00123456789,Friends,1,2,1\r\n";
$preview=Csv::preview($e,$csv,'allow');guestCheck($preview['valid']&&$preview['rows'][0]['data']['names']===['Alex, 李']&&$preview['rows'][0]['data']['whatsapp']==='+00123456789','CSV generated from Excel passes server validation with quoted Unicode names and text phones');
echo $checks.' guest card projection checks passed.'.PHP_EOL;ob_end_flush();
