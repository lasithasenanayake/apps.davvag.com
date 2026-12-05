<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
// This command performs metadata SELECTs only. It never migrates or repairs a database.
try{
    require __DIR__.'/bootstrap.php';
    require_once dirname(__DIR__).'/lib/StorageCheck.php';
    $config=json_decode(file_get_contents(DB_CONFIG_FILE),false,512,JSON_THROW_ON_ERROR);
    $database=$config->init_db.str_replace('.','_',DATASTORE_DOMAIN);
    if(!preg_match('/^[A-Za-z0-9_]+$/D',$database))throw new RuntimeException('Unsafe database identifier.');
    $db=new mysqli($config->mysql_server,$config->mysql_username,$config->mysql_password,$database);$db->set_charset('utf8mb4');
    $check=\davvag_events\StorageCheck::inspect($db);$db->close();
    echo 'Tenant: '.DATASTORE_DOMAIN.PHP_EOL.'Database: '.$database.PHP_EOL;
    echo 'CLI PHP: '.PHP_VERSION.'; memory_limit='.ini_get('memory_limit').'; display_errors='.ini_get('display_errors').PHP_EOL;
    echo 'The web PHP configuration can differ from this CLI configuration.'.PHP_EOL;
    foreach($check['missingTables'] as $name)echo 'MISSING TABLE: '.$name.PHP_EOL;
    foreach($check['missingRoutines'] as $name)echo 'MISSING OR NOT VISIBLE PROCEDURE: '.$name.PHP_EOL;
    echo $check['ready']?'Events tables and procedures are visible. This does not verify EXECUTE grants or web PHP settings.'.PHP_EOL:'Events storage is incomplete or inaccessible. See docs/server-troubleshooting.md before retrying SaveEvent.'.PHP_EOL;
    exit($check['ready']?0:1);
}catch(Throwable $e){fwrite(STDERR,'Events storage inspection failed. Check the selected tenant, CLI configuration, database connection and metadata permissions. No database changes were made.'.PHP_EOL);exit(2);}
