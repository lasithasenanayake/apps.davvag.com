<?php
require __DIR__.'/bootstrap.php';
use davvag_notification\{Store,NotificationQueue,Worker};
$mode=$argv[1]??'';$contact=$argv[2]??'race@example.invalid';
try{Store::scope(function()use($mode,$contact,$argv){if($mode==='enqueue'){echo json_encode(NotificationQueue::enqueue(['channel'=>'email'],testContext($contact,'race')));return;}if($mode==='bomb'){try{echo json_encode(NotificationQueue::enqueue(['channel'=>'email'],testContext($contact,'op-'.getmypid(),['name'=>'Fictional'],'test','owner-'.getmypid(),'event-'.getmypid())));}catch(\davvag_notification\Fault $e){echo $e->reason;}return;}if($mode==='worker'){$w=new Worker('race-'.getmypid(),new FakeAdapter('accepted',$argv[3]));$claim=$w->claim();echo $claim?$w->process($claim):'no_claim';return;}});}catch(\davvag_notification\Fault $e){echo $e->reason;exit(2);}catch(Throwable $e){echo get_class($e).':'.$e->getMessage();exit(3);}
