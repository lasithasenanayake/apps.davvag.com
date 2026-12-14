<?php
if(PHP_SAPI!=='cli')exit;
$plugin=getenv('DAVVAG_SVG_ASSETS_DIR')?:dirname(__DIR__,3).'/plugins/davvag-assets';
$rules=getenv('DAVVAG_SVG_ASSETS_RULES')?:$plugin.'/Rules.php';
require_once $rules;
require_once $plugin.'/Svg.php';
use davvag_assets\Svg;
$checks=0;function check($ok,$message){global $checks;if(!$ok)throw new RuntimeException($message);$checks++;}
$svg='<svg xmlns="http://www.w3.org/2000/svg" width="800" height="600" viewBox="0 0 800 600"><style>.body{fill:#38bdf8}</style><defs><filter id="shadow"><feDropShadow dx="2" dy="4" stdDeviation="3" flood-color="#0f172a" flood-opacity="0.3"/></filter></defs><g id="rig" class="rig" data-name="Character" data-animatable="true"><path id="body" class="body" d="M0 0L20 0L20 20Z" filter="url(#shadow)" data-pivot-x="10" data-animation="{&quot;joint&quot;:&quot;head&quot;}"/></g><metadata data-svg-studio="1">{"version":1,"duration":4,"loop":true,"tracks":{}}</metadata></svg>';
$clean=Svg::inspect($svg)['bytes'];foreach(['feDropShadow','class="rig"','data-name="Character"','data-animation=','data-svg-studio="1"','"tracks":{}','.body{fill:#38bdf8}']as$part)check(str_contains($clean,$part),'Missing roundtrip structure: '.$part);
foreach(['<style>@import "https://bad.test/style";</style>','<style>.a{fill:url(https://bad.test/x)}</style>','<style>.a{fill:u\\72l(https://bad.test/x)}</style>','<metadata><script>alert(1)</script></metadata>','<animateTransform attributeName="transform"/>','<filter id="a"><feImage href="https://bad.test/x"/></filter>','<g data-name="safe" onclick="alert(1)"/>']as$bad){try{Svg::inspect('<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100">'.$bad.'</svg>');throw new RuntimeException('Unsafe content accepted.');}catch(\davvag_assets\Fault $e){$checks++;}}
$file=getenv('DAVVAG_SVG_BROWSER_EXPORT');if($file){$bytes=file_get_contents($file);$clean=Svg::inspect($bytes);check(str_contains($clean['bytes'],'data-svg-studio'),'Real browser export accepted with metadata');check(str_contains($clean['bytes'],'feDropShadow'),'Real browser export accepted with filters');}
echo "PASS $checks SVG Editor / Asset Library compatibility checks\n";
