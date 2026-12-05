<?php
namespace davvag_events;

/** App-only checkpoints. Never record bodies, credentials, SQL, guest data or exception messages. */
final class Diagnostics {
    private static $id;
    private static $stage='request.start';
    private static $context=[];
    private static $reserve;
    private static $registered=false;
    private static $started;

    public static function start($operation) {
        self::$id=bin2hex(random_bytes(8));self::$started=microtime(true);
        if(!self::$registered){
            self::$reserve=str_repeat('x',131072);
            register_shutdown_function([self::class,'shutdown']);self::$registered=true;
        }
        self::stage('request.start',['operation'=>$operation]);
    }
    public static function id(){return self::$id;}
    public static function stage($stage,$context=[]) {
        if(!self::$id)return;
        self::$stage=$stage;self::$context=$context;
        if(getenv('DAVVAG_EVENTS_DEBUG')==='1')self::write('checkpoint');
    }
    public static function exception($e) {
        self::write('exception',['type'=>get_class($e),'code'=>(int)$e->getCode(),'file'=>basename($e->getFile()),'line'=>$e->getLine()]);
    }
    public static function datastoreFailure($namespace,$reply) {
        // Classify the connector's message in memory; never return or log that raw
        // message because SQL errors can contain submitted text or credentials.
        $message=is_object($reply)&&is_string($reply->message??null)?substr($reply->message,0,16384):'';
        $reason='database_error';$public='The database operation failed. Ask your administrator to check the Events storage installation and PHP error log.';
        $rules=[
            ['missing_procedure','/\bPROCEDURE\b[\s\S]*\bdoes not exist\b/i','An Events database procedure is missing. Ask your administrator to install the Events procedures in the selected tenant database.'],
            ['execute_denied','/execute command denied|execute (?:privilege|permission)|\b1370\b/i','The database user cannot execute an Events procedure. Ask your administrator to check its EXECUTE permission.'],
            ['missing_table',"/\bTable\b[\\s\\S]*\bdoesn[\x27’]t exist\b|\\b1146\\b/i",'An Events database table is missing. Ask your administrator to check the selected tenant database and Events migration.'],
            ['schema_mismatch','/Unknown column|Column count doesn[\x27’]t match|doesn[\x27’]t have a default value|\b1054\b|\b1136\b/i','The Events database tables do not match the installed app. Ask your administrator to check the Events schema and migration.'],
            ['routine_arguments','/Incorrect number of arguments for (?:PROCEDURE|FUNCTION)|\b1318\b/i','An Events procedure has an incompatible parameter list. Ask your administrator to check its installed definition.'],
            ['missing_definer','/user specified as a definer[\s\S]*does not exist|\b1449\b/i','A database procedure references a missing definer account. Ask your administrator to correct its routine definition.'],
            ['data_size','/max_allowed_packet|packet bigger than|Data too long for column|\b1406\b/i','The database rejected the saved data size. Ask your administrator to check Events LONGTEXT columns and max_allowed_packet.'],
            ['invalid_commit','/Invalid event commit|Invalid connection\b/i','The Events procedure rejected the commit data. Ask your administrator to compare the deployed app and procedure versions.'],
            ['text_encoding','/Incorrect string value|Invalid JSON text|\b1366\b/i','The database rejected text or JSON encoding. Ask your administrator to check utf8mb4 and the Events table definitions.'],
            ['database_connection','/server has gone away|Lost connection|Connection refused|Access denied for user/i','The database connection failed. Check the event list before retrying and ask your administrator to check the database connection.']
        ];
        if(is_object($reply)&&($reply->code??'')==='SOSS_QUERY_FIREWALL_BLOCKED'){
            $reason='service_scope';$public='Events storage access was blocked. Ask your administrator to check the deployed Events service namespace declarations.';
        }else{
            foreach($rules as [$category,$pattern,$text])if(preg_match($pattern,$message)){$reason=$category;$public=$text;break;}
            if($reason==='database_error'&&is_object($reply)&&!empty($reply->success)){$reason='unexpected_result';$public='The database did not return an Events save confirmation. Check the event list before retrying; ask your administrator to check the procedure result.';}
        }
        if(!self::$id)self::start('Store');
        self::write('datastore_failure',['namespace'=>$namespace,'reason'=>$reason]);
        return $public;
    }
    public static function shutdown() {
        self::$reserve=null;$e=error_get_last();
        if(!self::$id||!$e||!in_array($e['type'],[E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR],true))return;
        $reason=str_contains($e['message'],'Allowed memory size')?'memory_exhausted':'php_fatal';
        self::write('fatal',['reason'=>$reason,'file'=>basename($e['file']),'line'=>$e['line']]);
    }
    private static function write($event,$extra=[]) {
        if(!self::$id)return;
        $row=['app'=>'davvag-events','requestId'=>self::$id,'event'=>$event,'stage'=>self::$stage,'elapsedMs'=>(int)((microtime(true)-self::$started)*1000),'memoryBytes'=>memory_get_usage(true),'peakBytes'=>memory_get_peak_usage(true),'memoryLimit'=>ini_get('memory_limit'),'phpVersion'=>PHP_VERSION];
        foreach(array_merge(self::$context,$extra) as $key=>$value)if(in_array($key,['operation','namespace','bytes','type','code','file','line','reason'],true)&&is_scalar($value))$row[$key]=is_string($value)?substr(str_replace(["\r","\n"],'',$value),0,120):$value;
        error_log('[davvag-events] '.json_encode($row,JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE));
    }
}
