<?php
// Isolated integration test: refuses existing databases and drops only its fresh fixture database.
if(PHP_SAPI!=='cli')exit;
$framework=getenv('DAVVAG_FRAMEWORK_ROOT')?:getcwd();
$tenant=getenv('DAVVAG_SVG_TEST_TENANT')?:dirname(__DIR__,3);
$schema=getenv('DAVVAG_SVG_TEST_SCHEMAS')?:$tenant.'/schemas';
$config=json_decode(file_get_contents($framework.'/config.json'));
$domain='svg_editor_test_'.bin2hex(random_bytes(8));
$run=$framework.'/.tmp/'.$domain;if(!is_dir($run))mkdir($run,0700,true);
define('DATASTORE_DOMAIN',$domain);define('TENANT_RESOURCE_LOCATION',dirname($schema));define('SCHEMA_PATH',$schema);define('PLUGIN_PATH',$framework.'/plugins');define('MEDIA_FOLDER',$run.'/media');define('DB_CONFIG_FILE',$config->variables->DB_CONFIG_FILE);
$GLOBALS['ENGINE_CONFIG']=$config;$GLOBALS['ENGINE_CONFIG']->DAVVAG_DATA->$domain=(object)['connector'=>'phpmysql'];
$_SERVER['HTTP_HOST']='localhost';
class Auth {public static function ViewObjects(){return [0];}public static function Autendicate(){return (object)['userid'=>'svg-fixture','group'=>'web_user'];}}
class Profile {public static $id=101;public static function getUserProfile(){return (object)['profile'=>(object)['id'=>self::$id]];}}
class Request {public function __construct(private array $in=[]){}public function Body($json){return (object)$this->in;}}
class Response {public $error='';public function SetError($error){$this->error=$error;}}
require_once PLUGIN_PATH.'/sossdata/SOSSData.php';require_once dirname(__DIR__).'/services/svg-api/service.php';
$dbConfig=json_decode(file_get_contents(DB_CONFIG_FILE));$database=$dbConfig->init_db.$domain;
if(!preg_match('/^[A-Za-z0-9_]*svg_editor_test_[a-f0-9]{16}$/D',$database))throw new RuntimeException('Unsafe fixture database name.');
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
$admin=new mysqli($dbConfig->mysql_server,$dbConfig->mysql_username,$dbConfig->mysql_password);
$exists=$admin->prepare('SELECT SCHEMA_NAME FROM information_schema.schemata WHERE SCHEMA_NAME=?');$exists->bind_param('s',$database);$exists->execute();if($exists->get_result()->num_rows)throw new RuntimeException('Refusing existing database.');$exists->close();
$created=false;$checks=0;function check($ok,$message){global $checks;if(!$ok)throw new RuntimeException($message);$checks++;}
try{
    $admin->query('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');$created=true;
    session_save_path($run);session_start();$svc=new \image_editor\SvgStudioService();$res=new Response();$boot=$svc->getBootstrap(new Request(),$res);
    check($boot['profileId']===101,'Authenticated actor resolves.');
    $source='<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100" viewBox="0 0 100 100"><g id="character" data-name="Character"><path id="arm" d="M0 0L50 50Z" fill="#a78bfa"/></g></svg>';
    $input=['id'=>'','revision'=>0,'title'=>'SVG datastore fixture','source'=>$source,'csrf'=>$boot['csrf']];
    $res=new Response();$saved=$svc->postSave(new Request($input),$res);check($saved&&$saved['revision']===1,'Create through real SOSSData: '.$res->error);
    $input['id']=$saved['id'];$input['revision']=1;$input['source']=str_replace('#a78bfa','#38bdf8',$source);$res=new Response();$second=$svc->postSave(new Request($input),$res);check($second&&$second['revision']===2,'Conditional update through real datastore: '.$res->error);
    $res=new Response();check($svc->postSave(new Request($input),$res)===null&&str_contains($res->error,'another tab'),'Stale save conflict.');
    $res=new Response();$open=$svc->postOpen(new Request(['id'=>$saved['id']]),$res);check($open['document']['source']===$input['source'],'Exact SVG bytes survive datastore roundtrip.');
    $res=new Response();$list=$svc->postList(new Request(),$res);check(count($list['items'])===1&&!isset($list['items'][0]['source']),'Project listing excludes source payload.');
    Profile::$id=202;$res=new Response();check($svc->postOpen(new Request(['id'=>$saved['id']]),$res)===null,'Another profile cannot open project.');$res=new Response();check(count($svc->postList(new Request(),$res)['items'])===0,'Another profile cannot list project.');
    $unscoped=\SOSSData::Query('svg_editor_document',['conditions'=>[]]);check(!$unscoped->success,'Generic datastore cannot read service-only SVG namespace.');
    echo "PASS $checks real SVG datastore checks\n";
}finally{if(session_status()===PHP_SESSION_ACTIVE)session_write_close();if($created)$admin->query('DROP DATABASE `'.$database.'`');$admin->close();}
