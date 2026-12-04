<?php
namespace davvag_events;
require_once __DIR__.'/Fonts.php';

/** Shared validation for the visual designer and host customisation. */
final class CardDesign {
    const ICONS=['sparkle','heart','flower','star','gift','music'];
    const SECTIONS=['message','details','agenda','rsvp','seating','greetings','media','tickets'];
    public static function image($value) {
        if(!is_string($value)||strlen($value)>100000)Support::fail('IMAGE','Choose a JPEG, PNG or WebP image smaller than 75 KB.');
        if($value==='')return '';
        if(preg_match('~^assets/davvag-events/(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]+\.(png|jpe?g|webp)$~D',$value))return $value;
        if(!preg_match('~^data:(image/(?:png|jpeg|webp));base64,([A-Za-z0-9+/=]+)$~D',$value,$m))Support::fail('IMAGE','Use a JPEG, PNG or WebP image.');
        $bytes=base64_decode($m[2],true);$info=$bytes===false?false:@getimagesizefromstring($bytes);
        if(!$info||($info['mime']??'')!==$m[1]||$info[0]>2000||$info[1]>2000)Support::fail('IMAGE','The image is invalid or larger than 2000 pixels.');
        return $value;
    }
    public static function normalise($input,$base=[]) {
        if(!is_array($input))Support::fail('DESIGN','Choose valid card settings.');
        $d=array_merge(['accent'=>'#264b42','background'=>'#f4f9f6','font'=>'serif','cover'=>'','backgroundImage'=>'','iconImage'=>'','icon'=>'sparkle','animation'=>'float','layout'=>'classic','sections'=>self::SECTIONS],$base);
        foreach(['accent','background'] as $key)if(isset($input[$key])){
            if(!is_string($input[$key])||!preg_match('/^#[A-Fa-f0-9]{6}$/D',$input[$key]))Support::fail('DESIGN','Choose a valid six digit colour.');$d[$key]=$input[$key];
        }
        foreach(['font'=>['serif','sans','rounded','custom'],'icon'=>self::ICONS,'animation'=>['float','fade','pulse','none'],'layout'=>['classic','poster','frame']] as $key=>$values)if(isset($input[$key]))$d[$key]=Support::choice($input[$key],$values);
        if(array_key_exists('customFont',$input))$d['customFont']=$input['customFont']===null?null:Fonts::normalise($input['customFont']);
        elseif(!empty($d['customFont']))$d['customFont']=Fonts::normalise($d['customFont']);
        if($d['font']==='custom'&&empty($d['customFont']))Support::fail('FONT','Upload or select a font first.');
        foreach(['cover','backgroundImage','iconImage'] as $key)if(array_key_exists($key,$input))$d[$key]=self::image($input[$key]);
        if(isset($input['sections'])){
            $s=$input['sections'];if(!is_array($s)||count($s)>8||count(array_unique($s))!==count($s))Support::fail('DESIGN','Choose each section once.');
            foreach($s as $v)Support::choice($v,self::SECTIONS);$d['sections']=array_values($s);
        }
        return array_intersect_key($d,array_flip(['accent','background','font','customFont','cover','backgroundImage','iconImage','icon','animation','layout','sections']));
    }
    public static function shortcodes($html) {
        preg_match_all('/\[(media|greeting|participation)\]/',$html,$m);
        $map=['media'=>'media','greeting'=>'greetings','participation'=>'rsvp'];$out=[];
        foreach($m[1] as $code)if(!in_array($map[$code],$out,true))$out[]=$map[$code];return $out;
    }
}
