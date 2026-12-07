<?php
ob_start();require __DIR__.'/bootstrap.php';
use davvag_notification\{Store,Support,KeySetup,Settings,Templates,NotificationQueue,Defaults,Fault,Service,AdminService};
$checks=0;$originalKey=getenv('DAVVAG_NOTIFICATION_KEY_FILE');$privateBase=sys_get_temp_dir().'/davvag-notification-fresh-fixture-'.substr(DATASTORE_DOMAIN,-12);
function freshCheck($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks++;echo 'PASS '.$label.PHP_EOL;}
function freshReject($reason,$callback){try{$callback();}catch(Fault $error){freshCheck($error->reason===$reason,'rejects '.$reason.' (actual '.$error->reason.')');return;}throw new RuntimeException('Expected '.$reason);}
function freshInput($folder): array {$s=KeySetup::status();return ['revision'=>$s['revision'],'operation'=>Support::id(),'privateDirectory'=>$folder,'publicUrl'=>'https://new.example.invalid','smtpHosts'=>'smtp.example.invalid','linkHosts'=>'','metaVersions'=>'','freshInstallation'=>true,'confirmTenant'=>DATASTORE_DOMAIN];}
function cleanupFresh($path){
    if(!is_dir($path))return;$real=realpath($path);$temp=realpath(sys_get_temp_dir());$normal=str_replace('\\','/',$real);
    if(!str_starts_with(strtolower($normal),strtolower(rtrim(str_replace('\\','/',$temp),'/')).'/davvag-notification-fresh-fixture-')||!preg_match('/davvag-notification-fresh-fixture-[a-f0-9]{12}$/D',$normal))throw new RuntimeException('Unsafe fresh setup fixture cleanup.');
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($real,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($it as $file){if($file->isLink())throw new RuntimeException('Unexpected fixture link.');if($file->isDir())rmdir($file->getPathname());else unlink($file->getPathname());}rmdir($real);
}
try{
    $_SERVER['HTTP_HOST']='new.example.invalid';$_SERVER['HTTPS']='on';$_SERVER['HTTP_ORIGIN']='https://new.example.invalid';$_SERVER['REQUEST_METHOD']='POST';
    Auth::$user=(object)['userid'=>'fixture-admin','token'=>'fixture','group'=>'sysadmin'];
    Store::scope(function()use($privateBase){
        Store::tx(function(){});$original=KeySetup::mutate('initialize',freshInput($privateBase.'/source'),'fixture-admin');
        Settings::save(['revision'=>0,'providers'=>['email'=>['enabled'=>false,'host'=>'smtp.example.invalid','password'=>'copied-secret-fixture']]],'fixture');Templates::save(testTemplate(),'fixture');
        $delivery=NotificationQueue::enqueue(['channel'=>'email'],testContext('copied@example.invalid','copied-operation'));$savedSettings=Store::get('settings','tenant');
        Store::checked(SOSSData::Insert('profile',(object)['name'=>'Unrelated profile fixture','email'=>'unrelated@example.invalid']));
        $sourceRing=$original['privateDirectory'].'/keyring.json';$sourceRingHash=hash_file('sha256',$sourceRing);$sourcePaths=KeySetup::paths();$sourceKeyHash=hash_file('sha256',$sourcePaths['active']);
        $pointer=TENANT_RESOURCE_LOCATION.'/global/config/'.KeySetup::LOCATOR;$foreign=json_decode(file_get_contents($pointer),true);$foreign['tenant']='copied-source.example.invalid';$foreignPointer=Support::json($foreign);file_put_contents($pointer,$foreignPointer);
        $status=KeySetup::status();freshCheck(!empty($status['foreignSetup'])&&$status['savedTenant']==='copied-source.example.invalid'&&$status['tenant']===DATASTORE_DOMAIN,'copied tenant is detected without opening its keyring');
        freshCheck($status['privateDirectory']!==''&&str_starts_with($status['revision'],'foreign:'),'new website setup has a private-folder suggestion and stale-request protection');
        $input=freshInput($privateBase.'/target');$notConfirmed=$input;$notConfirmed['freshInstallation']=false;freshReject('confirm_new_website_setup',fn()=>KeySetup::mutate('initialize',$notConfirmed,'fixture-admin'));
        $wrongSite=$input;$wrongSite['confirmTenant']='other.example.invalid';freshReject('confirm_new_website_setup',fn()=>KeySetup::mutate('initialize',$wrongSite,'fixture-admin'));
        $stale=$input;$stale['revision']='stale';freshReject('key_setup_changed_refresh',fn()=>KeySetup::mutate('initialize',$stale,'fixture-admin'));
        freshCheck(!is_dir(KeySetup::directory($input['privateDirectory']))&&Store::get('settings','tenant')['content']===$savedSettings['content'],'unconfirmed or stale requests do not change copied data or create keys');
        $occupied=freshInput($original['privateDirectory']);freshReject('existing_private_folder_use_restore',fn()=>KeySetup::mutate('initialize',$occupied,'fixture-admin'));
        freshCheck(hash_file('sha256',$sourceRing)===$sourceRingHash&&hash_file('sha256',$sourcePaths['active'])===$sourceKeyHash,'source private folder and keys are unchanged');
        // Force an audit failure after archive, keyring and locator writes to test rollback.
        [$db]=testDb();$db->query("CREATE TRIGGER fresh_fixture_audit_failure BEFORE INSERT ON davvag_notification_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='isolated fixture audit failure'");
        try{freshReject('datastore_unavailable',fn()=>KeySetup::mutate('initialize',$input,'fixture-admin'));}finally{$db->query('DROP TRIGGER fresh_fixture_audit_failure');$db->close();}
        freshCheck(file_get_contents($pointer)===$foreignPointer&&Store::get('deliveries',$delivery['id'])!==null&&Store::get('settings','tenant')['content']===$savedSettings['content'],'database failure restores the copied locator and rolls back record removal');
        freshCheck((glob(KeySetup::directory($input['privateDirectory']).'/*')?:[])===[],'failed fresh setup removes only its newly created key and archive files');
        $ready=KeySetup::mutate('initialize',$input,'fixture-admin');freshCheck($ready['ready']&&!empty($ready['freshInstallation'])&&$ready['archivedRecords']>0,'confirmed new copy creates independent website keys successfully');
        $settings=Settings::get();freshCheck($settings['paused']&&$settings['providers']===[]&&$settings['revision']===0,'fresh site starts paused without copied SMTP credentials');
        freshCheck(Store::rows('deliveries')===[]&&Store::rows('templates')===[],'copied messages cannot be dispatched under new website keys');
        freshCheck(hash_file('sha256',$sourceRing)===$sourceRingHash&&hash_file('sha256',$sourcePaths['active'])===$sourceKeyHash,'successful initialization also preserves the source key files');
        $profiles=Store::checked(SOSSData::Query('profile','',null,'ASC',10,0,null,false));freshCheck(count($profiles->result)===1,'fresh notification setup does not clear unrelated application records');
        $archives=glob($ready['privateDirectory'].'/copied-notifications-*.ndjson');$archive=file($archives[0],FILE_IGNORE_NEW_LINES);$records=array_map(fn($line)=>json_decode($line,true),$archive);$footer=array_pop($records);$body=implode("\n",array_slice($archive,0,-1))."\n";
        freshCheck(count($archives)===1&&$footer['sha256']===hash('sha256',$body)&&$footer['counts']['deliveries']===1,'private archive is complete and has a verified record digest');
        $archivedSettings=array_values(array_filter($records,fn($record)=>($record['table']??'')==='settings'))[0]['record'];freshCheck($archivedSettings['content']===$savedSettings['content']&&!str_contains(implode('', $archive),'copied-secret-fixture'),'archive retains original encrypted settings without exporting plaintext credentials');
        $again=KeySetup::mutate('initialize',$input,'fixture-admin');freshCheck($again['encryptionKeyId']===$ready['encryptionKeyId']&&count(glob($ready['privateDirectory'].'/*.key'))===2,'repeating the successful request does not regenerate keys');
        freshCheck(Defaults::install('fixture-admin')['installed']===3&&Settings::get()['paused'],'default templates can be installed with fresh keys while dispatch remains paused');
    });
    echo 'Verified '.$checks." copied-website setup checks; no real email was sent.\n";
}finally{
    try{[$db,$name]=testDb(false);$db->query('DROP DATABASE `'.$name.'`');$db->close();}catch(Throwable $ignored){}
    cleanupFresh($privateBase);if($originalKey&&is_file($originalKey))unlink($originalKey);testCleanupTenant();
}
