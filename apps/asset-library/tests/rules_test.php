<?php
require_once dirname(__DIR__,3).'/plugins/davvag-assets/Rules.php';
require_once dirname(__DIR__,3).'/plugins/davvag-assets/Svg.php';
require_once dirname(__DIR__,3).'/plugins/davvag-assets/Storage.php';
use davvag_assets\{Rules,Svg,Settings,S3};
$checks=0;
function check($condition,$label){global $checks;if(!$condition)throw new RuntimeException($label);$checks++;echo 'PASS '.$label.PHP_EOL;}
function rejects($call,$label){try{$call();}catch(Throwable $error){check(true,$label);return;}throw new RuntimeException('Expected rejection: '.$label);}
$metadata=['title'=>'Summer shapes','description'=>'Minimal geometric shapes for your next project.','catogory'=>'Illustrations','tags'=>'summer, Minimal, minimal','priceCredits'=>12];
check(json_decode(Rules::metadata($metadata)['tags_json'],true)===['summer','minimal'],'search tags are normalized and deduplicated');
foreach(['title','description','catogory','tags'] as $field){$bad=$metadata;$bad[$field]='';rejects(fn()=>Rules::metadata($bad),'publishing requires '.$field);}
foreach([-1,1.5,'01',true,1000000001] as $price){$bad=$metadata;$bad['priceCredits']=$price;rejects(fn()=>Rules::metadata($bad),'invalid credit price rejected');}
check(Rules::metadata(array_merge($metadata,['priceCredits'=>0]))['price_credits']===0,'free listings use zero credits');
$svg='<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 80"><defs><linearGradient id="a"><stop offset="0" stop-color="#abc"/></linearGradient></defs><rect width="100" height="80" fill="url(#a)"/></svg>';
$clean=Svg::inspect($svg);check($clean['width_px']===100&&$clean['height_px']===80&&str_contains($clean['bytes'],'linearGradient'),'static SVG gradients and viewBox are retained');
foreach([
    '<script>alert(1)</script>', '<foreignObject><div>HTML</div></foreignObject>', '<animate attributeName="href"/>',
    '<image href="https://example.invalid/x.png"/>', '<use href="//example.invalid/x.svg#a"/>',
    '<rect onclick="alert(1)"/>', '<rect style="fill:url(https://example.invalid/a)"/>',
    '<rect style="fill:u\\72l(https://example.invalid/a)"/>', '<rect style="fill:expression(alert(1))"/>',
    '<image href="data:image/svg+xml;base64,PHN2Zy8+"/>'
] as $bad)rejects(fn()=>Svg::inspect('<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100">'.$bad.'</svg>'),'active or externally linked SVG rejected');
rejects(fn()=>Svg::inspect('<!DOCTYPE svg [<!ENTITY a SYSTEM "file:///C:/Windows/win.ini">]><svg xmlns="http://www.w3.org/2000/svg" width="1" height="1">&a;</svg>'),'XML external entities rejected');
rejects(fn()=>Svg::inspect('<?xml-stylesheet href="https://example.invalid/style.css"?><svg xmlns="http://www.w3.org/2000/svg" width="2" height="2"/>'),'SVG external stylesheet processing instructions rejected');
rejects(fn()=>Svg::inspect('<svg xmlns="http://www.w3.org/2000/svg" width="9000" height="2"/>'),'oversized SVG dimensions rejected');
rejects(fn()=>Svg::inspect('<svg xmlns="http://www.w3.org/2000/svg" width="2" height="2"><g id="loop"><use href="#loop"/></g></svg>'),'recursive SVG symbol expansion rejected');
check(Svg::inspect('<svg xmlns="http://www.w3.org/2000/svg" width="2" height="2"><defs><path id="shape" d="M0 0L1 1"/></defs><use href="#shape"/></svg>')['extension']==='svg','local non-recursive SVG symbols are supported');
$png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jN1sAAAAASUVORK5CYII=');
check(Rules::raster($png)['mime_type']==='image/png','valid PNG image inspected');
check(Rules::preview('data:image/png;base64,'.base64_encode($png))===$png,'PNG preview validates as raster content');
rejects(fn()=>Rules::raster('<?php echo 1; ?>'),'executable content disguised as an image rejected');
rejects(fn()=>Rules::preview('data:image/png;base64,'.base64_encode('<svg/>')),'false PNG preview rejected');
check(Svg::inspect('<svg xmlns="http://www.w3.org/2000/svg" width="2" height="2"><image href="data:image/png;base64,'.base64_encode($png).'"/></svg>')['extension']==='svg','validated embedded PNG allowed in standalone SVG');
rejects(fn()=>Settings::https('https://user@example.com','endpoint'),'credential-bearing storage URLs rejected');
rejects(fn()=>Settings::https('http://example.com','endpoint'),'insecure storage endpoint rejected');
$headers=S3::signature('GET','/testbucket/example.png','s3.example.com',hash('sha256',''),'20261210T120000Z','auto','fixture-access','fixture-secret');
check(str_contains($headers['Authorization'],'Credential=fixture-access/20261210/auto/s3/aws4_request')&&preg_match('/Signature=[a-f0-9]{64}$/D',$headers['Authorization']),'S3 request has a scoped SigV4 authorization header');
check(!str_contains(json_encode($headers),'fixture-secret'),'S3 signing never transmits the secret');
echo $checks.' asset validation checks passed.'.PHP_EOL;
