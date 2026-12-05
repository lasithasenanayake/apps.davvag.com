<?php
require __DIR__.'/bootstrap.php';
$_SERVER['HTTP_HOST']='admin.example.invalid';$_SERVER['HTTPS']='on';$_SERVER['HTTP_ORIGIN']='https://admin.example.invalid';
try{echo \davvag_notification\Store::scope(function()use($argv){$in=json_decode($argv[1],true,16,JSON_THROW_ON_ERROR);$in['operation']=\davvag_notification\Support::id();\davvag_notification\KeySetup::mutate('save',$in,'fixture-admin');return 'changed';});}
catch(\davvag_notification\Fault $e){echo $e->reason;}
