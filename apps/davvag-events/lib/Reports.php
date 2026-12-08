<?php
namespace davvag_events;

final class Reports {
    /** Record a successful personal-card load, once per recipient/session in 30 minutes. */
    public static function recordOpen($event): void {
        $scope=OccasionRules::snapshot($event,true)['contentType']==='greeting'?'greeting':'rsvp';
        try{$token=Domain::capability($event,$scope);}catch(Fault $ignored){return;}
        $key=$scope.'|'.$token['reference'];
        if(($_SESSION['davvag_events_opened'][$event['id']][$key]??0)>time()-1800)return;
        // A separate projection leaves host edits and worker revisions untouched.
        try{
            for($attempt=0;$attempt<3;$attempt++){
                $e=Store::load($event['id']);
                Domain::gate($e);Domain::publicView($e);$t=Domain::capability($e,$scope);
                if($scope==='greeting')GreetingRecipients::index($e,$t['reference']);else Domain::partyIndex($e,$t['reference']);
                $id=hash('sha256',$e['id'].'|'.$key);$rows=Store::rows('davvag_events_card_opens',[['column'=>'id','operator'=>'=','value'=>$id]],1);$old=$rows[0]??null;
                $now=Support::now();$row=(object)['id'=>$id,'eventId'=>$e['id'],'scope'=>$scope,'reference'=>$t['reference'],'firstAt'=>$old->firstAt??$now,'lastAt'=>$now,'count'=>min(2147483647,($old->count??0)+1)];
                $reply=$old?\SOSSData::UpdateIf('davvag_events_card_opens',$row,['count'=>(int)$old->count]):\SOSSData::Insert('davvag_events_card_opens',$row);
                if(!$old&&empty($reply->success)&&preg_match('/Duplicate entry|\b1062\b/i',(string)($reply->message??'')))continue;
                Store::checked('davvag_events_card_opens',$reply);
                if($old&&($reply->affectedRows??0)!==1)continue;
                $_SESSION['davvag_events_opened'][$e['id']][$key]=time();return;
            }
        }catch(\Throwable $error){Diagnostics::exception($error);}
    }

    public static function view($event,$actor): array {
        Identity::authorize($event,$actor,'reports');$deliveries=[];$available=true;
        $event['cardOpens']=self::opens($event['id']);
        try{
            require_once TENANT_RESOURCE_LOCATION.'/apps/davvag-notifcation/lib/bootstrap.php';
            $deliveries=\davvag_notification\EventsBridge::ownerReport($event,$actor);
        }catch(\Throwable $error){$available=false;Diagnostics::exception($error);}
        return self::build($event,$deliveries,$available);
    }

    public static function opens($eventId): array {
        $result=[];foreach(Store::rows('davvag_events_card_opens',[['column'=>'eventId','operator'=>'=','value'=>$eventId]],1000) as $row)$result[$row->scope.'|'.$row->reference]=['firstAt'=>$row->firstAt,'lastAt'=>$row->lastAt,'count'=>(int)$row->count];
        return $result;
    }

    public static function remove($eventId): void {
        $rows=Store::rows('davvag_events_card_opens',[['column'=>'eventId','operator'=>'=','value'=>$eventId]],1000);
        if($rows)Store::checked('davvag_events_card_opens',\SOSSData::Delete('davvag_events_card_opens',array_map(fn($row)=>(object)['id'=>$row->id],$rows)));
    }

    /** Pure report projection: one row per invitation party or greeting recipient. */
    public static function build($event,$deliveries,$available=true): array {
        $greeting=OccasionRules::snapshot($event)['contentType']==='greeting';$scope=$greeting?'greeting':'rsvp';
        $rows=[];$counts=['recipients'=>0,'opened'=>0,'unopened'=>0,'opens'=>0,'openRate'=>0];
        foreach(($greeting?($event['greetingRecipients']??[]):$event['parties']) as $recipient){
            $open=$event['cardOpens'][$scope.'|'.$recipient['id']]??[];
            $names=[];if(!$greeting)foreach($event['guests'] as $guest)if($guest['partyId']===$recipient['id'])$names[]=$guest['name'];
            $rows[$recipient['id']]=['id'=>$recipient['id'],'name'=>$greeting?$recipient['name']:$recipient['label'],'guests'=>$names,'email'=>$recipient['email']??'','opened'=>!empty($open['count']),'openCount'=>$open['count']??0,'firstOpenedAt'=>$open['firstAt']??null,'lastOpenedAt'=>$open['lastAt']??null,'emailCount'=>0,'emailStatus'=>'not_sent','emailAt'=>null,'emailReason'=>''];
        }
        $emails=['total'=>0,'queued'=>0,'processing'=>0,'pending_review'=>0,'sent'=>0,'delivered'=>0,'bounced'=>0,'complaint'=>0,'failed'=>0,'blocked'=>0,'suppressed'=>0,'cancelled'=>0,'expired'=>0,'uncertain'=>0,'unavailable'=>0];
        $messages=[];$matched=[];
        foreach($deliveries as $d){
            if(($d['channel']??'')!=='email')continue;
            if(!empty($d['sourceJobId']))$matched[$d['sourceJobId']]=true;
            $messages[]=['reference'=>$d['recipientReference'],'status'=>self::emailStatus($d),'at'=>$d['createdAt']??0,'reason'=>$d['lastCode']??''];
        }
        foreach($event['jobs'] as $job){
            if(!in_array($job['type'],['email','greeting_email'],true)||isset($matched[$job['id']]))continue;
            $status=['done'=>'sent','running'=>'processing','relayed'=>'unavailable','failed'=>'failed','uncertain'=>'uncertain','queued'=>'queued'][$job['status']]??'unavailable';
            $messages[]=['reference'=>$job['reference'],'status'=>$status,'at'=>strtotime($job['createdAt']??$job['runAt'])?:0,'reason'=>$job['reason']??''];
        }
        foreach($messages as $message){
            $status=$message['status'];$emails['total']++;$emails[$status]++;
            if(!isset($rows[$message['reference']]))continue;
            $row=&$rows[$message['reference']];$row['emailCount']++;
            if(!$row['emailAt']||$message['at']>=strtotime($row['emailAt'])){
                $row['emailStatus']=$status;$row['emailAt']=$message['at']?gmdate('Y-m-d\TH:i:s\Z',$message['at']):null;$row['emailReason']=$message['reason'];
            }unset($row);
        }
        foreach($rows as $row){$counts['recipients']++;$counts[$row['opened']?'opened':'unopened']++;$counts['opens']+=$row['openCount'];}
        if($counts['recipients'])$counts['openRate']=round(100*$counts['opened']/$counts['recipients'],1);
        return ['cards'=>$counts,'email'=>$emails,'recipients'=>array_values($rows),'emailAvailable'=>$available,'recipientType'=>$greeting?'recipient':'invitation party'];
    }

    private static function emailStatus($d): string {
        $outcome=$d['outcome']??'';
        if(in_array($outcome,['delivered','bounced','complaint'],true))return $outcome;
        if($outcome==='rejected')return 'failed';
        if(($d['state']??'')==='uncertain'||$outcome==='unknown')return 'uncertain';
        if($outcome==='provider_accepted')return 'sent';
        if($outcome==='deferred')return 'processing';
        return ['queued'=>'queued','retry_wait'=>'queued','processing'=>'processing','pending_review'=>'pending_review','blocked'=>'blocked','suppressed'=>'suppressed','cancelled'=>'cancelled','expired'=>'expired','failed'=>'failed'][$d['state']??'']??'unavailable';
    }
}
