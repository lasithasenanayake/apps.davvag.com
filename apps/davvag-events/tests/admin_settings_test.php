<?php
// Isolated provider/storage doubles; never saves settings in the running tenant.
if(PHP_SAPI!=='cli')exit;
ob_start();
define('DAVVAG_EVENTS_TESTING',true);
define('DATASTORE_DOMAIN','events_admin_settings_fixture');
define('TENANT_RESOURCE_LOCATION',dirname(__DIR__,3));
$_SERVER['DOCUMENT_ROOT']=dirname(__DIR__,3);
$_SERVER['HTTP_HOST']='localhost';$_SERVER['SCRIPT_NAME']='/davvag-core/components/index.php';$_SESSION=[];
class Auth {public static $group='sysadmin';public static function Autendicate(){return self::$group===null?null:(object)['userid'=>'fixture-admin','token'=>'fixture','group'=>self::$group];}}
class SOSSData {
    public static $records=[];
    public static function Query($ns,$query){
        if($ns==='profile')return (object)['success'=>true,'result'=>[(object)['id'=>'101']]];
        if($ns!=='davvag_events_drive_connections')throw new RuntimeException('Unexpected test namespace');
        $id=$query['conditions'][0]['value'];return (object)['success'=>true,'result'=>isset(self::$records[$id])?[(object)self::$records[$id]]:[]];
    }
    public static function Transaction($namespaces,$callback){$before=self::$records;try{return $callback();}catch(Throwable $e){self::$records=$before;throw $e;}}
    public static function Insert($ns,$record){if(isset(self::$records[$record->id]))return (object)['success'=>false,'message'=>'Duplicate entry'];self::$records[$record->id]=(array)$record;return (object)['success'=>true];}
    public static function UpdateIf($ns,$record,$conditions){$old=self::$records[$record->id]??[];foreach($conditions as $key=>$value)if(($old[$key]??null)!=$value)return (object)['success'=>true,'affectedRows'=>0];self::$records[$record->id]=(array)$record;return (object)['success'=>true,'affectedRows'=>1];}

}
require dirname(__DIR__).'/services/events/service.php';
use davvag_events\{AdminSettings,Support,Fault,Drive,Domain,InvitationTemplates,Store,Http,EventService,Identity};
$library=__DIR__.'/template-test-'.Support::id().'.json';InvitationTemplates::useTestLibrary($library);
$checks=0;
function checkAdmin($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks++;echo 'PASS '.$label.PHP_EOL;}
function rejectAdmin($code,$fn){try{$fn();}catch(Fault $e){checkAdmin($e->reason===$code,'Rejects '.$code);return;}throw new RuntimeException('Expected '.$code);}
$key=tempnam(sys_get_temp_dir(),'events-key-');file_put_contents($key,base64_encode(random_bytes(32)));
$vars=['DAVVAG_EVENTS_KEY_FILE'=>$key,'DAVVAG_EVENTS_GOOGLE_CLIENT_ID'=>'old-fixture.apps.googleusercontent.com','DAVVAG_EVENTS_GOOGLE_CLIENT_SECRET'=>'environment-secret-fixture','DAVVAG_EVENTS_GOOGLE_REDIRECT_URI'=>Drive::redirectUri()];
$original=[];foreach($vars as $k=>$v){$original[$k]=getenv($k);putenv($k.'='.$v);}
try{
    $view=AdminSettings::view();checkAdmin($view['revision']===0&&$view['google']['source']==='environment'&&$view['google']['clientSecret']===''&&$view['google']['configured'],'Environment fallback is usable without exposing its secret');
    Auth::$group='web_user';rejectAdmin('FORBIDDEN',function(){AdminSettings::view();});rejectAdmin('FORBIDDEN',function(){AdminSettings::save(['revision'=>0,'section'=>'occasions','occasions'=>[]]);});Auth::$group=null;rejectAdmin('AUTH_REQUIRED',function(){AdminSettings::view();});Auth::$group='sysadmin';
    $service=new EventService();$req=new class{public $body=[];public function Body($decode){return $this->body;}};$res=new class{public $error;public function SetError($error){$this->error=$error;}};
    $req->body=['revision'=>0,'section'=>'occasions','occasions'=>[]];checkAdmin($service->postSaveAdminSettings($req,$res)===null&&$res->error['code']==='CSRF'&&!SOSSData::$records,'Settings service enforces CSRF before mutation');
    $req->body['csrf']=Identity::csrfToken();$_SERVER['HTTP_ORIGIN']='https://untrusted.example';checkAdmin($service->postSaveAdminSettings($req,$res)===null&&$res->error['code']==='ORIGIN'&&!SOSSData::$records,'Settings service rejects cross-origin writes');unset($_SERVER['HTTP_ORIGIN']);
    $saved=AdminSettings::save(['revision'=>0,'section'=>'occasions','occasions'=>[['label'=>'Anniversary','active'=>true]]]);$o=$saved['occasions'][5];
    checkAdmin($saved['revision']===1&&$o['label']==='Anniversary'&&$o['active'],'Custom occasion persists without changing Google settings');
    $event=Domain::create(['occasion'=>$o['id'],'title'=>'Fixture Anniversary'],'101');$snapshot=$event['draft']['templateSnapshot'];
    checkAdmin($event['draft']['occasion']===$o['id']&&$snapshot['name']==='Anniversary'&&count(InvitationTemplates::listing())===6,'Custom occasion can create an event with a free starter template');
    $input=['name'=>'Anniversary card','occasion'=>$o['id'],'active'=>true,'html'=>'<h1>{{title}}</h1>'];checkAdmin(InvitationTemplates::validate($input)['occasion']===$o['id'],'Template designer validates custom occasions');
    rejectAdmin('CONFLICT',function(){AdminSettings::save(['revision'=>0,'section'=>'occasions','occasions'=>[]]);});
    rejectAdmin('OCCASIONS',function()use($o){AdminSettings::save(['revision'=>1,'section'=>'occasions','occasions'=>[$o,['label'=>' anniversary ']]]);});
    rejectAdmin('OCCASIONS',function()use($o){AdminSettings::save(['revision'=>1,'section'=>'occasions','occasions'=>[$o,['label'=>'Wedding']]]);});
    rejectAdmin('OCCASIONS',function(){AdminSettings::save(['revision'=>1,'section'=>'occasions','occasions'=>[]]);});
    $o['label']='Anniversary celebration';$o['active']=false;$saved=AdminSettings::save(['revision'=>1,'section'=>'occasions','occasions'=>[$o]]);
    checkAdmin(count(InvitationTemplates::listing())===5&&InvitationTemplates::find($snapshot['id'],1)['id']===$snapshot['id'],'Disabling an occasion hides its starter and retains template lookup');
    rejectAdmin('VALIDATION',function()use($o){Domain::create(['occasion'=>$o['id'],'title'=>'Disabled new event'],'101');});
    Domain::edit($event,['title'=>'Edited existing celebration']);checkAdmin($event['draft']['templateSnapshot']===$snapshot,'Existing invitation snapshots survive renaming and disabling');
    $google=['clientId'=>'saved-fixture.apps.googleusercontent.com','clientSecret'=>'saved-secret-fixture','redirectUri'=>Drive::redirectUri()];
    $saved=AdminSettings::save(['revision'=>2,'section'=>'google','google'=>$google]);
    checkAdmin($saved['google']['hasSecret']&&$saved['google']['clientSecret']===''&&!str_contains(json_encode(SOSSData::$records),'saved-secret-fixture'),'Saved Google secret is encrypted and absent from responses');
    checkAdmin(AdminSettings::google(null,true)['clientSecret']==='saved-secret-fixture'&&AdminSettings::google()['source']==='admin','Providers decrypt and use saved admin configuration');
    $google['clientSecret']='';$saved=AdminSettings::save(['revision'=>3,'section'=>'google','google'=>$google]);checkAdmin(AdminSettings::google(null,true)['clientSecret']==='saved-secret-fixture','Blank secret retains the saved credential');
    $google['clientId']='new-fixture.apps.googleusercontent.com';rejectAdmin('GOOGLE_SECRET',function()use($google){AdminSettings::save(['revision'=>4,'section'=>'google','google'=>$google]);});
    $google['clientSecret']='new-secret-fixture';$google['redirectUri']='https://untrusted.example/callback';rejectAdmin('DRIVE_REDIRECT',function()use($google){AdminSettings::save(['revision'=>4,'section'=>'google','google'=>$google]);});
    $url=Drive::connect(['id'=>'101']);parse_str(parse_url($url,PHP_URL_QUERY),$params);checkAdmin($params['client_id']==='saved-fixture.apps.googleusercontent.com'&&!str_contains($url,'saved-secret'),'OAuth authorization uses saved client ID without exposing secret');
    Http::testTransport(function($method,$url,$body){parse_str($body,$fields);checkAdmin($fields['client_id']==='saved-fixture.apps.googleusercontent.com'&&$fields['client_secret']==='saved-secret-fixture','Token requests use admin credentials');return ['status'=>200,'headers'=>[],'data'=>['access_token'=>'fixture-access','refresh_token'=>'fixture-refresh','scope'=>Drive::SCOPE,'expires_in'=>3600],'raw'=>''];});
    Drive::callback(['id'=>'101'],['state'=>$params['state'],'code'=>'fixture-code']);$c=Store::connection('101');checkAdmin($c['state']['clientId']==='saved-fixture.apps.googleusercontent.com'&&Drive::access($c)==='fixture-access','OAuth callback saves credentials against the configured client');
    $credentials=Support::decrypt($c['state']['credentials']);$credentials['expiresAt']=0;$c['state']['credentials']=Support::encrypt($credentials);Drive::access($c);
    $url=Drive::connect(['id'=>'101']);parse_str(parse_url($url,PHP_URL_QUERY),$params);
    $google['redirectUri']=Drive::redirectUri();AdminSettings::save(['revision'=>4,'section'=>'google','google'=>$google]);
    rejectAdmin('OAUTH_STATE',function()use($params){Drive::callback(['id'=>'101'],['state'=>$params['state'],'code'=>'fixture-code']);});rejectAdmin('DRIVE_RECONNECT',function()use(&$c){Drive::access($c);});
    putenv('DAVVAG_EVENTS_KEY_FILE');$saved=AdminSettings::save(['revision'=>5,'section'=>'occasions','occasions'=>[$o]]);checkAdmin(!$saved['google']['keyReady']&&$saved['revision']===6,'Occasions can be saved without a configured encryption key');
    rejectAdmin('SETUP',function()use($google){AdminSettings::save(['revision'=>6,'section'=>'google','google'=>$google]);});
    $host=\davvag_events\HostAccess::searchProfiles(['search'=>'101'])['profiles'][0];
    checkAdmin($host['id']==='101'&&$host['tier']==='free'&&$host['revision']===0,'Bounded sysadmin profile lookup defaults to Free');
    $tier=\davvag_events\HostAccess::assignTier(['profileId'=>'101','tier'=>'paid','revision'=>0]);
    checkAdmin($tier['revision']===1&&\davvag_events\HostAccess::tier('101')==='paid','App-local host tier persists in its protected per-profile record');
    rejectAdmin('CONFLICT',function(){\davvag_events\HostAccess::assignTier(['profileId'=>'101','tier'=>'free','revision'=>0]);});
    Auth::$group='web_user';rejectAdmin('FORBIDDEN',function(){\davvag_events\HostAccess::assignTier(['profileId'=>'101','tier'=>'free','revision'=>1]);});
    rejectAdmin('FORBIDDEN',function(){\davvag_events\HostAccess::searchProfiles(['search'=>'101']);});Auth::$group='sysadmin';
    echo $checks.' admin settings checks passed.'.PHP_EOL;
}finally{Http::testTransport(null);foreach($original as $k=>$v)putenv($v===false?$k:$k.'='.$v);unlink($key);}
