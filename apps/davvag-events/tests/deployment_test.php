<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/bootstrap.php';
require dirname(__DIR__).'/lib/StorageCheck.php';
use davvag_events\{StorageCheck,Domain,Store};
$checks=0;$created=false;
function checkDeployment($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks++;echo 'PASS '.$label.PHP_EOL;}
try{
    [$db,$dbname]=testConnection(false);$db->query('CREATE DATABASE `'.$dbname.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_bin');$created=true;$db->select_db($dbname);
    $before=StorageCheck::inspect($db);checkDeployment(!$before['ready']&&count($before['missingTables'])===4&&count($before['missingRoutines'])===3,'Empty deployment reports every missing table and procedure without calling a procedure');
    checkDeployment(StorageCheck::inspect($db)===$before,'Read-only inspection does not create or repair storage');
    foreach(glob(SCHEMA_PATH.'/migrations/davvag-events/*.sql') as $f)foreach(explode("\n-- STATEMENT --\n",file_get_contents($f)) as $sql)if(trim($sql)!=='')$db->query($sql);
    checkDeployment(StorageCheck::inspect($db)['ready'],'Installed Events metadata passes the deployment check');
    SOSSData::WithServiceNamespaces(eventsNamespaces(),function()use($db){
        // Reproduce the supplied greeting fields with fictional names and no real session token.
        $in=['contentType'=>'greeting','admissionType'=>'free','attendanceMode'=>'in_person','joinUrl'=>'','joiningInstructions'=>'','platform'=>'','address'=>'','venue'=>'','agenda'=>[],'capacity'=>100,'end'=>'2026-12-12T09:02:06Z','start'=>'2026-12-12T05:02:06Z','localEnd'=>'2026-12-12T14:32','localStart'=>'2026-12-12T10:32','localRsvpDeadline'=>'','rsvpDeadline'=>'','gateCode'=>'','heading'=>'Just for you','hosts'=>'','maps'=>'','message'=>'Wishing you a wonderful day.','moderation'=>true,'nameLookup'=>false,'occasion'=>'wedding','privacy'=>'public','sender'=>'Fictional sender','recipient'=>'Fictional recipient','templateId'=>'wedding-v1','templateVersion'=>1,'timezone'=>'Asia/Colombo','title'=>'Fictional deployment greeting','wallSeconds'=>10,'mediaMaxFiles'=>10,'mediaMaxBytes'=>52428800,'modules'=>['rsvp'=>false,'seating'=>false,'greetings'=>false,'media'=>false,'tickets'=>false],'windows'=>['rsvp'=>true,'checkin'=>true,'greetings'=>true,'media'=>false,'sales'=>true],'design'=>['accent'=>'#743d60','background'=>'#fff6fa','font'=>'serif','customFont'=>null,'cover'=>'']];
        $event=Domain::create($in,'101');Store::save($event,0,'101','deployment_fixture');$saved=Store::load($event['id']);
        checkDeployment($saved['draft']['contentType']==='greeting'&&$saved['draft']['sender']===$in['sender']&&$saved['revision']===1,'Supplied greeting payload shape persists through the real atomic datastore');
        checkDeployment(!array_filter($saved['draft']['modules'])&&!array_filter($saved['draft']['windows']),'Greeting normalisation closes all event modules and activity windows');
        checkDeployment($saved['draft']['start']===$in['start']&&$saved['draft']['end']===$in['end'],'Unchanged local date fields preserve the supplied instants');
        $prior=$db->query('SELECT state,revision FROM davvag_events_events')->fetch_assoc();
        $db->query('DROP PROCEDURE davvag_events_commit_v1');$missing=StorageCheck::inspect($db);
        checkDeployment(!$missing['ready']&&$missing['missingTables']===[]&&$missing['missingRoutines']===['davvag_events_commit_v1'],'Tables without the commit procedure are diagnosed without entering the connector retry path');
        checkDeployment($prior===$db->query('SELECT state,revision FROM davvag_events_events')->fetch_assoc(),'Deployment checks preserve saved greeting state and revision');
    });
    echo $checks.' deployment checks passed.'.PHP_EOL;
}finally{if($created){SOSSData::Close(DATASTORE_DOMAIN);$db->query('DROP DATABASE `'.$dbname.'`');echo 'Isolated test database removed.'.PHP_EOL;}}
