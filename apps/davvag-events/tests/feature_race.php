<?php
require __DIR__.'/bootstrap.php';
use davvag_events\{HostAccess,Fault};
$in=json_decode(trim(fgets(STDIN)),true);
SOSSData::WithServiceNamespaces(eventsNamespaces(),function()use($in){
    echo "READY\n";fflush(STDOUT);fgets(STDIN);
    try{$result=HostAccess::unlock(['id'=>(string)$in['profile']],$in);echo json_encode(['status'=>'ok','result'=>$result]);}
    catch(Fault $f){echo json_encode(['status'=>$f->reason]);}
});
