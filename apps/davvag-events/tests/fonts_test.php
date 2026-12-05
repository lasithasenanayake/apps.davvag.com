<?php
if(PHP_SAPI!=='cli')exit;
ob_start();
define('DAVVAG_EVENTS_TESTING',true);define('DATASTORE_DOMAIN','events_fonts_fixture');define('TENANT_RESOURCE_LOCATION',dirname(__DIR__,3));
$_SERVER['HTTP_HOST']='localhost';$_SERVER['SCRIPT_NAME']='/davvag-core/components/index.php';$_SESSION=[];
class Auth {public static $group='sysadmin';public static function Autendicate(){return self::$group===null?null:(object)['userid'=>'fixture-user','token'=>'fixture','group'=>self::$group];}}
class SOSSData {
    public static $records=[];
    public static function Query($ns,$query){
        if($ns==='profile')return (object)['success'=>true,'result'=>[(object)['id'=>'101']]];
        if($ns!=='davvag_events_drive_connections')throw new RuntimeException('Unexpected font test query');
        $id=$query['conditions'][0]['value'];return (object)['success'=>true,'result'=>isset(self::$records[$id])?[(object)self::$records[$id]]:[]];
    }
    public static function Transaction($namespaces,$callback){$before=self::$records;try{return $callback();}catch(Throwable $e){self::$records=$before;throw $e;}}
    public static function Insert($ns,$record){if(isset(self::$records[$record->id]))return (object)['success'=>false,'message'=>'Duplicate entry'];self::$records[$record->id]=(array)$record;return (object)['success'=>true];}
    public static function UpdateIf($ns,$record,$conditions){$old=self::$records[$record->id]??[];foreach($conditions as $key=>$value)if(($old[$key]??null)!=$value)return (object)['success'=>true,'affectedRows'=>0];self::$records[$record->id]=(array)$record;return (object)['success'=>true,'affectedRows'=>1];}

}
require dirname(__DIR__).'/services/events/service.php';
use davvag_events\{Fonts,CardDesign,AdminSettings,InvitationTemplates,Domain,Support,Fault,EventService,Identity};
$checks=0;function checkFont($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks++;echo 'PASS '.$label.PHP_EOL;}
function rejectFont($code,$fn){try{$fn();}catch(Fault $f){checkFont($f->reason===$code,'Rejects '.$code);return;}throw new RuntimeException('Expected '.$code);}
$fixtures=json_decode(file_get_contents(__DIR__.'/fixtures/fonts.json'),true);$assets=[];
foreach($fixtures as $format=>$bytes)$assets[$format]=['name'=>'Fixture '.$format,'data'=>'data:font/'.$format.';base64,'.$bytes];
$library=__DIR__.'/template-test-'.Support::id().'.json';InvitationTemplates::useTestLibrary($library);
try{
    foreach($assets as $format=>$asset){$font=Fonts::normalise($asset);checkFont($font['format']===$format&&$font['bytes']>0&&preg_match('/^dv-[a-f0-9]{24}$/D',$font['family']),'Accepts real synthetic '.$format.' font and derives a safe CSS family');}
    rejectFont('FONT',function(){Fonts::normalise(['name'=>'Remote','data'=>'https://untrusted.example/font.woff2']);});
    rejectFont('FONT',function(){Fonts::normalise(['name'=>'Script','data'=>'data:font/ttf;base64,'.base64_encode(str_repeat('<script>',100))]);});
    foreach(['ttf','otf','woff','woff2'] as $format){$bad=$assets[$format];$bad['data']='data:font/'.$format.';base64,'.base64_encode(substr(base64_decode($fixtures[$format]),0,48));rejectFont('FONT',function()use($bad){Fonts::normalise($bad);});}
    $bad=$assets['ttf'];$bad['data']='data:font/otf;base64,'.$fixtures['ttf'];rejectFont('FONT',function()use($bad){Fonts::normalise($bad);});
    $bad=$assets['ttf'];$bad['data']='data:font/ttf;base64,'.base64_encode(base64_decode($fixtures['ttf']).str_repeat("\0",Fonts::MAX_BYTES));rejectFont('FONT',function()use($bad){Fonts::normalise($bad);});
    foreach([['woff',16,pack('N',Fonts::MAX_DECODED+1)],['woff',8,pack('N',1)],['woff2',20,pack('N',999999)],['ttf',4,pack('n',65535)],['ttf',20,pack('N',0)]] as [$format,$offset,$replacement]){
        $bytes=substr_replace(base64_decode($fixtures[$format]),$replacement,$offset,strlen($replacement));$bad=['name'=>'Malformed','data'=>'data:font/'.$format.';base64,'.base64_encode($bytes)];rejectFont('FONT',function()use($bad){Fonts::normalise($bad);});
    }
    $asset=$assets['woff2'];$saved=AdminSettings::save(['revision'=>0,'section'=>'fonts','action'=>'upload','font'=>$asset]);$id=$saved['fonts'][0]['id'];
    checkFont(count($saved['fonts'])===1&&!isset($saved['fonts'][0]['data'])&&count(SOSSData::$records)===2,'Shared font upload stores bytes separately from settings catalogue');
    Auth::$group='web_user';$font=Fonts::get($id);checkFont($font['systemId']===$id&&$font['data']===$asset['data'],'Signed-in creators can select an enabled system font');
    rejectFont('FORBIDDEN',function()use($asset){AdminSettings::save(['revision'=>1,'section'=>'fonts','font'=>$asset]);});
    Auth::$group=null;rejectFont('AUTH_REQUIRED',function()use($id){Fonts::get($id);});Auth::$group='sysadmin';
    rejectFont('CONFLICT',function()use($asset){AdminSettings::save(['revision'=>0,'section'=>'fonts','font'=>$asset]);});
    rejectFont('FONT_NAME',function()use($asset){AdminSettings::save(['revision'=>1,'section'=>'fonts','font'=>$asset]);});
    $design=CardDesign::normalise(['font'=>'custom','customFont'=>$font,'sections'=>[]]);
    $template=InvitationTemplates::save(['id'=>'101'],['name'=>'Private custom font card','occasion'=>'all','active'=>true,'html'=>'<h1>{{title}}</h1>','css'=>'','design'=>$design]);
    checkFont($template['visibility']==='private'&&$template['design']['customFont']['data']===$asset['data'],'Template saves its own embedded font with existing privacy rules');
    $e=Domain::create(['occasion'=>'wedding','title'=>'Fixture card','templateId'=>$template['id'],'templateVersion'=>1,'design'=>$design],'101');
    checkFont($e['draft']['design']['customFont']===$design['customFont'],'Event design retains embedded font for invitation rendering');
    AdminSettings::save(['revision'=>1,'section'=>'fonts','action'=>'toggle','fontId'=>$id,'active'=>false]);checkFont(Fonts::catalogue()===[]&&count(AdminSettings::view()['fonts'])===1,'Disabled system fonts leave the active selector and remain visible to admins');
    Auth::$group='web_user';rejectFont('FONT_NOT_FOUND',function()use($id){Fonts::get($id);});checkFont(InvitationTemplates::find($template['id'],1,['id'=>'101'])['design']['customFont']['data']===$asset['data'],'Disabling a shared font cannot change a saved card');
    $private=Fonts::normalise($assets['ttf']);$own=InvitationTemplates::save(['id'=>'101'],['name'=>'My private font','occasion'=>'all','html'=>'<p>My greeting</p>','design'=>['font'=>'custom','customFont'=>$private]]);
    checkFont(count(AdminSettings::record()['state']['fonts'])===1&&$own['design']['customFont']['data']===$private['data'],'User font upload stays on the template and never enters the shared catalogue');
    rejectFont('FONT',function(){CardDesign::normalise(['font'=>'custom']);});
    rejectFont('TEMPLATE_CSS',function(){InvitationTemplates::validate(['name'=>'Unsafe','occasion'=>'all','html'=>'<p>Card</p>','css'=>'@font-face{src:url(https://untrusted.example/font.woff2)}']);});
    $req=new class {public function Body($decode){return ['section'=>'fonts','revision'=>2];}};$res=new class {public $error;public function SetError($e){$this->error=$e;}};Auth::$group='sysadmin';
    checkFont((new EventService())->postSaveAdminSettings($req,$res)===null&&$res->error['code']==='CSRF','System font upload enforces session CSRF');
    echo $checks.' font checks passed.'.PHP_EOL;
}finally{if(is_file($library))unlink($library);if(is_file($library.'.lock'))unlink($library.'.lock');}
