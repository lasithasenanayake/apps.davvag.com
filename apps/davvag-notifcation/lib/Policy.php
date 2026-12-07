<?php
namespace davvag_notification;

final class Policy {
    public static function globalGate(): void {self::gate('tenant-policy');}
    public static function identity($channel,$contact): string {return Support::digest(Support::tenant().'|'.$channel.'|'.($channel==='email'?strtolower($contact):$contact));}
    public static function consentId($identity,$purpose,$scope='tenant'): string{return hash('sha256',$identity.'|'.$purpose.'|'.$scope);}
    /** CAS counters are called only inside the enqueue/submission transaction. */
    public static function reserve($dimensions): void {
        ksort($dimensions);
        foreach($dimensions as $key=>$spec){[$amount,$cap,$until]=$spec;$id=hash('sha256',$key);$old=Store::get('counters',$id);$used=$old&&(int)$old['windowEnd']>time()?(int)$old['used']:0;if($used+$amount>$cap)Support::fail('quota_exceeded',429);
            $row=['id'=>$id,'used'=>$used+$amount,'windowEnd'=>$until,'revision'=>($old['revision']??0)+1];if($old)Store::cas('counters',$row,['revision'=>(int)$old['revision']]);else Store::insert('counters',$row);
        }
    }
    public static function gate($identity): void {self::reserve(['gate|'.$identity=>[1,PHP_INT_MAX,time()+86400]]);}
    public static function suppression($identity,$purpose): ?array {
        foreach(['all',$purpose] as $scope){$r=Store::get('suppressions',self::consentId($identity,$scope));if($r&&($r['active']??false))return $r;}return null;
    }
    public static function suppress($identity,$purpose,$reason,$actor): void {
        Store::retry(fn()=>Store::tx(function()use($identity,$purpose,$reason,$actor){self::suppressInside($identity,$purpose,$reason,$actor);}));
    }
    public static function suppressInside($identity,$purpose,$reason,$actor): void {
        self::gate($identity);$id=self::consentId($identity,$purpose);$old=Store::get('suppressions',$id);if($old&&!empty($old['active'])&&$old['reason']===$reason)return;$row=['id'=>$id,'identity'=>$identity,'purpose'=>$purpose,'active'=>true,'reason'=>$reason,'createdAt'=>time(),'revision'=>($old['revision']??0)+1];if($old)Store::cas('suppressions',$row,['revision'=>$old['revision']]);else Store::insert('suppressions',$row);Store::audit($actor,'suppress',$identity,['purpose'=>$purpose,'reason'=>$reason]);
    }
    /** A missing sender record means allowed. Legacy explicit bans remain effective. */
    public static function senderBlocked($owner): bool {
        return !empty(Store::get('consents',hash('sha256','sender|'.$owner))['revoked'])
            || !empty(Store::get('consents',hash('sha256','organizer|'.$owner))['revoked'])
            || !empty(Store::get('moderation',hash('sha256','owner:'.$owner))['suspended']);
    }
    public static function senderDecision($owner,$blocked,$reason,$actor): void {
        $owner=Support::text($owner,100,true);if(!is_bool($blocked))Support::fail('invalid_sender_status');
        $id=hash('sha256','sender|'.$owner);$old=Store::get('consents',$id);
        $row=['id'=>$id,'identity'=>$owner,'purpose'=>'sender','verified'=>false,'revoked'=>$blocked,'evidence'=>$reason,'source'=>'admin_sender_blocklist','at'=>time(),'revision'=>($old['revision']??0)+1,'lastInteractionAt'=>0,'authorizedInteraction'=>false,'account'=>''];
        if($old)Store::cas('consents',$row,['revision'=>$old['revision']]);else Store::insert('consents',$row);
        // Unblock explicitly clears older organizer/owner bans too; recipient and event bans stay intact.
        if(!$blocked){$old=Store::get('consents',hash('sha256','organizer|'.$owner));if($old&&!empty($old['revoked'])){$old['revoked']=false;Store::change('consents',$old);}
            $old=Store::get('moderation',hash('sha256','owner:'.$owner));if($old&&!empty($old['suspended'])){$old['suspended']=false;Store::change('moderation',$old);}}
        Store::audit($actor,$blocked?'sender_blocked':'sender_unblocked',$owner,['reason'=>$reason]);
    }
    public static function senderBlocks($offset=0): array {
        $rows=Store::rows('consents',[Store::eq('purpose','sender')],100,$offset);
        return array_map(fn($r)=>['owner'=>$r['identity'],'blocked'=>self::senderBlocked($r['identity']),'reason'=>$r['evidence'],'at'=>(int)$r['at']],$rows);
    }
    /** Operational policy flags only; never expose contacts, content or invitation links. */
    public static function reviewStatus($delivery): array {
        $required=$delivery['sourceApp']==='davvag-events'&&$delivery['channel']!=='email';
        $organizer=$required?Store::get('consents',hash('sha256','organizer|'.$delivery['owner'])):null;
        $decision=Store::get('moderation',$delivery['id']);
        return ['automaticEmail'=>$delivery['channel']==='email','senderBlocked'=>self::senderBlocked($delivery['owner']),'organizerRequired'=>$required,'organizerVerified'=>$required&&!empty($organizer['verified'])&&empty($organizer['revoked']),'organizerRevoked'=>!empty($organizer['revoked']),'messageApproved'=>!empty($decision['approved'])];
    }
    public static function reviewCode($delivery): string {
        $review=self::reviewStatus($delivery);
        return $review['organizerRequired']&&!$review['organizerVerified']?'organizer_verification_required':'recipient_or_content_review_required';
    }
    public static function evaluate($d,$snapshot,$dispatch=false): string {
        $s=Settings::get();$provider=$s['providers'][$d['channel']]??[];
        if(self::suppression($d['recipientHash'],$d['purpose']))return 'suppressed';
        if(self::senderBlocked($d['owner']))return 'blocked';
        foreach(['owner:'.$d['owner'],'event:'.$d['sourceReference']] as $scope)if(Store::get('moderation',hash('sha256',$scope))['suspended']??false)return 'blocked';
        if($dispatch&&($s['paused']||empty($provider['enabled'])))return 'paused';
        if(!Templates::enabled($snapshot['template']))return 'blocked';
        $decision=Store::get('moderation',$d['id']);if($decision&&empty($decision['approved']))return 'blocked';
        if($d['sourceApp']==='davvag-events'&&$d['channel']==='email'){$consent=Store::get('consents',self::consentId($d['recipientHash'],$d['purpose']));if(!empty($consent['revoked']))return 'blocked';}
        if($d['sourceApp']==='davvag-events'&&$d['channel']!=='email'){
            $organizer=Store::get('consents',hash('sha256','organizer|'.$d['owner']));if(empty($organizer['verified'])||!empty($organizer['revoked']))return 'pending_review';
            $consent=Store::get('consents',self::consentId($d['recipientHash'],$d['purpose']));$decision=Store::get('moderation',$d['id']);
            if((empty($consent['verified'])||!empty($consent['revoked']))&&empty($decision['approved']))return 'pending_review';
            foreach($snapshot['variables'] as $name=>$value)if($name!=='url'&&preg_match('~(?:https?://|www\.|\b(?:bit\.ly|tinyurl\.com)/)~i',$value)&&empty($decision['approved']))return 'pending_review';
        }
        if(in_array($d['channel'],['text','whatsapp','messenger'],true)){
            $consent=Store::get('consents',self::consentId($d['recipientHash'],$d['purpose']));if(empty($consent['verified'])||!empty($consent['revoked']))return 'blocked';
            if($d['channel']==='messenger'){$interaction=Store::get('consents',self::consentId($d['recipientHash'],'conversation'));if((int)($interaction['lastInteractionAt']??0)<time()-86400||($interaction['account']??'')!==($provider['account']??'')||empty($interaction['authorizedInteraction']))return 'blocked';}
        }
        return 'queued';
    }
    public static function enqueueQuotas($d): void {
        $l=Settings::get()['limits'];$now=time();$minute=intdiv($now,60)*60;$day=intdiv($now,86400)*86400;$quarter=intdiv($now,900)*900;$security=$d['priority']===0;
        self::gate($d['recipientHash']);$prefix=Support::tenant().'|';$spec=[];
        $add=function($key,$cap,$until)use(&$spec,$prefix){$spec[$prefix.$key]=[1,$cap,$until];};
        $add('tenant|'.($security?'security':'normal').'|'.$day,$security?$l['securityDay']:$l['tenantDay'],$day+86400);
        $add('owner|'.$d['owner'].'|'.$minute,$security?$l['securityMinute']:$l['ownerMinute'],$minute+60);
        $add('ownerday|'.$d['owner'].'|'.$day,$security?100:$l['ownerDay'],$day+86400);
        $add('event|'.$d['sourceApp'].'|'.$d['sourceReference'].'|'.$day,$security?100:$l['eventDay'],$day+86400);
        $add('recipient|'.$d['recipientHash'].'|'.$day,$security?10:$l['recipientDay'],$day+86400);
        $add('recipientpurpose|'.$d['recipientHash'].'|'.$d['purpose'].'|'.$quarter,1,$quarter+900);
        $add('ip|'.$d['ipHash'].'|'.$minute, $security?10:30,$minute+60);
        $spec['backlog|'.$d['owner']]=[1,$l['pendingOwner'],2147483647];self::reserve($spec);
        // Sliding cooldown cannot be bypassed at fixed-window edges or with a new operation key.
        $id=hash('sha256','cooldown|'.$d['recipientHash'].'|'.$d['purpose']);$old=Store::get('counters',$id);if($old&&(int)$old['windowEnd']>$now)Support::fail('recipient_cooldown',429);$row=['id'=>$id,'used'=>1,'windowEnd'=>$now+($security?60:900),'revision'=>($old['revision']??0)+1];if($old)Store::cas('counters',$row,['revision'=>$old['revision']]);else Store::insert('counters',$row);
    }
    public static function dispatchQuotas($d,$snapshot,$provider): void {
        $l=Settings::get()['limits'];$m=intdiv(time(),60)*60;$day=intdiv(time(),86400)*86400;$security=$d['priority']===0;$cost=($provider['unitCostMicros']??0)*($d['channel']==='text'?Providers::segments($snapshot['rendered']['text']):1);
        $domain=$d['channel']==='email'?explode('@',$snapshot['recipient'])[1]:$d['channel'];$prefix=Support::tenant().'|dispatch|';
        $dimensions=[
            $prefix.'provider|'.$d['channel'].'|'.($provider['account']??'').'|'.$m=>[1,$l['providerMinute'],$m+60],
            $prefix.'channel|'.$d['channel'].'|'.$m=>[1,$l['channelMinute'],$m+60],
            $prefix.'domain|'.$domain.'|'.$m=>[1,$security?max(10,$l['domainMinute']):$l['domainMinute'],$m+60],
            $prefix.'owner|'.$d['owner'].'|'.$m=>[1,$security?10:$l['ownerDispatchMinute'],$m+60],
            $prefix.'event|'.$d['sourceReference'].'|'.$m=>[1,$security?10:$l['eventDispatchMinute'],$m+60],
            $prefix.'cost|'.$day=>[$cost,$l['spendDayMicros'],$day+86400]
        ];
        // Shared hard caps plus protected headroom. Invitation traffic cannot consume
        // the capacity reserved for transactional and security producers.
        foreach(['provider|'.$d['channel'].'|'.($provider['account']??'')=>$l['providerMinute'],'channel|'.$d['channel']=>$l['channelMinute'],'domain|'.$domain=>$l['domainMinute']] as $scope=>$cap){$reserve=$cap>=5?min(5,max(1,intdiv($cap,5))):0;if(!$security)$dimensions[$prefix.'nonsecurity|'.$scope.'|'.$m]=[1,max(0,$cap-$reserve),$m+60];if($d['priority']===2)$dimensions[$prefix.'invitations|'.$scope.'|'.$m]=[1,max(0,$cap-2*$reserve),$m+60];}
        self::reserve($dimensions);
    }
    public static function release(&$d): void {
        if(!empty($d['capacityReleased']))return;$id=hash('sha256','backlog|'.$d['owner']);$old=Store::get('counters',$id);if($old){$row=$old;$row['used']=max(0,(int)$old['used']-1);$row['revision']++;Store::cas('counters',$row,['revision'=>$old['revision']]);}$d['capacityReleased']=true;
    }
}
