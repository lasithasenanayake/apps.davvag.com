<?php
namespace davvag_events;

/** Read-only deployment diagnostics. Direct MySQL is confined to CLI setup tooling. */
final class StorageCheck {
    const TABLES=['davvag_events_events','davvag_events_keys','davvag_events_drive_connections','davvag_events_limits'];
    const ROUTINES=['davvag_events_commit_v1','davvag_events_connection_commit_v1','davvag_events_rate_v1'];
    public static function inspect($db) {
        if(PHP_SAPI!=='cli')throw new \RuntimeException('Storage inspection is CLI only.');
        $tables=[];$routines=[];
        $rows=$db->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('davvag_events_events','davvag_events_keys','davvag_events_drive_connections','davvag_events_limits')");
        while($row=$rows->fetch_assoc())$tables[]=$row['TABLE_NAME'];$rows->free();
        $rows=$db->query("SELECT ROUTINE_NAME FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA=DATABASE() AND ROUTINE_TYPE='PROCEDURE' AND ROUTINE_NAME IN ('davvag_events_commit_v1','davvag_events_connection_commit_v1','davvag_events_rate_v1')");
        while($row=$rows->fetch_assoc())$routines[]=$row['ROUTINE_NAME'];$rows->free();
        $missingTables=array_values(array_diff(self::TABLES,$tables));$missingRoutines=array_values(array_diff(self::ROUTINES,$routines));
        return ['ready'=>!$missingTables&&!$missingRoutines,'missingTables'=>$missingTables,'missingRoutines'=>$missingRoutines];
    }
}
