<?php
namespace davvag_notification;

final class Maintenance {
    public static function delete($table,$id): void {Store::checked(\SOSSData::Delete(Store::ns($table),(object)['id'=>$id]));}
    public static function run($limit=100): array {
        $counts=['redacted'=>0,'deleted'=>0];NotificationQueue::expire($limit);
        foreach(['completed','failed','cancelled','expired','blocked','suppressed','uncertain'] as $state)foreach(Store::rows('deliveries',[Store::eq('state',$state),Store::eq('updatedAt',time()-2592000,'<')],$limit) as $row){
            $changed=Store::tx(function()use($row){$d=Store::get('deliveries',$row['id']);if(!$d||$d['state']!==$row['state']||$d['revision']!==$row['revision'])return null;
                if($d['createdAt']<time()-15552000){Store::change('deliveries',$d);self::delete('deliveries',$d['id']);return 'deleted';}
                if($d['payload']==='')return null;$d['payload']='';$d['ipHash']='';Store::change('deliveries',$d);return 'redacted';
            });if($changed)$counts[$changed]++;
        }
        foreach(Store::rows('provider_events',[Store::eq('receivedAt',time()-604800,'<')],$limit) as $e){
            if($e['receivedAt']<time()-2592000){Store::tx(function()use($e){Store::change('provider_events',$e);self::delete('provider_events',$e['id']);});$counts['deleted']++;}
            elseif($e['payload']!==''){Store::tx(function()use($e){$e['payload']='';if($e['status']==='pending')$e['status']='unmatched';Store::change('provider_events',$e);});$counts['redacted']++;}
        }
        foreach(['counters'=>['windowEnd',time()-86400],'heartbeats'=>['at',time()-604800],'attempts'=>['at',time()-7776000],'audit'=>['at',time()-31536000]] as $table=>[$column,$cutoff])foreach(Store::rows($table,[Store::eq($column,$cutoff,'<')],$limit) as $row){Store::tx(function()use($table,$row){if(isset($row['revision']))Store::change($table,$row);self::delete($table,$row['id']);});$counts['deleted']++;}
        return $counts;
    }
}
