<?php
require __DIR__.'/bootstrap.php';
use davvag_events\{Store,Support,Fault,Domain};
if(($argv[1]??'')==='--race'){
    $in=json_decode(trim(fgets(STDIN)),true);$result=[];
    SOSSData::WithServiceNamespaces(eventsNamespaces(),function()use($in,&$result){
        $record=$in['action']==='connection'?Store::connection('race-owner'):null;
        echo "READY\n";fflush(STDOUT);fgets(STDIN);
        try{
            if($record){$record['state']=['winner'=>getmypid()];Store::saveConnection($record);$result=['status'=>'ok'];}
            else{for($i=0;$i<3;$i++){try{Store::limit('race-fixture','rate',5);$result[]='ok';}catch(Fault $e){$result[]=$e->reason;}}}
        }catch(Fault $e){$result=['status'=>$e->reason];}
    });echo json_encode($result).PHP_EOL;exit;
}
$checks=0;$created=false;
function verifyStorage($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks++;echo 'PASS '.$label.PHP_EOL;}
function storageConflict($callback){try{$callback();}catch(Fault $e){verifyStorage($e->reason==='CONFLICT','Conflicting writes are rejected');return;}throw new RuntimeException('Expected conflict');}
function storageRace($action,$count){
    $children=[];
    for($i=0;$i<$count;$i++){
        $process=proc_open([PHP_BINARY,'-d','xdebug.mode=off',__FILE__,'--race'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,BASE_PATH);
        fwrite($pipes[0],json_encode(['action'=>$action])."\n");$children[]=[$process,$pipes];
    }
    foreach($children as [$process,$pipes])if(trim(fgets($pipes[1]))!=='READY')throw new RuntimeException('Storage racer failed: '.stream_get_contents($pipes[2]));
    foreach($children as [$process,$pipes]){fwrite($pipes[0],"GO\n");fclose($pipes[0]);}
    $results=[];foreach($children as [$process,$pipes]){$out=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($process)!==0)throw new RuntimeException($error);$results[]=json_decode($out,true);}return $results;
}
try{
    // No CREATE DATABASE/TABLE or routine setup: the framework owns initialization.
    $created=true;testStorage();[$db,$name]=testConnection();
    SOSSData::WithServiceNamespaces(eventsNamespaces(),function()use($db){
        verifyStorage((int)$db->query('SELECT COUNT(*) n FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA=DATABASE()')->fetch_assoc()['n']===0,'Fresh SOSSData storage has no routines');
        $e=fixture();$e['storageFixture']=str_repeat('Unicode café 🌿 ',12000);Store::save($e,0,'101','large_json');
        $saved=Store::load($e['id']);verifyStorage($saved['storageFixture']===$e['storageFixture']&&$saved['revision']===1,'JSON larger than 64 KB round-trips through schema-created storage');
        $stale=$saved;$e['draft']['title']='Winner';Store::save($e,1,'101','edit');$before=$stale;
        storageConflict(function()use(&$stale){Store::save($stale,1,'101','stale');});verifyStorage($stale===$before&&Store::load($e['id'])['draft']['title']==='Winner','Failed save preserves caller state and committed data');
        $other=fixture();$other['slug']=$e['slug'];storageConflict(function()use(&$other){Store::save($other,0,'101','duplicate_slug');});
        verifyStorage(!Store::rows('davvag_events_events',[['column'=>'id','operator'=>'=','value'=>$other['id']]],1),'Projection collision rolls back the new event row');
        $oldSlug=$e['slug'];$e['slug']='renamed-'.Support::id();Store::save($e,$e['revision'],'101','rename');$other['slug']=$oldSlug;Store::save($other,0,'101','released_slug');
        verifyStorage(Store::load($other['id'])['slug']===$oldSlug,'Rename releases the previous slug atomically');
        $key=hash('sha256','transaction-fixture');$record=(object)['id'=>$key,'eventId'=>$e['id'],'kind'=>'fixture','scope'=>$e['id'],'keyValue'=>'rollback'];
        try{SOSSData::Transaction(['davvag_events_keys'],function()use($record){Store::checked('davvag_events_keys',SOSSData::Insert('davvag_events_keys',$record));Store::checked('davvag_events_keys',SOSSData::Insert('davvag_events_keys',$record),true);});throw new RuntimeException('Expected rollback');}catch(Fault $ex){verifyStorage($ex->reason==='CONFLICT','Duplicate CRUD failure propagates through transaction');}
        verifyStorage(!Store::rows('davvag_events_keys',[['column'=>'id','operator'=>'=','value'=>$key]],1),'Transaction rolls back earlier successful CRUD');
        $ownerChanged=$e;$ownerChanged['ownerProfile']='202';storageConflict(function()use(&$ownerChanged){Store::save($ownerChanged,$ownerChanged['revision'],'202','owner_change');});
        $conn=Store::connection('101');$conn['state']=['label'=>'before'];Store::saveConnection($conn);$staleConn=$conn;$conn['state']['label']='after';Store::saveConnection($conn);
        storageConflict(function()use(&$staleConn){Store::saveConnection($staleConn);});verifyStorage(Store::connection('101')['state']['label']==='after','Connection settings use revision-checked updates');
        $raceConn=Store::connection('race-owner');Store::saveConnection($raceConn);$statuses=array_column(storageRace('connection',2),'status');sort($statuses);
        verifyStorage($statuses===['CONFLICT','ok']&&Store::connection('race-owner')['revision']===2,'Simultaneous settings writers cannot overwrite each other');
        $hits=array_merge(...storageRace('rate',4));$counts=array_count_values($hits);
        verifyStorage(($counts['ok']??0)===5&&($counts['RATE_LIMIT']??0)===7,'Concurrent rate counters allow exactly the configured number of requests');
        $bad=SOSSData::UpdateIf('davvag_events_events',(object)['id'=>$e['id'],'revision'=>99],['revision OR 1=1'=>2]);verifyStorage(empty($bad->success)&&Store::load($e['id'])['revision']===$e['revision'],'Conditional field names are schema-validated');
        Store::limit('fixture','storage_limit',1);try{Store::limit('fixture','storage_limit',1);throw new RuntimeException('Expected rate limit');}catch(Fault $ex){verifyStorage($ex->reason==='RATE_LIMIT'&&$ex->status===429,'Conditional counters enforce durable rate limits');}
        try{SOSSData::Transaction(['davvag_events_events'],function(){Store::rows('davvag_events_limits');});throw new RuntimeException('Expected namespace rejection');}catch(Fault $ex){verifyStorage($ex->reason==='DATASTORE','Transactions reject undeclared table namespaces');}
        // Simulate a legacy undersized SOSSData column; the framework widens it before BEGIN.
        $db->query('ALTER TABLE davvag_events_drive_connections MODIFY state TEXT');
        $conn['state']['large']=str_repeat('x',70000);Store::saveConnection($conn);
        verifyStorage(strlen(Store::connection('101')['state']['large'])===70000,'Schema synchronization widens undersized object columns');
    });
    echo $checks.' SOSSData storage checks passed.'.PHP_EOL;
}finally{if($created){SOSSData::Close(DATASTORE_DOMAIN);[$cleanup,$name]=testConnection(false);$cleanup->query('DROP DATABASE IF EXISTS `'.$name.'`');echo 'Isolated test database removed.'.PHP_EOL;}}
