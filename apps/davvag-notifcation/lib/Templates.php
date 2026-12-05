<?php
namespace davvag_notification;

final class Templates {
    public static function validate($in): array {
        $t=['template'=>Support::code($in['template']??''),'version'=>Support::integer($in['version']??1,1,100000),'channel'=>Support::channel($in['channel']??'email'),'purpose'=>Support::code($in['purpose']??''),'language'=>Support::code($in['language']??'en'),'subject'=>Support::text($in['subject']??'',400),'html'=>Support::text($in['html']??'',50000),'text'=>Support::text($in['text']??'',10000),'schema'=>$in['schema']??[],'status'=>$in['status']??'draft','sender'=>Support::code($in['sender']??'default')];
        if(!in_array($t['status'],['draft','published','disabled'],true)||!is_array($t['schema'])||count($t['schema'])>40)Support::fail('invalid_template');
        foreach($t['schema'] as $name=>$field){Support::code($name);if(!is_array($field)||!in_array($field['type']??'', ['text','url'],true))Support::fail('invalid_placeholder_schema');Support::integer($field['max']??1000,1,10000);}
        if(preg_match('/[\r\n]/',$t['subject']))Support::fail('header_injection');
        self::html($t['html']);
        foreach(['subject','html','text'] as $part){$str=$t[$part];preg_match_all('/\{\{([A-Za-z0-9_-]+)\}\}/',$str,$m);foreach($m[1] as $name)if(!isset($t['schema'][$name]))Support::fail('undeclared_placeholder');$left=preg_replace('/\{\{[A-Za-z0-9_-]+\}\}/','',$str);if(str_contains($left,'{{')||str_contains($left,'}}'))Support::fail('malformed_placeholder');}
        if($t['channel']==='email'&&($t['subject']===''||$t['text']===''||$t['html']===''))Support::fail('email_parts_required');
        return $t;
    }
    private static function html($html): void {
        if(preg_match('/<!|<\?|&(?:colon|tab|newline);/i',$html))Support::fail('unsafe_html');
        $doc=new \DOMDocument();$previous=libxml_use_internal_errors(true);$doc->loadHTML('<?xml encoding="utf-8" ?><div>'.$html.'</div>',LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);libxml_clear_errors();libxml_use_internal_errors($previous);
        foreach($doc->getElementsByTagName('*') as $node){if(!in_array(strtolower($node->nodeName),['html','head','body','div','p','br','strong','em','b','i','ul','ol','li','h1','h2','h3','a','span','table','tbody','tr','td','th'],true))Support::fail('unsafe_html_tag');foreach($node->attributes as $attr){if(!in_array(strtolower($attr->name),['href','title'],true)||($attr->name==='href'&&$node->nodeName!=='a'))Support::fail('unsafe_html_attribute');if($attr->name==='href'){if(preg_match('/^\{\{[A-Za-z0-9_-]+\}\}$/D',$attr->value))continue;self::url($attr->value);}}}
        // Placeholders cannot construct tags or attributes. href must be one URL variable.
        if(preg_match('/<[^>]*\{\{[^>]*>/',$html)) {
            $safe=preg_replace('/href="\{\{[A-Za-z0-9_-]+\}\}"/','href="https://example.invalid"',$html);
            if(preg_match('/<[^>]*\{\{[^>]*>/',$safe))Support::fail('unsafe_placeholder_context');
        }
    }
    public static function url($url): string {
        $u=parse_url($url);$base=parse_url(Support::baseUrl());$allowed=array_filter(array_merge([$base['host']],explode(',',KeySetup::configuration('linkHosts','DAVVAG_NOTIFICATION_LINK_HOSTS'))));
        if(($u['scheme']??'')!=='https'||!in_array(strtolower($u['host']??''),array_map('strtolower',$allowed),true)||isset($u['user'])||isset($u['port'])||preg_match('/[\x00-\x20\x7F]/',$url))Support::fail('unapproved_url');return $url;
    }
    public static function render($template,$variables): array {
        $template=self::validate($template);if(!is_array($variables)||count($variables)>40||strlen(Support::json($variables))>50000)Support::fail('invalid_variables');$values=[];
        foreach($variables as $name=>$v)if(!isset($template['schema'][$name])||!is_string($v))Support::fail('undeclared_variable');
        foreach($template['schema'] as $name=>$spec){$v=Support::text($variables[$name]??'', $spec['max']??1000,($spec['required']??true)===true);if(($spec['type']??'text')==='url'&&$v!=='')$v=self::url($v);$values[$name]=$v;}
        $result=[];
        foreach(['subject','html','text'] as $part){$result[$part]=preg_replace_callback('/\{\{([A-Za-z0-9_-]+)\}\}/',function($m)use($part,$values,$template){$v=$values[$m[1]];if($part==='subject'&&preg_match('/[\r\n]/',$v))Support::fail('header_injection');if($part==='html')return htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');return $v;},$template[$part]);}
        if(strlen($result['subject'])>500||strlen($result['html'])>100000||strlen($result['text'])>12000)Support::fail('rendered_content_limit');self::html($result['html']);return $result;
    }
    public static function published($id,$channel,$purpose): array {
        $rows=Store::rows('templates',[Store::eq('template',$id),Store::eq('channel',$channel),Store::eq('purpose',$purpose),Store::eq('status','published')],1,0,[['column'=>'version','direction'=>'DESC']]);if(!$rows)Support::fail('published_template_required',409);return Support::decrypt($rows[0]['content']);
    }
    public static function save($in,$actor): array {
        $t=self::validate($in);$id=hash('sha256',$t['template'].'|'.$t['channel'].'|'.$t['language'].'|'.$t['version']);
        return Store::tx(function()use($id,$t,$actor){Policy::globalGate();$old=Store::get('templates',$id);if($old)Support::fail('immutable_template_version',409);if(count(Store::rows('templates',[Store::eq('template',$t['template'])],1000))>=1000)Support::fail('template_version_limit',409);Store::insert('templates',['id'=>$id,'template'=>$t['template'],'channel'=>$t['channel'],'purpose'=>$t['purpose'],'language'=>$t['language'],'version'=>$t['version'],'status'=>$t['status'],'content'=>Support::encrypt($t),'revision'=>1,'createdAt'=>time()]);Store::audit($actor,'template_version',$id,['status'=>$t['status']]);return ['id'=>$id,'version'=>$t['version']];});
    }
    public static function enabled($snapshot): bool {$id=hash('sha256',$snapshot['template'].'|'.$snapshot['channel'].'|'.$snapshot['language'].'|'.$snapshot['version']);return (Store::get('templates',$id)['status']??'')==='published';}
    public static function importLegacy($id,$purpose,$actor): array {
        $id=Support::code($id);$path=TENANT_RESOURCE_LOCATION.'/global/templetes/email/'.$id.'.tmp';if(!is_file($path))Support::fail('legacy_template_missing');$raw=file_get_contents($path);$parts=[];
        foreach(['subject','body'] as $p){if(!preg_match('/#'.$p.'\{(.*?)\}#'.$p.';/s',$raw,$m))Support::fail('malformed_legacy_delimiters');$parts[$p]=$m[1];}
        preg_match_all('/(?<![A-Za-z0-9._%+\-])@([A-Za-z][A-Za-z0-9_]*)/',$parts['subject'].$parts['body'],$m);$schema=[];foreach(array_unique($m[1]) as $name)$schema[$name]=['type'=>$name==='url'?'url':'text','max'=>4000,'required'=>true];
        $convert=fn($v)=>preg_replace('/(?<![A-Za-z0-9._%+\-])@([A-Za-z][A-Za-z0-9_]*)/','{{$1}}',$v);
        return self::save(['template'=>$id,'purpose'=>$purpose,'subject'=>$convert($parts['subject']),'html'=>$convert($parts['body']),'text'=>html_entity_decode(strip_tags($convert($parts['body'])),ENT_QUOTES,'UTF-8'),'schema'=>$schema,'status'=>'draft'],$actor);
    }
}
