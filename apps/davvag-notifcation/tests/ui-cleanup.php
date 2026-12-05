<?php
require __DIR__.'/bootstrap.php';
$private=sys_get_temp_dir().'/davvag-notification-private-fixture-'.substr(hash('sha256',DATASTORE_DOMAIN),0,12);
if(is_dir($private)&&!is_link($private)){
    $real=realpath($private);$temp=realpath(sys_get_temp_dir());if(!$real||!$temp||dirname($real)!==$temp||!preg_match('/^davvag-notification-private-fixture-[a-f0-9]{12}$/D',basename($real)))throw new RuntimeException('Unsafe private fixture cleanup');
    $walk=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($real,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($walk as $entry){if($entry->isLink()||!$entry->isDir())unlink($entry->getPathname());else rmdir($entry->getPathname());}rmdir($real);
}
[$db,$name]=testDb(false);$db->query('DROP DATABASE IF EXISTS `'.$name.'`');$db->close();$file=getenv('DAVVAG_NOTIFICATION_KEY_FILE');if($file&&is_file($file))unlink($file);if(is_dir(TENANT_RESOURCE_LOCATION))testCleanupTenant();echo "Isolated UI fixture removed.\n";
