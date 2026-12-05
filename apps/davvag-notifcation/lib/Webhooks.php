<?php
namespace davvag_notification;

final class Webhooks {
    const MAX_BODY=131072;
    public static function verify($channel,$raw,$headers,$config): array {
        if(strlen($raw)>self::MAX_BODY)Support::fail('webhook_too_large',413);$headers=array_change_key_case($headers,CASE_LOWER);
        if($channel==='text'){
            $pairs=explode('&',$raw);if(count($pairs)>80)Support::fail('invalid_webhook',400);$params=[];foreach($pairs as $pair){$parts=explode('=',$pair,2);$key=urldecode($parts[0]);if(isset($params[$key])||str_contains($key,'['))Support::fail('invalid_form',400);$params[$key]=urldecode($parts[1]??'');}ksort($params,SORT_STRING);$canonical=$config['callbackUrl']??'';foreach($params as $key=>$value)$canonical.=$key.$value;
            if(!class_exists(\Twilio\Security\RequestValidator::class))Support::fail('twilio_sdk_missing',503);$validator=new \Twilio\Security\RequestValidator($config['authToken']??'');if(empty($config['authToken'])||!$validator->validate((string)($headers['x-twilio-signature']??''),$config['callbackUrl']??'',$params)||($params['AccountSid']??'')!==($config['account']??''))Support::fail('webhook_signature',403);
            if(!empty($params['Body'])&&in_array(strtoupper(trim($params['Body'])),['STOP','STOPALL','UNSUBSCRIBE','CANCEL','END','QUIT'],true)){if(($params['To']??'')!==($config['sender']??''))Support::fail('twilio_sender_binding',403);return [['messageId'=>$params['MessageSid']??'','type'=>'optout','timestamp'=>time(),'contact'=>Support::contact('text',$params['From']??'')]];}
            $map=['queued'=>'accepted','sending'=>'accepted','sent'=>'accepted','delivered'=>'delivered','undelivered'=>'bounced','failed'=>'rejected','read'=>'read'];$type=$map[$params['MessageStatus']??'']??null;if(!$type)return [];
            if(($params['ErrorCode']??'')==='21610')$type='optout';$event=['messageId'=>Support::text($params['MessageSid']??'',100,true),'type'=>$type,'timestamp'=>time()];if($type==='optout')$event['contact']=Support::contact('text',$params['To']??'');return [$event];
        }
        $body=json_decode($raw,true,32,JSON_THROW_ON_ERROR);if(!is_array($body))Support::fail('invalid_webhook',400);
        if($channel==='email'){
            if(($config['feedback']??'')!=='ses-sns'||!in_array($body['Type']??'',['Notification','SubscriptionConfirmation'],true)||($body['TopicArn']??'')!==($config['snsTopic']??'')||($body['SignatureVersion']??'')!=='2')Support::fail('sns_binding',403);
            $timestamp=strtotime($body['Timestamp']??'');if(!$timestamp||$timestamp>time()+300||$timestamp<time()-604800)Support::fail('webhook_timestamp',403);
            $region=explode(':',$body['TopicArn'])[3]??'';$url=parse_url($body['SigningCertURL']??'');if(($url['scheme']??'')!=='https'||($url['host']??'')!=='sns.'.$region.'.amazonaws.com'||isset($url['port'])||isset($url['user'])||!preg_match('~^/SimpleNotificationService-[a-zA-Z0-9]+\.pem$~D',$url['path']??''))Support::fail('sns_certificate_url',403);
            $fields=$body['Type']==='Notification'?['Message','MessageId','Subject','Timestamp','TopicArn','Type']:['Message','MessageId','SubscribeURL','Timestamp','Token','TopicArn','Type'];$canonical='';foreach($fields as $field){if($field==='Subject'&&!isset($body[$field]))continue;if(!is_string($body[$field]??null))Support::fail('invalid_sns',400);$canonical.=$field."\n".$body[$field]."\n";}
            $cert=$config['snsCertificatePem']??'';$info=openssl_x509_parse($cert);if(!$info||($info['validFrom_time_t']??PHP_INT_MAX)>time()||($info['validTo_time_t']??0)<time())Support::fail('sns_pinned_certificate_expired',503);
            $signature=base64_decode($body['Signature']??'',true);if($signature===false||openssl_verify($canonical,$signature,$cert,OPENSSL_ALGO_SHA256)!==1)Support::fail('webhook_signature',403);
            if($body['Type']==='SubscriptionConfirmation')return [['messageId'=>Support::text($body['MessageId'],200,true),'type'=>'subscription_confirmation','timestamp'=>$timestamp,'token'=>Support::text($body['Token'],5000,true)]];
            $ses=json_decode($body['Message'],true,32,JSON_THROW_ON_ERROR);$type=strtolower($ses['eventType']??$ses['notificationType']??'');$map=['send'=>'accepted','delivery'=>'delivered','bounce'=>'bounced','complaint'=>'complaint','reject'=>'rejected','deliverydelay'=>'deferred'];if(!isset($map[$type]))return [];
            $id=$ses['mail']['messageId']??'';$correlation='';$local='';foreach($ses['mail']['headers']??[] as $h){if(strtolower($h['name']??'')==='message-id')$correlation=$h['value']??'';if(strtolower($h['name']??'')==='x-davvag-delivery-id')$local=$h['value']??'';}
            $destination=$ses['mail']['destination']??[];if(count($destination)!==1||($ses['mail']['source']??'')!==($config['from']??''))Support::fail('ses_sender_recipient_binding',403);
            return [['messageId'=>Support::text($id,200,true),'localMessageId'=>$correlation,'localDeliveryId'=>$local,'recipientHash'=>Policy::identity('email',Support::contact('email',$destination[0])),'type'=>$map[$type],'timestamp'=>strtotime($ses[$type]['timestamp']??$ses['mail']['timestamp']??'')?:$timestamp,'hard'=>($ses['bounce']['bounceType']??'')==='Permanent']];
        }
        if(empty($config['appSecret'])||!hash_equals('sha256='.hash_hmac('sha256',$raw,$config['appSecret']),(string)($headers['x-hub-signature-256']??'')))Support::fail('webhook_signature',403);
        $events=[];
        if($channel==='whatsapp'){
            if(($body['object']??'')!=='whatsapp_business_account')Support::fail('meta_object_binding',403);
            foreach($body['entry']??[] as $entry){
                if((string)($entry['id']??'')!==(string)($config['businessId']??''))Support::fail('meta_account_binding',403);
                foreach($entry['changes']??[] as $change){$v=$change['value']??[];if((string)($v['metadata']['phone_number_id']??'')!==(string)($config['phoneId']??''))Support::fail('meta_phone_binding',403);
                    foreach($v['statuses']??[] as $status){$map=['sent'=>'accepted','delivered'=>'delivered','read'=>'read','failed'=>'rejected'];if(isset($map[$status['status']??'']))$events[]=['messageId'=>$status['id'],'type'=>$map[$status['status']],'timestamp'=>(int)$status['timestamp']];}
                    foreach($v['messages']??[] as $message){$type=in_array(strtoupper(trim($message['text']['body']??'')),['STOP','UNSUBSCRIBE'],true)?'optout':'interaction';$events[]=['messageId'=>$message['id'],'type'=>$type,'timestamp'=>(int)$message['timestamp'],'contact'=>Support::contact('whatsapp','+'.ltrim($message['from']??'','+'))];}
                }
            }
        }elseif($channel==='messenger'){
            if(($body['object']??'')!=='page')Support::fail('meta_object_binding',403);
            foreach($body['entry']??[] as $entry){if((string)($entry['id']??'')!==(string)($config['pageId']??''))Support::fail('meta_page_binding',403);foreach($entry['messaging']??[] as $event){foreach($event['delivery']['mids']??[] as $mid)$events[]=['messageId'=>$mid,'type'=>'delivered','timestamp'=>intdiv((int)($event['delivery']['watermark']??$event['timestamp']??0),1000)];
                if(isset($event['message']['mid'])&&empty($event['message']['is_echo'])){$type=in_array(strtoupper(trim($event['message']['text']??'')),['STOP','UNSUBSCRIBE'],true)?'optout':'interaction';$events[]=['messageId'=>$event['message']['mid'],'type'=>$type,'timestamp'=>intdiv((int)($event['timestamp']??0),1000),'contact'=>Support::contact('messenger',(string)($event['sender']['id']??''))];}
                // Read watermarks refer to a PSID and time, not a message ID. Retain as a separate protected signal.
                if(isset($event['read']['watermark']))$events[]=['messageId'=>'','type'=>'read_watermark','timestamp'=>intdiv((int)$event['read']['watermark'],1000),'contact'=>(string)($event['sender']['id']??'')];
            }}
        }else Support::fail('unsupported_webhook',404);
        if(count($events)>200)Support::fail('webhook_event_limit',413);return $events;
    }
    public static function receive($channel,$raw,$headers): array {
        $channel=Support::channel($channel);$config=Settings::get()['providers'][$channel]??[];$events=self::verify($channel,$raw,$headers,$config);$account=$config['account']??'';$stats=(object)['count'=>0];
        foreach($events as $event){$event['messageId']=Support::text($event['messageId'],200);$event['type']=Support::code($event['type']);$event['timestamp']=Support::integer($event['timestamp'],1,time()+300);
            // Providers without a per-event timestamp (Twilio) deduplicate by immutable body, not receipt time.
            $dedup=hash('sha256',Support::tenant().'|'.$channel.'|'.$account.'|'.hash('sha256',$raw).'|'.$event['messageId'].'|'.$event['type']);
            $inserted=Store::retry(fn()=>Store::tx(function()use($event,$dedup,$channel,$account,$raw){if(Store::get('provider_events',$dedup))return false;Store::insert('provider_events',['id'=>$dedup,'tenant'=>Support::tenant(),'channel'=>$channel,'account'=>$account,'messageId'=>$event['messageId'],'type'=>$event['type'],'eventAt'=>$event['timestamp'],'receivedAt'=>time(),'payload'=>Support::encrypt(['event'=>$event,'raw'=>$raw]),'status'=>'pending','deliveryId'=>'','revision'=>1]);return true;}));$stats->count+=(int)$inserted;
        }
        // Durable before acknowledgment; early callbacks remain pending for the worker.
        return ['persisted'=>$stats->count];
    }
    public static function reconcile($limit=100): int {
        $stats=(object)['count'=>0];
        foreach(Store::rows('provider_events',[Store::eq('status','pending')],$limit) as $row){Store::retry(fn()=>Store::tx(function()use($row,$stats){$row=Store::get('provider_events',$row['id']);if($row['status']!=='pending')return;$event=Support::decrypt($row['payload'])['event'];
            if($row['type']==='optout'&&!empty($event['contact'])){Policy::suppressInside(Policy::identity($row['channel'],$event['contact']),'all','provider_optout','webhook');$row['status']='processed';Store::change('provider_events',$row);$stats->count++;return;}
            if($row['type']==='subscription_confirmation'){$row['status']='requires_operator_confirmation';Store::change('provider_events',$row);$stats->count++;return;}
            if($row['type']==='interaction'&&!empty($event['contact'])){
                $identity=Policy::identity($row['channel'],$event['contact']);Policy::gate($identity);$id=Policy::consentId($identity,'conversation');$old=Store::get('consents',$id);$record=['id'=>$id,'identity'=>$identity,'purpose'=>'conversation','verified'=>!empty($old['verified']),'revoked'=>!empty($old['revoked']),'evidence'=>'Verified provider interaction; not blanket marketing consent.','source'=>'signed_provider_webhook','at'=>time(),'revision'=>($old['revision']??0)+1,'lastInteractionAt'=>max((int)($old['lastInteractionAt']??0),(int)$row['eventAt']),'authorizedInteraction'=>true,'account'=>$row['account']];if($old)Store::cas('consents',$record,['revision'=>$old['revision']]);else Store::insert('consents',$record);$row['status']='processed';Store::change('provider_events',$row);$stats->count++;return;
            }
            if($row['type']==='read_watermark'){$row['status']='signal_only';Store::change('provider_events',$row);$stats->count++;return;}
            $jobs=Store::rows('deliveries',[Store::eq('providerAccount',$row['account']),Store::eq('channel',$row['channel']),Store::eq('providerMessageId',$row['messageId'])],2);
            if(count($jobs)!==1&&!empty($event['localDeliveryId'])&&preg_match('/^[a-f0-9]{64}$/D',$event['localDeliveryId'])){$candidate=Store::get('deliveries',$event['localDeliveryId']);if($candidate&&$candidate['channel']===$row['channel']&&$candidate['providerAccount']===$row['account']&&$candidate['recipientHash']===($event['recipientHash']??'')&&$candidate['submissionAt']){$candidate['providerMessageId']=$row['messageId'];$jobs=[$candidate];}}
            if(count($jobs)!==1){if($row['receivedAt']<time()-604800){$row['status']='unmatched';Store::change('provider_events',$row);}return;}
            $d=$jobs[0];if($d['tenant']!==$row['tenant']||!$d['submissionAt'])Support::fail('callback_binding',403);
            Policy::gate($d['recipientHash']);$facts=$d['facts']??[];$facts[$row['type']]=max((int)($facts[$row['type']]??0),(int)$row['eventAt']);$d['facts']=$facts;
            if(in_array($row['type'],['accepted','delivered','deferred','bounced','complaint','read'],true)&&empty($d['acceptedAt']))$d['acceptedAt']=$d['submissionAt'];
            $field=['delivered'=>'deliveredAt','bounced'=>'bouncedAt','complaint'=>'complaintAt'][$row['type']]??null;if($field)$d[$field]=max((int)($d[$field]??0),(int)$row['eventAt']);
            foreach(['complaint'=>'complaint','bounced'=>'bounced','rejected'=>'rejected','delivered'=>'delivered','deferred'=>'deferred','accepted'=>'provider_accepted'] as $fact=>$outcome)if(isset($facts[$fact])){$d['outcome']=$outcome;break;}
            if($row['type']==='complaint'||($row['type']==='bounced'&&($event['hard']??($row['channel']!=='email'))))Policy::suppressInside($d['recipientHash'],'all',$row['type'],'webhook');
            // Provider-deferred messages remain submitted; local workers must not resubmit.
            if(in_array($d['state'],['uncertain','processing'],true)){$d['state']='completed';$d['leaseToken']='';$d['leaseUntil']=0;Policy::release($d);}
            $d['updatedAt']=time();Store::change('deliveries',$d);$row['deliveryId']=$d['id'];$row['status']='processed';Store::change('provider_events',$row);$stats->count++;
        }));}if($stats->count)Settings::checkReputation();return $stats->count;
    }
}
final class PublicTokens {
    public static function token($delivery,$action): string {if(!in_array($action,['unsubscribe','report'],true))Support::fail('invalid_action');$plain=Support::encrypt(['identity'=>$delivery['recipientHash'],'purpose'=>$delivery['purpose'],'action'=>$action,'expires'=>time()+7776000]);return rtrim(strtr($plain,'+/','-_'),'=');}
    public static function url($delivery,$action): string {return Support::baseUrl().'/components/davvag-notifcation/public/service/Preference?token='.rawurlencode(self::token($delivery,$action));}
    public static function decode($token): array {if(!is_string($token)||strlen($token)>2000)Support::fail('invalid_token',400);$value=Support::decrypt(strtr($token,'-_','+/'));if(($value['expires']??0)<time()||!preg_match('/^[a-f0-9]{64}$/D',$value['identity']??'')||!in_array($value['action']??'',['unsubscribe','report'],true))Support::fail('expired_token',410);return $value;}
    public static function apply($token,$oneClick=false): array {$v=self::decode($token);if($oneClick&&$v['action']!=='unsubscribe')Support::fail('invalid_one_click');Policy::suppress($v['identity'],$v['action']==='report'?'all':$v['purpose'],$v['action']==='report'?'recipient_abuse_report':'recipient_unsubscribe','recipient');return ['updated'=>true];}
}
