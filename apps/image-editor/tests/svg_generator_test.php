<?php
// Offline: no providers, credentials, active tenant settings or datastore writes.
class Profile { public static $id = 7; public static function getUserProfile() { return (object)array('profile'=>(object)array('id'=>self::$id)); } }
class Auth { public static $group = 'sysadmin'; public static function Autendicate() { return (object)array('group'=>self::$group); } }
class SOSSData { public static function Query($ns, $query) { return (object)array('success'=>true,'result'=>array((object)array('id'=>12,'owner_profile_id'=>7,'status'=>'active','width_px'=>1280,'height_px'=>720))); } }
class AIAgent {
    public static $google=false; public static $finish='stop'; public static $calls=0; public static $options; public static $reply; public static $lastAgent;
    public static function ListAgents() { return (object)array('success'=>true,'agents'=>array(
        array('agentCode'=>'svg-text','name'=>'Text fixture','configuration'=>array('provider'=>array('type'=>'lmstudio','model'=>'fixture-text'),'modalities'=>array('input'=>array('text')))),
        array('agentCode'=>'svg-image','name'=>'Image fixture','configuration'=>array('provider'=>array('type'=>'lmstudio','model'=>'unlimited-svg'),'modalities'=>array('input'=>array('text')))),
        array('agentCode'=>'svg-vision','name'=>'Vision fixture','configuration'=>array('provider'=>array('type'=>'lmstudio','model'=>'fixture-vision'),'modalities'=>array('input'=>array('text','image'))))
    )); }
    public static function Interact($code,$message,$options) { self::$calls++;self::$lastAgent=$code;self::$options=$options;return (object)array('success'=>true,'response'=>self::$reply,'raw'=>self::$google ? (object)array('candidates'=>array((object)array('finishReason'=>self::$finish))) : (object)array('choices'=>array((object)array('finish_reason'=>self::$finish)))); }
}
class Request { private $data; public function __construct($data=array()) { $this->data=(object)$data; } public function Body($parse) { return $this->data; } }
class Response { public $message=''; public function SetError($message) { $this->message=$message; } }
function check($value,$message) { if (!$value) throw new Exception($message); }
function rejected($source) { try { \image_editor\ImageEditorSvg::normalize($source); } catch (InvalidArgumentException $e) { return; } throw new Exception('Unsafe SVG accepted: '.$source); }
$directory = sys_get_temp_dir().'/image-editor-svg-test-'.bin2hex(random_bytes(6));
define('TENANT_RESOURCE_LOCATION',$directory);
require_once dirname(__DIR__).'/services/api/service.php';
$svg='<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 128 128"><defs><linearGradient id="a"><stop stop-color="#123456"/></linearGradient></defs><path d="M0 0L128 128" fill="url(#a)"/><text x="3" y="20">A &amp; B</text></svg>';
try {
    check(strpos(\image_editor\ImageEditorSvg::normalize("```svg\n".$svg."\n```"),'width="128"')!==false,'Fenced SVG and viewBox sizing');
    foreach (array('<script>alert(1)</script>','<foreignObject/>','<image href="https://example.com/a.png"/>','<use href="#a"/>','<animate attributeName="x"/>','<rect onclick="alert(1)"/>','<rect fill="url(https://example.com/a)"/>','<rect style="fill:u\\72l(https://example.com/a)"/>','<rect style="animation:spin 1s"/>') as $bad) rejected('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10">'.$bad.'</svg>');
    rejected('<!DOCTYPE svg [<!ENTITY x SYSTEM "file:///test">]><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10">&x;</svg>');
    rejected('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 8192 8192"/>');
    rejected('not xml');
    $local='<svg viewBox="0 0 10 10"><defs><g id="part"><rect width="3" height="3"/></g></defs><use href="#part" x="2"/><text data-ocr="https://example.test/">Hello</text></svg>';
    $clean=\image_editor\ImageEditorSvg::normalize("Here is your SVG:\n".$local."\nDone.");
    check(strpos($clean,'xmlns="http://www.w3.org/2000/svg"')!==false && strpos($clean,'data-ocr')===false && strpos($clean,'href="#part"')!==false,'Complete SVG extraction, namespace and local references');
    rejected('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><g id="a"><use href="#a"/></g></svg>');
    rejected('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><use href="https://example.test/a.svg#x"/></svg>');
    rejected('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><path');
    rejected('</text><g id="fragment"/></svg>');
    rejected('<svg xmlns="https://evil.test" viewBox="0 0 10 10"/>');
    $bomb='<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><defs><g id="n0"><rect width="1" height="1"/></g>';
    for($i=1;$i<16;$i++) $bomb.='<g id="n'.$i.'"><use href="#n'.($i-1).'"/><use href="#n'.($i-1).'"/></g>';
    rejected($bomb.'</defs><use href="#n15"/></svg>');
    $api=new \image_editor\ApiService();$res=new Response();
    check(!$api->getSvgConfiguration(new Request(),$res)['configured'],'Default disabled');
    Auth::$group='web_user';
    check($api->postSaveSvgSettings(new Request(array('textAgentCode'=>'svg-text','imageAgentCode'=>'svg-image')),$res)===null,'Non-admin cannot map either mode');
    check($api->getSvgSettings(new Request(),$res)===null,'Non-admin cannot list agents');
    Auth::$group='sysadmin';
    $path=$directory.'/data/image-editor/settings.json';mkdir(dirname($path),0770,true);
    file_put_contents($path,json_encode(array('agentCode'=>'svg-image')));$legacy=file_get_contents($path);
    $migrated=$api->getSvgSettings(new Request(),$res)['settings'];
    check($migrated['textAgentCode']===''&&$migrated['imageAgentCode']==='svg-image'&&$migrated['defaultMode']==='image','Legacy vectorizer migrates to image mapping');
    check(file_get_contents($path)===$legacy,'Reading legacy mapping never rewrites it');
    $mapping=array('textAgentCode'=>'svg-text','imageAgentCode'=>'svg-image','defaultMode'=>'text');
    $saved=$api->postSaveSvgSettings(new Request($mapping),$res);
    check($saved['settings']['textAgentCode']==='svg-text'&&$saved['settings']['imageAgentCode']==='svg-image','Save both independent mappings');
    check((new \image_editor\ApiService())->getSvgSettings(new Request(),$res)['settings']['imageAgentCode']==='svg-image','Fresh service reloads image mapping');
    $config=$api->getSvgConfiguration(new Request(),$res);
    check($config['modes']['text']['configured']&&$config['modes']['image']['configured']&&$config['defaultMode']==='text','Both modes advertised with default');
    $before=file_get_contents($path);
    foreach(array(array('textAgentCode'=>'svg-image'),array('imageAgentCode'=>'svg-text'),array('imageAgentCode'=>'missing')) as $invalid) check($api->postSaveSvgSettings(new Request(array_merge($mapping,$invalid)),$res)===null&&file_get_contents($path)===$before,'Invalid mapping cannot replace saved settings');
    Profile::$id=8;
    check($api->postGenerateSvg(new Request(array('projectId'=>12,'mode'=>'text','prompt'=>'A mountain')),$res)===null&&AIAgent::$calls===0,'Ownership before generation');
    Profile::$id=7;AIAgent::$reply=$svg;
    $image='data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a9V8AAAAASUVORK5CYII=';
    $result=$api->postGenerateSvg(new Request(array('projectId'=>12,'mode'=>'text','prompt'=>'A mountain','reference'=>$image,'agentCode'=>'svg-image')),$res);
    check(isset($result['svg'])&&AIAgent::$lastAgent==='svg-text','Text mode uses server-mapped text agent');
    check(count(AIAgent::$options['content'])===1&&AIAgent::$options['content'][0]['type']==='text','Text mode does not transmit a retained reference image');
    check(AIAgent::$options['profile']['profileId']===7,'Server-owned profile');
    check(strpos(AIAgent::$options['content'][0]['text'],'Canvas:')===false&&strpos(AIAgent::$options['content'][0]['text'],'1280')===false&&!isset(AIAgent::$options['context']['imageSize']),'Text generation does not send the canvas or implicit size');
    $doc=new DOMDocument();$doc->loadXML($result['svg']);check($doc->documentElement->getAttribute('width')==='128'&&$doc->documentElement->getAttribute('height')==='128','Automatic text output retains model dimensions');
    $sized=$api->postGenerateSvg(new Request(array('projectId'=>12,'mode'=>'text','prompt'=>'A mountain','outputWidth'=>96,'outputHeight'=>64)),$res);
    check(isset($sized['svg'])&&strpos(AIAgent::$options['content'][0]['text'],'Output image size: 96 x 64 pixels.')!==false&&AIAgent::$options['context']['imageSize']['width']===96,'Explicit image size is sent independently of canvas');
    $doc->loadXML($sized['svg']);check($doc->documentElement->getAttribute('width')==='96'&&$doc->documentElement->getAttribute('height')==='64'&&$doc->documentElement->getAttribute('viewBox')==='0 0 128 128','Downloaded SVG uses requested image size while retaining vector coordinates');
    $calls=AIAgent::$calls;
    foreach(array(array('outputWidth'=>96),array('outputWidth'=>0,'outputHeight'=>64),array('outputWidth'=>1.5,'outputHeight'=>64),array('outputWidth'=>8193,'outputHeight'=>64),array('outputWidth'=>8192,'outputHeight'=>8192)) as $invalidSize) check($api->postGenerateSvg(new Request(array_merge(array('projectId'=>12,'mode'=>'text','prompt'=>'A mountain'),$invalidSize)),$res)===null&&AIAgent::$calls===$calls,'Invalid or incomplete image size is rejected before inference');

    $result=$api->postGenerateSvg(new Request(array('projectId'=>12,'mode'=>'image','reference'=>$image)),$res);
    check(isset($result['svg'])&&AIAgent::$lastAgent==='svg-image'&&AIAgent::$options['task']==='svg-vectorization','Image mode uses its separate vectorization agent');
    check(AIAgent::$options['content'][1]['width']===1&&AIAgent::$options['content'][1]['height']===1&&AIAgent::$options['context']['imageSize']===array('width'=>1,'height'=>1),'Image generation uses validated source dimensions');
    $doc->loadXML($result['svg']);check($doc->documentElement->getAttribute('width')==='1'&&$doc->documentElement->getAttribute('height')==='1','Default image output uses reference size rather than canvas');

    $calls=AIAgent::$calls;
    check($api->postGenerateSvg(new Request(array('projectId'=>12,'mode'=>'image')),$res)===null&&strpos($res->message,'reference image')!==false,'Image mode requires reference');
    check($api->postGenerateSvg(new Request(array('projectId'=>12,'mode'=>'text')),$res)===null&&strpos($res->message,'prompt')!==false,'Text mode requires prompt');
    $api->postGenerateSvg(new Request(array('projectId'=>12,'mode'=>'image','reference'=>'https://example.test/a.png')),$res);check(AIAgent::$calls===$calls,'Invalid references rejected before inference');
    AIAgent::$reply='<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><script/></svg>';
    check($api->postGenerateSvg(new Request(array('projectId'=>12,'mode'=>'text','prompt'=>'A mountain')),$res)===null,'Unsafe output blocked in text mode');
    AIAgent::$reply=$svg;AIAgent::$finish='length';
    check($api->postGenerateSvg(new Request(array('projectId'=>12,'mode'=>'image','reference'=>$image)),$res)===null&&strpos($res->message,'token limit')!==false,'Incomplete output has clear error');AIAgent::$finish='stop';
    AIAgent::$google=true;AIAgent::$finish='MAX_TOKENS';
    check($api->postGenerateSvg(new Request(array('projectId'=>12,'mode'=>'text','prompt'=>'A sales person')),$res)===null&&strpos($res->message,'2,048')!==false&&strpos($res->message,'Cost-calculator')!==false,'Gemini truncation explains the real saved limit instead of generic XML error');
    AIAgent::$google=false;AIAgent::$finish='stop';
    $api->postSaveSvgSettings(new Request(array_merge($mapping,array('imageAgentCode'=>'svg-vision'))),$res);
    $result=$api->postGenerateSvg(new Request(array('projectId'=>12,'mode'=>'image','prompt'=>'Make it blue','reference'=>$image)),$res);
    check(isset($result['svg'])&&AIAgent::$lastAgent==='svg-vision'&&AIAgent::$options['task']==='svg-generation'&&AIAgent::$options['content'][1]['type']==='image','Vision instruction agents receive image and prompt');
    check(strpos(AIAgent::$options['content'][0]['text'],'Output image size: 1 x 1 pixels.')!==false&&strpos(AIAgent::$options['content'][0]['text'],'Canvas:')===false,'Vision prompts describe source image size only');

    $api->postSaveSvgSettings(new Request(array('textAgentCode'=>'svg-text','imageAgentCode'=>'','defaultMode'=>'image')),$res);
    $config=$api->getSvgConfiguration(new Request(),$res);check($config['modes']['text']['configured']&&!$config['modes']['image']['configured']&&$config['defaultMode']==='text','Each mode can be disabled independently');
    $api->postSaveSvgSettings(new Request(array('textAgentCode'=>'','imageAgentCode'=>'','defaultMode'=>'text')),$res);
    check(!$api->getSvgConfiguration(new Request(),$res)['configured'],'Both modes can be disabled');
    echo "Image Editor SVG safety, mapping, authorization and multimodal contracts: OK\n";
} finally {
    if (is_file($directory.'/data/image-editor/settings.json')) unlink($directory.'/data/image-editor/settings.json');
    if (is_dir($directory.'/data/image-editor')) rmdir($directory.'/data/image-editor');
    if (is_dir($directory.'/data')) rmdir($directory.'/data');
    if (is_dir($directory)) rmdir($directory);
}
