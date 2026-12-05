<?php
namespace davvag_notification;

/** Dedicated machine credential; it cannot enqueue arbitrary content or administer settings. */
final class Cron {
    const LEASE=180;
    private static function record($id): array {
        $row=Store::get('settings',$id);return $row?array_merge(Support::decrypt($row['content']),['revision'=>(int)$row['revision']]):['revision'=>0];
    }
    private static function save($id,array $value): void {
        $revision=$value['revision'];$row=['id'=>$id,'revision'=>$revision+1,'content'=>Support::encrypt($value),'updatedAt'=>time()];
        if($revision)Store::cas('settings',$row,['revision'=>$revision]);else Store::insert('settings',$row);
    }
    public static function status($keysReady=true): array {
        if(!$keysReady)return ['revision'=>0,'configured'=>false,'enabled'=>false];
        $v=self::record('cron');return ['revision'=>$v['revision'],'configured'=>!empty($v['tokenHash']),'enabled'=>!empty($v['enabled']),'updatedAt'=>$v['updatedAt']??0];
    }
    public static function configure(array $in,string $actor): array {
        $action=$in['action']??'';if(!in_array($action,['generate','disable'],true))Support::fail('invalid_cron_action');
        Support::key();return Store::tx(function()use($in,$actor,$action){
            $v=self::record('cron');if(Support::integer($in['revision']??-1,0,2147483646)!==$v['revision'])Support::fail('cron_changed_refresh',409);
            $token=$action==='generate'?'dncron_'.bin2hex(random_bytes(32)):null;
            if($token)$v['tokenHash']=hash('sha256',$token);$v['enabled']=$action==='generate';$v['updatedAt']=time();self::save('cron',$v);
            Store::audit($actor,'cron_'.$action,'tenant',['revision'=>$v['revision']+1]);$result=['cron'=>self::status()];if($token)$result['token']=$token;return $result;
        });
    }
    public static function authenticate(array $query=[]): void {
        if(($_SERVER['REQUEST_METHOD']??'')!=='GET')Support::fail('get_required',405);
        try{KeySetup::requestOrigin();}catch(Fault $e){Support::fail($e->reason==='https_required_for_key_setup'?'https_required_for_cron':$e->reason,403);}
        $header=$_SERVER['HTTP_X_DAVVAG_CRON_KEY']??'';$parameter=$query['cronKey']??'';
        if(!is_string($header)||!is_string($parameter)||($header!==''&&$parameter!==''&&!hash_equals($header,$parameter)))Support::fail('cron_authentication_failed',401);
        $token=$header!==''?$header:$parameter;
        if(!is_string($token)||!preg_match('/^dncron_[a-f0-9]{64}$/D',$token))Support::fail('cron_authentication_failed',401);
        $v=self::record('cron');if(empty($v['enabled'])||!is_string($v['tokenHash']??null)||!hash_equals($v['tokenHash'],hash('sha256',$token)))Support::fail('cron_authentication_failed',401);
    }
    public static function options(array $in): array {
        if(array_diff(array_keys($in),['limit','maxSeconds']))Support::fail('invalid_cron_option');
        return ['limit'=>Support::integer($in['limit']??20,1,100),'seconds'=>Support::integer($in['maxSeconds']??20,1,25)];
    }
    public static function acquire(): array {
        return Store::retry(fn()=>Store::tx(function(){
            $id=hash('sha256','http-cron-lock-v1');$old=Store::get('counters',$id);
            if($old&&$old['windowEnd']>time())Support::fail('cron_already_running',409);
            $lease=['id'=>$id,'used'=>1,'windowEnd'=>time()+self::LEASE,'revision'=>($old['revision']??0)+1];
            if($old)Store::cas('counters',$lease,['revision'=>$old['revision']]);else Store::insert('counters',$lease);return $lease;
        }));
    }
    public static function release(array $lease): void {
        try{Store::tx(function()use($lease){$current=Store::get('counters',$lease['id']);if(!$current||(int)$current['revision']!==(int)$lease['revision'])return;$current['used']=0;$current['windowEnd']=0;Store::change('counters',$current);});}
        catch(Fault $e){if($e->reason!=='conflict')throw $e;}
    }
    private static function relayEvents($limit,$deadline): array {
        $out=['relayed'=>0,'deferred'=>0,'eventsScanned'=>0];$file=TENANT_RESOURCE_LOCATION.'/apps/davvag-events/lib/bootstrap.php';if(!is_file($file))return $out;require_once $file;
        return \SOSSData::WithServiceNamespaces(['davvag_events_events','davvag_events_keys'],function()use($limit,$deadline,$out){
            $progress=self::record('cron-progress');$cursor=$progress['cursor']??'';
            $rows=\davvag_events\Store::rows('davvag_events_events',$cursor!==''?[Store::eq('id',$cursor,'>')]:[],25);
            if(!$rows&&$cursor!==''){$cursor='';$rows=\davvag_events\Store::rows('davvag_events_events',[],25);}
            $attempted=0;
            foreach($rows as $row){
                if($attempted>=$limit||microtime(true)>=$deadline)break;$out['eventsScanned']++;$cursor=$row->id;
                try{for($n=0;$n<5&&$attempted<$limit&&microtime(true)<$deadline;$n++){$claim=\davvag_events\Jobs::claim($row->id,true);if(!$claim)break;$attempted++;$result=\davvag_events\Jobs::execute($claim);$out[$result==='relayed'?'relayed':'deferred']++;}}
                catch(\Throwable $e){$out['deferred']++;Support::log('cron_source_deferred',$row->id);}
            }
            Store::tx(function()use($cursor){$v=self::record('cron-progress');$v['cursor']=$cursor;self::save('cron-progress',$v);});return $out;
        });
    }
    /** Internal adapter injection is PHP-only and used by isolated tests, never read from HTTP input. */
    public static function run(array $options,?Adapter $adapter=null): array {
        Support::key();Support::baseUrl();$lease=self::acquire();$started=microtime(true);$deadline=$started+$options['seconds'];
        try{
            $paused=Settings::get()['paused'];$relay=$paused?['relayed'=>0,'deferred'=>0,'eventsScanned'=>0]:self::relayEvents($options['limit'],$deadline);
            $remaining=$deadline-microtime(true);$processed=0;
            if($remaining>0){$worker=new Worker('http-cron',$adapter,'email');$processed=$worker->run($options['limit'],$remaining);}
            return array_merge($relay,['processed'=>$processed,'paused'=>$paused,'elapsedSeconds'=>round(microtime(true)-$started,3),'at'=>gmdate('c')]);
        }finally{self::release($lease);}
    }
}

