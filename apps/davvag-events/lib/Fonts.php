<?php
namespace davvag_events;

/** Bounded, embedded fonts; shared catalogues contain metadata, never font bytes. */
final class Fonts {
    const MAX_BYTES=262144;
    const MAX_DECODED=4194304;
    private static function invalid(){Support::fail('FONT','Choose a valid TTF, OTF, WOFF or WOFF2 font up to 256 KB.');}
    private static function u16($s,$at){if($at+2>strlen($s))self::invalid();return unpack('n',substr($s,$at,2))[1];}
    private static function u32($s,$at){if($at+4>strlen($s))self::invalid();return unpack('N',substr($s,$at,4))[1];}
    private static function range($offset,$size,$length,$minimum=0){if($offset<$minimum||$size<0||$offset>$length||$size>$length-$offset)self::invalid();}
    private static function base128($s,&$at){$value=0;for($i=0;$i<5;$i++){if($at>=strlen($s))self::invalid();$b=ord($s[$at++]);if(($i===0&&$b===128)||($value&0xfe000000))self::invalid();$value=($value<<7)|($b&127);if(!($b&128))return $value;}self::invalid();}
    private static function tables($tags,$flavor){
        foreach(['cmap','head','hhea','hmtx','maxp','name','OS/2','post'] as $tag)if(!in_array($tag,$tags,true))self::invalid();
        if($flavor==='OTTO'){if(!in_array('CFF ',$tags,true)&&!in_array('CFF2',$tags,true))self::invalid();}
        elseif(!in_array('glyf',$tags,true)||!in_array('loca',$tags,true))self::invalid();
    }
    private static function inspect($s,$format){
        $length=strlen($s);if($length<48||$length>self::MAX_BYTES)self::invalid();$magic=substr($s,0,4);$tags=[];$ranges=[];
        if($format==='ttf'||$format==='otf'){
            if(($format==='ttf'&&$magic!=="\x00\x01\x00\x00")||($format==='otf'&&$magic!=='OTTO'))self::invalid();
            $count=self::u16($s,4);$directory=12+16*$count;if($count<1||$count>128||$directory>$length)self::invalid();
            for($i=0;$i<$count;$i++){$p=12+16*$i;$tag=substr($s,$p,4);$offset=self::u32($s,$p+8);$size=self::u32($s,$p+12);self::range($offset,$size,$length,$directory);if($offset%4!==0)self::invalid();$tags[]=$tag;if($size)$ranges[]=[$offset,$offset+$size];if($tag==='head'&&($size<54||self::u32($s,$offset+12)!==0x5f0f3cf5))self::invalid();}
            $flavor=$magic;
        }else{
            if($magic!==($format==='woff'?'wOFF':'wOF2')||self::u32($s,8)!==$length||self::u16($s,14)!==0)self::invalid();
            $flavor=substr($s,4,4);if(!in_array($flavor,["\x00\x01\x00\x00",'OTTO'],true))self::invalid();
            $count=self::u16($s,12);$decoded=self::u32($s,16);if($count<1||$count>128||$decoded<12+16*$count||$decoded>self::MAX_DECODED)self::invalid();
            if($format==='woff'){
                $directory=44+20*$count;if($directory>$length)self::invalid();$total=12+16*$count;
                for($i=0;$i<$count;$i++){$p=44+20*$i;$tags[]=substr($s,$p,4);$offset=self::u32($s,$p+4);$compressed=self::u32($s,$p+8);$original=self::u32($s,$p+12);if($offset%4||$compressed>$original||$original>self::MAX_DECODED)self::invalid();self::range($offset,$compressed,$length,$directory);if($compressed)$ranges[]=[$offset,$offset+$compressed];$total+=($original+3)&~3;}
                if($total!==$decoded)self::invalid();$meta=24;$priv=36;
            }else{
                $known=['cmap','head','hhea','hmtx','maxp','name','OS/2','post','cvt ','fpgm','glyf','loca','prep','CFF ','VORG','EBDT','EBLC','gasp','hdmx','kern','LTSH','PCLT','VDMX','vhea','vmtx','BASE','GDEF','GPOS','GSUB','EBSC','JSTF','MATH','CBDT','CBLC','COLR','CPAL','SVG ','sbix','acnt','avar','bdat','bloc','bsln','cvar','fdsc','feat','fmtx','fvar','gvar','hsty','just','lcar','mort','morx','opbd','prop','trak','Zapf','Silf','Glat','Gloc','Feat','Sill'];$at=48;$total=0;
                for($i=0;$i<$count;$i++){
                    if($at>=$length)self::invalid();$flags=ord($s[$at++]);$index=$flags&63;$transform=$flags>>6;
                    if($index===63){self::range($at,4,$length);$tag=substr($s,$at,4);$at+=4;}else $tag=$known[$index];$tags[]=$tag;
                    $original=self::base128($s,$at);$glyf=in_array($tag,['glyf','loca'],true);
                    if(($glyf&&!in_array($transform,[0,3],true))||(!$glyf&&$transform!==0&& !($tag==='hmtx'&&$transform===1)))self::invalid();
                    $transformed=$glyf?$transform===0:$transform!==0;$size=$transformed?self::base128($s,$at):$original;
                    if($original>self::MAX_DECODED||$size>self::MAX_DECODED||($tag==='loca'&&$transformed&&$size!==0))self::invalid();$total+=$size;
                }
                if($total>self::MAX_DECODED)self::invalid();$compressed=self::u32($s,20);if($compressed<1)self::invalid();self::range($at,$compressed,$length);$ranges[]=[$at,$at+$compressed];$directory=$at;$meta=28;$priv=40;
            }
            foreach([$meta,$priv] as $p){$offset=self::u32($s,$p);$size=self::u32($s,$p+4);if(($offset===0)!==($size===0))self::invalid();if($size){self::range($offset,$size,$length,$directory);$ranges[]=[$offset,$offset+$size];}}
            if(self::u32($s,$meta+8)>self::MAX_DECODED)self::invalid();
        }
        if(count(array_unique($tags))!==count($tags))self::invalid();foreach($tags as $tag)if(!preg_match('/^[\x20-\x7e]{4}$/D',$tag))self::invalid();
        usort($ranges,function($a,$b){return $a[0]<=>$b[0];});for($i=1;$i<count($ranges);$i++)if($ranges[$i][0]<$ranges[$i-1][1])self::invalid();
        self::tables($tags,$flavor);
    }
    public static function normalise($in){
        if(!is_array($in))self::invalid();$name=Support::text($in['name']??'',80,true);$data=$in['data']??null;
        if(!is_string($data)||strlen($data)>349600||!preg_match('~^data:font/(ttf|otf|woff|woff2);base64,([A-Za-z0-9+/]+={0,2})$~D',$data,$m))self::invalid();
        $bytes=base64_decode($m[2],true);if($bytes===false||base64_encode($bytes)!==$m[2])self::invalid();self::inspect($bytes,$m[1]);
        $id=$in['systemId']??'';if(!is_string($id)||($id!==''&&!preg_match('/^font-[a-f0-9]{32}$/D',$id)))self::invalid();
        return ['name'=>$name,'data'=>$data,'format'=>$m[1],'bytes'=>strlen($bytes),'family'=>'dv-'.substr(hash('sha256',$bytes),0,24),'systemId'=>$id];
    }
    public static function catalogue($record=null,$includeDisabled=false){$record=$record??AdminSettings::record();return array_values(array_filter($record['state']['fonts']??[],function($f)use($includeDisabled){return $includeDisabled||!empty($f['active']);}));}
    public static function get($id){
        $user=Identity::user();$id=Support::text($id,50,true);$found=null;
        foreach(self::catalogue(null,($user->group??'')==='sysadmin') as $font)if($font['id']===$id)$found=$font;
        if(!$found)Support::fail('FONT_NOT_FOUND','This system font is unavailable. Choose another font.',404);
        $record=Store::connection('__events_system_'.$id);$font=self::normalise($record['state']['font']??null);$font['name']=$found['name'];$font['systemId']=$id;return $font;
    }
    public static function updateSystem(&$record,$in){
        AdminSettings::authorize();$action=Support::choice($in['action']??'upload',['upload','toggle']);$fonts=$record['state']['fonts']??[];
        if($action==='toggle'){
            $id=Support::text($in['fontId']??'',50,true);$found=false;
            if(!isset($in['active'])||!is_bool($in['active']))Support::fail('FONT','Choose whether this font is available.');
            foreach($fonts as &$font)if($font['id']===$id){$font['active']=$in['active'];$found=true;}unset($font);
            if(!$found)Support::fail('FONT_NOT_FOUND','System font not found.',404);
        }else{
            if(count($fonts)>=100)Support::fail('FONT_LIMIT','The system library supports up to 100 fonts.');$asset=self::normalise($in['font']??null);
            foreach($fonts as $font)if(mb_strtolower($font['name'])===mb_strtolower($asset['name']))Support::fail('FONT_NAME','A system font with this name already exists.');
            $id='font-'.substr(hash('sha256',$asset['name'].'|'.$asset['data']),0,32);$asset['systemId']=$id;$stored=Store::connection('__events_system_'.$id);
            if((int)$stored['revision']===0){$stored['state']=['font'=>$asset];Store::saveConnection($stored);}
            $fonts[]=['id'=>$id,'name'=>$asset['name'],'format'=>$asset['format'],'bytes'=>$asset['bytes'],'active'=>true];
        }
        $record['state']['fonts']=$fonts;
    }
}
