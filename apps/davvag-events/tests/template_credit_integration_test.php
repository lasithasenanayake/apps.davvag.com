<?php
// Real credit ledger, isolated random datastore, no real profile funds or providers.
require __DIR__.'/bootstrap.php';
require TENANT_RESOURCE_LOCATION.'/apps/davvag-credit-points/lib/CreditLedgerService.php';
use davvag_events\{InvitationTemplates,TemplateCredits,Support,Fault};
use davvag_credit_points\CreditLedgerService;
$created=false;$path=__DIR__.'/template-test-'.Support::id().'.json';InvitationTemplates::useTestLibrary($path);$checks=0;
function checkCredit($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks++;echo 'PASS '.$label.PHP_EOL;}
try{
    [$db,$name]=testConnection(false);$db->query('CREATE DATABASE `'.$name.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_bin');$created=true;
    $db->select_db($name);foreach(glob(SCHEMA_PATH.'/migrations/davvag-events/*.sql') as $file)foreach(explode("\n-- STATEMENT --\n",file_get_contents($file)) as $sql)if(trim($sql)!=='')$db->query($sql);
    SOSSData::WithServiceNamespaces(eventsNamespaces(),function(){
    $ledger=new CreditLedgerService();$credit=new TemplateCredits($ledger);
    $ledger->credit(101,100,['sourceApp'=>'davvag-events-test','referenceType'=>'fixture','referenceId'=>'1','idempotencyKey'=>'designer-fixture-grant','description'=>'Isolated template test funds']);
    $base=\davvag_events\Domain::templates()[0];unset($base['id'],$base['version']);$base['visibility']='market';$base['name']='Paid fixture';$base['priceCredits']=25;
    $t=InvitationTemplates::save(['id'=>'1','admin'=>true],$base);$in=['templateId'=>$t['id'],'templateVersion'=>1,'priceCredits'=>25];
    $credit->unlock(['id'=>'101'],$in);checkCredit($credit->owns(101,$t['id']),'posted ledger spend grants template access');
    checkCredit(!$credit->owns(202,$t['id']),'licence is scoped to the purchaser profile');
    $credit->unlock(['id'=>'101'],$in);checkCredit($ledger->summary(101)->availableBalance===75,'retry charges the real wallet once');
    checkCredit($ledger->reconcile($ledger->summary(101)->walletId)->balanced,'credit ledger remains reconciled');
    try{$credit->unlock(['id'=>'202'],$in);throw new RuntimeException('Insufficient funds accepted');}catch(\davvag_credit_points\CreditException $e){checkCredit(str_contains($e->getMessage(),'Insufficient'),'insufficient funds reject purchase');}
    checkCredit(!$credit->owns(202,$t['id']),'failed spend grants no licence');
    $tx=$ledger->database()->one('SELECT id FROM davvag_credit_transaction WHERE idempotency_key=?','s',['event-template:101:'.$t['id']]);
    $ledger->reverse($tx->id,['sourceApp'=>'davvag-events-test','idempotencyKey'=>'designer-fixture-refund','description'=>'Reverse isolated template test']);
    checkCredit(!$credit->owns(101,$t['id']),'reversed spend removes new template access');
    try{$credit->unlock(['id'=>'101'],$in);throw new RuntimeException('Reversed licence restored');}catch(Fault $e){checkCredit($e->reason==='TEMPLATE_REFUNDED','replay cannot restore a reversed purchase');}
    checkCredit($ledger->summary(101)->availableBalance===100,'reversal restores the isolated wallet balance');
    });echo $checks.' real ledger template checks passed.'.PHP_EOL;
}finally{
    if(is_file($path))unlink($path);if(is_file($path.'.lock'))unlink($path.'.lock');
    if($created){if(!preg_match('/^[A-Za-z0-9_]*davvag_events_test_[a-f0-9]{12}$/D',$name))throw new RuntimeException('Unsafe test database cleanup.');$db->query('DROP DATABASE `'.$name.'`');$db->close();}
}
