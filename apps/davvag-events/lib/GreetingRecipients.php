<?php
namespace davvag_events;

/** Recipient contacts and messages stay inside the owner-controlled SOSSData aggregate. */
final class GreetingRecipients {
    public static function assertGreeting($e) {
        if(OccasionRules::snapshot($e)['contentType']!=='greeting')Support::fail('GREETING_ONLY','Recipient cards are available for standalone greetings.',409);
        if(in_array($e['status'],['cancelled','archived'],true))Support::fail('EVENT_CLOSED','This greeting is no longer available.',410);
    }
    public static function index($e,$id) {
        foreach($e['greetingRecipients']??[] as $i=>$r)if($r['id']===$id)return $i;
        Support::fail('RECIPIENT','Greeting recipient not found.',404);
    }
    public static function save(&$e,$in) {
        self::assertGreeting($e);$rows=$e['greetingRecipients']??[];$id=$in['recipientId']??'';
        $i=$id!==''?self::index($e,$id):count($rows);
        if(!empty($in['remove'])){
            if($id==='')Support::fail('RECIPIENT','Choose a recipient to remove.');
            self::revoke($e,$id);array_splice($rows,$i,1);$e['greetingRecipients']=$rows;return ['removed'=>true];
        }
        if($id===''&&count($rows)>=500)Support::fail('RECIPIENT_LIMIT','A greeting can have at most 500 recipients.',409);
        $old=$rows[$i]??null;
        $inherit=$in['useMainMessage']??true;if(!is_bool($inherit))Support::fail('VALIDATION','Choose whether to use the main greeting message.');
        $row=['id'=>$old['id']??Support::id(),'name'=>Support::text($in['name']??'',240,true),'email'=>Support::email($in['email']??''),'emailConsent'=>($in['emailConsent']??false)===true,'useMainMessage'=>$inherit,'message'=>$inherit?'':Support::text($in['message']??'',4000,true),'delivery'=>$old['delivery']??'not_sent'];
        if($old&&($old['email']!==$row['email']||$old['name']!==$row['name']||$old['message']!==$row['message']||$old['useMainMessage']!==$row['useMainMessage']||$old['emailConsent']!==$row['emailConsent'])){
            self::cancelQueued($e,$row['id']);$row['delivery']='not_sent';
            // A contact address change invalidates links already sent to the old address.
            if($old['email']!==$row['email'])self::revoke($e,$row['id']);
        }
        $rows[$i]=$row;$e['greetingRecipients']=array_values($rows);return ['recipient'=>$row];
    }
    private static function cancelQueued(&$e,$id) {
        foreach($e['jobs'] as &$job)if($job['type']==='greeting_email'&&$job['reference']===$id&&$job['status']==='queued'){$job['status']='failed';$job['reason']='Recipient details or link changed. Queue a new greeting.';$job['payload']=[];}unset($job);
    }
    public static function revoke(&$e,$id) {
        foreach($e['tokens'] as &$token)if($token['scope']==='greeting'&&$token['reference']===$id)$token['revoked']=true;unset($token);
        self::cancelQueued($e,$id);
        foreach($e['greetingRecipients']??[] as $i=>$r)if($r['id']===$id&&$r['delivery']==='queued')$e['greetingRecipients'][$i]['delivery']='not_sent';
    }
    public static function link(&$e,$id,$revokeOnly=false) {
        self::assertGreeting($e);self::index($e,$id);
        if(!$revokeOnly&&(!$e['published']||!in_array($e['status'],['published','closed'],true)))Support::fail('PUBLISH','Publish this greeting before creating recipient links.',409);
        self::revoke($e,$id);if($revokeOnly)return ['revoked'=>true];
        $secret=Domain::issue($e,'greeting',$id);
        return ['url'=>Support::publicUrl($e['id'],$secret),'recipientId'=>$id];
    }
    public static function invitation($e,$id) {
        $r=$e['greetingRecipients'][self::index($e,$id)];$d=OccasionRules::publicSnapshot($e);
        if($d['contentType']!=='greeting')Support::fail('GREETING_ONLY','This personal greeting is unavailable.',404);
        $d['recipient']=$r['name'];$d['personalizedGreeting']=true;if(!$r['useMainMessage'])$d['message']=$r['message'];return $d;
    }
    public static function queue(&$e,$in) {
        self::assertGreeting($e);$id=$in['recipientId']??'';$i=self::index($e,$id);$r=$e['greetingRecipients'][$i];
        if(!$r['email']||!$r['emailConsent'])Support::fail('CONSENT','Add an email address and confirm permission to send this greeting.');
        $op=Support::text($in['operation']??'',80,true);$key='greeting-mail-'.$id.'-'.$op;
        foreach($e['jobs'] as $job)if($job['key']===$key)return ['queued'=>true,'jobId'=>$job['id']];
        $resend=Jobs::resendDetails($e,'greeting_email',$id,$in);$link=self::link($e,$id);$token=$e['tokens'][array_key_last($e['tokens'])];
        $payload=['url'=>$link['url'],'email'=>$r['email'],'name'=>$r['name'],'tokenHash'=>$token['hash'],'publishedRevision'=>$e['publishedRevision'],'resend'=>$resend];
        $job=Jobs::enqueue($e,'greeting_email',$id,$key,['delivery'=>Jobs::protectDelivery($payload)]);
        $e['greetingRecipients'][$i]['delivery']='queued';return ['queued'=>true,'jobId'=>$job];
    }
    public static function delivery($e,$job) {
        self::assertGreeting($e);$r=$e['greetingRecipients'][self::index($e,$job['reference'])];$p=Jobs::deliveryPayload($job);
        if(!$r['emailConsent']||!$r['email']||!hash_equals($r['email'],$p['email'])||$r['name']!==$p['name'])Support::fail('CONSENT','Recipient contact or permission changed. Queue a new greeting.',409);
        $valid=false;foreach($e['tokens'] as $t)if($t['scope']==='greeting'&&$t['reference']===$r['id']&&hash_equals($t['hash'],$p['tokenHash'])&&!$t['revoked']&&$t['expires']>Support::now())$valid=true;
        if(!$valid)Support::fail('CREDENTIAL','The queued greeting link expired or was replaced. Queue a new greeting.',410);
        if(!$e['published']||!in_array($e['status'],['published','closed'],true))Support::fail('PUBLISH','This greeting is not published.',409);
        return ['recipient'=>$r,'invitation'=>self::invitation($e,$r['id']),'url'=>$p['url']];
    }
}
