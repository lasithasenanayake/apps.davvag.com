<?php
ob_start();
// Scoped local HTTP fixtures. No invitations, payments, or provider transfers are sent.
require dirname(__DIR__).'/bin/bootstrap.php';
use davvag_events\{Domain,Store,Support};
$base='http://localhost/davvag-core/';$ids=[];$profiles=[];$sessionIds=[];$checks=0;
function httpCall($path,$method='GET',$body=null,$cookie=''){
    global $base;$ch=curl_init($base.$path);$headers=['Accept: application/json'];if($body!==null)$headers[]='Content-Type: application/json';
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15,CURLOPT_HTTPHEADER=>$headers,CURLOPT_COOKIE=>$cookie]);if($body!==null)curl_setopt($ch,CURLOPT_POSTFIELDS,json_encode($body));$raw=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$ch = null;return ['status'=>$status,'body'=>json_decode($raw,true),'raw'=>$raw];
}
function httpCheck($ok,$label){global $checks;if(!$ok)throw new RuntimeException('HTTP FAILED: '.$label);$checks++;echo 'PASS '.$label."\n";}
function fixtureSession($profile,$group='web_user'){
    global $profiles,$sessionIds;$user='events-http-'.Support::id();$r=SOSSData::Insert('profile',(object)['id'=>$profile,'name'=>'Fictional event tester','linkeduserid'=>$user]);if(empty($r->success))throw new RuntimeException('Unable to install isolated HTTP profile fixture.');$profiles[]=$profile;
    $id=bin2hex(random_bytes(16));session_id($id);session_start();$_SESSION=['authData'=>(object)['userid'=>$user,'token'=>Support::secret(),'group'=>$group],'viewObjects'=>[0],'viewObjects_e'=>[0],'viewObjects_f'=>[0]];if($group==='anonymous')unset($_SESSION['authData']);session_write_close();$sessionIds[]=$id;return 'PHPSESSID='.$id;
}
try{
    $owner=fixtureSession(random_int(1800000000,1850000000));$other=fixtureSession(random_int(1850000001,1890000000));$ownerProfile=(string)$profiles[0];
    $s=httpCall('components/davvag-events/events/service/Session','GET',null,$owner);httpCheck($s['status']===200&&!empty($s['body']['result']['actor']),'authenticated framework session resolves profile');$csrf=$s['body']['result']['csrf'];
    $data=['title'=>'Fictional HTTP Journey','occasion'=>'wedding','timezone'=>'UTC','start'=>gmdate('Y-m-d\TH:i:s\Z',time()+3600),'end'=>gmdate('Y-m-d\TH:i:s\Z',time()+18000),'venue'=>'Fictional test hall','address'=>'1 Fictional Lane','privacy'=>'private','csrf'=>$csrf];
    $r=httpCall('components/davvag-events/events/service/SaveEvent','POST',$data,$owner);httpCheck($r['status']===200&&!empty($r['body']['success']),'owner creates persistent event through dispatcher');$e=$r['body']['result'];$ids[]=$e['id'];$eventId=$e['id'];
    $bad=httpCall('components/davvag-events/events/service/Event?eventId='.$eventId,'GET',null,$other);httpCheck($bad['status']===403&&$bad['body']['success']===false,'another authenticated owner gets outer failure and 403');
    $bad=httpCall('components/davvag-events/events/service/SaveEvent','POST',['eventId'=>$eventId,'revision'=>$e['revision'],'title'=>'Spoof','csrf'=>'wrong'],$owner);httpCheck($bad['status']===403&&$bad['body']['success']===false,'CSRF failure propagates through framework envelope');
    $r=httpCall('components/davvag-events/guests/service/AddParty','POST',['eventId'=>$eventId,'names'=>["D'Arcy 李",'Alex Morgan'],'plusOnes'=>1,'email'=>'guest@example.invalid','csrf'=>$csrf],$owner);httpCheck($r['status']===200&&$r['body']['success'],'Unicode guest party added');$party=$r['body']['result']['party'];
    $r=httpCall('components/davvag-events/guests/service/RotateInvitation','POST',['eventId'=>$eventId,'partyId'=>$party['id'],'csrf'=>$csrf],$owner);httpCheck($r['status']===200&&!empty($r['body']['result']['credential']),'one-time invitation delivery material returned');$secret=$r['body']['result']['credential'];
    $fresh=httpCall('components/davvag-events/events/service/Event?eventId='.$eventId,'GET',null,$owner)['body']['result'];
    $r=httpCall('components/davvag-events/events/service/Transition','POST',['eventId'=>$eventId,'status'=>'published','revision'=>$fresh['revision'],'csrf'=>$csrf],$owner);httpCheck($r['status']===200&&$r['body']['success'],'owner publishes snapshot through service');
    $guestCookie=fixtureSession(random_int(1890000001,1900000000),'anonymous'); // A separate browser session; no authenticated identity is needed for the public methods.
    $gs=httpCall('components/davvag-events/events/service/Session','GET',null,$guestCookie);$gc=$gs['body']['result']['csrf'];
    $r=httpCall('components/davvag-events/public/service/Invitation?eventId='.$eventId,'GET',null,$guestCookie);httpCheck($r['status']===403,'private invitation refuses unexchanged capability');
    $ch=curl_init($base.'components/davvag-events/public/service/Exchange');$newCookie='';curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode(['eventId'=>$eventId,'credential'=>$secret,'csrf'=>$gc]),CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_COOKIE=>$guestCookie,CURLOPT_HEADERFUNCTION=>function($ch,$line)use(&$newCookie){if(preg_match('/^Set-Cookie:\s*(PHPSESSID=[^;]+)/i',$line,$m))$newCookie=$m[1];return strlen($line);}]);$raw=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_HTTP_CODE);$ch = null;$response=json_decode($raw,true);httpCheck($status===200&&$response['success'],'anonymous capability exchange succeeds');if($newCookie){$guestCookie=$newCookie;$sessionIds[]=substr($newCookie,10);}
    $r=httpCall('components/davvag-events/public/service/Invitation?eventId='.$eventId,'GET',null,$guestCookie);httpCheck($r['status']===200&&count($r['body']['result']['party']['attendees'])===2&&!isset($r['body']['result']['guests']),'invitation returns only the authenticated party');$att=$r['body']['result']['party']['attendees'];foreach($att as &$g)$g['rsvp']='Attending';unset($g);$att[]=['id'=>'','name'=>'Permitted Plus One','rsvp'=>'Attending'];$op=Support::id();
    $payload=['eventId'=>$eventId,'attendees'=>$att,'operation'=>$op,'csrf'=>$gc];$r=httpCall('components/davvag-events/public/service/Respond','POST',$payload,$guestCookie);$retry=httpCall('components/davvag-events/public/service/Respond','POST',$payload,$guestCookie);httpCheck($r['status']===200&&$retry['status']===200&&count($retry['body']['result']['attendees'])===3,'retried RSVP creates one plus-one only');
    $r=httpCall('components/davvag-events/greetings/service/Submit','POST',['eventId'=>$eventId,'displayName'=>'Fictional guest','message'=>'<script>alert(1)</script> Best wishes!','operation'=>Support::id(),'csrf'=>$gc],$guestCookie);httpCheck($r['status']===200&&$r['body']['result']['status']==='pending','greeting defaults to pending');
    $wall=httpCall('components/davvag-events/greetings/service/Wall?eventId='.$eventId,'GET',null,$guestCookie);httpCheck($wall['status']===200&&count($wall['body']['result']['greetings'])===0,'pending greeting absent from public wall response');
    $mod=httpCall('components/davvag-events/greetings/service/Moderation?eventId='.$eventId,'GET',null,$owner)['body']['result'];
    $r=httpCall('components/davvag-events/greetings/service/Moderate','POST',['eventId'=>$eventId,'greetingId'=>$mod['greetings'][0]['id'],'status'=>'approved','csrf'=>$csrf],$owner);$wall=httpCall('components/davvag-events/greetings/service/Wall?eventId='.$eventId,'GET',null,$guestCookie);httpCheck($wall['status']===200&&count($wall['body']['result']['greetings'])===1,'approved greeting appears in next public poll');
    $greeting=['occasion'=>'birthday','contentType'=>'greeting','title'=>'Fictional standalone greeting','sender'=>'Fixture sender','recipient'=>'Fixture recipient','privacy'=>'public','csrf'=>$csrf];
    $r=httpCall('components/davvag-events/events/service/SaveEvent','POST',$greeting,$owner);httpCheck($r['status']===200&&!empty($r['body']['success']),'HTTP greeting draft needs no event fields');$g=$r['body']['result'];$ids[]=$g['id'];
    $r=httpCall('components/davvag-events/events/service/Transition','POST',['eventId'=>$g['id'],'revision'=>$g['revision'],'status'=>'published','csrf'=>$csrf],$owner);httpCheck($r['status']===200&&!empty($r['body']['success']),'HTTP Greeting publishes without dates or venue');
    $r=httpCall('components/davvag-events/public/service/Invitation?eventId='.$g['id'],'GET',null,$guestCookie);httpCheck($r['status']===200&&$r['body']['result']['invitation']['contentType']==='greeting','HTTP Greeting projection preserves content type');
    $r=httpCall('components/davvag-events/guests/service/AddParty','POST',['eventId'=>$g['id'],'names'=>['Invalid guest'],'csrf'=>$csrf],$owner);httpCheck($r['status']===409&&($r['body']['result']['code']??'')==='GREETING_ACTIVITY','direct HTTP guest mutation rejected for Greeting');
    $online=$data;unset($online['eventId']);$online['title']='Fictional online event';$online['privacy']='public';$online['attendanceMode']='online';$online['venue']='';$online['address']='';$online['joinUrl']='https://example.invalid/private-join-sentinel';$online['joiningInstructions']='private-instructions-sentinel';
    $r=httpCall('components/davvag-events/events/service/SaveEvent','POST',$online,$owner);httpCheck($r['status']===200&&!empty($r['body']['success']),'HTTP online event saves without venue');$o=$r['body']['result'];$ids[]=$o['id'];
    $r=httpCall('components/davvag-events/events/service/Transition','POST',['eventId'=>$o['id'],'revision'=>$o['revision'],'status'=>'published','csrf'=>$csrf],$owner);httpCheck($r['status']===200&&!empty($r['body']['success']),'HTTP online event publishes with HTTPS URL');
    foreach(['Invitation','Calendar'] as $method){$r=httpCall('components/davvag-events/public/service/'.$method.'?eventId='.$o['id'],'GET',null,$guestCookie);httpCheck($r['status']===200&&!str_contains($r['raw'],'private-join-sentinel')&&!str_contains($r['raw'],'private-instructions-sentinel'),'HTTP '.$method.' excludes join URL and instructions');}
    $r=httpCall('components/davvag-events/public/service/Join','POST',['eventId'=>$o['id'],'csrf'=>$gc,'paymentSuccess'=>true],$guestCookie);httpCheck($r['status']===403&&($r['body']['result']['code']??'')==='JOIN_ACCESS','direct HTTP join rejects unconfirmed attendee and success flags');
    $r=httpCall('components/davvag-events/sales/service/SaveType','POST',['eventId'=>$o['id'],'name'=>'Invalid paid option','price'=>100,'currency'=>'USD','capacity'=>10,'limit'=>2,'start'=>$data['start'],'end'=>$data['end'],'csrf'=>$csrf],$owner);httpCheck($r['status']===422&&($r['body']['result']['code']??'')==='ADMISSION_PRICE','direct HTTP Free positive-price option rejected');
    $online['title']='Fictional invites-only online event';$online['admissionType']='invite_only';$r=httpCall('components/davvag-events/events/service/SaveEvent','POST',$online,$owner);$i=$r['body']['result'];$ids[]=$i['id'];
    $r=httpCall('components/davvag-events/events/service/Transition','POST',['eventId'=>$i['id'],'revision'=>$i['revision'],'status'=>'published','csrf'=>$csrf],$owner);httpCheck($r['status']===200,'HTTP invite-only publishes independently of public visibility');
    $r=httpCall('components/davvag-events/public/service/Invitation?eventId='.$i['id'],'GET',null,$guestCookie);httpCheck($r['status']===401&&($r['body']['result']['code']??'')==='CREDENTIAL','direct HTTP invite-only public link still requires personal capability');
    $r=httpCall('components/davvag-events/events/service/FeatureAccess','GET',null,$owner);httpCheck($r['status']===200&&count($r['body']['result']['features'])===4&&!isset($r['body']['result']['google']),'HTTP effective feature access omits admin secrets');
    $r=httpCall('components/davvag-events/events/service/SaveHostTier','POST',['profileId'=>$ownerProfile,'tier'=>'paid','revision'=>0,'csrf'=>$csrf],$owner);httpCheck(($r['body']['success']??true)===false&&(($r['body']['result']['code']??'')==='FORBIDDEN'||str_contains($r['raw'],'UnAutherized')),'direct HTTP non-admin tier assignment denied by service or dispatcher');
    foreach(['components/davvag-events/events/file/service.php','components/davvag-events/editor-view/file/%2e%2e/%2e%2e/lib/bootstrap.php','files/davvag-events/staged.stage','davvag-core/localhost/apps/davvag-events/lib/bootstrap.php'] as $path){$r=httpCall($path,'GET',null,$owner);httpCheck($r['status']>=400&&!str_contains($r['raw'],'class EventService'),'private source/staging retrieval denied: '.explode('?',$path)[0]);}
    $desc=httpCall('components/davvag-events/guests-view/object?object=desc','GET',null,$owner);httpCheck($desc['status']===200&&isset($desc['body']['result']['resources']['files']),'UI and service component identifiers do not collide');
    echo "\n$checks HTTP journey and public-path checks passed.\n";
}finally{
    SOSSData::WithServiceNamespaces(['davvag_events_events','davvag_events_keys'],function()use($ids){
        SOSSData::Transaction(['davvag_events_events','davvag_events_keys'],function()use($ids){
            foreach($ids as $id){
                do{
                    $keys=Store::rows('davvag_events_keys',[['column'=>'eventId','operator'=>'=','value'=>$id]],1000);
                    if($keys)Store::checked('davvag_events_keys',SOSSData::Delete('davvag_events_keys',array_map(function($row){return (object)['id'=>$row->id];},$keys)));
                }while(count($keys)===1000);
                Store::checked('davvag_events_events',SOSSData::Delete('davvag_events_events',(object)['id'=>$id]));
            }
        });
    });
    foreach($profiles as $id)Store::checked('profile',SOSSData::Delete('profile',(object)['id'=>$id]));
    foreach(array_unique($sessionIds) as $id){session_id($id);@session_start();@session_destroy();}
    echo "Scoped HTTP event/profile/session fixtures removed.\n";
}
