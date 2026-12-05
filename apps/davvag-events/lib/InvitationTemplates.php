<?php
namespace davvag_events;
require_once __DIR__.'/CardDesign.php';
require_once __DIR__.'/CardBuilder.php';

/** App-owned, versioned presentation templates. No framework/schema changes. */
final class InvitationTemplates {
    // Typed canvas scenes are bounded separately and compiled by the server.
    // Allow room for their embedded images and SVG markup; raw HTML stays at 24 KB.
    const MAX_CANVAS_HTML=500000;
    public static function enrich($templates) {
        $names=['wedding'=>'Petal & promise','birthday'=>'A little celebration','business'=>'Good company','corporate'=>'Gather & inspire','ticketed'=>'The main event'];
        $occasions=array_column(AdminSettings::occasions(),null,'id');
        foreach($templates as &$t){
            $t['name']=$names[$t['occasion']]??$occasions[$t['occasion']]['label'];$t['custom']=false;$t['active']=$occasions[$t['occasion']]['active']??true;$t['priceCredits']=0;$t['thumbnail']='';
            $t['html']='<article class="card '.$t['occasion'].'"><div class="halo halo-a"></div><div class="halo halo-b"></div><div class="content"><p class="eyebrow">{{heading}}</p>{{cover}}<div class="ornament">{{icon}}</div><p class="recipient">{{recipient}}</p><h1>{{title}}</h1><p class="hosts">{{hosts}}</p><div class="rule"></div><p class="when">{{start}}</p><h2>{{venue}}</h2><p>{{address}}</p><p class="note">{{message}}</p></div></article>[participation][greeting][media]';
            $t['css']='*{box-sizing:border-box}body{margin:0;background:var(--background);color:var(--accent);font-family:var(--font)}.card{min-height:650px;position:relative;overflow:hidden;padding:48px 28px;text-align:center;display:grid;place-items:center;background:var(--background)}.content{position:relative;z-index:1;max-width:550px;animation:arrive 1.1s ease both}.eyebrow{font:600 12px/1.8 Arial,sans-serif;letter-spacing:.18em;text-transform:uppercase}.ornament{font-size:44px;margin:26px 0}h1{font:inherit;font-size:46px;line-height:1.12;margin:20px 0;overflow-wrap:anywhere}h2{font-size:21px;margin:14px 0}p{line-height:1.7;white-space:pre-line}.hosts{font-size:22px}.rule{width:48px;height:1px;margin:28px auto;background:currentColor}.when{font-weight:bold}.note{margin-top:28px;max-width:420px}.halo{position:absolute;width:280px;height:280px;border-radius:50%;border:1px solid currentColor;opacity:.13;animation:float 9s ease-in-out infinite alternate}.halo-a{left:-140px;top:-80px}.halo-b{right:-140px;bottom:-80px;animation-delay:-4s}.birthday .halo{border:22px dotted currentColor;opacity:.12}.business .halo{border-radius:24px;transform:rotate(30deg)}.corporate .halo{border-radius:0;border-width:20px;opacity:.07}.ticketed .content{border:1px dashed currentColor;border-radius:16px;padding:24px}.ticketed .ornament{animation:glow 2.5s ease-in-out infinite alternate}@keyframes arrive{from{opacity:0;transform:translateY(18px)}to{opacity:1;transform:translateY(0)}}@keyframes float{to{transform:translate(20px,25px) rotate(20deg)}}@keyframes glow{to{opacity:.35;transform:scale(1.15)}}';
        }unset($t);return $templates;
    }
    private static $testLibrary;
    public static function useTestLibrary($path){if(PHP_SAPI!=='cli'||!defined('DAVVAG_EVENTS_TESTING')||realpath(dirname($path))!==realpath(dirname(__DIR__).'/tests')||!preg_match('/^template-test-[a-f0-9]{32}\.json$/D',basename($path)))throw new \RuntimeException('Template test storage is restricted to isolated app tests.');self::$testLibrary=$path;}
    private static function path(){return self::$testLibrary??dirname(__DIR__).'/templates/library.json';}
    private static function read(){
        $path=self::path();if(!is_file($path))return [];
        $data=json_decode(file_get_contents($path),true);
        if(!is_array($data)||!isset($data['templates'])||!is_array($data['templates']))Support::fail('TEMPLATES','The invitation library is unavailable.',503);
        return $data['templates'];
    }
    private static function records() {
        $rows=self::read();$owners=[];$first=[];
        foreach($rows as $row)if(!isset($first[$row['id']])||$row['version']<$first[$row['id']]){$first[$row['id']]=$row['version'];$owners[$row['id']]=(string)($row['createdBy']??'');}
        foreach($rows as &$row){$row['createdBy']=$owners[$row['id']];$row['visibility']=$row['visibility']??'market';$row['privateOnly']=!empty($row['privateOnly']);if($row['privateOnly']){$row['visibility']='private';$row['priceCredits']=0;}}unset($row);
        return $rows;
    }
    private static function present($template,$actor=null) {
        $template['priceCredits']=(int)($template['priceCredits']??0);$template['thumbnail']=$template['thumbnail']??'';
        $template['visibility']=$template['visibility']??'market';$template['privateOnly']=!empty($template['privateOnly']);
        $template['ownedByMe']=is_array($actor)&&!empty($template['createdBy'])&&(string)$template['createdBy']===(string)$actor['id'];
        $template['inLibrary']=$template['ownedByMe'];unset($template['createdAt']);return $template;
    }
    public static function listing($actor=null) {
        $actor=is_array($actor)?$actor:null;$latest=[];
        foreach(self::records() as $t)if(!isset($latest[$t['id']])||$latest[$t['id']]['version']<$t['version'])$latest[$t['id']]=$t;
        $out=[];foreach(Domain::templates() as $t)if($t['active'])$out[]=self::present($t,$actor);
        foreach($latest as $t)if(($t['visibility']==='market'&&!empty($t['active']))||($actor&&(string)$t['createdBy']===(string)$actor['id']))$out[]=self::present($t,$actor);
        return $out;
    }
    private static function lookup($id,$version) {
        foreach(Domain::templates() as $t)if($t['id']===$id&&$t['version']===$version)return $t;
        foreach(self::records() as $t)if($t['id']===$id&&$t['version']===$version)return $t;
        return null;
    }
    public static function find($id,$version,$actor=null) {
        foreach(Domain::templates() as $t)if($t['id']===$id&&$t['version']===$version)return self::present($t,$actor);
        $latest=null;foreach(self::records() as $t)if($t['id']===$id&&(!$latest||$t['version']>$latest['version']))$latest=$t;
        if($latest&&!empty($latest['active'])&&($latest['visibility']==='market'||(is_array($actor)&&(string)$latest['createdBy']===(string)$actor['id']))){$t=self::lookup($id,$version);if($t)return self::present($t,$actor);}
        Support::fail('TEMPLATE','Choose an available invitation template again.',409);
    }
    /** Only snapshots from events owned by this actor can enter their editing library. */
    public static function used($actor) {
        $out=[];if(empty($actor['id']))return $out;
        for($offset=0;;$offset+=1000){
            $rows=Store::rows('davvag_events_events',[['column'=>'ownerProfile','operator'=>'=','value'=>(string)$actor['id']]],1000,$offset);
            foreach($rows as $row){
                $e=is_string($row->state)?json_decode($row->state,true):json_decode(json_encode($row->state),true);
                if(!is_array($e)||(string)($e['ownerProfile']??'')!==(string)$actor['id']||!empty($e['deletedAt']))continue;
                foreach(['published','draft'] as $key){$d=$e[$key]??[];$snapshot=$d['templateSnapshot']??null;if(!$snapshot||empty($snapshot['id'])||empty($snapshot['version']))continue;
                    $t=array_merge($snapshot,['occasion'=>$d['occasion']??'all','design'=>$d['design']??[],'heading'=>$d['heading']??'You are invited','message'=>$d['message']??'','custom'=>str_starts_with($snapshot['id'],'custom-'),'active'=>true,'priceCredits'=>0,'thumbnail'=>'','visibility'=>'private','privateOnly'=>true,'ownedByMe'=>false,'inLibrary'=>true]);
                    $out[$t['id'].':'.$t['version']]=$t;
                }
            }
            if(count($rows)<1000)break;
        }
        return $out;
    }
    public static function validate($in){
        $builder=null;
        if(isset($in['builder'])){
            $builder=CardBuilder::normalise($in['builder']);
            $builderDesign=CardDesign::normalise($in['design']??[]);
            $codes=[];foreach(['participation'=>'rsvp','greeting'=>'greetings','media'=>'media'] as $code=>$section)if(in_array($section,$builderDesign['sections'],true))$codes[]=$code;
            $compiled=CardBuilder::compile($builder,$codes);$in['html']=$compiled['html'];$in['css']=$compiled['css'];
        }
        $canvas=$builder&&$builder['version']===2;
        if($canvas&&mb_strlen($in['html'])>self::MAX_CANVAS_HTML)Support::fail('CARD_ART','This canvas is too large to save. Simplify the artwork or reduce image sizes.');
        $html=Support::text($in['html']??'',$canvas?self::MAX_CANVAS_HTML:24000,true);$css=Support::text($in['css']??'',16000);
        // Cards accept body markup and separate CSS. DOM validation is followed by a
        // no-script, no-network opaque-origin iframe at every rendering location.
        if(!$canvas){
        if(preg_match('/<\s*[!?]/',$html))Support::fail('TEMPLATE_HTML','Use card body elements without document declarations or comments.');
        $previous=libxml_use_internal_errors(true);$doc=new \DOMDocument('1.0','UTF-8');
        $ok=$doc->loadHTML('<?xml encoding="UTF-8"><html><body><div id="template-root">'.$html.'</div></body></html>',LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);libxml_clear_errors();libxml_use_internal_errors($previous);
        if(!$ok)Support::fail('TEMPLATE_HTML','The card HTML could not be read.');
        $allowed=['html','body','div','section','article','header','footer','main','span','p','h1','h2','h3','h4','h5','h6','strong','em','b','i','u','small','br','hr','ul','ol','li','dl','dt','dd','blockquote','figure','figcaption','table','thead','tbody','tr','th','td','time'];
        foreach($doc->getElementsByTagName('*') as $node){if(!in_array(strtolower($node->nodeName),$allowed,true))Support::fail('TEMPLATE_HTML','Use text and layout elements only. Scripts, embeds, forms and links are not supported in invitation cards.');foreach($node->attributes as $attr)if(!in_array(strtolower($attr->name),['class','id','title','aria-label','aria-hidden','role','colspan','rowspan'],true))Support::fail('TEMPLATE_HTML','Move styling into the CSS field. Event handlers and interactive attributes are not allowed.');}
        if(preg_match('~[<\\\\]|/\*|@import\b|url\s*\(|expression\s*\(|javascript\s*:|behavior\s*:|-moz-binding~i',$css))Support::fail('TEMPLATE_CSS','Use self-contained CSS without imports, external URLs or executable styles. CSS keyframe animations are supported.');
        }
        $tokens=['title','hosts','sender','recipient','heading','message','venue','address','start','end','rsvpDeadline','timezone','cover','icon'];
        preg_match_all('/\{\{\s*([^{}]+?)\s*\}\}/',$html,$matches);foreach($matches[1] as $token)if(!in_array($token,$tokens,true))Support::fail('TEMPLATE_TOKEN','Unknown placeholder: '.$token);
        $design=CardDesign::normalise($in['design']??[]);
        $price=Support::integer($in['priceCredits']??0,0,1000000);
        $result=['name'=>Support::text($in['name']??'',100,true),'occasion'=>Support::choice($in['occasion']??'all',array_merge(['all'],AdminSettings::occasionIds())),'heading'=>Support::text($in['heading']??'You are invited',240),'message'=>Support::text($in['message']??'',4000),'html'=>$html,'css'=>$css,'design'=>$design,'priceCredits'=>$price,'thumbnail'=>CardDesign::image($in['thumbnail']??''),'custom'=>true,'active'=>!empty($in['active'])];
        if($builder!==null)$result['builder']=$builder;return $result;
    }
    public static function save($actor,$in,$credits=null) {
        if(empty($actor['id']))Support::fail('AUTH_REQUIRED','Sign in to save your templates.',401);
        $next=self::validate($in);$id=$in['id']??null;
        if(($next['builder']['version']??0)===2){$saved=$id?self::lookup($id,(int)($in['version']??0)):null;if(!$saved||json_encode($saved['builder']??null)!==json_encode($next['builder']))HostAccess::requireFeature($actor['id'],'advanced_cards');}
        if($id!==null&&(!is_string($id)||!preg_match('/^custom-[a-f0-9]{32}$/D',$id)))Support::fail('TEMPLATE','Invalid custom template ID.');
        $path=self::path();$lock=fopen($path.'.lock','c');if(!$lock||!flock($lock,LOCK_EX))Support::fail('TEMPLATES','Could not lock the invitation library.',503);
        try{
            $all=self::records();$existing=null;$ids=[];
            foreach($all as $t){if((string)$t['createdBy']===(string)$actor['id'])$ids[$t['id']]=true;if($t['id']===$id&&(!$existing||$t['version']>$existing['version']))$existing=$t;}
            if($id!==null&&!$existing)Support::fail('TEMPLATE','Template not found.',404);
            if($existing&&(string)$existing['createdBy']!==(string)$actor['id'])Support::fail('FORBIDDEN','Save a private copy instead of changing another user\'s template.',403);
            $version=$existing['version']??0;
            if(isset($in['version'])&&(int)$in['version']!==$version)Support::fail('CONFLICT','This template changed. Reload it before saving.',409);
            if($id===null&&count($ids)>=40)Support::fail('TEMPLATES','Your library supports up to 40 custom templates.',409);
            $sourceId=$existing['sourceTemplateId']??($in['sourceTemplateId']??null);$sourceVersion=$existing['sourceTemplateVersion']??($in['sourceTemplateVersion']??null);
            $privateOnly=!empty($existing['privateOnly']);
            if($existing&&isset($in['sourceTemplateId'])&&$in['sourceTemplateId']!==($existing['sourceTemplateId']??null))Support::fail('TEMPLATE','A saved template\'s origin cannot be changed.');
            if(!$existing&&$sourceId!==null){
                $sourceId=Support::text($sourceId,80,true);$sourceVersion=Support::integer($sourceVersion??0,1,100000);
                $source=self::lookup($sourceId,$sourceVersion);$used=null;$own=$source&&(string)($source['createdBy']??'')===(string)$actor['id'];
                if(!$own){$used=self::used($actor)[$sourceId.':'.$sourceVersion]??null;}
                if(!$source&&!$used)Support::fail('TEMPLATE','The source template is unavailable.',409);
                $licensed=false;
                if(!$own&&!$used&&$source&&($source['visibility']??'market')==='market'&&!empty($source['active'])&&($source['priceCredits']??0)>0)$licensed=($credits??new TemplateCredits())->owns($actor['id'],$sourceId);
                if(!$own&&!$used&&!$licensed)Support::fail('FORBIDDEN','Edit only templates you created, used on your events, or purchased.',403);
                $privateOnly=!$own||!empty($source['privateOnly']);
            }
            $next['visibility']=$privateOnly?'private':Support::choice($in['visibility']??'private',['private','market']);
            $next['privateOnly']=$privateOnly;if($next['visibility']==='private')$next['priceCredits']=0;
            if($sourceId!==null){$next['sourceTemplateId']=$sourceId;$next['sourceTemplateVersion']=$sourceVersion;}
            $next['id']=$id??'custom-'.Support::id();$next['version']=$version+1;$next['createdBy']=(string)$actor['id'];$next['createdAt']=Support::now();$all[]=$next;
            $encoded=json_encode(['templates'=>$all],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);if(strlen($encoded)>16000000)Support::fail('TEMPLATES','The template library has reached its size limit.',409);
            $temp=$path.'.'.Support::id().'.tmp';if(file_put_contents($temp,$encoded,LOCK_EX)===false)Support::fail('TEMPLATES','The template library is not writable.',503);if(!rename($temp,$path)){@unlink($temp);Support::fail('TEMPLATES','Unable to commit this template version.',503);}return self::present($next,$actor);
        }finally{flock($lock,LOCK_UN);fclose($lock);}
    }
    public static function snapshot($template){return array_intersect_key($template,array_flip(['id','version','name','html','css','builder']));}
}
