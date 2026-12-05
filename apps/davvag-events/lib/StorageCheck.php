<?php
namespace davvag_events;

/** CLI readiness check using the same SOSSData path as application services. */
final class StorageCheck {
    const TABLES=['davvag_events_events','davvag_events_keys','davvag_events_drive_connections','davvag_events_limits'];
    public static function inspect() {
        if(PHP_SAPI!=='cli')throw new \RuntimeException('Storage inspection is CLI only.');
        return \SOSSData::WithServiceNamespaces(self::TABLES,function(){
            $failed=[];
            \SOSSData::Transaction(self::TABLES,function()use(&$failed){
                foreach(self::TABLES as $namespace){
                    $reply=\SOSSData::Query($namespace,['pageSize'=>1,'pageFrom'=>0]);
                    if(!$reply||empty($reply->success))$failed[]=$namespace;
                }
            });
            return ['ready'=>!$failed,'failedNamespaces'=>$failed];
        });
    }
}
