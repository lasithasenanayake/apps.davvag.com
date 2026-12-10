<?php
if(PHP_SAPI!=='cli')exit;
$framework=getenv('DAVVAG_FRAMEWORK_ROOT')?:getcwd();
$tenant=getenv('DAVVAG_ASSETS_TEST_TENANT')?:dirname(__DIR__,3);
$domain=getenv('DAVVAG_ASSETS_TEST_DOMAIN');
if(!$domain||!preg_match('/^asset_library_test_[a-f0-9]{16}$/D',$domain))throw new RuntimeException('A random isolated test domain is required.');
$run=$framework.'/.tmp/'.$domain;
if(!is_dir($run))mkdir($run,0700,true);
putenv('DAVVAG_ASSETS_CONFIG_FILE='.$run.'/settings.json');
$configuration=json_decode(file_get_contents($framework.'/config.json'));
define('TENANT_RESOURCE_LOCATION',$tenant);define('PLUGIN_PATH_LOCAL',$tenant.'/plugins');
define('PLUGIN_PATH',$framework.'/plugins');define('SCHEMA_PATH',$tenant.'/schemas');
define('DATASTORE_DOMAIN',$domain);define('MEDIA_FOLDER',$run.'/media');define('DB_CONFIG_FILE',$configuration->variables->DB_CONFIG_FILE);
$_SERVER['HTTP_HOST']='localhost';
$GLOBALS['ENGINE_CONFIG']=$configuration;$GLOBALS['ENGINE_CONFIG']->DAVVAG_DATA->$domain=(object)['connector'=>'phpmysql'];
class Auth {public static $role='web_user';public static function ViewObjects(){return [0];}public static function Autendicate(){return (object)['userid'=>'fictional-asset-test','group'=>self::$role];}}
class Profile {public static $id=101;public static function getUserProfile(){return (object)['id'=>self::$id,'name'=>'Fixture creator'];}}
require_once $tenant.'/apps/davvag-credit-points/lib/CreditLedgerService.php';
require_once $tenant.'/plugins/davvag-assets/davvag-assets.php';
