<?php
if(PHP_SAPI!=='cli')exit;
$tenant=realpath($argv[1]??'');$domain=$argv[2]??'';$root=realpath($argv[3]??'');
if(!$tenant||!preg_match('/davvag-notification-fixture-[a-f0-9]{12}$/D',$tenant)||!preg_match('/^davvag_notification_test_[a-f0-9]{12}$/D',$domain)||!$root||!is_file($root.'/configloader.php'))throw new RuntimeException('Invalid isolated probe.');
define('BASE_PATH',$root);define('TENANT_RESOURCE_LOCATION',$tenant);define('DATASTORE_DOMAIN',$domain);
putenv('DAVVAG_NOTIFICATION_KEY_FILE');putenv('DAVVAG_NOTIFICATION_IDENTITY_KEY_FILE');putenv('DAVVAG_NOTIFICATION_OLD_KEY_FILES');putenv('DAVVAG_NOTIFICATION_PUBLIC_URL');
$_SERVER['DOCUMENT_ROOT']=sys_get_temp_dir(); // Deliberately different from the recorded web root.
require dirname(__DIR__).'/lib/bootstrap.php';
echo json_encode(['keyId'=>substr(hash('sha256',\davvag_notification\Support::key()),0,16),'identityId'=>substr(hash('sha256',\davvag_notification\Support::identityKey()),0,16),'publicUrl'=>\davvag_notification\Support::baseUrl()]);
