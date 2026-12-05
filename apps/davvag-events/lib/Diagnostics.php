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
