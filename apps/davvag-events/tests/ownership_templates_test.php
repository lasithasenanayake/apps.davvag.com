<?php
// Isolated application fixtures: no database, live library, wallet or event writes.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
ob_start();
define('DAVVAG_EVENTS_TESTING',true);
define('TENANT_RESOURCE_LOCATION',dirname(__DIR__,3));
class Auth {public static function Autendicate(){return (object)['userid'=>'owner-user','token'=>'fixture','group'=>'sysadmin'];}}
class SOSSData {
    public static $events=[],$queries=[];
    public static function Query($namespace,$query){
        self::$queries[]=[$namespace,$query];
        if($namespace==='profile')return (object)['success'=>true,'result'=>[(object)['id'=>'101']]];
        if($namespace!=='davvag_events_events')throw new RuntimeException('Unexpected namespace');
        $rows=array_values(array_filter(self::$events,function($e)use($query){foreach($query['conditions'] as $c)if((string)($e[$c['column']]??'')!==(string)$c['value'])return false;return true;}));
        return (object)['success'=>true,'result'=>array_map(function($e){return (object)['id'=>$e['id'],'ownerProfile'=>$e['ownerProfile'],'revision'=>0,'state'=>json_encode($e)];},array_slice($rows,$query['pageFrom'],$query['pageSize']))];
    }
}
require dirname(__DIR__).'/services/events/service.php';
use davvag_events\{Domain,Identity,InvitationTemplates,TemplateCredits,Support,Fault,EventService};
$checks=0;
function checkOwned($value,$label){global $checks;if(!$value)throw new RuntimeException($label);$checks++;echo 'PASS '.$label.PHP_EOL;}
function rejectOwned($code,$fn,$label){try{$fn();}catch(Fault $e){checkOwned($e->reason===$code,$label);return;}throw new RuntimeException('Expected '.$code.': '.$label);}
class CopyLicence {public $count=0;public function owns($id,$template){$this->count++;return (string)$id==='101';}}
$path=__DIR__.'/template-test-'.Support::id().'.json';InvitationTemplates::useTestLibrary($path);
try{
    $owner=['id'=>'101','admin'=>false];$other=['id'=>'202','admin'=>false];$admin=['id'=>'303','admin'=>true];
    $own=Domain::create(['occasion'=>'wedding','title'=>'My event'],'101');$foreign=Domain::create(['occasion'=>'wedding','title'=>'Other event'],'202');
    $foreign['members']=[['profileId'=>'101','role'=>'manager','grants'=>['edit','guests','seating','reports']],['profileId'=>'303','role'=>'checkin','grants'=>[]]];
    foreach(['view','edit','guests','seating','moderate','checkin','reports','members','delete'] as $op){checkOwned(Identity::authorize($own,$owner,$op)==='owner','Owner can '.$op);rejectOwned('FORBIDDEN',function()use($foreign,$owner,$op){Identity::authorize($foreign,$owner,$op);},'Delegation cannot grant '.$op);rejectOwned('FORBIDDEN',function()use($foreign,$admin,$op){Identity::authorize($foreign,$admin,$op);},'Administrator cannot bypass '.$op);}
    SOSSData::$events=[$own,$foreign];$req=new class {public $eventId;public function Query(){return $this->eventId?['eventId'=>$this->eventId]:[];}};$res=new class {public $error;public function SetError($v){$this->error=$v;}};
    $service=new EventService();$list=$service->getListEvents($req,$res);checkOwned(count($list['events'])===1&&$list['events'][0]['id']===$own['id'],'Event list returns only the current owner even for sysadmin');
    $eventQueries=array_values(array_filter(SOSSData::$queries,function($q){return $q[0]==='davvag_events_events';}));checkOwned($eventQueries[0][1]['conditions'][0]['column']==='ownerProfile'&&$eventQueries[0][1]['conditions'][0]['value']==='101','Pagination is owner-filtered in storage');
    $req->eventId=$foreign['id'];checkOwned($service->getEvent($req,$res)===null&&$res->error['code']==='FORBIDDEN','Direct event ID access is rejected by the service');
    $input=['name'=>'An original design','occasion'=>'all','active'=>true,'html'=>'<article><h1>{{title}}</h1></article>','css'=>'h1{color:var(--accent)}','design'=>['accent'=>'#224433','background'=>'#ffffff','font'=>'serif']];
    $private=InvitationTemplates::save($owner,$input);checkOwned($private['visibility']==='private'&&$private['ownedByMe'],'Any signed-in creator can save a private original');
    checkOwned(!in_array($private['id'],array_column(InvitationTemplates::listing($other),'id'),true),'Private originals are absent from another user catalogue');
    rejectOwned('TEMPLATE',function()use($private,$other){InvitationTemplates::find($private['id'],1,$other);},'Private originals cannot be fetched by ID');
    $edit=$input+['id'=>$private['id'],'version'=>1];rejectOwned('FORBIDDEN',function()use($admin,$edit){InvitationTemplates::save($admin,$edit);},'Administrator cannot overwrite another creator template');
    $marketInput=$input+['visibility'=>'market','priceCredits'=>25];$market=InvitationTemplates::save($other,$marketInput);checkOwned($market['visibility']==='market'&&$market['priceCredits']===25,'Creator can publish an original to the market');
    TemplateCredits::assertSelection($other,['templateId'=>$market['id'],'templateVersion'=>1]);checkOwned(true,'Authors can use their own paid originals without buying them');
    $copyInput=$input+['sourceTemplateId'=>$market['id'],'sourceTemplateVersion'=>1,'visibility'=>'market','priceCredits'=>100];
    rejectOwned('FORBIDDEN',function()use($copyInput,$admin){InvitationTemplates::save($admin,$copyInput,new CopyLicence());},'Unlicensed administrator cannot copy a foreign design');
    $copy=InvitationTemplates::save($owner,$copyInput,new CopyLicence());checkOwned($copy['privateOnly']&&$copy['visibility']==='private'&&$copy['priceCredits']===0&&$copy['id']!==$market['id'],'Purchased edits create a private unpriced copy');
    checkOwned(InvitationTemplates::find($market['id'],1,$other)['html']===$market['html'],'Copying does not change the seller original');
    $tampered=$input+['id'=>$copy['id'],'version'=>1,'visibility'=>'market','priceCredits'=>500,'privateOnly'=>false];$next=InvitationTemplates::save($owner,$tampered);checkOwned($next['privateOnly']&&$next['visibility']==='private'&&$next['priceCredits']===0,'Forged publication fields cannot resell a purchased copy');
    $reset=$tampered;$reset['version']=2;$reset['sourceTemplateId']='wedding-v1';rejectOwned('TEMPLATE',function()use($owner,$reset){InvitationTemplates::save($owner,$reset);},'A saved copy cannot change its provenance');
    $copyAgain=$input+['sourceTemplateId'=>$copy['id'],'sourceTemplateVersion'=>2,'visibility'=>'market'];$nested=InvitationTemplates::save($owner,$copyAgain);checkOwned($nested['privateOnly']&&$nested['visibility']==='private','Copying a private derivative cannot remove its resale restriction');
    checkOwned(!in_array($copy['id'],array_column(InvitationTemplates::listing($other),'id'),true),'Other profiles cannot see private purchased edits');
    Domain::edit($own,['templateId'=>$copy['id'],'templateVersion'=>2]);checkOwned($own['draft']['templateId']===$copy['id'],'Private copies are usable on their owner events');
    rejectOwned('TEMPLATE',function()use(&$foreign,$copy){Domain::edit($foreign,['templateId'=>$copy['id'],'templateVersion'=>2]);},'Another event owner cannot select the private copy');
    rejectOwned('FORBIDDEN',function()use($own,$other,$copy){TemplateCredits::assertSelection($other,['templateId'=>$copy['id'],'templateVersion'=>2],$own);},'A stored licensed snapshot does not authorize another event manager');
    SOSSData::$events=[$own,$foreign];$used=InvitationTemplates::used($owner);checkOwned(isset($used[$copy['id'].':2'])&&!isset($used['wedding-v1:1']),'Used template library reads only owner event snapshots');
    $usedCopyInput=$input+['sourceTemplateId'=>'wedding-v1','sourceTemplateVersion'=>1,'visibility'=>'market'];rejectOwned('FORBIDDEN',function()use($owner,$usedCopyInput){InvitationTemplates::save($owner,$usedCopyInput);},'An unused free catalogue template is not editable from the personal library');
    Domain::edit($own,['templateId'=>'wedding-v1','templateVersion'=>1]);SOSSData::$events=[$own,$foreign];$usedCopy=InvitationTemplates::save($owner,$usedCopyInput);checkOwned($usedCopy['privateOnly']&&$usedCopy['visibility']==='private','A used built-in template can be edited as a private copy');
    echo $checks.' ownership and private-template checks passed.'.PHP_EOL;
}finally{if(is_file($path))unlink($path);if(is_file($path.'.lock'))unlink($path.'.lock');}
