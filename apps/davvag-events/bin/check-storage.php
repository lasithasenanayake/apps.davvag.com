<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
try{
    require __DIR__.'/bootstrap.php';
    require_once dirname(__DIR__).'/lib/StorageCheck.php';
    echo 'Tenant: '.DATASTORE_DOMAIN.PHP_EOL;
    echo 'This SOSSData check initializes missing schema storage; no application SQL or routines are used.'.PHP_EOL;
    $check=\davvag_events\StorageCheck::inspect();
    foreach($check['failedNamespaces'] as $name)echo 'UNAVAILABLE NAMESPACE: '.$name.PHP_EOL;
    echo $check['ready']?'Events storage is ready through SOSSData.'.PHP_EOL:'Events storage is inaccessible. See docs/server-troubleshooting.md.'.PHP_EOL;
    exit($check['ready']?0:1);
}catch(Throwable $e){fwrite(STDERR,'Events SOSSData check failed. Check the selected tenant, framework support, database connection, InnoDB tables and SOSSData schema permissions.'.PHP_EOL);exit(2);}
