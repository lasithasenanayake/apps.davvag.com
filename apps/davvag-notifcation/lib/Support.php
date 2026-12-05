<?php
namespace davvag_notification;

final class Fault extends \RuntimeException {
    public function __construct(public string $reason,public int $status=422){parent::__construct($reason);}
}
final class Support {
    public static function fail($reason,$status=422): never {throw new Fault($reason,$status);}
    public static function now(): int{return time();}
    public static function id(): string{return bin2hex(random_bytes(24));}
    public static function tenant(): string {return (string)DATASTORE_DOMAIN;}
    public static function text($v,$max=200,$required=false): string {
        if(!is_string($v)||!mb_check_encoding($v,'UTF-8')||strlen($v)>$max||preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/',$v)||($required&&trim($v)===''))self::fail('invalid_text');return trim($v);
    }
    public static function code($v): string {$v=self::text($v,100,true);if(!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_-]*$/D',$v))self::fail('invalid_identifier');return $v;}
    public static function auditReason($v): string {$v=self::text($v,500,true);if(preg_match('~https?://|credential=|token=~i',$v))self::fail('use_evidence_reference_not_private_link');return $v;}
    public static function integer($v,$min,$max): int {if(filter_var($v,FILTER_VALIDATE_INT)===false||(int)$v<$min||(int)$v>$max)self::fail('invalid_number');return (int)$v;}
    public static function channel($v): string {$v=['sms'=>'text','messager'=>'messenger'][$v]??$v;if(!in_array($v,['email','text','whatsapp','messenger'],true))self::fail('invalid_channel');return $v;}
    public static function contact($channel,$v): string {
        $v=self::text($v,254,true);
        if($channel==='email') {if(!filter_var($v,FILTER_VALIDATE_EMAIL)||preg_match('/[\r\n]/',$v))self::fail('invalid_email');[$local,$domain]=explode('@',$v,2);return $local.'@'.strtolower($domain);}
        if($channel==='messenger'){if(!preg_match('/^[0-9]{5,50}$/D',$v))self::fail('invalid_page_scoped_id');return $v;}
        if(!preg_match('/^\+[1-9][0-9]{7,14}$/D',$v))self::fail('e164_required');return $v;
    }
    public static function digest($v): string {return hash_hmac('sha256',is_string($v)?$v:self::json($v),self::identityKey());}
    public static function canonical($value) {if(is_array($value)){if(!array_is_list($value))ksort($value);foreach($value as &$v)$v=self::canonical($v);unset($v);}return $value;}
    public static function json($v): string{return json_encode(self::canonical($v),JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);}
    public static function key(): string {$paths=KeySetup::paths();return self::readPrivateKey($paths?$paths['active']:getenv('DAVVAG_NOTIFICATION_KEY_FILE'));}
    public static function identityKey(): string {$paths=KeySetup::paths();return self::readPrivateKey($paths?$paths['identity']:(getenv('DAVVAG_NOTIFICATION_IDENTITY_KEY_FILE')?:getenv('DAVVAG_NOTIFICATION_KEY_FILE')));}
    public static function readPrivateKey($file): string {
        $real=$file?realpath($file):false;
        if(!$real||!is_file($real))self::fail('key_not_configured',503);
        if((is_link($file)&&preg_match('/^(?:encryption|identity)-[a-f0-9]{16}\.key$/D',basename($file)))||filesize($real)>128)self::fail('invalid_key',503);KeySetup::assertPrivate($real);
        $contents=@file_get_contents($real);if($contents===false)self::fail('key_file_not_readable',503);$key=base64_decode(trim($contents),true);if($key===false||strlen($key)!==32)self::fail('invalid_key',503);if(preg_match('/^(?:encryption|identity)-([a-f0-9]{16})\.key$/D',basename($real),$m)&&!hash_equals($m[1],substr(hash('sha256',$key),0,16)))self::fail('invalid_key',503);return $key;
    }
    public static function encrypt($value): string {
        $key=self::key();$id=substr(hash('sha256',$key),0,16);$iv=random_bytes(12);$tag='';$cipher=openssl_encrypt(self::json($value),'aes-256-gcm',$key,OPENSSL_RAW_DATA,$iv,$tag,self::tenant().'|'.$id);if($cipher===false)self::fail('encryption_failed',503);return 'v1:'.$id.':'.base64_encode($iv.$tag.$cipher);
    }
    public static function decryptionKeys(): array {
        $paths=KeySetup::paths();$old=$paths?$paths['old']:array_filter(explode(';',getenv('DAVVAG_NOTIFICATION_OLD_KEY_FILES')?:''));if(count($old)>5)self::fail('too_many_old_keys',503);$keys=[self::readPrivateKey($paths?$paths['active']:getenv('DAVVAG_NOTIFICATION_KEY_FILE'))];foreach($old as $file)$keys[]=self::readPrivateKey($file);return $keys;
    }
    public static function decrypt($value): array {return self::decryptWithKeys($value,self::decryptionKeys());}
    public static function decryptWithKeys($value,array $keys): array {
        $id='';$encoded=$value;if(str_starts_with($value,'v1:')){$parts=explode(':',$value,3);if(count($parts)!==3||!preg_match('/^[a-f0-9]{16}$/D',$parts[1]))self::fail('invalid_ciphertext',503);$id=$parts[1];$encoded=$parts[2];}
        $raw=base64_decode($encoded,true);if($raw===false||strlen($raw)<29)self::fail('invalid_ciphertext',503);
        foreach($keys as $key){if($id!==''&&!hash_equals($id,substr(hash('sha256',$key),0,16)))continue;$plain=openssl_decrypt(substr($raw,28),'aes-256-gcm',$key,OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16),self::tenant().($id!==''?'|'.$id:''));if($plain!==false)return json_decode($plain,true,64,JSON_THROW_ON_ERROR);}self::fail('decryption_failed',503);
    }
    public static function baseUrl(): string {
        $url=rtrim(KeySetup::configuration('publicUrl','DAVVAG_NOTIFICATION_PUBLIC_URL'),'/');$u=parse_url($url);
        if(($u['scheme']??'')!=='https'||empty($u['host'])||isset($u['user'])||isset($u['query'])||isset($u['fragment']))self::fail('trusted_public_url_required',503);return $url;
    }
    public static function mask($contact): string {if(str_contains($contact,'@')){[$a,$b]=explode('@',$contact,2);return mb_substr($a,0,1).'***@'.$b;}return '***'.substr($contact,-4);}
    public static function log($event,$id='',$code=''): void {error_log(self::json(['app'=>'davvag-notifcation','at'=>gmdate('c'),'event'=>self::code($event),'id'=>$id,'code'=>$code]));}
}
