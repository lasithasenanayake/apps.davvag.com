<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=getenv('DAVVAG_NOTIFICATION_FRAMEWORK_ROOT')?:getcwd();
while(!is_file($root.'/configloader.php')||!is_dir($root.'/components')){$parent=dirname($root);if($parent===$root)throw new RuntimeException('Set DAVVAG_NOTIFICATION_FRAMEWORK_ROOT to the DAVVAG framework root.');$root=$parent;}
$_SERVER['HTTP_HOST']=getenv('DAVVAG_NOTIFICATION_HOST')?:'localhost';$_SERVER['SERVER_PROTOCOL']='HTTP/1.1';$_SERVER['REQUEST_METHOD']='GET';$_SERVER['REMOTE_ADDR']='127.0.0.1';$_SERVER['SCRIPT_NAME']='/components/index.php';$_SERVER['DOCUMENT_ROOT']=dirname($root);
require_once $root.'/configloader.php';
if(realpath(TENANT_RESOURCE_LOCATION.'/apps/davvag-notifcation')!==realpath(dirname(__DIR__)))throw new RuntimeException('Selected tenant does not match this notification app.');
require_once PLUGIN_PATH.'/sossdata/SOSSData.php';require_once PLUGIN_PATH.'/auth/auth.php';require_once PLUGIN_PATH.'/phpcache/cache.php';require_once dirname(__DIR__).'/lib/bootstrap.php';
