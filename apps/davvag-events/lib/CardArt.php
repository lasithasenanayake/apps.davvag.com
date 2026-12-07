<?php
namespace davvag_events;

/** Typed vector scenes. Imported markup is never stored or rendered as arbitrary HTML. */
final class CardArt {
    const TAGS=['g','text','rect','circle','ellipse','path','line','polyline','polygon','image','defs','linearGradient','radialGradient','stop','use'];
    const NUMERIC=['x','y','width','height','cx','cy','r','rx','ry','x1','y1','x2','y2','fx','fy','stroke-width','stroke-dashoffset','font-size','letter-spacing'];
    const PAINT=['fill','stroke','stop-color'];
    const ALPHA=['opacity','fill-opacity','stroke-opacity','stop-opacity'];
    public static function number($value,$min=-100000,$max=100000){if(!is_numeric($value)||!is_finite((float)$value)||(float)$value<$min||(float)$value>$max)Support::fail('CARD_ART','Enter a valid canvas measurement.');return round((float)$value,4);}
    public static function props($in,$tag){
        if(!is_array($in))Support::fail('CARD_ART','Use valid vector properties.');$out=[];
        foreach($in as $key=>$value){
            if(in_array($key,self::NUMERIC,true)){
                if(is_string($value)&&preg_match('/^(-?\d+(?:\.\d+)?)%$/D',$value,$m)){$out[$key]=self::number($m[1],-1000,1000).'%';continue;}
                $out[$key]=self::number($value,in_array($key,['width','height','r','rx','ry','stroke-width','font-size'],true)?0:-100000);continue;
            }
            if(in_array($key,self::PAINT,true)){
                if(!is_string($value)||!preg_match('/^(?:#[a-fA-F0-9]{6}|none|inherit|currentColor|url\(#art-[A-Za-z0-9_-]+\))$/D',$value))Support::fail('CARD_ART','Choose a solid colour or a local gradient.');$out[$key]=$value;continue;
            }
            if(in_array($key,self::ALPHA,true)){$out[$key]=self::number($value,0,1);continue;}
            if($key==='id'){if(!is_string($value)||!preg_match('/^art-[A-Za-z0-9_-]{1,100}$/D',$value))Support::fail('CARD_ART','Invalid artwork identifier.');$out[$key]=$value;continue;}
            if($key==='href'){
                if($tag==='image'){$out[$key]=CardDesign::image($value);if(!str_starts_with($out[$key],'data:image/'))Support::fail('CARD_ART','Embed a JPEG, PNG or WebP image.');}
                elseif($tag==='use'&&is_string($value)&&preg_match('/^#art-[A-Za-z0-9_-]{1,100}$/D',$value))$out[$key]=$value;
                else Support::fail('CARD_ART','Only local artwork references are supported.');continue;
            }
            if($key==='d'){if(!is_string($value)||strlen($value)>24000||!preg_match('/^[MmZzLlHhVvCcSsQqTtAaEe0-9.,+\s-]*$/D',$value))Support::fail('CARD_ART','Use valid vector path data.');$out[$key]=$value;continue;}
            if(in_array($key,['points','stroke-dasharray'],true)){if(!is_string($value)||strlen($value)>12000||!preg_match('/^(?:none|[0-9eE.,+\s-]+)$/D',$value))Support::fail('CARD_ART','Use valid vector measurements.');$out[$key]=$value;continue;}
            if($key==='transform'){if(!is_string($value)||strlen($value)>2000||!preg_match('/^(?:\s*(?:matrix|translate|scale|rotate|skewX|skewY)\([0-9eE.,+\s-]+\)\s*)*$/D',$value))Support::fail('CARD_ART','Use valid artwork transforms.');$out[$key]=$value;continue;}
            if($key==='font-family'){if(!is_string($value)||strlen($value)>150||!preg_match('/^[A-Za-z0-9\s,\x27"_-]+$/D',$value))Support::fail('CARD_ART','Choose a valid typeface.');$out[$key]=$value;continue;}
            $enums=['text-anchor'=>['start','middle','end'],'font-style'=>['normal','italic'],'font-weight'=>['normal','bold','100','200','300','400','500','600','700','800','900'],'stroke-linecap'=>['butt','round','square'],'stroke-linejoin'=>['miter','round','bevel'],'gradientUnits'=>['objectBoundingBox','userSpaceOnUse'],'spreadMethod'=>['pad','reflect','repeat'],'preserveAspectRatio'=>['none','xMidYMid meet','xMidYMid slice'],'fill-rule'=>['nonzero','evenodd']];
            if(isset($enums[$key])){$out[$key]=Support::choice((string)$value,$enums[$key]);continue;}
            if($key==='offset'){if(is_string($value)&&str_ends_with($value,'%'))$out[$key]=self::number(substr($value,0,-1),0,100).'%';else $out[$key]=self::number($value,0,1);continue;}
            Support::fail('CARD_ART','Unsupported vector property: '.$key);
        }
        return $out;
    }
    public static function textBox($value){
        if(!is_array($value))Support::fail('CARD_ART','Use valid text box settings.');
        foreach($value as $key=>$unused)if(!in_array($key,['width','height','wrap','overflow','verticalAlign'],true))Support::fail('CARD_ART','Unsupported text box setting.');
        if(isset($value['wrap'])&&!is_bool($value['wrap']))Support::fail('CARD_ART','Choose whether text wraps.');
        foreach(['overflow'=>['hidden','visible'],'verticalAlign'=>['top','middle','bottom']] as $key=>$allowed)if(isset($value[$key])&&!in_array($value[$key],$allowed,true))Support::fail('CARD_ART','Choose valid text box alignment and overflow.');
        return ['width'=>self::number($value['width']??800,1,10000),'height'=>self::number($value['height']??240,1,10000),'wrap'=>$value['wrap']??true,'overflow'=>Support::choice($value['overflow']??'hidden',['hidden','visible']),'verticalAlign'=>Support::choice($value['verticalAlign']??'top',['top','middle','bottom'])];
    }
    public static function normalise($input){
        if(!is_array($input)||($input['version']??null)!==2||!is_array($input['nodes']??null))Support::fail('CARD_ART','Use a valid free-canvas document.');
        $canvas=$input['canvas']??[];$background=$canvas['background']??'#fcf7ee';if(!is_string($background)||!preg_match('/^#[a-fA-F0-9]{6}$/D',$background))Support::fail('CARD_ART','Choose a canvas background colour.');
        $out=['version'=>2,'kind'=>Support::choice($input['kind']??'greeting',['invitation','greeting','blank']),'canvas'=>['width'=>Support::integer($canvas['width']??1200,200,4000),'height'=>Support::integer($canvas['height']??1500,200,4000),'background'=>$background,'title'=>Support::text($canvas['title']??'Greeting card',180),'description'=>Support::text($canvas['description']??'',2000)],'nodes'=>[]];
        $count=0;$ids=[];$svgIds=[];$imageBytes=0;
        $walk=function($rows,$depth=0)use(&$walk,&$count,&$ids,&$svgIds,&$imageBytes){
            if($depth>16||!is_array($rows))Support::fail('CARD_ART','Artwork is nested too deeply.');$nodes=[];
            foreach($rows as $row){
                if(!is_array($row)||++$count>500)Support::fail('CARD_ART','A canvas supports up to 500 vector layers.');
                $id=Support::text($row['id']??'',60,true);if(!preg_match('/^l-[a-f0-9-]+$/D',$id)||isset($ids[$id]))Support::fail('CARD_ART','Every layer needs a unique identifier.');$ids[$id]=true;
                $tag=Support::choice($row['tag']??'',self::TAGS);$props=self::props($row['props']??[],$tag);
                if(isset($props['id'])){if(isset($svgIds[$props['id']]))Support::fail('CARD_ART','Artwork identifiers must be unique.');$svgIds[$props['id']]=true;}
                if($tag==='image'){$imageBytes+=strlen($props['href']??'');if($imageBytes>350000)Support::fail('CARD_ART','Reduce image sizes to keep this card small enough to save.');}
                $m=$row['motion']??[];$motion=['x'=>self::number($m['x']??0,-10000,10000),'y'=>self::number($m['y']??0,-10000,10000),'rotation'=>self::number($m['rotation']??0,-3600,3600),'sx'=>self::number($m['sx']??1,0.02,50),'sy'=>self::number($m['sy']??1,0.02,50),'ox'=>self::number($m['ox']??0,-10000,10000),'oy'=>self::number($m['oy']??0,-10000,10000)];
                $nodes[]=['id'=>$id,'tag'=>$tag,'label'=>Support::text($row['label']??ucfirst($tag),80),'props'=>$props,'text'=>Support::text($row['text']??'',4000),'binding'=>Support::choice($row['binding']??'',array_merge([''],CardBuilder::FIELDS)),'leading'=>self::number($row['leading']??1.3,0.5,3),'locked'=>!empty($row['locked']),'hidden'=>!empty($row['hidden']),'motion'=>$motion,'children'=>$walk($row['children']??[],$depth+1)];
                if(isset($row['textBox'])){if($tag!=='text')Support::fail('CARD_ART','Text boxes belong to text layers.');$nodes[count($nodes)-1]['textBox']=self::textBox($row['textBox']);}
            }return $nodes;
        };
        $out['nodes']=$walk($input['nodes']);$all=[];$flatten=function($nodes)use(&$flatten,&$all){foreach($nodes as $n){if(isset($n['props']['id']))$all[$n['props']['id']]=$n;$flatten($n['children']);}};$flatten($out['nodes']);
        $expanded=0;$refs=function($nodes,$trail=[], $depth=0)use(&$refs,$all,&$expanded){
            if($depth>32)Support::fail('CARD_ART','Artwork references are nested too deeply.');
            foreach($nodes as $n){
                if(++$expanded>5000)Support::fail('CARD_ART','Artwork repeats too many referenced layers.');
                foreach(['fill','stroke'] as $key)if(preg_match('/^url\(#([^)]+)\)$/D',$n['props'][$key]??'',$m)&&(!isset($all[$m[1]])||!in_array($all[$m[1]]['tag'],['linearGradient','radialGradient'],true)))Support::fail('CARD_ART','A gradient reference is missing.');
                if($n['tag']==='use'){$ref=substr($n['props']['href']??'',1);if(!isset($all[$ref])||isset($trail[$ref]))Support::fail('CARD_ART','Artwork references must exist and cannot form a loop.');$next=$trail;$next[$ref]=true;$refs([$all[$ref]],$next,$depth+1);}
                $refs($n['children'],$trail,$depth+1);
            }
        };$refs($out['nodes']);if(strlen(json_encode($out))>350000)Support::fail('CARD_ART','This canvas is too large. Simplify paths or reduce image sizes.');return $out;
    }
    private static function escape($v){return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
    private static function literal($v){return str_replace(['{','}','[',']'],['&#123;','&#125;','&#91;','&#93;'],self::escape($v));}
    public static function motion($m){return 'translate('.$m['x'].' '.$m['y'].') translate('.$m['ox'].' '.$m['oy'].') rotate('.$m['rotation'].') scale('.$m['sx'].' '.$m['sy'].') translate('.(-$m['ox']).' '.(-$m['oy']).')';}
    private static function coordinate($value,$length){return is_string($value)&&str_ends_with($value,'%')?(float)$value*$length/100:(float)$value;}
    private static function renderTextBox($n,$style,$canvas){
        $p=$n['props'];$b=$n['textBox'];$anchor=$style['text-anchor']??'start';$size=self::coordinate($style['font-size']??40,40);
        $x=self::coordinate($p['x']??0,$canvas['width'])-($anchor==='middle'?$b['width']/2:($anchor==='end'?$b['width']:0));$y=self::coordinate($p['y']??0,$canvas['height'])-$size;
        $html='<foreignObject x="'.$x.'" y="'.$y.'" width="'.$b['width'].'" height="'.$b['height'].'" overflow="'.$b['overflow'].'" data-art-textbox="1" data-art-x="'.self::escape($p['x']??0).'" data-art-y="'.self::escape($p['y']??0).'" data-art-anchor="'.$anchor.'" data-art-wrap="'.($b['wrap']?'1':'0').'" data-art-overflow="'.$b['overflow'].'" data-art-valign="'.$b['verticalAlign'].'" data-art-leading="'.$n['leading'].'" data-art-binding="'.$n['binding'].'"';
        foreach($p as $key=>$value)if(!in_array($key,['x','y','width','height','text-anchor'],true))$html.=' '.$key.'="'.self::escape($value).'"';
        $justify=['top'=>'flex-start','middle'=>'center','bottom'=>'flex-end'][$b['verticalAlign']];$align=['start'=>'left','middle'=>'center','end'=>'right'][$anchor];
        $fill=$style['fill']??'currentColor';$color=$fill==='none'?'transparent':(preg_match('/^#[a-fA-F0-9]{6}$/D',$fill)?$fill:'inherit');
        $frame='width:100%;height:100%;box-sizing:border-box;display:flex;flex-direction:column;justify-content:'.$justify.';overflow:'.$b['overflow'].';';
        $textStyle='width:100%;box-sizing:border-box;flex-shrink:0;margin:0;color:'.$color.';font-family:'.($style['font-family']??'inherit').';font-size:'.$size.'px;font-weight:'.($style['font-weight']??'normal').';font-style:'.($style['font-style']??'normal').';letter-spacing:'.($style['letter-spacing']??0).'px;line-height:'.$n['leading'].';text-align:'.$align.';white-space:'.($b['wrap']?'pre-wrap':'pre').';overflow-wrap:'.($b['wrap']?'anywhere':'normal').';word-break:normal;';
        $text=$n['binding']?'{{'.$n['binding'].'}}':self::literal($n['text']);
        return $html.'><div xmlns="http://www.w3.org/1999/xhtml" style="'.self::escape($frame).'"><div style="'.self::escape($textStyle).'">'.$text.'</div></div></foreignObject>';
    }
    private static function render($nodes,$inDefs=false,$inherited=[],$canvas=[]){
        $html='';foreach($nodes as $n){$tag=$n['tag'];$definition=$inDefs||in_array($tag,['defs','linearGradient','radialGradient','stop'],true);$props=$n['props'];$style=array_replace($inherited,$props);
            if(!$definition){$html.='<g transform="'.self::motion($n['motion']).'"'.($n['hidden']?' display="none"':'').'>';}elseif($n['hidden'])continue;
            if($tag==='text'&&isset($n['textBox'])){$html.=self::renderTextBox($n,$style,$canvas).self::render($n['children'],$definition,$style,$canvas);if(!$definition)$html.='</g>';continue;}
            $html.='<'.$tag;foreach($props as $k=>$v)$html.=' '.$k.'="'.self::escape($v).'"';$html.='>';
            if($tag==='text'){
                $text=$n['binding']?'{{'.$n['binding'].'}}':$n['text'];$lines=explode("\n",$text);
                if(count($lines)===1)$html.=$n['binding']?$text:self::literal($text);
                else foreach($lines as $i=>$line)$html.='<tspan x="'.self::escape($props['x']??0).'" dy="'.($i?self::number(($props['font-size']??40)*$n['leading'],0):0).'">'.self::literal($line).'</tspan>';
            }
            $html.=self::render($n['children'],$definition,$style,$canvas).'</'.$tag.'>';if(!$definition)$html.='</g>';
        }return $html;
    }
    public static function compile($builder,$codes=[]){
        $c=$builder['canvas'];$html='<article class="art-card"><svg xmlns="http://www.w3.org/2000/svg" width="'.$c['width'].'" height="'.$c['height'].'" viewBox="0 0 '.$c['width'].' '.$c['height'].'" role="img" aria-label="'.self::literal($c['title']?:'Greeting card').'"><title>'.self::literal($c['title']).'</title><desc>'.self::literal($c['description']).'</desc><rect width="'.$c['width'].'" height="'.$c['height'].'" fill="'.$c['background'].'"></rect>'.self::render($builder['nodes'],false,[],$c).'</svg></article>';
        foreach($codes as $code)if(in_array($code,['participation','greeting','media'],true))$html.='['.$code.']';
        return ['html'=>$html,'css'=>'.art-card{margin:0 auto;background:var(--background);max-width:1200px}.art-card svg{display:block;width:100%;height:auto;font-family:var(--font)}'];
    }
}
