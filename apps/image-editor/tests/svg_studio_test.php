<?php
if(PHP_SAPI!=='cli')exit;
require_once dirname(__DIR__).'/lib/SvgStudioDocument.php';
require_once dirname(__DIR__).'/services/svg-api/service.php';
class Auth { public static $user; public static function Autendicate(){return self::$user;} }
class Profile { public static $id=7; public static function getUserProfile(){return (object)['profile'=>(object)['id'=>self::$id]];} }
class SOSSData {
    public static function WithServiceNamespaces($namespaces,$callback){return $callback();}
    public static $rows=[]; public static $race=false; public static $queries=[];
    public static function Query($ns,$query){self::$queries[]=$query;$rows=array_filter(self::$rows,function($row)use($query){foreach($query['conditions'] as $c)if($row->{$c['column']}!=$c['value'])return false;return true;});return (object)['success'=>true,'result'=>array_values(array_map(fn($r)=>clone $r,array_slice($rows,$query['pageFrom'],$query['pageSize'])))];}
    public static function Insert($ns,$row){self::$rows[$row->id]=clone $row;return (object)['success'=>true];}
    public static function UpdateIf($ns,$row,$conditions){$found=self::$rows[$row->id];foreach($conditions as $key=>$value)if($found->{$key}!=$value)return (object)['success'=>true,'affectedRows'=>0];if(self::$race)return (object)['success'=>true,'affectedRows'=>0];self::$rows[$row->id]=clone $row;return (object)['success'=>true,'affectedRows'=>1];}
}
class Request {public function __construct(private array $input=[]){} public function Body($json){return (object)$this->input;} }
class Response {public $error='';public function SetError($error){$this->error=$error;} }
$checks=0;function check($ok,$message){global $checks;if(!$ok)throw new Exception($message);$checks++;}
function rejects($body){$svg='<svg xmlns="http://www.w3.org/2000/svg">'.$body.'</svg>';try{\image_editor\SvgStudioDocument::validate($svg);}catch(InvalidArgumentException $e){return;}throw new Exception('Unsafe source accepted: '.$body);}
if(session_status()===PHP_SESSION_NONE){$sessionDir=sys_get_temp_dir().'/svg-studio-test-sessions';if(!is_dir($sessionDir))mkdir($sessionDir,0770,true);session_save_path($sessionDir);session_start();}
$svg='<svg xmlns="http://www.w3.org/2000/svg" width="300" height="200" viewBox="0 0 300 200"><defs><linearGradient id="paint"><stop stop-color="#123456"/></linearGradient><filter id="blur"><feGaussianBlur stdDeviation="2"/></filter><mask id="mask"><rect width="50" height="50" fill="white"/></mask></defs><g id="rig" data-name="Rig" class="rig"><path id="arm" d="M0 0L50 50Z" fill="url(#paint)" mask="url(#mask)" filter="url(#blur)" data-pivot-x="20"/></g></svg>';
check(\image_editor\SvgStudioDocument::validate($svg)===$svg,'Original structure and bytes retained.');
foreach(['<script/>','<foreignObject/>','<rect onload="x()"/>','<image href="https://example.com/x.png"/>','<use href="javascript:alert(1)"/>','<rect style="fill:url(https://example.com/a)"/>','<style>@import "x";</style>','<animate attributeName="href" values="#x;javascript:alert(1)"/>','<g id="cycle"><use href="#cycle"/></g>','<image href="data:image/png;base64,YWJj"/>'] as $bad){rejects($bad);$checks++;}
try{\image_editor\SvgStudioDocument::validate('<!DOCTYPE svg [<!ENTITY x SYSTEM "file:///no">]><svg xmlns="http://www.w3.org/2000/svg">&x;</svg>');throw new Exception('Entity accepted');}catch(InvalidArgumentException $e){$checks++;}
$meta=['version'=>1,'duration'=>4,'loop'=>true,'tracks'=>['arm'=>[['time'=>0,'easing'=>'linear','values'=>['x'=>0,'rotation'=>0,'opacity'=>1]],['time'=>2,'easing'=>'ease-in-out','values'=>['x'=>20,'rotation'=>40,'opacity'=>.5]]]]];
\image_editor\SvgStudioDocument::animation(json_encode($meta));$checks++;
$meta['tracks']['arm'][0]['values']['fill']='url(https://bad.test/a)';try{\image_editor\SvgStudioDocument::animation(json_encode($meta));throw new Exception('Unsafe animation accepted.');}catch(InvalidArgumentException $e){$checks++;}
$svc=new \image_editor\SvgStudioService();$res=new Response();Auth::$user=null;check($svc->getBootstrap(new Request(),$res)===null&&str_contains($res->error,'Sign in'),'Anonymous storage denied');
Auth::$user=(object)['userid'=>1,'group'=>'web_user'];$res=new Response();$bootstrap=$svc->getBootstrap(new Request(),$res);check($bootstrap['profileId']===7&&strlen($bootstrap['csrf'])===64,'Session-derived identity and CSRF');
$payload=['id'=>'','revision'=>0,'title'=>'Illustration','source'=>$svg,'csrf'=>$bootstrap['csrf']];$res=new Response();$bad=$payload;$bad['csrf']='invalid';check($svc->postSave(new Request($bad),$res)===null&&str_contains($res->error,'expired'),'CSRF enforced');
$res=new Response();$created=$svc->postSave(new Request($payload),$res);check(strlen($created['id'])===32&&$created['revision']===1,'Project created in tenant namespace');
$id=$created['id'];$payload['id']=$id;$payload['revision']=1;$payload['owner_profile_id']=999;$res=new Response();$saved=$svc->postSave(new Request($payload),$res);check($saved['revision']===2&&SOSSData::$rows[$id]->owner_profile_id===7,'Update uses authenticated owner');
$res=new Response();check($svc->postSave(new Request($payload),$res)===null&&str_contains($res->error,'another tab'),'Stale revision refused');
$payload['revision']=2;SOSSData::$race=true;$res=new Response();check($svc->postSave(new Request($payload),$res)===null&&str_contains($res->error,'won'),'Atomic update detects concurrent save');SOSSData::$race=false;
Profile::$id=8;$res=new Response();check($svc->postOpen(new Request(['id'=>$id]),$res)===null&&str_contains($res->error,'not found'),'Cross-profile read denied');$res=new Response();check($svc->postSave(new Request($payload),$res)===null&&str_contains($res->error,'not found'),'Cross-profile update denied');
$res=new Response();check(count($svc->postList(new Request(),$res)['items'])===0,'Project listing owner-scoped');
Profile::$id=7;$res=new Response();$open=$svc->postOpen(new Request(['id'=>$id]),$res);check($open['document']['source']===$svg&&$open['document']['revision']===2,'Saved artwork reopens losslessly');
echo "PASS $checks SVG validation and service checks\n";
