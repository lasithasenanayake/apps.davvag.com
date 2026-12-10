<?php
require __DIR__.'/bootstrap.php';
$input=json_decode(trim(fgets(STDIN)),true);
echo 'READY'.PHP_EOL;fflush(STDOUT);fgets(STDIN);
try{$result=(new \davvag_assets\Library())->acquire((int)$input['profile'],$input);echo json_encode(['ok'=>true,'result'=>$result]);}
catch(Throwable $error){echo json_encode(['ok'=>false,'message'=>$error->getMessage()]);}
