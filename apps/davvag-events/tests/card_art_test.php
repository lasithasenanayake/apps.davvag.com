<?php
if(PHP_SAPI!=='cli')exit;
define('DAVVAG_EVENTS_TESTING',true);
require dirname(__DIR__).'/lib/bootstrap.php';
use davvag_events\{CardArt,CardBuilder,InvitationTemplates,Support,Fault};
$checks=0;function checkArt($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks++;echo 'PASS '.$label.PHP_EOL;}
function rejectArt($code,$fn){try{$fn();}catch(Fault $f){checkArt($f->reason===$code,'Rejects '.$code);return;}throw new RuntimeException('Expected '.$code);}
$source=file_get_contents(dirname(__DIR__).'/components/event-style/card-art-presets.js');$scene=json_decode(substr($source,strlen('window.DavvagArtPresets='),-2),true)['season'];
$path=__DIR__.'/template-test-'.Support::id().'.json';InvitationTemplates::useTestLibrary($path);
function artNodes($nodes){$all=[];foreach($nodes as $n){$all[]=$n;$all=array_merge($all,artNodes($n['children']??[]));}return $all;}
try{
    $input=['name'=>'Peace and Light','occasion'=>'all','active'=>true,'builder'=>$scene,'design'=>['sections'=>[]],'html'=>'<script>ignored</script>','css'=>'@import "https://untrusted.example";'];
    $t=InvitationTemplates::save(['id'=>'101'],$input);$nodes=artNodes($t['builder']['nodes']);
    checkArt($t['builder']['version']===2&&$t['builder']['canvas']['width']===1200&&$t['builder']['canvas']['height']===1500,'Reference illustration saves as an editable 1200 by 1500 canvas');
    checkArt(str_contains($t['html'],'Merry Christmas')&&str_contains($t['html'],'Happy Hanukkah')&&str_contains($t['html'],'<linearGradient')&&str_contains($t['html'],'<radialGradient'),'Reference text, gradients and vector illustration survive server compilation');
    checkArt(!str_contains($t['html'],'<script>')&&!str_contains($t['css'],'@import'),'Client HTML/CSS is ignored when compiling typed vector scenes');
    checkArt(str_contains($t['html'],'<desc>')&&str_contains($t['html'],'Star of Bethlehem'),'Accessible artwork description is retained');
    checkArt(count(array_filter($nodes,function($n){return $n['tag']==='text';}))===8,'Reference text remains separate editable text layers');
    $snapshot=InvitationTemplates::snapshot($t);$edit=$input;$edit['id']=$t['id'];$edit['version']=1;$edit['builder']['canvas']['background']='#112233';$edit['builder']['nodes'][1]['motion']['x']=45;
    $next=InvitationTemplates::save(['id'=>'101'],$edit);checkArt($next['version']===2&&$snapshot['builder']['canvas']['background']==='#fcf7ee','Saved edits cannot mutate an existing invitation snapshot');
    checkArt((float)InvitationTemplates::find($next['id'],2,['id'=>'101'])['builder']['nodes'][1]['motion']['x']===45.0,'Layer transforms persist when a saved card is reopened');
    $minimal=['version'=>2,'kind'=>'greeting','canvas'=>['width'=>1200,'height'=>1500,'background'=>'#ffffff'],'nodes'=>[['id'=>'l-a','tag'=>'text','props'=>['x'=>600,'y'=>200,'fill'=>'#743d60','font-size'=>72,'font-family'=>'Georgia,serif'],'text'=>'<script>Literal</script> {{venue}} [media]','children'=>[]]]];
    $literal=InvitationTemplates::validate(['name'=>'Literal greeting','occasion'=>'all','builder'=>$minimal,'design'=>['sections'=>[]]]);
    checkArt(str_contains($literal['html'],'&lt;script&gt;')&&str_contains($literal['html'],'&#123;&#123;venue&#125;&#125;')&&!str_contains($literal['html'],'[media]'),'Literal layer text cannot inject HTML, placeholders or guest activities');
    $minimal['nodes'][0]['binding']='title';$bound=InvitationTemplates::validate(['name'=>'Bound card','occasion'=>'all','builder'=>$minimal,'design'=>['sections'=>['rsvp']]]);checkArt(str_contains($bound['html'],'{{title}}')&&str_ends_with($bound['html'],'[participation]'),'Explicit event bindings and guest activities remain supported');
    foreach([['tag','script'],['props',['onload'=>'alert(1)']],['props',['fill'=>'url(https://untrusted.example)']],['props',['font-family'=>'Georgia; color:red']],['props',['transform'=>'translate(0) javascript:evil']],['props',['href'=>'javascript:alert(1)']]] as [$key,$value]){
        $bad=$minimal;$bad['nodes'][0][$key]=$value;rejectArt($key==='tag'?'VALIDATION':'CARD_ART',function()use($bad){CardArt::normalise($bad);});
    }
    $bad=$minimal;$bad['nodes'][0]['tag']='image';$bad['nodes'][0]['props']=['href'=>'data:image/svg+xml;base64,PHN2Zz4='];rejectArt('IMAGE',function()use($bad){CardArt::normalise($bad);});
    $bad=$minimal;$bad['nodes'][0]['tag']='use';$bad['nodes'][0]['props']=['id'=>'art-self','href'=>'#art-self'];rejectArt('CARD_ART',function()use($bad){CardArt::normalise($bad);});
    $bad=$minimal;$bad['nodes'][0]['props']['fill']='url(#art-missing)';rejectArt('CARD_ART',function()use($bad){CardArt::normalise($bad);});
    $bad=$minimal;$bad['canvas']['width']=10000;rejectArt('VALIDATION',function()use($bad){CardArt::normalise($bad);});
    $bad=$minimal;$bad['nodes'][]=$bad['nodes'][0];rejectArt('CARD_ART',function()use($bad){CardArt::normalise($bad);});
    // Valid PNG with a large ancillary comment, representing a detailed embedded upload.
    $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/lS8AAAAASUVORK5CYII=');
    $comment='tEXt'."Comment\0".str_repeat('photo',13000);$png=substr($png,0,-12).pack('N',strlen($comment)-4).$comment.pack('N',crc32($comment)).substr($png,-12);$image='data:image/png;base64,'.base64_encode($png);
    $photos=$minimal;$photos['nodes'][0]['binding']='';$photos['nodes'][0]['props']['font-size']=42.375;
    foreach(['l-b','l-c'] as $id)$photos['nodes'][]=['id'=>$id,'tag'=>'image','props'=>['href'=>$image,'width'=>401.25,'height'=>299.75],'motion'=>['sx'=>1.845957946,'sy'=>1.984321567,'x'=>10.125,'y'=>250.375]];
    $photoInput=['name'=>'Resized photos and text','occasion'=>'all','active'=>true,'builder'=>$photos,'design'=>['sections'=>[]]];
    $photoTemplate=InvitationTemplates::save(['id'=>'101'],$photoInput);
    checkArt(strlen($photoTemplate['html'])>120000&&substr_count($photoTemplate['html'],$image)===2,'A valid multi-image canvas saves beyond the former generated HTML limit');
    $photoInput['id']=$photoTemplate['id'];$photoInput['version']=$photoTemplate['version'];$photoInput['builder']['nodes'][1]['motion']['sx']=0.825713;
    $photoEdit=InvitationTemplates::save(['id'=>'101'],$photoInput);$reopened=InvitationTemplates::find($photoEdit['id'],$photoEdit['version'],['id'=>'101']);
    checkArt($reopened['builder']['nodes'][1]['motion']['sx']===0.8257&&$reopened['builder']['nodes'][2]['motion']['sy']===1.9843&&$reopened['builder']['nodes'][0]['props']['font-size']===42.375,'Fractional resized images and typography survive saving and reopening at canvas precision');
    $bad=$photos;for($i=0;$i<3;$i++){$extra=$photos['nodes'][1];$extra['id']='l-d'.$i;$bad['nodes'][]=$extra;}rejectArt('CARD_ART',function()use($bad){CardArt::normalise($bad);});
    $bad=$photos;$bad['nodes'][1]['props']['href']=$image.str_repeat('A',20000);rejectArt('IMAGE',function()use($bad){CardArt::normalise($bad);});
    $expanded=$minimal;$expanded['nodes']=[];
    for($i=0;$i<5;$i++){$n=$minimal['nodes'][0];$n['id']='l-e'.$i;$n['binding']='';$n['text']='A'.str_repeat("\n",3998).'Z';$expanded['nodes'][]=$n;}
    try{InvitationTemplates::validate(['name'=>'Too many text lines','occasion'=>'all','builder'=>$expanded]);throw new RuntimeException('Expected compiled canvas size rejection');}catch(Fault $f){checkArt($f->reason==='CARD_ART'&&str_contains($f->getMessage(),'too large to save'),'Oversized generated canvases report an actionable canvas size error');}
    rejectArt('VALIDATION',function(){InvitationTemplates::validate(['name'=>'Oversized raw HTML','occasion'=>'all','html'=>'<p>'.str_repeat('A',24000).'</p>']);});
    rejectArt('TEMPLATE_HTML',function(){InvitationTemplates::validate(['name'=>'Raw SVG','occasion'=>'all','html'=>'<svg><script>alert(1)</script></svg>']);});
    $boxed=$minimal;$boxed['nodes'][0]['binding']='message';$boxed['nodes'][0]['props']=['x'=>600,'y'=>200,'font-size'=>42,'text-anchor'=>'middle','fill'=>'#743d60'];$boxed['nodes'][0]['textBox']=['width'=>960.5,'height'=>220.25,'wrap'=>true,'overflow'=>'hidden','verticalAlign'=>'middle'];
    $boxedTemplate=InvitationTemplates::save(['id'=>'101'],['name'=>'Fixed message box','occasion'=>'all','active'=>true,'builder'=>$boxed]);
    checkArt(str_contains($boxedTemplate['html'],'<foreignObject')&&str_contains($boxedTemplate['html'],'width="960.5"')&&str_contains($boxedTemplate['html'],'height="220.25"'),'Fixed text width and height are compiled by the server');
    checkArt(str_contains($boxedTemplate['html'],'{{message}}')&&str_contains($boxedTemplate['html'],'white-space:pre-wrap')&&str_contains($boxedTemplate['html'],'overflow-wrap:anywhere'),'Runtime message bindings remain inside a wrapping text box');
    checkArt(str_contains($boxedTemplate['html'],'overflow:hidden')&&str_contains($boxedTemplate['html'],'justify-content:center'),'Clipping and vertical alignment follow fixed box settings');
    $boxReopened=InvitationTemplates::find($boxedTemplate['id'],$boxedTemplate['version'],['id'=>'101']);checkArt($boxReopened['builder']['nodes'][0]['textBox']['width']===960.5&&$boxReopened['builder']['nodes'][0]['textBox']['height']===220.25,'Text box dimensions persist through saving and reopening');
    $boxed['nodes'][0]['binding']='';$boxed['nodes'][0]['text']='<script>Unsafe</script> {{venue}} [media]';$safeBox=CardArt::compile(CardArt::normalise($boxed));checkArt(!str_contains($safeBox['html'],'<script>')&&!str_contains($safeBox['html'],'{{venue}}')&&!str_contains($safeBox['html'],'[media]'),'Fixed text boxes preserve literal-text escaping and token isolation');
    $boxed['nodes'][0]['textBox']['wrap']=false;$boxed['nodes'][0]['textBox']['overflow']='visible';$unwrapped=CardArt::compile(CardArt::normalise($boxed));checkArt(str_contains($unwrapped['html'],'white-space:pre;')&&str_contains($unwrapped['html'],'overflow:visible'),'Wrapping and overflow can be controlled independently');
    unset($boxed['nodes'][0]['textBox']);$legacyBox=CardArt::compile(CardArt::normalise($boxed));checkArt(!str_contains($legacyBox['html'],'foreignObject')&&str_contains($legacyBox['html'],'<text '),'Existing text layers stay on the original SVG text path');
    foreach([['width',0],['height',-10],['width',10001],['wrap','true'],['overflow','scroll;position:fixed'],['verticalAlign','javascript:alert(1)']] as [$key,$value]){$bad=$minimal;$bad['nodes'][0]['textBox']=[$key=>$value];rejectArt('CARD_ART',function()use($bad){CardArt::normalise($bad);});}
    echo $checks.' free-canvas checks passed.'.PHP_EOL;
}finally{if(is_file($path))unlink($path);if(is_file($path.'.lock'))unlink($path.'.lock');}
