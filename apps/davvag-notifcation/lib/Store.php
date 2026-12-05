<?php
namespace davvag_notification;

/** Production persistence is exclusively through SOSSData. No SQL or second connection. */
final class Store {
    const TABLES=['deliveries','attempts','provider_events','templates','settings','consents','suppressions','counters','moderation','audit','heartbeats'];
    private static ?array $transactionNamespaces=null;
    private static bool $rollbackOnly=false;
    public static function ns($table): string {if(!in_array($table,self::TABLES,true))Support::fail('invalid_namespace');return 'davvag_notification_'.$table;}
    public static function scope($callback){return \SOSSData::WithServiceNamespaces(array_map([self::class,'ns'],self::TABLES),$callback);}
    public static function tx($callback,$extra=[]){foreach($extra as $ns)if(!in_array($ns,['davvag_events_events','davvag_events_keys','passwordresets'],true))Support::fail('invalid_source_namespace');return \SOSSData::WithServiceNamespaces($extra,fn()=>self::withinTransaction(array_merge(array_map([self::class,'ns'],self::TABLES),$extra),$callback));}
    /** Server-only facade entry point: source namespaces are declared before opening the transaction. */
    public static function transactionWithSources(array $sourceNamespaces,callable $callback) {
        return \SOSSData::WithServiceNamespaces($sourceNamespaces,fn()=>self::scope(fn()=>self::withinTransaction(array_values(array_unique(array_merge($sourceNamespaces,array_map([self::class,'ns'],self::TABLES)))),$callback)));
    }
    private static function withinTransaction(array $namespaces,callable $callback) {
        if(self::$transactionNamespaces!==null){
            try{if(array_diff($namespaces,self::$transactionNamespaces))Support::fail('transaction_namespace_not_declared',503);return $callback();}
            catch(\Throwable $e){self::$rollbackOnly=true;throw $e;}
        }
        return \SOSSData::Transaction($namespaces,function()use($namespaces,$callback){
            self::$transactionNamespaces=$namespaces;self::$rollbackOnly=false;
            try{$result=$callback();if(self::$rollbackOnly)Support::fail('transaction_aborted',409);return $result;}
            finally{self::$transactionNamespaces=null;self::$rollbackOnly=false;}
        });
    }
    public static function checked($r) {if(!$r||empty($r->success)){if(preg_match('/Duplicate entry|\b1062\b|deadlock|\b1213\b|lock wait timeout|\b1205\b/i',(string)($r->message??'')))Support::fail('conflict',409);Support::fail('datastore_unavailable',503);}return $r;}
    public static function rows($table,$where=[],$limit=100,$offset=0,$sort=[['column'=>'id','direction'=>'ASC']]): array {
        $r=self::checked(\SOSSData::Query(self::ns($table),['conditions'=>$where,'sorting'=>$sort,'pageSize'=>min(1000,$limit),'pageFrom'=>$offset],null,'ASC',min(1000,$limit),$offset,null,false));
        return array_map(fn($v)=>json_decode(json_encode($v,JSON_THROW_ON_ERROR),true,64,JSON_THROW_ON_ERROR),$r->result??[]);
    }
    public static function eq($column,$value,$operator='='): array {return ['column'=>$column,'operator'=>$operator,'value'=>$value];}
    public static function get($table,$id): ?array {return self::rows($table,[self::eq('id',$id)],1)[0]??null;}
    public static function aggregate($name,$params=[]): array {if(!in_array($name,['state_counts','period_metrics','provider_reputation'],true))Support::fail('invalid_aggregate');$ns='davvag_notification_'.$name;return \SOSSData::WithServiceNamespaces([$ns],function()use($ns,$params){$r=self::checked(\SOSSData::ExecuteRaw($ns,['parameters'=>$params]));return json_decode(json_encode($r->result,JSON_THROW_ON_ERROR),true);});}
    public static function insert($table,$row): void {self::checked(\SOSSData::Insert(self::ns($table),(object)$row));}
    public static function cas($table,$row,$conditions): void {
        $r=self::checked(\SOSSData::UpdateIf(self::ns($table),(object)$row,$conditions));
        if(!isset($r->affectedRows))Support::fail('atomic_update_unsupported',503);if((int)$r->affectedRows!==1)Support::fail('conflict',409);
    }
    public static function change($table,$row,$extra=[]): array {$old=(int)$row['revision'];$row['revision']=$old+1;self::cas($table,$row,array_merge(['revision'=>$old],$extra));return $row;}
    public static function audit($actor,$action,$reference,$details=[]): void {self::insert('audit',['id'=>Support::id(),'actor'=>(string)$actor,'action'=>$action,'reference'=>$reference,'at'=>time(),'details'=>$details]);}
    public static function retry($fn) {if(self::$transactionNamespaces!==null)return $fn();for($i=0;$i<6;$i++){try{return $fn();}catch(Fault $e){if($e->reason!=='conflict'||$i===5)throw $e;usleep(random_int(1000,15000));}}}
}
