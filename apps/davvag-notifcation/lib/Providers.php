<?php
namespace davvag_notification;

final class Result {
    public function __construct(public readonly string $kind,public readonly string $code,public readonly string $messageId='',public readonly int $retryAfter=0){if(!in_array($kind,['accepted','transient','permanent','ambiguous'],true))Support::fail('invalid_transport_result');}
}
interface Adapter {
    public function capabilities(): array;
    public function validate(array $delivery,array $snapshot,array $config): void;
    public function send(array $delivery,array $snapshot,array $config): Result;
}
interface HttpClient {public function post(string $url,string $body,array $headers,?string $basic=null): array;}
final class VendorHttpClient implements HttpClient {public function post(string $url,string $body,array $headers,?string $basic=null): array{return Network::post($url,$body,$headers,$basic);}}
final class Network {
    public static function approvedHost($host,$resolve=true): string {
        if(!is_string($host)||!preg_match('/^[a-zA-Z0-9.-]+$/D',$host)||filter_var($host,FILTER_VALIDATE_IP)||!in_array(strtolower($host),array_map('strtolower',explode(',',KeySetup::configuration('smtpHosts','DAVVAG_NOTIFICATION_SMTP_HOSTS'))),true))Support::fail('smtp_host_not_allowlisted');
        if(!$resolve)return $host;$ips=gethostbynamel($host);if(!$ips)Support::fail('smtp_dns_unavailable',503);foreach($ips as $ip)if(!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE))Support::fail('smtp_private_address_denied');return $ips[0];
    }
    /** Fixed vendor hosts only; redirects disabled and DNS results pinned to public addresses. */
    public static function post($url,$body,$headers,$basic=null): array {
        $u=parse_url($url);if(($u['scheme']??'')!=='https'||!in_array($u['host']??'', ['api.twilio.com','graph.facebook.com'],true)||isset($u['user'])||isset($u['port']))Support::fail('provider_endpoint_denied');
        $ips=gethostbynamel($u['host']);if(!$ips)return [0,[],0,'dns_before_submission'];foreach($ips as $ip)if(!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE))Support::fail('provider_private_address_denied');
        $retry=0;$response='';$ch=curl_init($url);$options=[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,CURLOPT_HTTPHEADER=>$headers,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>25,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_PROXY=>'',CURLOPT_RESOLVE=>[$u['host'].':443:'.$ips[0]],CURLOPT_HEADERFUNCTION=>function($ch,$line)use(&$retry){if(stripos($line,'Retry-After:')===0){$v=trim(substr($line,12));$retry=ctype_digit($v)?min(86400,(int)$v):max(0,min(86400,(int)strtotime($v)-time()));}return strlen($line);},CURLOPT_WRITEFUNCTION=>function($ch,$chunk)use(&$response){if(strlen($response)+strlen($chunk)>131072)return 0;$response.=$chunk;return strlen($chunk);}];if($basic!==null)$options[CURLOPT_USERPWD]=$basic;curl_setopt_array($ch,$options);$ok=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);$errno=curl_errno($ch);curl_close($ch);
        return [$code,json_decode($response,true)?:[],$retry,$ok===false?'curl_'.$errno:''];
    }
}
final class Providers {
    public static function phoneCountry($number): string {
        if(!class_exists(\libphonenumber\PhoneNumberUtil::class))Support::fail('phone_country_library_missing',503);
        try{$util=\libphonenumber\PhoneNumberUtil::getInstance();$phone=$util->parse($number,null);if(!$util->isValidNumber($phone))Support::fail('invalid_phone_number');$region=$util->getRegionCodeForNumber($phone);if(!is_string($region)||!preg_match('/^[A-Z]{2}$/D',$region))Support::fail('unsupported_phone_region');return $region;}catch(\libphonenumber\NumberParseException $e){Support::fail('invalid_phone_number');}
    }
    public static function adapter($channel): Adapter {return match($channel){'email'=>new SmtpAdapter(),'text'=>new TwilioAdapter(),'whatsapp'=>new MetaAdapter('whatsapp'),'messenger'=>new MetaAdapter('messenger'),default=>throw new Fault('unsupported_channel')};}
    public static function segments($text): int {
        // Conservative GSM-7 accounting (extension characters consume two septets); UTF-16 includes surrogate pairs.
        $basic="@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";$extension="^{}\\[~]|€";$count=0;$gsm=true;
        foreach(mb_str_split($text) as $char){if(str_contains($basic,$char))$count++;elseif(str_contains($extension,$char))$count+=2;else{$gsm=false;break;}}
        if(!$gsm){$count=intdiv(strlen(mb_convert_encoding($text,'UTF-16BE','UTF-8')),2);return max(1,(int)ceil($count/($count<=70?70:67)));}return max(1,(int)ceil($count/($count<=160?160:153)));
    }
    public static function httpResult($response,$id): Result {
        [$status,$body,$retry,$error]=$response;
        if($error!==''||$status===0)return new Result($error==='dns_before_submission'?'transient':'ambiguous',$error?:'network_unknown');
        if($status>=200&&$status<300&&$id!=='')return new Result('accepted','provider_accepted',$id);
        if(in_array($status,[401,403],true))return new Result('permanent','credentials_invalid');
        if($status===429)return new Result('transient','provider_rate_limit','',$retry);
        if($status>=400&&$status<500)return new Result('permanent','provider_rejected_'.$status);
        // A gateway/server error can occur after the provider committed the message.
        return new Result('ambiguous','provider_unknown_'.$status);
    }
}
final class SmtpAdapter implements Adapter {
    public function __construct(private readonly ?\Closure $factory=null,private readonly ?\Closure $resolver=null){}
    public function capabilities(): array{return ['submission'=>true,'delivery'=>'ses-sns_when_configured','read'=>false,'plainSmtpDelivery'=>false];}
    public function validate(array $d,array $s,array $c): void {
        if(empty($c['enabled'])||empty($c['host'])||empty($c['password'])||empty($c['from'])||empty($c['verifiedDomain']))Support::fail('smtp_unconfigured',503);Network::approvedHost($c['host'],false);Support::contact('email',$s['recipient']);
        if($s['template']['sender']!=='default'||strtolower(explode('@',$c['from'])[1])!==strtolower($c['verifiedDomain']))Support::fail('sender_unapproved');
    }
    public function send(array $d,array $s,array $c): Result {
        require_once PLUGIN_PATH.'/notify/vendor/autoload.php';require_once __DIR__.'/SmtpDeadline.php';
        try{$ip=$this->resolver?($this->resolver)($c['host']):Network::approvedHost($c['host']);}catch(Fault $e){return new Result('transient',$e->reason);}
        $mail=$this->factory?($this->factory)():new \PHPMailer\PHPMailer\PHPMailer(true);$smtp=new SmtpDeadline(microtime(true)+25);$mail->setSMTPInstance($smtp);$mail->isSMTP();$mail->SMTPDebug=0;$mail->Timeout=5;$mail->Timelimit=25;$mail->SMTPKeepAlive=false;$mail->SMTPAuth=true;$mail->CharSet='UTF-8';$mail->Host=$ip;$mail->Port=$c['port'];$mail->SMTPSecure=$c['tls']==='implicit'?'ssl':'tls';$mail->SMTPAutoTLS=true;$mail->Username=$c['username'];$mail->Password=$c['password'];
        $mail->SMTPOptions=['ssl'=>['verify_peer'=>true,'verify_peer_name'=>true,'allow_self_signed'=>false,'peer_name'=>$c['host'],'SNI_enabled'=>true]];
        $mail->setFrom($c['from'],$c['displayName']??'DAVVAG');if(!empty($c['replyTo']))$mail->addReplyTo($c['replyTo']);if(!empty($c['envelope']))$mail->Sender=$c['envelope'];$mail->addAddress($s['recipient']);$mail->isHTML(true);$mail->Subject=$s['rendered']['subject'];$mail->Body=$s['rendered']['html'];$mail->AltBody=$s['rendered']['text'];$mail->MessageID='<'.$d['id'].'@'.$c['verifiedDomain'].'>';
        $mail->addCustomHeader('X-Davvag-Delivery-ID',$d['id']);
        if(!empty($c['configurationSet']))$mail->addCustomHeader('X-SES-CONFIGURATION-SET',Support::code($c['configurationSet']));
        if(in_array($d['purpose'],['invitation','greeting','marketing'],true)){$url=PublicTokens::url($d,'unsubscribe');$report=PublicTokens::url($d,'report');$mail->addCustomHeader('List-Unsubscribe','<'.$url.'>');$mail->addCustomHeader('List-Unsubscribe-Post','List-Unsubscribe=One-Click');$mail->Body.='<p><a href="'.htmlspecialchars($url,ENT_QUOTES,'UTF-8').'">Unsubscribe</a> · <a href="'.htmlspecialchars($report,ENT_QUOTES,'UTF-8').'">Report abuse</a></p>';$mail->AltBody.="\nUnsubscribe: ".$url."\nReport abuse: ".$report;}
        try{$ok=$mail->send();if($ok)return new Result('accepted','smtp_accepted',(string)($smtp->getLastTransactionID()?:$mail->MessageID));}
        catch(\Throwable $e){}
        $error=$smtp->getError();$code=(int)($error['smtp_code']??0);$smtp->close();
        if(in_array($code,[530,534,535],true))return new Result('permanent','credentials_invalid');
        if($code>=500&&$code<600)return new Result('permanent','smtp_rejected_'.$code);
        if($code>=400&&$code<500)return new Result('transient','smtp_deferred_'.$code);
        return new Result($smtp->dataEntered?'ambiguous':'transient',$smtp->dataEntered?'smtp_submission_unknown':'smtp_not_submitted');
    }
}
final class TwilioAdapter implements Adapter {
    public function __construct(private readonly HttpClient $http=new VendorHttpClient()){}
    public function capabilities(): array{return ['submission'=>true,'delivery'=>true,'read'=>false,'optOut'=>true,'costEstimate'=>true];}
    public function validate(array $d,array $s,array $c): void {
        if(empty($c['enabled'])||empty($c['account'])||empty($c['authToken'])||empty($c['sender'])||empty($c['callbackUrl']))Support::fail('twilio_unconfigured',503);
        Support::contact('text',$s['recipient']);$country=Providers::phoneCountry($s['recipient']);if(!in_array($country,$c['countries']??[],true))Support::fail('destination_country_not_approved');$allowed=empty($c['countryPrefixes']);foreach($c['countryPrefixes']??[] as $prefix)if(str_starts_with($s['recipient'],$prefix))$allowed=true;if(!$allowed)Support::fail('destination_country_not_approved');if(Providers::segments($s['rendered']['text'])>6)Support::fail('sms_segment_limit');
    }
    public function send(array $d,array $s,array $c): Result {
        $response=$this->http->post('https://api.twilio.com/2010-04-01/Accounts/'.rawurlencode($c['account']).'/Messages.json',http_build_query(['To'=>$s['recipient'],'From'=>$c['sender'],'Body'=>$s['rendered']['text'],'StatusCallback'=>$c['callbackUrl']]),['Content-Type: application/x-www-form-urlencoded'],$c['account'].':'.$c['authToken']);
        return Providers::httpResult($response,(string)($response[1]['sid']??''));
    }
}
final class MetaAdapter implements Adapter {
    public function __construct(private readonly string $channel,private readonly HttpClient $http=new VendorHttpClient()){}
    public function capabilities(): array{return ['submission'=>true,'delivery'=>true,'read'=>true,'approvedTemplatesOnly'=>$this->channel==='whatsapp','windowEnforced'=>$this->channel==='messenger'];}
    public function validate(array $d,array $s,array $c): void {
        if(empty($c['enabled'])||empty($c['token'])||empty($c['appSecret'])||empty($c['apiVersion']))Support::fail('meta_unconfigured',503);
        if(!in_array($c['apiVersion'],explode(',',KeySetup::configuration('metaVersions','DAVVAG_NOTIFICATION_META_VERSIONS')),true))Support::fail('meta_version_not_operator_approved');
        Support::contact($this->channel,$s['recipient']);
        if($this->channel==='whatsapp'){$map=$c['templates'][$d['template']]??null;if(!$map||empty($map['approved'])||empty($map['name'])||empty($map['language'])||empty($c['phoneId']))Support::fail('approved_whatsapp_template_required');foreach($map['parameters']??[] as $name)if(!isset($s['variables'][$name]))Support::fail('whatsapp_parameter_missing');}
        elseif(empty($c['pageId']))Support::fail('page_identity_required');
    }
    public function send(array $d,array $s,array $c): Result {
        if($this->channel==='whatsapp'){
            $map=$c['templates'][$d['template']];$parameters=[];foreach($map['parameters']??[] as $name)$parameters[]=['type'=>'text','text'=>$s['variables'][$name]];
            $template=['name'=>$map['name'],'language'=>['code'=>$map['language']]];if($parameters)$template['components']=[['type'=>'body','parameters'=>$parameters]];
            $body=['messaging_product'=>'whatsapp','to'=>ltrim($s['recipient'],'+'),'type'=>'template','template'=>$template,'biz_opaque_callback_data'=>$d['id']];$identity=$c['phoneId'];
        }else{$identity=$c['pageId'];$body=['recipient'=>['id'=>$s['recipient']],'messaging_type'=>'RESPONSE','message'=>['text'=>$s['rendered']['text'],'metadata'=>$d['id']]];}
        if(!preg_match('/^[0-9]+$/D',$identity)||!preg_match('/^v[0-9]{2}\.0$/D',$c['apiVersion']))return new Result('permanent','meta_identity_invalid');
        $response=$this->http->post('https://graph.facebook.com/'.$c['apiVersion'].'/'.$identity.'/messages',Support::json($body),['Content-Type: application/json','Authorization: Bearer '.$c['token']]);$id=$this->channel==='whatsapp'?($response[1]['messages'][0]['id']??''):($response[1]['message_id']??'');return Providers::httpResult($response,(string)$id);
    }
}
