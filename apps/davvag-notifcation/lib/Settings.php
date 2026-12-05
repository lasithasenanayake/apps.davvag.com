<?php
namespace davvag_notification;

final class Settings {
    public static function defaults(): array {return ['paused'=>true,'mode'=>'legacy','eventsMode'=>'legacy','revision'=>0,'providers'=>[],'limits'=>['ownerMinute'=>10,'ownerDay'=>100,'eventDay'=>200,'recipientDay'=>3,'tenantDay'=>1000,'securityMinute'=>10,'securityDay'=>1000,'providerMinute'=>30,'domainMinute'=>10,'channelMinute'=>30,'ownerDispatchMinute'=>5,'eventDispatchMinute'=>10,'pendingOwner'=>500,'spendDayMicros'=>0,'reputationMinAccepted'=>100,'complaintPerTenThousand'=>30,'bouncePerTenThousand'=>500],'testRecipients'=>[],'readiness'=>[]];}
    public static function get(): array {$r=Store::get('settings','tenant');if(!$r)return self::defaults();$v=Support::decrypt($r['content']);$v['revision']=(int)$r['revision'];return array_replace_recursive(self::defaults(),$v);}
    public static function masked(): array {$s=self::get();foreach($s['providers'] as &$p)foreach(['password','token','appSecret','authToken','verifyToken'] as $k)if(isset($p[$k])){$p[$k.'Configured']=$p[$k]!=='';unset($p[$k]);}unset($p);$s['legacyGlobalsConfigured']=array_key_exists('legacyGlobals',$s);unset($s['legacyGlobals']);return $s;}
    public static function save($in,$actor): array {
        return Store::tx(function()use($in,$actor){Policy::globalGate();$old=self::get();if((int)($in['revision']??-1)!==$old['revision'])Support::fail('configuration_changed',409);$next=$old;
            foreach(['paused'] as $k)if(isset($in[$k])){if(!is_bool($in[$k]))Support::fail('invalid_settings');$next[$k]=$in[$k];}
            foreach(['mode','eventsMode'] as $k)if(isset($in[$k]))Support::fail('use_cli_rollout_command',409);
            if(isset($in['limits']))foreach($in['limits'] as $k=>$v){if(!array_key_exists($k,$next['limits']))Support::fail('invalid_limit');$next['limits'][$k]=Support::integer($v,0,1000000000);}
            if(isset($in['testRecipients'])){if(!is_array($in['testRecipients'])||count($in['testRecipients'])>10)Support::fail('invalid_test_recipients');$next['testRecipients']=array_map(fn($v)=>Support::contact('email',$v),$in['testRecipients']);}
            if(isset($in['readiness'])){if(!is_array($in['readiness'])||count($in['readiness'])>12)Support::fail('invalid_readiness');$next['readiness']=[];foreach($in['readiness'] as $k=>$v){Support::code($k);$next['readiness'][$k]=Support::text($v,300);}}
            if(isset($in['providers']))foreach($in['providers'] as $channel=>$p){$channel=Support::channel($channel);if(!is_array($p))Support::fail('invalid_provider');$prior=$old['providers'][$channel]??[];$next['providers'][$channel]=self::provider($channel,$p,$prior);}
            if(isset($in['legacyGlobals'])){if(!is_array($in['legacyGlobals'])||count($in['legacyGlobals'])>50)Support::fail('legacy_globals_limit');$next['legacyGlobals']=[];foreach($in['legacyGlobals'] as $k=>$v){Support::code($k);if(!is_scalar($v))Support::fail('invalid_legacy_global');$next['legacyGlobals'][$k]=Support::text((string)$v,2000);}}
            if($next['mode']==='queue'||$next['eventsMode']==='queue'){Support::key();Support::baseUrl();}
            if(strlen(Support::json($next))>200000)Support::fail('configuration_limit');$record=['id'=>'tenant','revision'=>$old['revision']+1,'content'=>Support::encrypt($next),'updatedAt'=>time()];if(!$old['revision'])Store::insert('settings',$record);else Store::cas('settings',$record,['revision'=>$old['revision']]);Store::audit($actor,'configuration','tenant',['revision'=>$record['revision'],'paused'=>$next['paused'],'mode'=>$next['mode'],'eventsMode'=>$next['eventsMode']]);return ['revision'=>$record['revision']];
        });
    }
    public static function provider($channel,$p,$prior): array {
        $allowed=['enabled','adapter','account','host','port','tls','username','password','from','displayName','replyTo','envelope','verifiedDomain','sender','authToken','token','appSecret','verifyToken','apiVersion','phoneId','businessId','pageId','countries','countryPrefixes','unitCostMicros','callbackUrl','templates','snsTopic','snsCertificatePem','configurationSet','feedback','removeSecrets'];
        foreach($p as $k=>$v)if(!in_array($k,$allowed,true))Support::fail('unknown_provider_setting');
        $next=array_replace($prior,$p);$remove=$p['removeSecrets']??[];if(!is_array($remove))Support::fail('invalid_secret_removal');
        foreach(['password','token','appSecret','authToken','verifyToken'] as $k){if(in_array($k,$remove,true))unset($next[$k]);elseif(($p[$k]??'')==='') {if(isset($prior[$k]))$next[$k]=$prior[$k];else unset($next[$k]);}elseif(!is_string($p[$k])||strlen($p[$k])>10000)Support::fail('invalid_secret');}unset($next['removeSecrets']);
        $next['enabled']=($next['enabled']??false)===true;$adapter=$next['adapter']??['email'=>'smtp','text'=>'twilio','whatsapp'=>'meta-whatsapp','messenger'=>'meta-messenger'][$channel];
        if($adapter!==['email'=>'smtp','text'=>'twilio','whatsapp'=>'meta-whatsapp','messenger'=>'meta-messenger'][$channel])Support::fail('unsupported_adapter');$next['adapter']=$adapter;
        $next['account']=Support::code($next['account']??$channel);$next['unitCostMicros']=Support::integer($next['unitCostMicros']??0,0,100000000);
        if(isset($next['callbackUrl'])){$next['callbackUrl']=Templates::url($next['callbackUrl']);if(!str_starts_with($next['callbackUrl'],Support::baseUrl().'/'))Support::fail('invalid_callback_url');}
        if($channel==='email'){
            if(!empty($next['host']))Network::approvedHost($next['host'],false);
            $next['port']=Support::integer($next['port']??587,1,65535);if(!in_array($next['port'],[465,587,2525],true)||!in_array($next['tls']??'starttls',['starttls','implicit'],true))Support::fail('secure_smtp_required');$next['tls']=$next['tls']??'starttls';
            foreach(['from','replyTo','envelope'] as $k)if(!empty($next[$k]))$next[$k]=Support::contact('email',$next[$k]);$next['displayName']=Support::text($next['displayName']??'DAVVAG',150);if(preg_match('/[\r\n]/',$next['displayName']))Support::fail('header_injection');
            if($next['enabled']&&(empty($next['from'])||empty($next['verifiedDomain'])||strtolower(explode('@',$next['from'])[1])!==strtolower($next['verifiedDomain'])||empty($next['host'])||empty($next['password'])||empty($next['username'])))Support::fail('smtp_onboarding_required');
            if(!in_array($next['feedback']??'none',['none','ses-sns'],true))Support::fail('invalid_feedback');
            if(($next['feedback']??'none')==='ses-sns'&&(empty($next['snsTopic'])||empty($next['snsCertificatePem'])||!openssl_pkey_get_public($next['snsCertificatePem'])))Support::fail('sns_topic_and_pinned_certificate_required');
        }
        if(in_array($channel,['whatsapp','messenger'],true)){
            if(!empty($next['apiVersion'])&&!preg_match('/^v[0-9]{2}\.0$/D',$next['apiVersion']))Support::fail('supported_meta_version_required');
            if($next['enabled']&&!in_array($next['apiVersion']??'',explode(',',KeySetup::configuration('metaVersions','DAVVAG_NOTIFICATION_META_VERSIONS')),true))Support::fail('meta_version_not_operator_approved');
            if($next['enabled']&&(empty($next['apiVersion'])||empty($next['token'])||empty($next['appSecret'])||empty($next[$channel==='whatsapp'?'phoneId':'pageId'])))Support::fail('meta_onboarding_required');
            if($channel==='whatsapp'&&$next['enabled']&&(empty($next['businessId'])||empty($next['unitCostMicros'])))Support::fail('whatsapp_business_and_cost_ceiling_required');
            if($channel==='whatsapp'){if(!is_array($next['templates']??[])||count($next['templates']??[])>100)Support::fail('invalid_whatsapp_mappings');foreach($next['templates']??[] as $name=>$map){Support::code($name);if(!is_array($map)||!preg_match('/^[a-z0-9_]{1,512}$/D',$map['name']??'')||!preg_match('/^[a-z]{2}(?:_[A-Z]{2})?$/D',$map['language']??'')||!is_array($map['parameters']??[])||count($map['parameters']??[])>40)Support::fail('invalid_whatsapp_mapping');foreach($map['parameters']??[] as $parameter)Support::code($parameter);}}
        }
        if($channel==='text'){
            if(!is_array($next['countries']??[])||count($next['countries']??[])>50)Support::fail('invalid_country_allowlist');foreach($next['countries']??[] as $country)if(!is_string($country)||!preg_match('/^[A-Z]{2}$/D',$country))Support::fail('invalid_country_allowlist');
            foreach($next['countryPrefixes']??[] as $prefix)if(!is_string($prefix)||!preg_match('/^\+[1-9][0-9]{0,4}$/D',$prefix))Support::fail('invalid_country_prefix');
            if($next['enabled']&&(!preg_match('/^AC[a-fA-F0-9]{32}$/D',$next['account'])||empty($next['authToken'])||empty($next['sender'])||empty($next['countries'])||empty($next['callbackUrl'])||!$next['unitCostMicros']))Support::fail('twilio_onboarding_required');
            if($next['enabled']&&(!class_exists(\libphonenumber\PhoneNumberUtil::class)||!class_exists(\Twilio\Security\RequestValidator::class)))Support::fail('install_app_composer_dependencies',503);
        }
        return $next;
    }
    public static function circuit($channel,$code): void {Store::retry(fn()=>Store::tx(function()use($channel,$code){Policy::globalGate();$s=self::get();if(!isset($s['providers'][$channel]))return;$s['providers'][$channel]['enabled']=false;$s['providers'][$channel]['circuitReason']=$code;$old=$s['revision'];$s['revision']++;Store::cas('settings',['id'=>'tenant','revision'=>$s['revision'],'content'=>Support::encrypt($s),'updatedAt'=>time()],['revision'=>$old]);Store::audit('worker','provider_circuit',$channel,['code'=>$code]);}));}
    public static function resultCircuit($delivery,Result $result): void {
        $channel=$delivery['channel'];if(in_array($result->code,['credentials_invalid','provider_reputation'],true)){self::circuit($channel,$result->code);return;}
        if($result->code==='provider_rate_limit')return;
        $open=Store::retry(fn()=>Store::tx(function()use($delivery,$result){$id=hash('sha256','circuit|'.$delivery['channel'].'|'.$delivery['providerAccount']);$old=Store::get('counters',$id);$count=$result->kind==='accepted'?0:((int)($old['windowEnd']??0)>time()?(int)$old['used']+1:1);$r=['id'=>$id,'used'=>$count,'windowEnd'=>time()+900,'revision'=>($old['revision']??0)+1];if($old)Store::cas('counters',$r,['revision'=>$old['revision']]);else Store::insert('counters',$r);return $count>=5;}));
        if($open)self::circuit($channel,'persistent_provider_errors');
    }
    public static function checkReputation(): void {
        $s=self::get();foreach($s['providers'] as $channel=>$provider){if(empty($provider['enabled']))continue;$m=Store::aggregate('provider_reputation',['since'=>time()-86400,'channel'=>$channel,'account'=>$provider['account']])[0];$accepted=(int)$m['accepted'];if($accepted<max(1,$s['limits']['reputationMinAccepted']))continue;
            if(((int)$m['complaints']>0&&(int)$m['complaints']*10000>=$accepted*$s['limits']['complaintPerTenThousand'])||((int)$m['bounced']>0&&(int)$m['bounced']*10000>=$accepted*$s['limits']['bouncePerTenThousand']))self::circuit($channel,'provider_reputation');
        }
    }
}
