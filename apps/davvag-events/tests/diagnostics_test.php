<?php
if(PHP_SAPI!=='cli')exit;
// Run fatal cases in a child process so the parent verifies the actual shutdown log.
if(($argv[1]??'')==='fatal-child'){
    require dirname(__DIR__).'/lib/Diagnostics.php';
    ini_set('display_errors','0');ini_set('log_errors','1');ini_set('error_log',$argv[2]);ini_set('memory_limit','24M');
    \davvag_events\Diagnostics::start('EventService.POST');\davvag_events\Diagnostics::stage('store.write',['namespace'=>'davvag_events_events','bytes'=>4000]);
    $blocks=[];while(true)$blocks[]=str_repeat('x',1048576);
}
require dirname(__DIR__).'/lib/Support.php';
use davvag_events\{Diagnostics,Service};
ob_start();$checks=0;$log=tempnam(sys_get_temp_dir(),'davvag-events-diagnostics-');$prior=ini_get('error_log');$debug=getenv('DAVVAG_EVENTS_DEBUG');
function checkDiagnostics($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks++;echo 'PASS '.$label.PHP_EOL;}
try{
    ini_set('log_errors','1');ini_set('error_log',$log);putenv('DAVVAG_EVENTS_DEBUG=1');
    Diagnostics::start('EventService.POST');Diagnostics::stage('store.write',['namespace'=>'davvag_events_events','bytes'=>4000,'csrf'=>'private-csrf-sentinel','state'=>'private-state-sentinel']);
    $output=file_get_contents($log);checkDiagnostics(str_contains($output,'store.write')&&str_contains($output,'davvag_events_events')&&str_contains($output,'memoryBytes'),'Diagnostic checkpoints include the namespace and memory measurements');
    checkDiagnostics(!str_contains($output,'private-csrf-sentinel')&&!str_contains($output,'private-state-sentinel'),'Diagnostic context excludes credentials and aggregate contents');
    file_put_contents($log,'');putenv('DAVVAG_EVENTS_DEBUG=0');Diagnostics::stage('store.write');checkDiagnostics(file_get_contents($log)==='','Verbose checkpoints are disabled by default');
    $service=new class extends Service {public function fail($req,$res){return $this->run($req,$res,function(){throw new RuntimeException('private-exception-sentinel');});}};
    $req=new class {public function Query(){return (object)['csrf'=>'private-request-sentinel'];}};$res=new class {public $error;public function SetError($e){$this->error=$e;}};
    $service->fail($req,$res);$output=file_get_contents($log);
    checkDiagnostics($res->error['code']==='UNAVAILABLE'&&strlen($res->error['reference'])===16&&str_contains($output,$res->error['reference']),'Unexpected exceptions return a reference matching the server log');
    checkDiagnostics(!str_contains($output,'private-exception-sentinel')&&!str_contains($output,'private-request-sentinel')&&!str_contains(json_encode($res->error),'private-'),'Exception diagnostics do not expose error messages or request bodies');
    file_put_contents($log,'');$pipes=[];$child=proc_open([PHP_BINARY,'-d','xdebug.mode=off',__FILE__,'fatal-child',$log],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if(!is_resource($child))throw new RuntimeException('Cannot start the isolated fatal-error test.');fclose($pipes[0]);$stdout=stream_get_contents($pipes[1]);$stderr=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($child);$output=file_get_contents($log);
    checkDiagnostics($code!==0&&str_contains($output,'"event":"fatal"')&&str_contains($output,'"reason":"memory_exhausted"')&&str_contains($output,'"stage":"store.write"'),'An exhausted-memory child logs its last checkpoint using reserved memory');
    checkDiagnostics(str_contains($output,'davvag_events_events')&&$stdout==='','Fatal logging retains datastore context without writing to the response');
    echo $checks.' diagnostic checks passed.'.PHP_EOL;
}finally{ini_set('error_log',$prior);if($debug===false)putenv('DAVVAG_EVENTS_DEBUG');else putenv('DAVVAG_EVENTS_DEBUG='.$debug);unlink($log);}
