<?php
if(PHP_SAPI!=='cli')exit;
define('DAVVAG_EVENTS_TESTING',true);
require dirname(__DIR__).'/lib/bootstrap.php';
use davvag_events\{CardBuilder,InvitationTemplates,Support,Fault};
$checks=0;
function checkBuilder($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks++;echo 'PASS '.$label.PHP_EOL;}
function rejectBuilder($code,$fn){try{$fn();}catch(Fault $e){checkBuilder($e->reason===$code,'Rejects '.$code);return;}throw new RuntimeException('Expected '.$code);}
$path=__DIR__.'/template-test-'.Support::id().'.json';InvitationTemplates::useTestLibrary($path);
$block=['id'=>'greeting-title','type'=>'heading','text'=>'Happy birthday!','binding'=>'','size'=>44,'align'=>'center','weight'=>'bold','color'=>'#663399','spacing'=>18];
$input=['name'=>'My greeting card','occasion'=>'all','active'=>true,'builder'=>['version'=>1,'kind'=>'greeting','blocks'=>[$block]],'design'=>['sections'=>[]],'html'=>'<script>untrusted client markup</script>','css'=>'@import "https://untrusted.example";'];
try{
    $saved=InvitationTemplates::save(['id'=>'101'],$input);
    checkBuilder(str_contains($saved['html'],'Happy birthday!')&&!str_contains($saved['html'],'<script>')&&!str_contains($saved['css'],'@import'),'Server compiles validated blocks instead of trusting client HTML/CSS');
    checkBuilder($saved['builder']['kind']==='greeting'&&!str_contains($saved['html'],'{{venue}}')&&!str_contains($saved['html'],'{{start}}'),'Greeting card saves without venue, dates or event fields');
    checkBuilder(!str_contains($saved['html'],'[participation]')&&!str_contains($saved['html'],'{{icon}}'),'Removed images, icons and guest sections are not reinserted');
    checkBuilder(InvitationTemplates::find($saved['id'],1,['id'=>'101'])['builder']===$saved['builder'],'Editable card document survives library save and reload');
    $snapshot=InvitationTemplates::snapshot($saved);checkBuilder($snapshot['builder']===$saved['builder'],'Invitation snapshot retains editable blocks for used-template copies');
    $next=$input;$next['id']=$saved['id'];$next['version']=1;$next['builder']['blocks'][0]['text']='A new message';$edited=InvitationTemplates::save(['id'=>'101'],$next);
    checkBuilder($edited['version']===2&&$snapshot['builder']['blocks'][0]['text']==='Happy birthday!','Editing does not mutate an existing published snapshot');
    $literal=$input;$literal['builder']['blocks'][0]['text']='<script>alert(1)</script> {{venue}} [media]';$literal=InvitationTemplates::validate($literal);
    checkBuilder(str_contains($literal['html'],'&lt;script&gt;')&&str_contains($literal['html'],'&#123;&#123;venue&#125;&#125;')&&!str_contains($literal['html'],'[media]'),'User text remains literal and cannot inject HTML, placeholders or activities');
    $event=$input;$event['builder']['kind']='invitation';$event['builder']['blocks'][0]['binding']='venue';$event['design']['sections']=['rsvp','greetings'];$event=InvitationTemplates::validate($event);
    checkBuilder(str_contains($event['html'],'{{venue}}')&&str_ends_with($event['html'],'[participation][greeting]'),'Explicit event bindings and selected activities compile');
    $empty=$input;$empty['builder']['kind']='blank';$empty['builder']['blocks']=[];checkBuilder(InvitationTemplates::validate($empty)['builder']['blocks']===[],'Blank cards can be saved without compulsory content');
    foreach(['type'=>'script','binding'=>'secret','size'=>121,'spacing'=>-1,'align'=>'url(evil)','color'=>'red;xx','id'=>'x" onclick="bad'] as $key=>$value){$bad=$input;$bad['builder']['blocks'][0][$key]=$value;rejectBuilder(in_array($key,['size','spacing'],true)?'VALIDATION':($key==='id'||$key==='color'?'CARD_BUILDER':'VALIDATION'),function()use($bad){InvitationTemplates::validate($bad);});}
    $bad=$input;$bad['builder']['blocks'][]=$block;rejectBuilder('CARD_BUILDER',function()use($bad){InvitationTemplates::validate($bad);});
    $bad=$input;$bad['builder']['blocks']=array_fill(0,33,$block);rejectBuilder('CARD_BUILDER',function()use($bad){InvitationTemplates::validate($bad);});
    $bad=$input;$bad['builder']['version']=3;rejectBuilder('CARD_BUILDER',function()use($bad){InvitationTemplates::validate($bad);});
    $legacy=InvitationTemplates::validate(['name'=>'Legacy','occasion'=>'all','html'=>'<p>Existing HTML</p>','css'=>'p{color:var(--accent)}']);checkBuilder(!isset($legacy['builder'])&&$legacy['html']==='<p>Existing HTML</p>','Existing custom HTML remains unchanged without a visual document');
    echo $checks.' card builder checks passed.'.PHP_EOL;
}finally{if(is_file($path))unlink($path);if(is_file($path.'.lock'))unlink($path.'.lock');}
