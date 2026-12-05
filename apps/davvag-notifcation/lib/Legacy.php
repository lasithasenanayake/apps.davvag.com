<?php
namespace davvag_notification;

final class Legacy {
    public static function recheck($d,$snapshot): void {
        if($d['template']!=='auth-passwordresetcode')return;$rows=Store::checked(\SOSSData::Query('passwordresets',['conditions'=>[Store::eq('email',$snapshot['recipient'])],'pageSize'=>1,'pageFrom'=>0],null,'ASC',1,0,null,false))->result??[];
        if(!$rows||!hash_equals((string)($rows[0]->message??''),(string)($snapshot['variables']['resetcode']??'')))Support::fail('reset_credential_superseded',409);
    }
    public static function protectResetProducer($email): bool {
        try{return Store::scope(fn()=>Store::retry(fn()=>Store::tx(function()use($email){$contact=Support::contact('email',$email);$identity=Policy::identity('email',$contact);$now=time();$minute=intdiv($now,60)*60;$day=intdiv($now,86400)*86400;$ip=Support::digest(gmdate('Y-m-d').'|'.($_SERVER['REMOTE_ADDR']??'cli'));
            Policy::reserve(['reset-recipient|'.$identity.'|'.$minute=>[1,1,$minute+60],'reset-recipient-day|'.$identity.'|'.$day=>[1,10,$day+86400],'reset-ip|'.$ip.'|'.$minute=>[1,5,$minute+60],'reset-tenant|'.$day=>[1,Settings::get()['limits']['securityDay'],$day+86400]]);return true;
        })));}catch(\Throwable $e){return false;}
    }
    /** Filesystem rollout gate is deliberately independent of database availability. */
    public static function rollout(): array {
        $file=TENANT_RESOURCE_LOCATION.'/global/config/notification-rollout.json';if(!is_file($file))return ['mode'=>'legacy','eventsMode'=>'legacy'];
        $r=json_decode(file_get_contents($file),true);if(!is_array($r)||!in_array($r['mode']??'', ['legacy','queue'],true)||!in_array($r['eventsMode']??'', ['legacy','queue'],true))Support::fail('invalid_rollout_configuration',503);return $r;
    }
    public static function enqueue($name,$email,$template,$data): bool {
        try{return Store::scope(function()use($name,$email,$template,$data){
            $template=Support::code($template);$auth=['auth-login','auth-passwordresetcode','auth-registeruser','auth-passwordchanged','auth-passwordchanged-reset'];$business=['qib-admision','com_qti_payment_request','payment_request'];
            if(in_array($template,$auth,true)){
                // Only the framework auth producer can claim reserved security capacity.
                $trusted=false;foreach(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,8) as $frame)if(isset($frame['file'])&&realpath($frame['file'])===realpath(PLUGIN_PATH.'/auth/phpauth/phpauth.php'))$trusted=true;if(!$trusted)Support::fail('untrusted_security_producer',403);$purpose='security';$ttl=300;$owner='auth';
            }elseif(in_array($template,$business,true)){$u=\Auth::Autendicate();if(!$u||empty($u->userid)||empty($u->token))Support::fail('authentication_required',401);$purpose='transactional';$ttl=86400;$owner=(string)$u->userid;}
            else Support::fail('legacy_mapping_required',409);
            $published=Templates::published($template,'email',$purpose);$input=json_decode(json_encode($data,JSON_THROW_ON_ERROR),true);$input['name']=$name;$input['email']=$email;
            $settings=Settings::get();if(!array_key_exists('legacyGlobals',$settings))Support::fail('import_legacy_globals_first',409);$input=array_replace($settings['legacyGlobals'],$input);$variables=[];
            foreach($published['schema'] as $key=>$spec){$v=$input[$key]??'';if(!is_scalar($v))Support::fail('invalid_legacy_variable');$variables[$key]=html_entity_decode((string)$v,ENT_QUOTES|ENT_HTML5,'UTF-8');}
            $bucket=intdiv(time(),$ttl);$operation=Support::digest([$template,$email,$variables,$bucket]);$context=Context::legacy($name,$email,$template,$variables,$purpose,$owner,$ttl,$operation);
            $result=NotificationQueue::enqueue(['channel'=>'email'],$context);return in_array($result['status'],['queued','pending_review'],true);
        });}catch(\Throwable $e){Support::log('legacy_enqueue_failed','',$e instanceof Fault?$e->reason:'unavailable');return false;}
    }
}
