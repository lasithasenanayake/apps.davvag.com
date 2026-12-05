<?php
if(PHP_SAPI!=='cli')exit;
ob_start();
class SOSSData {
    public static $reply;
    public static function ExecuteRaw($namespace,$params){return self::$reply;}
    public static function Query($namespace,$params){return self::$reply;}
}
require dirname(__DIR__).'/lib/Support.php';
use davvag_events\{Service,Store,Fault};
$checks=0;$log=tempnam(sys_get_temp_dir(),'davvag-events-datastore-');$prior=ini_get('error_log');$debug=getenv('DAVVAG_EVENTS_DEBUG');
function checkStoreFailure($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks++;echo 'PASS '.$label.PHP_EOL;}
$service=new class extends Service {public function invoke($req,$res){return $this->run($req,$res,function(){return Store::raw('davvag_events_commit',['state'=>'private-body-sentinel']);});}};
$req=new class {public function Query(){return (object)['csrf'=>'private-csrf-sentinel'];}};
try{
    ini_set('error_log',$log);putenv('DAVVAG_EVENTS_DEBUG=0');
    $cases=[
        ['missing_procedure','PROCEDURE tenant.davvag_events_commit_v1 does not exist','procedure is missing'],
        ['execute_denied',"execute command denied to user 'private-user-sentinel' for routine 'tenant.davvag_events_commit_v1'",'EXECUTE permission'],
        ['missing_table',"Table 'tenant.davvag_events_events' doesn't exist",'table is missing'],
        ['schema_mismatch',"Unknown column 'wrong_schema' in field list",'tables do not match'],
        ['routine_arguments','Incorrect number of arguments for PROCEDURE tenant.davvag_events_commit_v1; expected 6, got 7','incompatible parameter list'],
        ['missing_definer',"The user specified as a definer ('private-user-sentinel'@'localhost') does not exist",'missing definer'],
        ['data_size',"Data too long for column 'state' at row 1",'saved data size'],
        ['invalid_commit','Invalid event commit','rejected the commit data'],
        ['text_encoding',"Incorrect string value: 'private-text-sentinel' for column 'state'",'text or JSON encoding'],
        ['database_connection','MySQL server has gone away','connection failed'],
        ['database_error','private-backend-sentinel SELECT private-sql-sentinel','database operation failed'],
        ['service_scope','private-firewall-sentinel','storage access was blocked']
    ];
    foreach($cases as [$reason,$backend,$expected]){
        file_put_contents($log,'');SOSSData::$reply=(object)['success'=>false,'message'=>$backend.' private-backend-sentinel'];
        if($reason==='service_scope')SOSSData::$reply->code='SOSS_QUERY_FIREWALL_BLOCKED';
        $res=new class {public $error;public function SetError($e){$this->error=$e;}};
        $service->invoke($req,$res);$output=file_get_contents($log);
        checkStoreFailure(http_response_code()===503&&$res->error['code']==='DATASTORE'&&str_contains($res->error['message'],$expected)&&str_contains($output,'"reason":"'.$reason.'"'),$reason.' has a useful public message and an automatic server diagnostic');
        checkStoreFailure(preg_match('/^[a-f0-9]{16}$/D',$res->error['reference'])&&str_contains($output,$res->error['reference'])&&!str_contains(json_encode($res->error).$output,'private-'),'Reference matches the log without exposing connector messages, SQL or request data');
    }
    SOSSData::$reply=(object)['success'=>true,'result'=>[]];$res=new class {public $error;public function SetError($e){$this->error=$e;}};$service->invoke($req,$res);
    checkStoreFailure(str_contains($res->error['message'],'Check the event list before retrying'),'Missing commit confirmation warns against blindly repeating a possibly completed write');
    SOSSData::$reply=(object)['success'=>true,'result'=>[(object)['status'=>'conflict','revision'=>2]]];try{Store::raw('davvag_events_commit',[]);throw new RuntimeException('Expected conflict');}catch(Fault $e){checkStoreFailure($e->reason==='CONFLICT'&&$e->status===409,'Revision conflicts retain their existing status and code');}
    SOSSData::$reply=(object)['success'=>true,'result'=>[(object)['status'=>'ok','revision'=>3]]];checkStoreFailure(Store::raw('davvag_events_commit',[])['revision']===3,'Successful commits retain their response');
    SOSSData::$reply=(object)['success'=>true,'result'=>[]];checkStoreFailure(Store::rows('davvag_events_events',[])===[],'An empty successful read remains a valid empty result');
    SOSSData::$reply=(object)['success'=>false,'message'=>"Table 'tenant.davvag_events_events' doesn't exist"];try{Store::rows('davvag_events_events',[]);throw new RuntimeException('Expected storage failure');}catch(Fault $e){checkStoreFailure($e->reason==='DATASTORE'&&str_contains($e->getMessage(),'table is missing')&&$e->reference,'Failed reads also carry safe deployment diagnostics');}
    echo $checks.' datastore failure checks passed.'.PHP_EOL;
}finally{ini_set('error_log',$prior);if($debug===false)putenv('DAVVAG_EVENTS_DEBUG');else putenv('DAVVAG_EVENTS_DEBUG='.$debug);unlink($log);}
