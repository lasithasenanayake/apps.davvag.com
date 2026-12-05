<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
try{require __DIR__.'/bootstrap.php';$options=\davvag_notification\Worker::options($argv);$worker=new \davvag_notification\Worker(substr(hash('sha256',gethostname().'|'.getmypid()),0,32));$n=\davvag_notification\Store::scope(fn()=>$worker->run($options['limit'],$options['max-seconds']));echo json_encode(['processed'=>$n,'at'=>gmdate('c')]).PHP_EOL;exit(0);}
catch(\davvag_notification\Fault $e){fwrite(STDERR,json_encode(['error'=>$e->reason,'at'=>gmdate('c')]).PHP_EOL);exit(str_starts_with($e->reason,'usage_')||$e->reason==='invalid_number'?64:2);}
catch(Throwable $e){fwrite(STDERR,"Notification worker unavailable; check private configuration and datastore.\n");exit(2);}
