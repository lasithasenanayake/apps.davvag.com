<?php
// Random isolated database and fictional ledger funds only. No external providers.
ob_start();require __DIR__.'/bootstrap.php';
require TENANT_RESOURCE_LOCATION.'/apps/davvag-credit-points/lib/CreditLedgerService.php';
use davvag_events\{Support,Fault,Domain,Store,OccasionRules,HostAccess,AdminSettings,Seating,Ticketing,Admission,Stripe,Identity};
use davvag_credit_points\CreditLedgerService;
$checks=0;$created=false;
function verifyOccasion($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks++;echo 'PASS '.$label.PHP_EOL;}
function rejectOccasion($code,$fn){try{$fn();}catch(Fault $f){verifyOccasion($f->reason===$code,'Rejects '.$code.' ('.$f->getMessage().')');return;}throw new RuntimeException('Expected '.$code);}
function freshOccasion($extra=[],$owner='101'){return Domain::create(array_replace(['occasion'=>'wedding','title'=>'Fictional occasion','start'=>'2027-06-12T10:00:00Z','end'=>'2027-06-12T16:00:00Z','venue'=>'Fictional hall','address'=>'1 Example Lane','privacy'=>'public'],$extra),$owner);}
function typeInput($price=0){return ['name'=>'Admission','price'=>$price,'currency'=>'USD','capacity'=>10,'limit'=>2,'start'=>'2026-01-01T00:00:00Z','end'=>'2027-06-12T16:00:00Z'];}
function partySession($e,$party){$secret=Domain::issue($e,'rsvp',$party);$cap=Domain::capability($e,'rsvp',$secret);$_SESSION['davvag_events_caps'][$e['id']]['rsvp']=['hash'=>$cap['hash'],'until'=>time()+1800];return $e;}
function savePolicy($p){$r=AdminSettings::record();return AdminSettings::save(['section'=>'access','revision'=>$r['revision'],'access'=>$p]);}
function featureInput($profile,$id,$ledger){$f=HostAccess::effective($profile,$id,null,$ledger);return ['featureId'=>$id,'price'=>$f['price'],'quote'=>$f['quote'],'confirmed'=>true];}
function featureRace($input){$children=[];
    for($i=0;$i<2;$i++){$pipes=[];$process=proc_open([PHP_BINARY,'-d','xdebug.mode=off',__DIR__.'/feature_race.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,BASE_PATH);fwrite($pipes[0],json_encode($input)."\n");$children[]=[$process,$pipes];}
    foreach($children as [$process,$pipes])if(trim(fgets($pipes[1]))!=='READY')throw new RuntimeException('Feature racer not ready: '.stream_get_contents($pipes[2]));
    foreach($children as [$process,$pipes]){fwrite($pipes[0],"GO\n");fclose($pipes[0]);}
    $results=[];foreach($children as [$process,$pipes]){$out=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($process)!==0)throw new RuntimeException($error);$results[]=json_decode($out,true);}return $results;
}
class WalletOutage {public function database(){throw new RuntimeException('Simulated outage');}public function summary($id){throw new RuntimeException('Simulated outage');}}
class InterruptedFeatureSpend {
    private $ledger;public function __construct($ledger){$this->ledger=$ledger;}
    public function database(){return $this->ledger->database();}
    public function debit($id,$price,$context){$this->ledger->debit($id,$price,$context);throw new RuntimeException('Simulated lost response after durable debit');}
}
try{
    [$db,$name]=testConnection(false);$db->query('CREATE DATABASE `'.$name.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_bin');$created=true;$db->select_db($name);
    foreach(glob(SCHEMA_PATH.'/migrations/davvag-events/*.sql') as $file)foreach(explode("\n-- STATEMENT --\n",file_get_contents($file)) as $sql)if(trim($sql)!=='')$db->query($sql);
    SOSSData::WithServiceNamespaces(eventsNamespaces(),function(){
        $defaults=HostAccess::policy();verifyOccasion($defaults['freeAllowed']&&$defaults['paidAllowed']&&!$defaults['creditsEnabled'],'default policy preserves host access without charging');
        verifyOccasion(HostAccess::tier('101')==='free','unassigned host defaults to Free');
        foreach(HostAccess::registry() as $id=>$label)verifyOccasion(HostAccess::effective('101',$id,null,new WalletOutage())['allowed'],'included '.$id.' works during wallet outage');
        $e=freshOccasion(['occasion'=>'ticketed']);verifyOccasion($e['draft']['admissionType']==='free'&&!$e['draft']['modules']['tickets'],'new admission is independent of occasion theme');
        $g=freshOccasion(['contentType'=>'greeting','start'=>'','end'=>'','venue'=>'','address'=>'','sender'=>'A sender','recipient'=>'A recipient']);Domain::transition($g,'published');Store::save($g,0,'101','greeting');$read=Store::load($g['id']);
        verifyOccasion($read['published']['contentType']==='greeting'&&$read['published']['sender']==='A sender'&&!array_filter($read['published']['modules']),'greeting saves, reloads and publishes without event fields');
        foreach(['rsvp','greetings','media','sales','checkin'] as $module)rejectOccasion('GREETING_ACTIVITY',function()use($g,$module){Domain::window($g,$module);});
        rejectOccasion('GREETING_ACTIVITY',function()use($g){Domain::addParty($g,['names'=>['Guest']]);});
        rejectOccasion('GREETING_ACTIVITY',function()use($g){Ticketing::type($g,typeInput());});
        rejectOccasion('GREETING_ACTIVITY',function()use($g){Seating::saveTable($g,['layoutRevision'=>0]);});
        $free=freshOccasion(['modules'=>['tickets'=>true]]);rejectOccasion('ADMISSION_PRICE',function()use($free){Ticketing::type($free,typeInput(100));});Ticketing::type($free,typeInput());Domain::transition($free,'published');
        $free['ticketTypes'][0]['price']=100;rejectOccasion('ADMISSION_PRICE',function()use($free){Ticketing::order($free,['typeId'=>$free['ticketTypes'][0]['id'],'operation'=>Support::id(),'attendees'=>['Guest']]);});$free['ticketTypes'][0]['price']=0;
        $order=Ticketing::order($free,['typeId'=>$free['ticketTypes'][0]['id'],'operation'=>Support::id(),'attendees'=>['Guest']]);verifyOccasion($order['status']==='issued'&&$order['amount']===0,'Free reservations issue zero-price admission');
        rejectOccasion('ADMISSION_COMMITMENTS',function()use($free){Domain::edit($free,['admissionType'=>'paid']);});
        $invite=freshOccasion(['admissionType'=>'invite_only','privacy'=>'public']);Domain::transition($invite,'published');$_SESSION['davvag_events_gate'][$invite['id']]=time()+1800;
        rejectOccasion('CREDENTIAL',function()use($invite){Domain::gate($invite,['gateCode'=>'shared']);});
        rejectOccasion('INVITATION_ONLY',function()use($invite){Ticketing::order($invite,['operation'=>Support::id()]);});
        $p=Domain::addParty($invite,['names'=>['Invited']]);$invite=partySession($invite,$p['id']);Domain::gate($invite);verifyOccasion(true,'personal capability authorizes Invites Only even with public visibility');
        $online=freshOccasion(['attendanceMode'=>'online','joinUrl'=>'https://meeting.example.invalid/private?token=secret','joiningInstructions'=>'private joining instructions','venue'=>'','address'=>'']);verifyOccasion(!$online['draft']['modules']['seating'],'online events disable seating');
        rejectOccasion('ONLINE_SEATING',function()use($online){Seating::saveTable($online,['layoutRevision'=>0]);});Domain::transition($online,'published');
        $public=Domain::publicView($online);verifyOccasion(!str_contains(json_encode($public),'token=secret')&&!str_contains(json_encode($public),'private joining instructions')&&$public['invitation']['venue']==='Online','public invitation excludes join URL, instructions and inactive venue');
        rejectOccasion('JOIN_ACCESS',function()use($online){OccasionRules::join($online);});
        $p=Domain::addParty($online,['names'=>['Confirmed']]);$online=partySession($online,$p['id']);$rows=Domain::partyView($online,$p['id'])['attendees'];$rows[0]['rsvp']='Attending';Domain::rsvp($online,$p['id'],['attendees'=>$rows]);
        verifyOccasion(OccasionRules::join($online)['url']===$online['published']['joinUrl'],'confirmed Free RSVP unlocks protected joining');
        $published=$online['published'];Domain::edit($online,['joinUrl'=>'https://meeting.example.invalid/new-draft']);verifyOccasion($online['published']===$published&&OccasionRules::join($online)['url']===$published['joinUrl'],'draft join edits cannot change published access details');
        foreach(['http://example.invalid','javascript:alert(1)','https://user:password@example.invalid','https://example.invalid/with space','https://example.invalid\\@evil.invalid'] as $url)rejectOccasion('JOIN_URL',function()use($url){OccasionRules::https($url);});
        $incomplete=freshOccasion(['attendanceMode'=>'online']);rejectOccasion('PUBLISH',function()use($incomplete){Domain::transition($incomplete,'published');});
        $incomplete=freshOccasion(['address'=>'']);rejectOccasion('PUBLISH',function()use($incomplete){Domain::transition($incomplete,'published');});
        $seated=freshOccasion();$p=Domain::addParty($seated,['names'=>['Seated']]);$seated['guests'][0]['rsvp']='Attending';Seating::saveTable($seated,['layoutRevision'=>0,'capacity'=>1]);Seating::assign($seated,['layoutRevision'=>$seated['layoutRevision'],'guestId'=>$seated['guests'][0]['id'],'seatId'=>$seated['tables'][0]['seats'][0]['id']]);rejectOccasion('SEATING_COMMITMENTS',function()use($seated){Domain::edit($seated,['attendanceMode'=>'online']);});
        $legacy=fixture('ticketed');$legacy['draft']['privacy']='private';Ticketing::type($legacy,typeInput(250));Ticketing::type($legacy,typeInput());Domain::transition($legacy,'published');$snapshot=OccasionRules::snapshot($legacy,true);verifyOccasion($snapshot['legacyAdmission']&&$snapshot['admissionType']==='paid'&&$snapshot['contentType']==='event','private mixed-price legacy records infer Paid without changing behavior');
        Domain::edit($legacy,['admissionType'=>'free','title'=>'Legacy correction']);verifyOccasion(!isset($legacy['draft']['admissionType'])&&$legacy['published']['title']!=='Legacy correction','legacy normalization does not implicitly convert sales or change publication');
        rejectOccasion('ADMISSION_PRICE',function()use($legacy){Domain::edit($legacy,['admissionType'=>'free','convertAdmission'=>true]);});
        $vars=['DAVVAG_EVENTS_STRIPE_KEY'=>'sk_test_fixture','DAVVAG_EVENTS_STRIPE_WEBHOOK_SECRET'=>'fixture','DAVVAG_EVENTS_STRIPE_ACCOUNT'=>'acct_fixture','DAVVAG_EVENTS_STRIPE_ELIGIBILITY_CONFIRMED'=>'yes'];$old=[];foreach($vars as $k=>$v){$old[$k]=getenv($k);putenv($k.'='.$v);}
        try{
            $paid=freshOccasion(['admissionType'=>'paid','attendanceMode'=>'online','joinUrl'=>'https://meeting.example.invalid/paid']);rejectOccasion('PAID_OPTION',function()use($paid){Domain::transition($paid,'published');});Ticketing::type($paid,typeInput(250));Domain::transition($paid,'published');
            $o=Ticketing::order($paid,['operation'=>Support::id(),'typeId'=>$paid['ticketTypes'][0]['id'],'attendees'=>['Payer'],'paymentSuccess'=>true]);rejectOccasion('JOIN_ACCESS',function()use($paid){OccasionRules::join($paid);});verifyOccasion(!$paid['tickets'],'browser success flag never grants admission');
            Ticketing::fulfill($paid,0,'pi_verified_fixture');verifyOccasion(OccasionRules::join($paid)['url']===$paid['published']['joinUrl'],'verified issued paid admission unlocks joining in private order session');
            Ticketing::revoke($paid,$o['id']);rejectOccasion('JOIN_ACCESS',function()use($paid){OccasionRules::join($paid);});
        }finally{foreach($old as $k=>$v)putenv($v===false?$k:$k.'='.$v);}
        $inviteOnline=freshOccasion(['admissionType'=>'invite_only','attendanceMode'=>'online','joinUrl'=>'https://meeting.example.invalid/invited']);Domain::transition($inviteOnline,'published');rejectOccasion('CREDENTIAL',function()use($inviteOnline){OccasionRules::join($inviteOnline);});$p=Domain::addParty($inviteOnline,['names'=>['Invited']]);$inviteOnline=partySession($inviteOnline,$p['id']);verifyOccasion(OccasionRules::join($inviteOnline)['url']===$inviteOnline['published']['joinUrl'],'personal invited-party capability unlocks invite-only joining');
        $_SESSION['authData']=(object)['userid'=>'fixture-admin','token'=>'fixture','group'=>'sysadmin'];
        $policy=$defaults;$policy['freeAllowed']=false;savePolicy($policy);rejectOccasion('HOST_TIER',function(){freshOccasion();});Domain::transition($g,'published');verifyOccasion(true,'disabled tier can republish corrections to an existing publication');Domain::edit($g,['message'=>'An existing correction']);Domain::transition($g,'closed');Domain::transition($g,'archived');verifyOccasion($g['status']==='archived','disabled tier can correct and archive existing artifacts');
        $host=HostAccess::profile('202');$host['state']['tier']='paid';Store::saveConnection($host);verifyOccasion(freshOccasion([], '202')['ownerProfile']==='202','Paid tier creation is independent of Free tier policy');
        $policy['paidAllowed']=false;savePolicy($policy);rejectOccasion('HOST_TIER',function(){freshOccasion([], '202');});$policy['freeAllowed']=true;$policy['paidAllowed']=true;$policy['features']['seating']['free']='credits';$policy['features']['seating']['price']=25;savePolicy($policy);
        verifyOccasion(!HostAccess::effective('101','seating')['allowed'],'disabled credit switch never makes Requires credits free');
        $policy['creditsEnabled']=true;savePolicy($policy);$ledger=new CreditLedgerService();foreach([101,303,404] as $profile)$ledger->credit($profile,100,['sourceApp'=>'davvag-events-test','referenceType'=>'fixture','referenceId'=>(string)$profile,'idempotencyKey'=>'feature-fixture-'.$profile,'description'=>'Isolated feature funds']);
        $quote=featureInput('101','seating',$ledger);$policy['features']['seating']['price']=30;savePolicy($policy);rejectOccasion('STALE_QUOTE',function()use($quote,$ledger){HostAccess::unlock(['id'=>'101'],$quote,$ledger);});verifyOccasion($ledger->summary(101)->availableBalance===100,'stale quote never debits');
        $quote=featureInput('101','seating',$ledger);HostAccess::unlock(['id'=>'101'],$quote,$ledger);HostAccess::unlock(['id'=>'101'],$quote,$ledger);verifyOccasion($ledger->summary(101)->availableBalance===70&&HostAccess::effective('101','seating',null,$ledger)['allowed'],'one posted spend grants reusable profile entitlement and retries charge once');
        verifyOccasion(!HostAccess::effective('505','seating',null,$ledger)['allowed'],'another profile cannot use the purchaser entitlement');
        rejectOccasion('INSUFFICIENT_CREDITS',function()use($ledger){HostAccess::unlock(['id'=>'505'],featureInput('505','seating',$ledger),$ledger);});verifyOccasion(!HostAccess::spend($ledger,'505','seating'),'insufficient funds grant no entitlement');
        rejectOccasion('CREDITS_UNAVAILABLE',function(){HostAccess::unlock(['id'=>'606'],featureInput('606','seating',new WalletOutage()),new WalletOutage());});
        $quote=featureInput('303','seating',$ledger);$results=featureRace($quote+['profile'=>'303']);verifyOccasion(array_column($results,'status')===['ok','ok']&&$ledger->summary(303)->availableBalance===70,'two concurrent tabs unlock with exactly one real ledger debit');
        $quote=featureInput('404','seating',$ledger);HostAccess::unlock(['id'=>'404'],$quote,new InterruptedFeatureSpend($ledger));verifyOccasion($ledger->summary(404)->availableBalance===70&&HostAccess::effective('404','seating',null,$ledger)['allowed'],'interrupted response after debit recovers from durable posted spend');
        $policy['features']['seating']['price']=90;$policy['features']['seating']['free']='unavailable';$policy['creditsEnabled']=false;savePolicy($policy);verifyOccasion(HostAccess::effective('101','seating',null,$ledger)['allowed'],'purchased entitlement survives price, tier inclusion and billing-toggle changes');
        $tx=HostAccess::spend($ledger,'101','seating');$ledger->reverse($tx->id,['sourceApp'=>'davvag-events-test','idempotencyKey'=>'feature-fixture-reversal','description'=>'Reverse fixture spend']);verifyOccasion(!HostAccess::effective('101','seating',null,$ledger)['allowed'],'reversed spend cannot grant new use');
        $policy['creditsEnabled']=true;$policy['features']['seating']['free']='credits';savePolicy($policy);rejectOccasion('FEATURE_REVERSED',function()use($ledger){HostAccess::unlock(['id'=>'101'],featureInput('101','seating',$ledger),$ledger);});
        $policy['features']['seating']['enabled']=false;savePolicy($policy);verifyOccasion(!HostAccess::effective('303','seating',null,$ledger)['allowed'],'global disable blocks new use even with purchased access');rejectOccasion('FEATURE_LOCKED',function()use($seated){Seating::saveTable($seated,['layoutRevision'=>$seated['layoutRevision']]);});Seating::assign($seated,['layoutRevision'=>$seated['layoutRevision'],'guestId'=>$seated['guests'][0]['id'],'seatId'=>'']);verifyOccasion(!$seated['assignments'],'global disable permits releasing existing committed seats');
        $policy['features']['seating']['enabled']=true;$policy['features']['seating']['price']=0;savePolicy($policy);HostAccess::unlock(['id'=>'707'],featureInput('707','seating',$ledger),$ledger);verifyOccasion(HostAccess::effective('707','seating',null,new WalletOutage())['allowed']&&!HostAccess::spend($ledger,'707','seating'),'zero-credit grant persists without invalid zero ledger debit');
        $quote=featureInput('808','seating',$ledger);$results=featureRace($quote+['profile'=>'808']);verifyOccasion(array_column($results,'status')===['ok','ok']&&HostAccess::effective('808','seating',null,$ledger)['allowed'],'concurrent zero-credit confirmation converges on one protected grant');
        $mediaEvent=freshOccasion(['modules'=>['seating'=>false,'media'=>true],'windows'=>['media'=>true]]);Domain::transition($mediaEvent,'published');
        foreach(['guest_media','advanced_cards','paid_event'] as $feature)$policy['features'][$feature]['enabled']=false;savePolicy($policy);
        rejectOccasion('FEATURE_LOCKED',function()use($mediaEvent){\davvag_events\Media::ingest($mediaEvent,'fixture',null,['consent'=>true]);});
        rejectOccasion('FEATURE_LOCKED',function()use($legacy){Ticketing::type($legacy,typeInput(250));});
        $scene=['version'=>2,'kind'=>'greeting','canvas'=>['width'=>400,'height'=>400,'background'=>'#ffffff'],'nodes'=>[]];
        rejectOccasion('FEATURE_LOCKED',function()use($scene){\davvag_events\InvitationTemplates::save(['id'=>'101'],['name'=>'Blocked new vector card','occasion'=>'all','active'=>true,'builder'=>$scene,'design'=>['sections'=>[]]]);});
        $obligation=$paid;$obligation['orders'][0]['status']='holding';$obligation['tickets']=[];Ticketing::fulfill($obligation,0,'pi_verified_fixture');verifyOccasion($obligation['orders'][0]['status']==='issued','feature disable leaves existing payment fulfillment operational');Ticketing::revoke($obligation,$obligation['orders'][0]['id']);verifyOccasion($obligation['orders'][0]['status']==='refunded','feature disable leaves refunds and revocation operational');
        $cancelled=$online;Domain::transition($cancelled,'cancelled');rejectOccasion('NOT_FOUND',function()use($cancelled){OccasionRules::join($cancelled);});
        $record=AdminSettings::record();rejectOccasion('CONFLICT',function()use($record,$policy){AdminSettings::save(['section'=>'access','revision'=>$record['revision']-1,'access'=>$policy]);});
        $_SESSION['authData']->group='web_user';rejectOccasion('FORBIDDEN',function()use($policy){savePolicy($policy);});rejectOccasion('FORBIDDEN',function(){HostAccess::assignTier(['profileId'=>101,'tier'=>'paid','revision'=>0]);});rejectOccasion('FORBIDDEN',function(){HostAccess::searchProfiles(['search'=>'101']);});
        verifyOccasion(HostAccess::tier('101')==='free','feature purchase never changes host tier');
        verifyOccasion($ledger->reconcile($ledger->summary(303)->walletId)->balanced,'real feature ledger reconciles');
        rejectOccasion('FORBIDDEN',function()use($online){Identity::authorize($online,['id'=>'202','admin'=>true],'edit');});
    });
    echo $checks.' occasion, tier and feature-credit checks passed.'.PHP_EOL;
}finally{if($created){if(!preg_match('/^[A-Za-z0-9_]*davvag_events_test_[a-f0-9]{12}$/D',$name))throw new RuntimeException('Unsafe cleanup');$db->query('DROP DATABASE `'.$name.'`');$db->close();}echo 'Isolated database removed.'.PHP_EOL;ob_end_flush();}
