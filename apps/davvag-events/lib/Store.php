<?php
namespace davvag_events;

/** Application persistence uses only the public SOSSData facade. */
final class Store {
    public static function rows($ns,$conditions=[],$size=100,$offset=0) {
        Diagnostics::stage('store.query',['namespace'=>$ns]);
        $r=\SOSSData::Query($ns,['conditions'=>$conditions,'sorting'=>[['column'=>'id','direction'=>'ASC']],'pageSize'=>$size,'pageFrom'=>$offset]);
        self::checked($ns,$r);return $r->result??[];
    }
    public static function load($id) {
        if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id))Support::fail('NOT_FOUND','Event not found.',404);
        $rows=self::rows('davvag_events_events',[['column'=>'id','operator'=>'=','value'=>$id]],1);
        if(!$rows)Support::fail('NOT_FOUND','Event not found.',404);
        $e=self::state($rows[0]->state);$e['revision']=(int)$rows[0]->revision;return $e;
    }
    private static function state($value) {
        return json_decode(is_string($value)?$value:json_encode($value,JSON_THROW_ON_ERROR),true,512,JSON_THROW_ON_ERROR);
    }
    public static function checked($namespace,$reply,$unique=false) {
        if(!$reply||empty($reply->success)) {
            if($unique&&preg_match('/Duplicate entry|\b1062\b/i',(string)($reply->message??'')))self::conflict();
            $message=Diagnostics::datastoreFailure($namespace,$reply);
            Support::fail('DATASTORE',$message,503,Diagnostics::id());
        }
        return $reply;
    }
    private static function conflict() {Support::fail('CONFLICT','Another request changed this record or a unique allocation already exists. Refresh and retry.',409);}
    private static function transaction($namespaces,$callback) {
        try{if(Jobs::notificationQueueMode())return \SOSSNotifications::Transaction($namespaces,$callback);return \SOSSData::Transaction($namespaces,$callback);}
        catch(Fault $e){throw $e;}
        catch(\SOSSNotificationException $e){Support::fail('NOTIFICATION_POLICY',$e->getMessage(),$e->status);}
        catch(\Throwable $e){self::checked($namespaces[0],(object)['success'=>false,'message'=>$e->getMessage()]);}
    }
    private static function write($namespace,$record,$expected) {
        Diagnostics::stage('store.write',['namespace'=>$namespace]);
        if($expected===0){self::checked($namespace,\SOSSData::Insert($namespace,(object)$record),true);return;}
        $r=self::checked($namespace,\SOSSData::UpdateIf($namespace,(object)$record,['revision'=>$expected,'ownerProfile'=>$record['ownerProfile']]),true);
        if(!isset($r->affectedRows))self::checked($namespace,(object)['success'=>false,'message'=>'Conditional update did not return an affected row count.']);
        if($r->affectedRows!==1)self::conflict();
    }
    public static function save(&$e,$expected,$actor,$action,$ref='') {
        Diagnostics::stage('store.validate');
        $expected=Support::integer($expected,0,2147483646);
        Domain::assertInvariants($e);
        if(!preg_match('/^[a-f0-9]{32}$/D',$e['id']??'')||!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$e['slug']??''))Support::fail('VALIDATION','Invalid event identity.');
        $next=$e;$next['revision']=$expected+1;
        $next['audit'][]=['id'=>Support::id(),'actor'=>$actor,'action'=>$action,'reference'=>$ref,'at'=>Support::now()];
        $encoded=json_encode($next,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        if(strlen($encoded)>900000)Support::fail('EVENT_LIMIT','This event reached its storage limit. Export and archive old history.',409);
        self::transaction(['davvag_events_events','davvag_events_keys'],function()use($next,$expected){
            if(Jobs::notificationQueueMode())\davvag_notification\EventsBridge::reserveOutbox($next,$expected);
            self::write('davvag_events_events',['id'=>$next['id'],'slug'=>$next['slug'],'ownerProfile'=>$next['ownerProfile'],'revision'=>$next['revision'],'state'=>$next],$expected);
            // A projection and the event commit together. Its primary key enforces uniqueness.
            $conditions=[['column'=>'eventId','operator'=>'=','value'=>$next['id']]];
            do {
                $old=self::rows('davvag_events_keys',$conditions,1000);
                if($old)self::checked('davvag_events_keys',\SOSSData::Delete('davvag_events_keys',array_map(function($row){return (object)['id'=>$row->id];},$old)));
            }while(count($old)===1000);
            $keys=[];
            foreach(Domain::keys($next) as $key)$keys[]=(object)['id'=>hash('sha256',$key['kind'].'|'.$key['scope'].'|'.$key['value']),'eventId'=>$next['id'],'kind'=>$key['kind'],'scope'=>$key['scope'],'keyValue'=>$key['value']];
            foreach(array_chunk($keys,500) as $batch)self::checked('davvag_events_keys',\SOSSData::Insert('davvag_events_keys',$batch),true);
        });
        $e=$next;return $e;
    }
    public static function mutate($id,$actor,$op,$callback,$expected=null) {
        $e=self::load($id);Identity::authorize($e,$actor,$op);if($expected!==null&&(int)$expected!==$e['revision'])self::conflict();
        $rev=$e['revision'];if(in_array($op,['guests','checkin','moderate'],true))OccasionRules::event($e);$value=$callback($e);self::save($e,$rev,$actor['id'],$op);return ['event'=>$e,'value'=>$value];
    }
    public static function limit($id,$action,$max=30) {
        $key=hash('sha256',DATASTORE_DOMAIN.'|'.$id.'|'.$action.'|'.($_SERVER['REMOTE_ADDR']??'cli'));
        for($attempt=0;$attempt<8;$attempt++){
            $rows=self::rows('davvag_events_limits',[['column'=>'id','operator'=>'=','value'=>$key]],1);$old=$rows[0]??null;$now=time();
            $record=(object)['id'=>$key,'hits'=>!$old||(int)$old->windowEnd<$now?1:(int)$old->hits+1,'windowEnd'=>!$old||(int)$old->windowEnd<$now?$now+60:(int)$old->windowEnd];
            $r=$old?\SOSSData::UpdateIf('davvag_events_limits',$record,['hits'=>(int)$old->hits,'windowEnd'=>(int)$old->windowEnd]):\SOSSData::Insert('davvag_events_limits',$record);
            if(empty($r->success)){
                if(!$old&&preg_match('/Duplicate entry|\b1062\b/i',(string)($r->message??'')))continue;
                self::checked('davvag_events_limits',$r);
            }
            if($old&&($r->affectedRows??0)!==1)continue;
            if($record->hits>$max)Support::fail('RATE_LIMIT','Too many attempts. Try again in a minute.',429);
            return;
        }
        Support::fail('RATE_LIMIT','Please retry shortly.',503);
    }
    public static function connection($owner) {
        $id=hash('sha256',DATASTORE_DOMAIN.'|'.$owner);$rows=self::rows('davvag_events_drive_connections',[['column'=>'id','operator'=>'=','value'=>$id]],1);
        if(!$rows)return ['id'=>$id,'ownerProfile'=>$owner,'revision'=>0,'state'=>['status'=>'disconnected','folders'=>[]]];
        $r=(array)$rows[0];$r['state']=self::state($r['state']);return $r;
    }
    public static function saveConnection(&$c) {
        $expected=Support::integer($c['revision'],0,2147483646);
        if(!hash_equals(hash('sha256',DATASTORE_DOMAIN.'|'.$c['ownerProfile']),$c['id']))Support::fail('VALIDATION','Invalid connection identity.');
        $next=$c;$next['revision']=$expected+1;json_encode($next['state'],JSON_THROW_ON_ERROR);
        self::transaction(['davvag_events_drive_connections'],function()use($next,$expected){self::write('davvag_events_drive_connections',$next,$expected);});
        $c=$next;
    }
}
