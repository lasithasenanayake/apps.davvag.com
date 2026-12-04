<?php
namespace davvag_events;
require_once __DIR__.'/CardArt.php';

/** Editable block documents compile to the same restricted HTML/CSS as other cards. */
final class CardBuilder {
    const FIELDS=['title','hosts','sender','recipient','heading','message','venue','address','start','end','rsvpDeadline','timezone'];
    public static function normalise($input) {
        if(is_array($input)&&($input['version']??null)===2)return CardArt::normalise($input);
        if(!is_array($input)||($input['version']??null)!==1||!isset($input['blocks'])||!is_array($input['blocks'])||count($input['blocks'])>32)Support::fail('CARD_BUILDER','Use a valid card document with up to 32 blocks.');
        $out=['version'=>1,'kind'=>Support::choice($input['kind']??'invitation',['invitation','greeting','blank']),'blocks'=>[]];$ids=[];
        foreach($input['blocks'] as $row){
            if(!is_array($row))Support::fail('CARD_BUILDER','Choose a valid card block.');
            $id=Support::text($row['id']??'',50,true);
            if(!preg_match('/^[a-zA-Z][a-zA-Z0-9-]*$/D',$id)||in_array($id,$ids,true))Support::fail('CARD_BUILDER','Each block must have a unique valid ID.');$ids[]=$id;
            $color=Support::text($row['color']??'',7);if($color!==''&&!preg_match('/^#[a-fA-F0-9]{6}$/D',$color))Support::fail('CARD_BUILDER','Choose a six digit block colour.');
            $out['blocks'][]=['id'=>$id,'type'=>Support::choice($row['type']??'text',['heading','text','cover','icon','divider','spacer']),
                'text'=>Support::text($row['text']??'',2000),'binding'=>Support::choice($row['binding']??'',array_merge([''],self::FIELDS)),
                'size'=>Support::integer($row['size']??20,10,120),'align'=>Support::choice($row['align']??'center',['left','center','right']),
                'weight'=>Support::choice($row['weight']??'normal',['normal','bold']),'color'=>$color,'spacing'=>Support::integer($row['spacing']??12,0,80)];
        }
        return $out;
    }
    private static function literal($text) {return str_replace(['{','}','[',']'],['&#123;','&#125;','&#91;','&#93;'],htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'));}
    public static function compile($builder,$codes=[]) {
        if(($builder['version']??1)===2)return CardArt::compile($builder,$codes);
        $html='<article class="vb-card"><div class="content">';
        $css='.vb-card{min-height:650px;padding:48px 28px;background:var(--background);color:var(--accent);font-family:var(--font);overflow-wrap:anywhere}.vb-card .content{max-width:620px;margin:auto}.vb-block{white-space:pre-wrap;line-height:1.5;margin:0}.vb-card hr{border:0;border-top:1px solid currentColor}.vb-card .card-cover{max-width:100%;height:auto}.vb-card .ornament{font-size:inherit}';
        foreach($builder['blocks'] as $i=>$b){
            $class='vb-block vb-b'.$i;$type=$b['type'];
            $text=$b['binding']!==''?'{{'.$b['binding'].'}}':self::literal($b['text']);
            if($type==='cover')$html.='<div class="'.$class.'">{{cover}}</div>';
            elseif($type==='icon')$html.='<div class="'.$class.' ornament">{{icon}}</div>';
            elseif($type==='divider')$html.='<hr class="'.$class.'">';
            elseif($type==='spacer')$html.='<div class="'.$class.'" aria-hidden="true"></div>';
            else {$tag=$type==='heading'?'h1':'p';$html.='<'.$tag.' class="'.$class.'">'.$text.'</'.$tag.'>';}
            $css.='.vb-card .vb-b'.$i.'{font-size:'.$b['size'].'px;text-align:'.$b['align'].';font-weight:'.$b['weight'].';color:'.($b['color']?:'var(--accent)').';margin:0 0 '.$b['spacing'].'px;'.($type==='spacer'?'height:'.$b['size'].'px;':'').'}';
        }
        $html.='</div></article>';foreach($codes as $code)if(in_array($code,['participation','greeting','media'],true))$html.='['.$code.']';
        return ['html'=>$html,'css'=>$css];
    }
}