final class CronService {
    // DAVVAG's component manager passes an array when constructing every service handler.
    public function __construct(array $config=[],private readonly ?Adapter $adapter=null){}
    public function getRun($req,$res) {
        header('Cache-Control: no-store, private');header('Referrer-Policy: no-referrer');header('X-Content-Type-Options: nosniff');header('X-Robots-Tag: noindex, nofollow');
        try{return Store::scope(function()use($req){
            $query=$req->Query()??[];if(!is_array($query)&&!$query instanceof \stdClass)Support::fail('object_required');$query=(array)$query;
            if(strlen($_SERVER['QUERY_STRING']??'')>2048||strlen(json_encode($query,JSON_THROW_ON_ERROR))>2048)Support::fail('query_too_large',413);
            Cron::authenticate($query);unset($query['cronKey']);$options=Cron::options($query);
            // Provider timeouts can finish after the soft batch budget. Let an in-flight attempt record its outcome.
            if(function_exists('set_time_limit'))@set_time_limit(90);ignore_user_abort(true);
            if(session_status()===PHP_SESSION_ACTIVE)session_write_close();return Cron::run($options,$this->adapter);
        });}
        catch(\JsonException $e){http_response_code(400);$res->SetError(['code'=>'invalid_query']);}
        catch(Fault $e){http_response_code($e->status);if($e->reason==='cron_already_running')header('Retry-After: 60');$res->SetError(['code'=>$e->reason]);}
        catch(\Throwable $e){http_response_code(503);$res->SetError(['code'=>'cron_unavailable']);Support::log('cron_failure');}
        return null;
    }
    public function postRun($req,$res){http_response_code(405);header('Allow: GET');$res->SetError(['code'=>'get_required']);return null;}
}
