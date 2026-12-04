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
    rejectArt('TEMPLATE_HTML',function(){InvitationTemplates::validate(['name'=>'Raw SVG','occasion'=>'all','html'=>'<svg><script>alert(1)</script></svg>']);});
    echo $checks.' free-canvas checks passed.'.PHP_EOL;
}finally{if(is_file($path))unlink($path);if(is_file($path.'.lock'))unlink($path.'.lock');}
