<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$framework=getenv('DAVVAG_FRAMEWORK_ROOT')?:getcwd();
if(!is_file($framework.'/configloader.php'))throw new RuntimeException('Run from the DAVVAG framework root.');
$_SERVER['HTTP_HOST']=getenv('DAVVAG_ASSETS_HOST')?:'localhost';
$_SERVER['SERVER_PROTOCOL']='HTTP/1.1';$_SERVER['REQUEST_URI']='/';
require $framework.'/configloader.php';
if(realpath(TENANT_RESOURCE_LOCATION.'/apps/asset-library')!==realpath(dirname(__DIR__)))throw new RuntimeException('This installer does not belong to the active tenant.');
require_once PLUGIN_PATH.'/sossdata/SOSSData.php';
if(!class_exists('Auth'))require_once PLUGIN_PATH.'/auth/auth.php';
require_once PLUGIN_PATH_LOCAL.'/davvag-assets/davvag-assets.php';
\davvag_assets\Data::ensure();
echo 'Asset Library: 3 protected schemas ready for '.TENANT_RESOURCE_LOCATION.PHP_EOL;
echo 'Default media storage: '.\davvag_assets\Storage::root().PHP_EOL;
