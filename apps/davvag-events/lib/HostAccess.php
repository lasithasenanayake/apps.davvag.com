<?php
namespace davvag_events;

/** Policy is tenant-wide; assignments and zero-credit grants are bounded per profile. */
final class HostAccess {
    const SCOPE='One-time unlock for this authenticated profile in this tenant, across its occasions.';
    public static function registry() {return ['paid_event'=>'Paid event creation','seating'=>'Seating management','guest_media'=>'Guest media collection','advanced_cards'=>'Advanced vector card tools'];}
    public static function policy($record=null) {
        $record=$record??AdminSettings::record();$p=$record['state']['access']??[];
        $p+=['freeAllowed'=>true,'paidAllowed'=>true,'creditsEnabled'=>false,'features'=>[]];
        foreach(self::registry() as $id=>$label)$p['features'][$id]=($p['features'][$id]??[])+['enabled'=>true,'free'=>'included','paid'=>'included','price'=>0];
        return $p;
    }
    public static function validate($input) {
        if(!is_array($input))Support::fail('POLICY','Enter an access policy.');$p=[];
        foreach(['freeAllowed','paidAllowed','creditsEnabled'] as $k){if(!isset($input[$k])||!is_bool($input[$k]))Support::fail('POLICY','Choose each host access setting.');$p[$k]=$input[$k];}
        $p['features']=[];
        foreach(self::registry() as $id=>$label){$f=$input['features'][$id]??[];
            if(!isset($f['enabled'])||!is_bool($f['enabled']))Support::fail('POLICY','Choose the enabled state for '.$label.'.');
            $p['features'][$id]=['enabled'=>$f['enabled'],'free'=>Support::choice($f['free']??'',['included','credits','unavailable']),'paid'=>Support::choice($f['paid']??'',['included','credits','unavailable']),'price'=>Support::integer($f['price']??-1,0,1000000)];
        }return $p;
    }
    public static function profile($id) {
        if(!defined('DATASTORE_DOMAIN'))return ['revision'=>0,'state'=>[]];
        if(!preg_match('/^[1-9][0-9]{0,9}$/D',(string)$id))Support::fail('PROFILE','Choose an authenticated profile.');
        return Store::connection('__events_host__:'.(string)$id);
    }
    public static function tier($id) {return self::profile($id)['state']['tier']??'free';}
    public static function assertHost($id) {$p=self::policy();if(empty($p[self::tier($id).'Allowed']))Support::fail('HOST_TIER','Your host tier cannot create or publish new occasions. Existing records and commitments remain accessible.',403);}
    public static function key($profile,$feature) {return 'event-feature:'.hash('sha256',(defined('DATASTORE_DOMAIN')?DATASTORE_DOMAIN:'standalone').'|'.$profile.'|'.$feature);}
    public static function ledger() {
        $path=TENANT_RESOURCE_LOCATION.'/apps/davvag-credit-points/lib/CreditLedgerService.php';
        if(!is_file($path))Support::fail('CREDITS_UNAVAILABLE','The credit wallet is unavailable. Retry later.',503);
        require_once $path;return new \davvag_credit_points\CreditLedgerService();
    }
    public static function spend($ledger,$profile,$feature,$includeReversed=false) {
        return $ledger->database()->one("SELECT t.id FROM davvag_credit_transaction t JOIN davvag_credit_program p ON p.id=t.program_id WHERE p.code='CREDIT' AND t.idempotency_key=? AND t.actor_profile_id=? AND t.source_app='davvag-events' AND t.reference_type='occasion-feature' AND t.reference_id=? AND t.status='POSTED' AND t.transaction_type='SPEND'".($includeReversed?'':" AND NOT EXISTS (SELECT 1 FROM davvag_credit_transaction r WHERE r.original_transaction_id=t.id AND r.status='POSTED')").' LIMIT 1','sis',[self::key($profile,$feature),(int)$profile,$feature]);
    }
    public static function effective($profile,$feature,$record=null,$ledger=null) {
        if(!isset(self::registry()[$feature]))Support::fail('FEATURE','Unknown Events feature.');
        $record=$record??AdminSettings::record();$p=self::policy($record);$host=self::profile($profile);$tier=$host['state']['tier']??'free';$f=$p['features'][$feature];
        $out=['id'=>$feature,'label'=>self::registry()[$feature],'price'=>$f['price'],'revision'=>(int)$record['revision'],'tier'=>$tier,'tierRevision'=>(int)$host['revision'],'scope'=>self::SCOPE,'allowed'=>false,'state'=>'unavailable'];
        $out['quote']=hash('sha256',json_encode([$profile,$feature,$out['revision'],$out['tierRevision'],$tier,$p]));
        if(!$f['enabled'])return $out+['message'=>'Disabled by the administrator; saved artifacts remain readable.'];
        if($f[$tier]==='included'){$out['allowed']=true;$out['state']='included';return $out;}
        if(isset($host['state']['zeroGrants'][$feature])){$out['allowed']=true;$out['state']='purchased';return $out;}
        try{if(self::spend($ledger??self::ledger(),$profile,$feature)){$out['allowed']=true;$out['state']='purchased';return $out;}}
        catch(\Throwable $err){$out['walletUnavailable']=true;}
        if($f[$tier]==='credits'&&$p['creditsEnabled'])$out['state']='credits';
        return $out;
    }
    public static function requireFeature($profile,$feature) {
        $f=self::effective($profile,$feature);if(!$f['allowed'])Support::fail(!empty($f['walletUnavailable'])?'CREDITS_UNAVAILABLE':'FEATURE_LOCKED',$f['label'].' is locked. Review host feature access and unlock it if available.',!empty($f['walletUnavailable'])?503:403);
    }
    public static function view($actor,$ledger=null) {
        $record=AdminSettings::record();$features=[];foreach(self::registry() as $id=>$label)$features[]=self::effective($actor['id'],$id,$record,$ledger);
        $wallet=['available'=>false,'balance'=>null];try{
            $ledger=$ledger??self::ledger();
            // Read through the existing ledger adapter without creating a user wallet on Session.
            $row=$ledger->database()->one("SELECT w.available_balance,w.status FROM davvag_credit_wallet w JOIN davvag_credit_program p ON p.id=w.program_id WHERE p.code='CREDIT' AND p.status='ACTIVE' AND w.owner_profile_id=? AND w.wallet_type='USER_WALLET' LIMIT 1",'i',[(int)$actor['id']]);
            $wallet=['available'=>!$row||$row->status==='ACTIVE','balance'=>$row?(int)$row->available_balance:0];
        }catch(\Throwable $e){}
        $p=self::policy($record);$tier=self::tier($actor['id']);return ['tier'=>$tier,'canCreate'=>$p[$tier.'Allowed'],'features'=>$features,'wallet'=>$wallet,'scope'=>self::SCOPE];
    }
    public static function unlock($actor,$in,$ledger=null) {
        $profile=$actor['id'];$id=Support::choice($in['featureId']??'',array_keys(self::registry()));$record=AdminSettings::record();$f=self::effective($profile,$id,$record,$ledger);
        if($f['allowed'])return ['featureId'=>$id,'alreadyUnlocked'=>true];
        if($f['state']!=='credits')Support::fail('FEATURE_UNAVAILABLE','This feature cannot currently be unlocked.',403);
        if(($in['confirmed']??false)!==true||!is_string($in['quote']??null)||!hash_equals($f['quote'],$in['quote'])||Support::integer($in['price']??-1,0,1000000)!==$f['price'])Support::fail('STALE_QUOTE','Feature price or eligibility changed. Refresh access and confirm again.',409);
        if($f['price']===0){
            $host=self::profile($profile);$host['state']['zeroGrants'][$id]=['at'=>Support::now(),'policyRevision'=>$f['revision']];
            try{Store::saveConnection($host);}catch(Fault $e){if($e->reason!=='CONFLICT'||empty(self::profile($profile)['state']['zeroGrants'][$id]))throw $e;}
        }else{
            try{
                $ledger=$ledger??self::ledger();
                if(self::spend($ledger,$profile,$id,true)&&!self::spend($ledger,$profile,$id))Support::fail('FEATURE_REVERSED','This feature spend was reversed. Contact an administrator before purchasing again.',409);
                // Context is stable across quotes and tabs. The ledger serializes and deduplicates this exact purchase.
                $ledger->debit((int)$profile,$f['price'],['programCode'=>'CREDIT','sourceApp'=>'davvag-events','referenceType'=>'occasion-feature','referenceId'=>$id,'idempotencyKey'=>self::key($profile,$id),'description'=>'Unlock Events feature: '.self::registry()[$id],'actorProfileId'=>(int)$profile]);
                if(!self::spend($ledger,$profile,$id))Support::fail('FEATURE_REVERSED','A posted, unreversed feature spend is required.',409);
            }catch(Fault $e){throw $e;}catch(\Throwable $e){
                // Another tab or an interrupted response may already have completed the spend.
                try{if($ledger&&self::spend($ledger,$profile,$id))return ['featureId'=>$id,'alreadyUnlocked'=>true];}catch(\Throwable $ignored){}
                if(stripos($e->getMessage(),'Insufficient')!==false)Support::fail('INSUFFICIENT_CREDITS','Your wallet needs more credits for this feature.',402);
                Support::fail('CREDITS_UNAVAILABLE','Purchase could not be confirmed. Refresh access and retry; a completed spend is recovered automatically.',503);
            }
        }
        return ['featureId'=>$id,'alreadyUnlocked'=>false];
    }
    public static function searchProfiles($in) {
        AdminSettings::authorize();$q=Support::text($in['search']??'',80,true);
        // Exact numeric IDs provide a bounded, authorized lookup without copying an account directory.
        $id=Support::integer($q,1,2147483647);$rows=Store::rows('profile',[['column'=>'id','operator'=>'=','value'=>$id]],1);$out=[];
        foreach($rows as $r){$host=self::profile($r->id);$out[]=['id'=>(string)$r->id,'label'=>Support::text((string)($r->name??$r->fullname??('Profile '.$r->id)),180),'tier'=>$host['state']['tier']??'free','revision'=>(int)$host['revision']];}return ['profiles'=>$out];
    }
    public static function assignTier($in) {
        $user=AdminSettings::authorize();$id=Support::integer($in['profileId']??0,1,2147483647);
        if(!Store::rows('profile',[['column'=>'id','operator'=>'=','value'=>$id]],1))Support::fail('PROFILE','Profile not found.',404);
        $host=self::profile($id);if(Support::integer($in['revision']??-1,0,2147483647)!==(int)$host['revision'])Support::fail('CONFLICT','This tier assignment changed. Look up the profile again.',409);
        $host['state']['tier']=Support::choice($in['tier']??'',['free','paid']);$host['state']['updatedBy']=(string)$user->userid;$host['state']['updatedAt']=Support::now();Store::saveConnection($host);
        return ['id'=>(string)$id,'tier'=>$host['state']['tier'],'revision'=>(int)$host['revision']];
    }
}
