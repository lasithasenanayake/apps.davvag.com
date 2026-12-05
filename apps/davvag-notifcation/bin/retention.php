<?php
require __DIR__.'/bootstrap.php';
use davvag_notification\{Store,Support,Maintenance};
$limit=isset($argv[1])?Support::integer($argv[1],1,1000):100;
echo Support::json(Store::scope(fn()=>Maintenance::run($limit))).PHP_EOL;
