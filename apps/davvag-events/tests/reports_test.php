<?php
ob_start();ini_set('session.save_path',sys_get_temp_dir());session_start();
$bootstrap=dirname(__DIR__,2).'/davvag-notifcation/tests/bootstrap.php';
require is_file($bootstrap)?$bootstrap:getcwd().'/davvag-core/localhost/apps/davvag-notifcation/tests/bootstrap.php';
require TENANT_RESOURCE_LOCATION.'/apps/davvag-events/lib/bootstrap.php';
use davvag_events\{Domain,Store,Reports,Support,Fault,GreetingRecipients};
use davvag_notification\Store as NotificationStore;
use davvag_notification\Support as NotificationSupport;
$checks=0;$key=getenv('DAVVAG_NOTIFICATION_KEY_FILE');
function verifyReport($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks++;echo 'PASS '.$label.PHP_EOL;}
$namespaces=['davvag_events_events','davvag_events_keys','davvag_events_limits','davvag_events_drive_connections','davvag_events_card_opens'];
try{
    SOSSData::WithServiceNamespaces($namespaces,function(){
        $e=Domain::create(['title'=>'Fictional report','occasion'=>'wedding','contentType'=>'event','privacy'=>'public','venue'=>'Example hall','address'=>'1 Fictional Lane','timezone'=>'UTC','start'=>gmdate('Y-m-d\TH:i:s\Z',time()+3600),'end'=>gmdate('Y-m-d\TH:i:s\Z',time()+7200)],'101');
        $party=Domain::addParty($e,['label'=>'Alex and Jamie','names'=>['Alex','Jamie'],'email'=>'alex@example.invalid']);
        $other=Domain::addParty($e,['names'=>['Taylor']]);Domain::transition($e,'published');$secret=Domain::issue($e,'rsvp',$party['id']);Store::save($e,0,'101','fixture');
        Reports::recordOpen($e);verifyReport(empty(Reports::opens($e['id'])),'Anonymous loads are not attributed to a recipient');
        $_SESSION['davvag_events_caps'][$e['id']]['rsvp']=['hash'=>hash('sha256',$secret),'until'=>time()+1800];
        Reports::recordOpen($e);Reports::recordOpen(Store::load($e['id']));$saved=Store::load($e['id']);$open=Reports::opens($e['id'])['rsvp|'.$party['id']];verifyReport($saved['revision']===$e['revision'],'Card opens do not invalidate host edit revisions');
        verifyReport($open['count']===1&&$open['firstAt']===$open['lastAt'],'Repeated loads in the same session count once');
        $_SESSION['davvag_events_opened'][$e['id']]['rsvp|'.$party['id']]=time()-1801;Reports::recordOpen($saved);$e=Store::load($e['id']);$e['cardOpens']=Reports::opens($e['id']);
        verifyReport($e['cardOpens']['rsvp|'.$party['id']]['count']===2,'Later sessions preserve first open and increase the count');
        verifyReport(!str_contains(json_encode(Domain::publicView($e)),'cardOpens'),'Public projections never reveal recipient analytics');
        $e['jobs'][]=['id'=>'source-job','type'=>'email','reference'=>$party['id'],'status'=>'relayed','runAt'=>Support::now(),'attempts'=>1,'reason'=>''];
        $e['jobs'][]=['id'=>'queued-job','type'=>'email','reference'=>$other['id'],'status'=>'queued','runAt'=>Support::now(),'attempts'=>0,'reason'=>''];
        $deliveries=[['sourceJobId'=>'source-job','recipientReference'=>$party['id'],'channel'=>'email','state'=>'completed','outcome'=>'provider_accepted','createdAt'=>time()-10,'lastCode'=>'accepted'],['recipientReference'=>$party['id'],'channel'=>'email','state'=>'completed','outcome'=>'delivered','createdAt'=>time(),'lastCode'=>'delivered']];
        $r=Reports::build($e,$deliveries);
        verifyReport($r['cards']['recipients']===2&&$r['cards']['opened']===1&&$r['cards']['opens']===2&&$r['cards']['openRate']===50.0,'Party opens are counted once per party, with correct totals and rate');
        verifyReport($r['recipients'][0]['guests']===['Alex','Jamie']&&$r['recipients'][1]['openCount']===0,'Party report identifies its members without attributing an individual opener');
        verifyReport($r['email']['total']===3&&$r['email']['sent']===1&&$r['email']['delivered']===1&&$r['email']['queued']===1,'Relay and source jobs are deduplicated; acceptance and delivery are distinct');
        verifyReport($r['recipients'][0]['emailStatus']==='delivered'&&$r['recipients'][0]['emailCount']===2,'Recipient row uses the latest send and counts resends');
        foreach(['bounced','complaint','rejected','unknown'] as $outcome){$d=$deliveries[0];$d['outcome']=$outcome;$result=Reports::build($e,[$d]);$status=['bounced'=>'bounced','complaint'=>'complaint','rejected'=>'failed','unknown'=>'uncertain'][$outcome];verifyReport($result['email'][$status]===1,'Maps email outcome '.$outcome);}
        verifyReport(Reports::build($e,[],false)['emailAvailable']===false,'Unavailable live evidence is explicitly identified');
        $g=Domain::create(['title'=>'Fictional greeting','occasion'=>'birthday','contentType'=>'greeting','privacy'=>'public'],'101');$recipient=GreetingRecipients::save($g,['name'=>'Morgan']);Domain::transition($g,'published');$recipientId=$recipient['recipient']['id'];$gsecret=Domain::issue($g,'greeting',$recipientId);Store::save($g,0,'101','fixture');
        $_SESSION['davvag_events_caps'][$g['id']]['greeting']=['hash'=>hash('sha256',$gsecret),'until'=>time()+1800];Reports::recordOpen($g);$g=Store::load($g['id']);$g['cardOpens']=Reports::opens($g['id']);
        verifyReport(Reports::build($g,[])['cards']['opened']===1,'Personal greeting cards record their own recipient opens');
        $revoked=Store::load($e['id']);$revoked['tokens'][0]['revoked']=true;Store::save($revoked,$revoked['revision'],'101','revoke');unset($_SESSION['davvag_events_opened'][$e['id']]);Reports::recordOpen($revoked);
        verifyReport(Reports::opens($e['id'])['rsvp|'.$party['id']]['count']===2,'Revoked credentials cannot record new opens');
        NotificationStore::scope(function()use($e,$party){
            $records=[];for($i=0;$i<501;$i++)$records[]=(object)['id'=>hash('sha256','report-'.$i),'tenant'=>NotificationSupport::tenant(),'sourceApp'=>'davvag-events','owner'=>'101','sourceReference'=>$e['id'],'recipientReference'=>$party['id'],'purpose'=>'invitation','operationHash'=>NotificationSupport::digest('source-job'),'channel'=>'email','state'=>'completed','outcome'=>'provider_accepted','createdAt'=>time(),'payload'=>'PRIVATE SNAPSHOT','leaseToken'=>'PRIVATE LEASE'];
            NotificationStore::checked(SOSSData::Insert('davvag_notification_deliveries',$records));
            foreach([['owner'=>'202'],['sourceReference'=>Support::id()],['tenant'=>'different-tenant']] as $i=>$change){$row=array_merge((array)$records[0],$change,['id'=>hash('sha256','excluded-'.$i)]);NotificationStore::insert('deliveries',$row);}
        });
        $evidence=\davvag_notification\EventsBridge::ownerReport($e,['id'=>'101']);
        verifyReport(count($evidence)===501,'Reads every delivery page and filters by tenant, owner and event');
        verifyReport($evidence[0]['sourceJobId']==='source-job'&&!str_contains(json_encode($evidence),'PRIVATE'),'Report bridge matches source jobs and strips payloads and leases');
        $report=Reports::view($e,['id'=>'101']);verifyReport($report['cards']['opened']===1&&$report['email']['total']===502,'Owner report combines persisted opens and all delivery evidence');
        try{Reports::view($e,['id'=>'202']);throw new RuntimeException('Another owner was allowed');}catch(Fault $error){verifyReport($error->reason==='FORBIDDEN','Another owner cannot access report evidence');}
        Reports::remove($e['id']);verifyReport(!Reports::opens($e['id'])&&count(Reports::opens($g['id']))===1,'Deleting event analytics preserves other events');
    });
    $blocked=SOSSData::Query('davvag_events_card_opens',[]);verifyReport(empty($blocked->success),'Generic datastore access cannot read private card-open records');
    echo 'Verified '.$checks." report checks; no emails sent.\n";
}finally{
    try{[$db,$name]=testDb(false);$db->query('DROP DATABASE `'.$name.'`');$db->close();}catch(Throwable $ignored){}
    if(is_file($key))unlink($key);testCleanupTenant();session_destroy();
}
