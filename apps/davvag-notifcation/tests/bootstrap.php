<?php
if(PHP_SAPI!=='cli'&&!(PHP_SAPI==='cli-server'&&getenv('DAVVAG_NOTIFICATION_UI_FIXTURE')==='1'&&in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true)))exit;
$root=getenv('DAVVAG_NOTIFICATION_FRAMEWORK_ROOT')?:getcwd();if(!is_file($root.'/config.json'))throw new RuntimeException('Run tests from the framework root.');
$domain=getenv('DAVVAG_NOTIFICATION_TEST_DOMAIN')?:'davvag_notification_test_'.bin2hex(random_bytes(6));if(!preg_match('/^davvag_notification_test_[a-f0-9]{12}$/D',$domain))throw new RuntimeException('Unsafe isolated test domain.');putenv('DAVVAG_NOTIFICATION_TEST_DOMAIN='.$domain);
$GLOBALS['ENGINE_CONFIG']=json_decode(file_get_contents($root.'/config.json'));
$fixture=getenv('DAVVAG_NOTIFICATION_TEST_TENANT');
if(!$fixture){
    $fixture=sys_get_temp_dir().'/davvag-notification-fixture-'.substr($domain,-12);if(file_exists($fixture))throw new RuntimeException('Test fixture directory already exists.');mkdir($fixture,0700,true);putenv('DAVVAG_NOTIFICATION_TEST_TENANT='.$fixture);
    $live=$root.'/davvag-core/localhost';$current=dirname(__DIR__,3);
    foreach(array_unique([$live,$current]) as $source){foreach(glob($source.'/schemas/*.json') as $file){if(!is_dir($fixture.'/schemas'))mkdir($fixture.'/schemas',0700,true);copy($file,$fixture.'/schemas/'.basename($file));}foreach(glob($source.'/apps/davvag-events/lib/*.php') as $file){if(!is_dir($fixture.'/apps/davvag-events/lib'))mkdir($fixture.'/apps/davvag-events/lib',0700,true);copy($file,$fixture.'/apps/davvag-events/lib/'.basename($file));}}
    mkdir($fixture.'/global/config',0700,true);mkdir($fixture.'/apps/davvag-notifcation/lib',0700,true);file_put_contents($fixture.'/apps/davvag-notifcation/lib/bootstrap.php',"<?php require_once ".var_export(dirname(__DIR__).'/lib/bootstrap.php',true).";\n");
}
define('DATASTORE_DOMAIN',$domain);define('AUTH_DOMAIN',$domain);define('HOST_NAME','localhost');define('BASE_PATH',$root);define('PLUGIN_PATH',$root.'/plugins');define('TENANT_RESOURCE_LOCATION',$fixture);define('SCHEMA_PATH',TENANT_RESOURCE_LOCATION.'/schemas');
define('DB_CONFIG_FILE',$GLOBALS['ENGINE_CONFIG']->variables->DB_CONFIG_FILE);$GLOBALS['ENGINE_CONFIG']->DAVVAG_DATA->{$domain}=(object)['connector'=>'phpmysql'];
$_SERVER['DOCUMENT_ROOT']=dirname($root);$_SERVER['REMOTE_ADDR']='192.0.2.1';$_SERVER['REQUEST_METHOD']='POST';$_SERVER['HTTP_ORIGIN']='https://notifications.example.invalid';putenv('DAVVAG_NOTIFICATION_PUBLIC_URL=https://notifications.example.invalid');putenv('DAVVAG_NOTIFICATION_SMTP_HOSTS=smtp.example.invalid');
if(!getenv('DAVVAG_NOTIFICATION_KEY_FILE')){$key=tempnam(sys_get_temp_dir(),'dn-key-');file_put_contents($key,base64_encode(random_bytes(32)));putenv('DAVVAG_NOTIFICATION_KEY_FILE='.$key);putenv('DAVVAG_NOTIFICATION_IDENTITY_KEY_FILE='.$key);}
class Auth {public static $user;public static function Autendicate(){return self::$user;}public static function ViewObjects(){return [];}}
require_once PLUGIN_PATH.'/sossdata/SOSSData.php';require_once dirname(__DIR__).'/lib/bootstrap.php';
function testDb($select=true){$c=json_decode(file_get_contents(DB_CONFIG_FILE));$name=$c->init_db.DATASTORE_DOMAIN;if(!preg_match('/^[A-Za-z0-9_]*davvag_notification_test_[a-f0-9]{12}$/D',$name))throw new RuntimeException('Unsafe test database.');$db=new mysqli($c->mysql_server,$c->mysql_username,$c->mysql_password,$select?$name:null);$db->set_charset('utf8mb4');return [$db,$name];}
function testCleanupTenant(){
    $path=realpath(TENANT_RESOURCE_LOCATION);$base=realpath(sys_get_temp_dir());if(!$path||!$base||!str_starts_with(strtolower(str_replace('\\','/',$path)),strtolower(rtrim(str_replace('\\','/',$base),'/')).'/davvag-notification-fixture-')||!preg_match('/davvag-notification-fixture-[a-f0-9]{12}$/D',$path))throw new RuntimeException('Unsafe test fixture cleanup.');
    $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($iterator as $file){if($file->isLink())throw new RuntimeException('Unexpected link in test fixture.');if($file->isDir())rmdir($file->getPathname());else unlink($file->getPathname());}rmdir($path);
}
function testTemplate($name='notification-test',$purpose='test') {return ['template'=>$name,'version'=>1,'channel'=>'email','purpose'=>$purpose,'subject'=>'Hello {{name}}','html'=>'<p>Hello {{name}}</p>','text'=>'Hello {{name}}','schema'=>['name'=>['type'=>'text','max'=>240]],'status'=>'published'];}
function testContext($contact,$operation='operation',$variables=['name'=>'Fictional recipient'],$purpose='test',$owner='fixture-owner',$reference='fixture-reference'){
    // Invoke the private context constructor in tests only; production exposes trusted producer factories.
    $r=new ReflectionClass(\davvag_notification\Context::class);$ctx=$r->newInstanceWithoutConstructor();$constructor=$r->getConstructor();$constructor->invoke($ctx,['sourceApp'=>'davvag-notifcation','owner'=>$owner,'sourceReference'=>$reference,'recipientReference'=>hash('sha256',$contact),'recipient'=>$contact,'variables'=>$variables,'template'=>'notification-test','purpose'=>$purpose,'operation'=>$operation,'expiresAt'=>intdiv(time(),3600)*3600+7200,'priority'=>1,'sourceGuard'=>[],'consent'=>'fixture']);return $ctx;
}
final class FakeAdapter implements \davvag_notification\Adapter {
    public static int $calls=0;
    public function __construct(private string $kind='accepted',private string $log=''){}
    public function capabilities(): array{return ['submission'=>true];}
    public function validate(array $d,array $s,array $c): void{}
    public function send(array $d,array $s,array $c): \davvag_notification\Result {self::$calls++;if($this->log!=='')file_put_contents($this->log,$d['id']."\n",FILE_APPEND|LOCK_EX);return new \davvag_notification\Result($this->kind,'fixture_'.$this->kind,'fixture-'.$d['id'],$this->kind==='transient'?120:0);}
}
