<?php
define('DAVVAG_EVENTS_TESTING',true);
if(!defined('TENANT_RESOURCE_LOCATION'))define('TENANT_RESOURCE_LOCATION',dirname(__DIR__,3));
require dirname(__DIR__).'/lib/bootstrap.php';
use davvag_events\{InvitationTemplates,Support,CardDesign,Domain,TemplateCredits,Fault};
$checks=0;
function okDesign($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks++;echo 'PASS '.$label.PHP_EOL;}
function rejectsDesign($code,$fn){try{$fn();}catch(Fault $e){okDesign($e->reason===$code,$code.' rejected');return;}throw new RuntimeException('Expected '.$code);}
class DesignerLedgerFixture {
    public $balance=100,$calls=0,$keys=[],$last;
    public function database(){return $this;}
    public function summary($id){return (object)['availableBalance'=>$this->balance];}
    public function one($sql,$types,$params){return isset($this->keys['event-template:'.$params[4].':'.$params[3]])?(object)['id'=>1]:null;}
    public function debit($profile,$amount,$context){$this->last=$context;if(isset($this->keys[$context['idempotencyKey']]))return;if($amount>$this->balance)throw new RuntimeException('Insufficient balance');$this->calls++;$this->balance-=$amount;$this->keys[$context['idempotencyKey']]=true;}
}
$path=__DIR__.'/template-test-'.Support::id().'.json';InvitationTemplates::useTestLibrary($path);
try{
    $base=Domain::templates()[0];$base['visibility']='market';$base['name']='Visual fixture';$base['priceCredits']=25;$base['html'].='[participation][greeting][media]';unset($base['id'],$base['version']);
    $image='data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jN1sAAAAASUVORK5CYII=';
    okDesign(CardDesign::image($image)===$image,'raster image accepted');
    foreach(['data:image/svg+xml;base64,PHN2Zy8+','https://example.org/image.png','assets/davvag-events/../private.png','data:image/png;base64,PHNjcmlwdD4='] as $bad)rejectsDesign('IMAGE',function()use($bad){CardDesign::image($bad);});
    foreach(['icon'=>'evil','animation'=>'eval','layout'=>'external'] as $key=>$value)rejectsDesign('VALIDATION',function()use($key,$value){CardDesign::normalise([$key=>$value]);});
    $base['thumbnail']=$image;
    $base['design']=CardDesign::normalise(['backgroundImage'=>$image,'cover'=>$image,'iconImage'=>$image,'icon'=>'heart','animation'=>'pulse','layout'=>'frame']);
    $t=InvitationTemplates::save(['id'=>'1','admin'=>true],$base);
    okDesign($t['priceCredits']===25&&$t['design']['cover']===$image,'price and replaceable images persist');
    okDesign($t['thumbnail']===$image&&$t['design']['backgroundImage']===$image,'thumbnail and background image persist separately');
    okDesign(!array_key_exists('thumbnail',InvitationTemplates::snapshot($t)),'catalogue thumbnail is not copied into invitation snapshots');
    foreach(['thumbnail','backgroundImage'] as $key)rejectsDesign('IMAGE',function()use($base,$key){$bad=$base;if($key==='thumbnail')$bad[$key]='data:image/svg+xml;base64,PHN2Zy8+';else $bad['design'][$key]='https://example.org/x.png';InvitationTemplates::validate($bad);});
    okDesign(CardDesign::shortcodes($t['html'])===['rsvp','greetings','media'],'shortcodes map to real guest activities in order');
    $ledger=new DesignerLedgerFixture();$credit=new TemplateCredits($ledger);$actor=['id'=>'101'];$in=['templateId'=>$t['id'],'templateVersion'=>1,'priceCredits'=>0];
    rejectsDesign('TEMPLATE_LOCKED',function()use($actor,$in,$credit){TemplateCredits::assertSelection($actor,$in,null,$credit);});
    rejectsDesign('PRICE_CHANGED',function()use($credit,$actor,$in){$credit->unlock($actor,$in);});okDesign($ledger->calls===0,'changed quote never charges');
    $in['priceCredits']=25;$r=$credit->unlock($actor,$in);okDesign(!$r['alreadyUnlocked']&&$ledger->balance===75,'paid template debits the existing credit service');
    $credit->unlock($actor,$in);okDesign($ledger->calls===1,'retry never charges twice');
    okDesign($ledger->last['actorProfileId']===101&&$ledger->last['sourceApp']==='davvag-events','credit identity and source come from server');
    TemplateCredits::assertSelection($actor,$in,null,$credit);okDesign(true,'purchased design can be selected');
    rejectsDesign('TEMPLATE_LOCKED',function()use($in,$credit){TemplateCredits::assertSelection(['id'=>'202'],$in,null,$credit);});
    $e=Domain::create(['occasion'=>'wedding','title'=>'Fixture'],'101');Domain::edit($e,['templateId'=>$t['id'],'templateVersion'=>1,'design'=>$t['design']]);
    okDesign($e['draft']['design']['backgroundImage']===$image,'event draft retains its chosen background image');
    okDesign(array_slice($e['draft']['design']['sections'],0,3)===['rsvp','greetings','media'],'saved invitation orders live shortcode sections');
    rejectsDesign('FORBIDDEN',function()use($in,$e,$credit){TemplateCredits::assertSelection(['id'=>'202'],$in,$e,$credit);});
    $edit=$base;$edit['id']=$t['id'];$edit['version']=1;$edit['priceCredits']=50;InvitationTemplates::save(['id'=>'1','admin'=>true],$edit);
    rejectsDesign('PRICE_CHANGED',function()use($in,$credit){$credit->unlock(['id'=>'202'],$in);});okDesign($ledger->calls===1,'superseded version cannot buy an old quote');
    $legacy=json_decode(file_get_contents($path),true);foreach($legacy['templates'] as &$row)unset($row['thumbnail']);unset($row);file_put_contents($path,json_encode($legacy));
    $listed=array_values(array_filter(InvitationTemplates::listing(),function($row)use($t){return $row['id']===$t['id'];}));
    okDesign(array_key_exists('thumbnail',$listed[0])&&$listed[0]['thumbnail']==='','legacy templates expose an empty thumbnail fallback');
    okDesign($listed[0]['design']['backgroundImage']===$image,'catalogue fallback preserves saved design images');
    echo $checks.' template designer checks passed.'.PHP_EOL;
}finally{if(is_file($path))unlink($path);if(is_file($path.'.lock'))unlink($path.'.lock');}
