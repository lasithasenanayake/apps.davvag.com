<?php
require __DIR__.'/bootstrap.php';
use davvag_notification\{Store,Settings,Support,EventsBridge,Templates,Legacy};
$command=$argv[1]??'preview';$apply=in_array('--apply',array_slice($argv,2),true);
try{Store::scope(function()use($command,$apply,$argv){
    if($command==='globals'){$path=TENANT_RESOURCE_LOCATION.'/global/config/globals.conf';$globals=is_file($path)?json_decode(file_get_contents($path),true,32,JSON_THROW_ON_ERROR):[];$current=Settings::get();if(array_key_exists('legacyGlobals',$current)){echo "Existing encrypted globals retained.\n";return;}if(!$apply){echo "Masked globals import preview; use --apply to store encrypted values.\n";return;}Settings::save(['revision'=>$current['revision'],'legacyGlobals'=>$globals],'migration');echo "Legacy globals imported encrypted.\n";return;}
    if($command==='events') {if($apply&&Legacy::rollout()['eventsMode']!=='queue')Support::fail('switch_events_to_queue_with_old_workers_stopped_first',409);echo Support::json(EventsBridge::migrate($apply)).PHP_EOL;return;}
    if($command==='smtp'){
        $file=TENANT_RESOURCE_LOCATION.'/global/config/emailsmtp.conf';if(!is_file($file))Support::fail('legacy_smtp_missing');$old=json_decode(file_get_contents($file),true,32,JSON_THROW_ON_ERROR);$current=Settings::get();
        if(isset($current['providers']['email'])){echo "Existing email provider retained; import is idempotent.\n";return;}
        $p=['adapter'=>'smtp','enabled'=>false,'account'=>'legacy-smtp','host'=>$old['host']??'','port'=>$old['port']??587,'tls'=>'starttls','username'=>$old['username']??'','password'=>$old['password']??'','from'=>$old['username']??'','displayName'=>$old['companyname']??'DAVVAG','verifiedDomain'=>'','feedback'=>'none'];
        if(!$apply){echo Support::json(['provider'=>'smtp','enabled'=>false,'credentials'=>'masked','source'=>'emailsmtp.conf','requires'=>'SMTP hostname allowlist, sender/domain verification, feedback setup']).PHP_EOL;return;}
        $globalsPath=TENANT_RESOURCE_LOCATION.'/global/config/globals.conf';$globals=is_file($globalsPath)?json_decode(file_get_contents($globalsPath),true,32,JSON_THROW_ON_ERROR):[];Settings::save(['revision'=>$current['revision'],'providers'=>['email'=>$p],'legacyGlobals'=>$globals], 'migration');echo "SMTP and legacy globals imported encrypted and disabled; source files untouched.\n";return;
    }
    if($command==='template'){$id=$argv[2]??'';$purpose=$argv[3]??'';if(!$apply){echo Support::json(['template'=>Support::code($id),'purpose'=>Support::code($purpose),'action'=>'validate/import draft with --apply; unsafe legacy markup fails explicitly']).PHP_EOL;return;}if(Store::rows('templates',[Store::eq('template',$id)],1)){echo "Template already imported; retained.\n";return;}echo Support::json(Templates::importLegacy($id,Support::code($purpose),'migration')).PHP_EOL;return;}
    if($command==='rollout'){
        $which=$argv[2]??'';$mode=$argv[3]??'';if(!in_array($which,['mode','eventsMode'],true)||!in_array($mode,['legacy','queue'],true))Support::fail('usage_rollout_mode_or_eventsMode_legacy_or_queue');$gate=Legacy::rollout();$gate[$which]=$mode;
        if(!$apply){echo Support::json(['preview'=>$gate,'requires'=>'Stop all old Events/notification workers before switching; back up configuration.']).PHP_EOL;return;}
        if($mode==='queue'){Support::key();Support::baseUrl();Store::tx(function(){});}
        if($mode==='legacy'){
            foreach(['processing','uncertain','queued','retry_wait','pending_review'] as $state)if(Store::rows('deliveries',[Store::eq('state',$state)],1))Support::fail('reconcile_and_drain_queue_before_legacy_rollback',409);
        }
        $file=TENANT_RESOURCE_LOCATION.'/global/config/notification-rollout.json';$temp=$file.'.'.Support::id().'.tmp';if(file_put_contents($temp,Support::json($gate),LOCK_EX)===false||!rename($temp,$file))Support::fail('rollout_write_failed',503);Store::tx(fn()=>Store::audit('operator','rollout','tenant',$gate));echo "Rollout gate updated. Restart workers to reload environment.\n";return;
    }
    echo "Commands: smtp [--apply]; globals [--apply]; template ID PURPOSE [--apply]; events [--apply]; rollout mode|eventsMode legacy|queue [--apply]. No sends are performed.\n";
});}catch(Throwable $e){fwrite(STDERR,($e instanceof \davvag_notification\Fault?$e->reason:'migration_failed').PHP_EOL);exit(2);}
