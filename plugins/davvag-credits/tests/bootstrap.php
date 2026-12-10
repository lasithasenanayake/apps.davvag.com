<?php
if (PHP_SAPI !== 'cli') exit;
$framework = getenv('DAVVAG_FRAMEWORK_ROOT') ?: getcwd();
$tenant = getenv('DAVVAG_CREDITS_TEST_TENANT') ?: dirname(__DIR__, 3);
$domain = getenv('DAVVAG_CREDITS_TEST_DOMAIN');
if (!$domain || !preg_match('/^davvag_credits_test_[a-f0-9]{16}$/D', $domain)) throw new RuntimeException('An isolated random credit test domain is required.');
$config = json_decode(file_get_contents($framework . '/config.json'));
define('TENANT_RESOURCE_LOCATION', $tenant);
define('SCHEMA_PATH', $tenant . '/schemas');
define('PLUGIN_PATH', $framework . '/plugins');
define('DATASTORE_DOMAIN', $domain);
define('DB_CONFIG_FILE', $config->variables->DB_CONFIG_FILE);
$_SERVER['HTTP_HOST'] = 'localhost';
$GLOBALS['ENGINE_CONFIG'] = $config;
$GLOBALS['ENGINE_CONFIG']->DAVVAG_DATA->$domain = (object)['connector'=>'phpmysql'];
class Auth { public static function ViewObjects() { return [0]; } public static function Autendicate() { return (object)['userid'=>'fictional-credit-test','group'=>'sysadmin']; } }
class Profile { public static function getUserProfile() { return (object)['id'=>101]; } }
require_once getenv('DAVVAG_CREDITS_TEST_LEDGER') ?: ($tenant . '/apps/davvag-credit-points/lib/CreditLedgerService.php');
require_once dirname(__DIR__) . '/davvag-credits.php';
