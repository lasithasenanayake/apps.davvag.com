<?php
namespace davvag_notification;

/** Private filesystem keyring. Browser responses contain status/fingerprints, never key material. */
final class KeySetup {
    const LOCATOR='notification-runtime.json';
    private static function configDirectory(): string {return TENANT_RESOURCE_LOCATION.'/global/config';}
    private static string $configurationIssue='';
    private static function invalidConfiguration($issue): never {self::$configurationIssue=$issue;Support::fail('invalid_private_key_configuration',503);}
    public static function configurationMessage(): string {
        $issue=self::$configurationIssue;
        if(str_contains($issue,'tenant'))return 'The saved notification keys belong to a different website tenant. In Setup, start fresh for a new website copy, or restore this website\'s original private key folder.';
        if(str_contains($issue,'unreadable'))return 'The server cannot read its saved notification key configuration. In Setup, select the existing private key folder and check the hosting account file permissions.';
        return 'The saved notification key configuration is invalid. In Setup, restore the complete original private key folder or its backup. Keep the existing keys so saved SMTP settings and messages remain readable.';
    }
    private static function readJson($file,$kind='configuration'): array {
        clearstatcache(true,$file);
        if(is_link($file)||!is_file($file)||!is_readable($file))self::invalidConfiguration($kind.'_unreadable');
        if(filesize($file)>32768)self::invalidConfiguration($kind.'_too_large');
        try{$raw=file_get_contents($file);$raw=preg_replace('/^\xEF\xBB\xBF/','',$raw);$v=json_decode($raw,true,24,JSON_THROW_ON_ERROR);}catch(\Throwable $e){self::invalidConfiguration($kind.'_json_invalid');}
        if(!is_array($v))self::invalidConfiguration($kind.'_structure_invalid');return $v;
    }
    private static function locatorRecord($sameTenant=true): ?array {
        $file=self::configDirectory().'/'.self::LOCATOR;if(!file_exists($file))return null;$v=self::readJson($file,'locator');if($sameTenant&&($v['tenant']??'')!==Support::tenant())self::invalidConfiguration('locator_tenant_mismatch');
        if(($v['version']??0)!==1||!is_string($v['tenant']??null)||$v['tenant']===''||strlen($v['tenant'])>254||!preg_match('/^[a-f0-9]{32}$/D',$v['generation']??'')||!is_string($v['privateDirectory']??null)||!is_string($v['publicRoot']??null))self::invalidConfiguration('structure_invalid');
        return $v;
    }
    public static function locator(): ?array {return self::locatorRecord();}
    private static function normal($path): string {$p=rtrim(str_replace('\\','/',$path),'/');return PHP_OS_FAMILY==='Windows'?strtolower($p):$p;}
    private static function within($path,$root): bool {$a=self::normal($path);$b=self::normal($root);return $a===$b||str_starts_with($a,$b.'/');}
    public static function protectedRoots(): array {
        $roots=[BASE_PATH,TENANT_RESOURCE_LOCATION];$locator=null;
        // A worker's guessed DOCUMENT_ROOT must not replace the web server root recorded at setup.
        try{$locator=self::locator();}catch(Fault $e){}
        if($locator&&is_dir($locator['publicRoot']))$roots[]=$locator['publicRoot'];
        if(PHP_SAPI!=='cli'||!$locator)$roots[]=$_SERVER['DOCUMENT_ROOT']??BASE_PATH;
        return array_values(array_filter(array_map(fn($p)=>$p?realpath($p):false,$roots)));
    }
    public static function assertPrivate($path): void {foreach(self::protectedRoots() as $root)if(self::within($path,$root))Support::fail('key_folder_must_be_outside_public_and_application_folders');}
    private static function leaf(): string {return 'notifications-'.substr(hash('sha256',Support::tenant()),0,20);}
    public static function directory($requested): string {
        $path=Support::text($requested,800,true);if(preg_match('/[\r\n]/',$path)||str_contains($path,'://')||preg_match('~^[\\/]{2}~',$path))Support::fail('use_absolute_local_private_folder');
        if(PHP_OS_FAMILY==='Windows'){
            $path=str_replace('\\','/',$path);if(!preg_match('~^[A-Za-z]:/~',$path)||str_contains(substr($path,2),':'))Support::fail('use_absolute_local_private_folder');
        }elseif(!str_starts_with($path,'/')||str_contains($path,'\\'))Support::fail('use_absolute_local_private_folder');
        foreach(explode('/',$path) as $part)if($part==='.'||$part==='..')Support::fail('private_folder_traversal_denied');
        $path=rtrim($path,'/');self::assertPrivate($path);if(basename($path)!==self::leaf())$path.='/'.self::leaf();
        $missing=[];$parent=$path;
        while(!file_exists($parent)){array_unshift($missing,basename($parent));$up=dirname($parent);if($up===$parent)Support::fail('private_folder_unavailable');$parent=$up;}
        $real=realpath($parent);if(!$real||!is_dir($real))Support::fail('private_folder_unavailable');$resolved=rtrim(str_replace('\\','/',$real),'/').($missing?'/'.implode('/',$missing):'');self::assertPrivate($resolved);return $resolved;
    }
    private static function suggestedDirectory(): string {
        $override=getenv('DAVVAG_NOTIFICATION_PRIVATE_DIR');if($override)return self::directory($override);
        $roots=self::protectedRoots();usort($roots,fn($a,$b)=>strlen($a)<=>strlen($b));$base=dirname($roots[0]??BASE_PATH);
        for($i=0;$i<8;$i++){try{return self::directory($base.'/.davvag-private');}catch(Fault $e){$up=dirname($base);if($up===$base)break;$base=$up;}}
        Support::fail('private_folder_unavailable');
    }
    public static function ring(?array $locator=null): ?array {
        $locator=$locator??self::locator();if(!$locator)return null;$directory=self::directory($locator['privateDirectory']);
        $v=self::readJson($directory.'/keyring.json','keyring');if(($v['tenant']??'')!==Support::tenant())self::invalidConfiguration('keyring_tenant_mismatch');
        if(($v['version']??0)!==1||($v['tenant']??'')!==Support::tenant()||!is_int($v['revision']??null)||$v['revision']<1||!is_array($v['old']??null)||count($v['old'])>5||!is_array($v['configuration']??null))self::invalidConfiguration('structure_invalid');
        foreach(array_merge([$v['active']??''],$v['old']) as $name)if(!is_string($name)||!preg_match('/^encryption-[a-f0-9]{16}\.key$/D',$name))self::invalidConfiguration('structure_invalid');
        if(!is_string($v['identity']??null)||!preg_match('/^identity-[a-f0-9]{16}\.key$/D',$v['identity'])||!is_array($v['operations']??null)||count($v['operations'])>10)self::invalidConfiguration('structure_invalid');
        foreach($v['configuration'] as $name=>$value)if(!in_array($name,['publicUrl','adminOrigin','smtpHosts','linkHosts','metaVersions'],true)||!is_string($value)||strlen($value)>2000)self::invalidConfiguration('structure_invalid');
        foreach($v['operations'] as $op)if(!is_array($op)||!is_string($op['id']??null)||!preg_match('/^[a-f0-9]{48}$/D',$op['id'])||!is_string($op['payloadHash']??null)||!preg_match('/^[a-f0-9]{64}$/D',$op['payloadHash']))self::invalidConfiguration('structure_invalid');
        return $v;
    }
    public static function paths(): ?array {
        $locator=self::locator();if(!$locator)return null;$ring=self::ring($locator);$directory=self::directory($locator['privateDirectory']);
        return ['active'=>$directory.'/'.$ring['active'],'identity'=>$directory.'/'.$ring['identity'],'old'=>array_map(fn($p)=>$directory.'/'.$p,$ring['old'])];
    }
    public static function configuration($name,$environment,$default='') {
        $ring=self::ring();if($ring&&array_key_exists($name,$ring['configuration']))return $ring['configuration'][$name];$v=getenv($environment);return $v===false||$v===''?$default:$v;
    }
    private static function writableAncestor($directory): bool {while(!file_exists($directory)){$next=dirname($directory);if($next===$directory)return false;$directory=$next;}return is_dir($directory)&&is_writable($directory);}
    public static function status(): array {
        self::$configurationIssue='';$out=['mode'=>is_file(self::configDirectory().'/'.self::LOCATOR)?'managed':'unconfigured','revision'=>'unconfigured','keysReady'=>false,'publicUrlReady'=>false,'ready'=>false,'canRotate'=>false,'oldKeyCount'=>0,'privateDirectory'=>'','configuration'=>['publicUrl'=>'','smtpHosts'=>'','linkHosts'=>'','metaVersions'=>''],'error'=>'','operation'=>Support::id(),'configurationWritable'=>is_writable(self::configDirectory())];
        try{
            $locator=self::locator();if($locator)$out['privateDirectory']=$locator['privateDirectory'];$out['mode']=$locator?'managed':(getenv('DAVVAG_NOTIFICATION_KEY_FILE')?'environment':'unconfigured');if($locator)$out['revision']=$locator['generation'].':unavailable';$ring=self::ring($locator);
            $out['privateDirectory']=$locator?self::directory($locator['privateDirectory']):self::suggestedDirectory();$out['folderWritable']=self::writableAncestor($out['privateDirectory']);
            if($ring){$out['revision']=$locator['generation'].':'.$ring['revision'];$out['oldKeyCount']=count($ring['old']);$out['updatedAt']=$ring['updatedAt']??0;}
            foreach(['publicUrl'=>'DAVVAG_NOTIFICATION_PUBLIC_URL','smtpHosts'=>'DAVVAG_NOTIFICATION_SMTP_HOSTS','linkHosts'=>'DAVVAG_NOTIFICATION_LINK_HOSTS','metaVersions'=>'DAVVAG_NOTIFICATION_META_VERSIONS'] as $name=>$env)$out['configuration'][$name]=self::configuration($name,$env);
            try{$key=Support::key();$identity=Support::identityKey();$out['keysReady']=true;$out['encryptionKeyId']=substr(hash('sha256',$key),0,16);$out['identityKeyId']=substr(hash('sha256',$identity),0,16);if(!$ring)$out['revision']='environment:'.$out['encryptionKeyId'].':'.$out['identityKeyId'];}catch(Fault $e){$out['error']=$e->reason;}
            try{Support::baseUrl();$out['publicUrlReady']=true;}catch(Fault $e){}
            $out['ready']=$out['keysReady']&&$out['publicUrlReady'];$out['canRotate']=$out['mode']==='managed'&&$out['keysReady']&&$out['oldKeyCount']<5;
        }catch(Fault $e){$out['error']=$e->reason;}
        if(self::$configurationIssue==='locator_tenant_mismatch'){
            try{$foreign=self::locatorRecord(false);$out['foreignSetup']=true;$out['savedTenant']=$foreign['tenant'];$out['tenant']=Support::tenant();$out['revision']='foreign:'.hash_file('sha256',self::configDirectory().'/'.self::LOCATOR);$out['privateDirectory']=self::suggestedDirectory();$out['folderWritable']=self::writableAncestor($out['privateDirectory']);}
            catch(Fault $ignored){}
        }
        if($out['error']==='invalid_private_key_configuration'){$out['configurationIssue']=self::$configurationIssue;$out['message']=self::configurationMessage();}
        return $out;
    }
    /** Actual request origin is used only for authenticated administration, never as recipient link authority. */
    public static function requestOrigin(): string {
        $host=$_SERVER['HTTP_HOST']??'';if(!preg_match('/^(?:[A-Za-z0-9.-]+|\\[::1\\])(?::[0-9]{1,5})?$/D',$host))Support::fail('same_origin_required',403);
        $secure=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off');$local=in_array(strtolower(parse_url('http://'.$host,PHP_URL_HOST)??''),['localhost','127.0.0.1','[::1]'],true)&&in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true);
        if(!$secure&&!$local)Support::fail('https_required_for_key_setup',403);return ($secure?'https://':'http://').$host;
    }
    public static function csrf($in): void {
        $sent=$_SERVER['HTTP_X_DAVVAG_CSRF']??$in['csrf']??'';if(!is_string($sent)||!hash_equals(Service::csrfToken(),$sent))Support::fail('csrf_failed',403);
        if(rtrim($_SERVER['HTTP_ORIGIN']??'','/')!==self::requestOrigin()||($_SERVER['HTTP_SEC_FETCH_SITE']??'')==='cross-site')Support::fail('same_origin_required',403);
    }
    private static function config($in,$allowEmpty=false): array {
        $url=rtrim(Support::text($in['publicUrl']??'',2000,!$allowEmpty),'/');$u=$url!==''?parse_url($url):[];
        if(($url!==''||!$allowEmpty)&&(!$u||($u['scheme']??'')!=='https'||empty($u['host'])||isset($u['user'])||isset($u['query'])||isset($u['fragment'])||!filter_var($url,FILTER_VALIDATE_URL)||preg_match('/[\x00-\x20\\\\]/',$url)))Support::fail('trusted_public_url_required');
        $out=['publicUrl'=>$url];
        foreach(['smtpHosts','linkHosts','metaVersions'] as $name){$v=Support::text($in[$name]??'',2000);$values=$v===''?[]:array_values(array_unique(array_map('trim',explode(',',$v))));if(count($values)>20)Support::fail('setup_allowlist_limit');foreach($values as $entry){if($name==='metaVersions'){if(!preg_match('/^v[0-9]{2}\.0$/D',$entry))Support::fail('supported_meta_version_required');}elseif(!preg_match('/^(?=.{1,253}$)[A-Za-z0-9](?:[A-Za-z0-9.-]*[A-Za-z0-9])?$/D',$entry)||filter_var($entry,FILTER_VALIDATE_IP))Support::fail('invalid_approved_hostname');}$out[$name]=implode(',',$values);}
        return $out;
    }
    private static function writeAtomic($file,$data): void {
        if(is_link($file))Support::fail('private_configuration_link_denied');$temp=$file.'.'.Support::id().'.tmp';$old=umask(0077);
        try{$f=@fopen($temp,'xb');if(!$f)Support::fail('private_folder_not_writable',503);try{if(fwrite($f,$data)!==strlen($data)||!fflush($f))Support::fail('private_file_write_failed',503);if(function_exists('fsync'))fsync($f);}finally{fclose($f);}if(PHP_OS_FAMILY!=='Windows')chmod($temp,0600);if(!@rename($temp,$file))Support::fail('private_file_write_failed',503);}
        finally{umask($old);if(is_file($temp))unlink($temp);}
    }
    private static function keyFile($directory,$kind,$key): string {
        $name=$kind.'-'.substr(hash('sha256',$key),0,16).'.key';$file=$directory.'/'.$name;
        if(file_exists($file)){if(!hash_equals(Support::readPrivateKey($file),$key))Support::fail('private_key_file_conflict',409);return $name;}
        $old=umask(0077);try{$f=@fopen($file,'xb');if(!$f)Support::fail('private_folder_not_writable',503);try{$bytes=base64_encode($key)."\n";if(fwrite($f,$bytes)!==strlen($bytes)||!fflush($f))Support::fail('private_file_write_failed',503);if(function_exists('fsync'))fsync($f);}finally{fclose($f);}if(PHP_OS_FAMILY!=='Windows')chmod($file,0600);}finally{umask($old);}return $name;
    }
    private static function hasEncryptedData(): bool {
        foreach(['settings'=>'content','templates'=>'content','deliveries'=>'payload','provider_events'=>'payload'] as $table=>$field)if(Store::rows($table,[Store::eq($field,'','!=')],1))return true;foreach(['consents','suppressions','counters'] as $table)if(Store::rows($table,[],1))return true;return false;
    }
    private static function probe($keys): void {
        foreach(['settings'=>'content','templates'=>'content','deliveries'=>'payload','provider_events'=>'payload'] as $table=>$field){$row=Store::rows($table,[Store::eq($field,'','!=')],1)[0]??null;if($row)Support::decryptWithKeys($row[$field],$keys);}
    }
    /** Explicit new-copy setup. Foreign key files are never opened or changed. */
    private static function initializeCopiedWebsite($in,$actor,$current,$directory,$configuration,$operation,$payloadHash): array {
        if(($in['freshInstallation']??false)!==true||($in['confirmTenant']??'')!==Support::tenant())Support::fail('confirm_new_website_setup',409);
        if(!is_string($in['revision']??null)||!hash_equals($current['revision'],$in['revision']))Support::fail('key_setup_changed_refresh',409);
        $foreign=self::locatorRecord(false);if(!$foreign||$foreign['tenant']===Support::tenant())Support::fail('copied_website_setup_required',409);
        $pointer=self::configDirectory().'/'.self::LOCATOR;$original=file_get_contents($pointer);
        $mask=umask(0077);try{if(!is_dir($directory)&&!@mkdir($directory,0700,true)&&!is_dir($directory))Support::fail('private_folder_not_writable',503);}finally{umask($mask);}
        self::assertPrivate(realpath($directory)?:$directory);
        if(PHP_OS_FAMILY!=='Windows'&&((fileperms($directory)&0022)!==0))Support::fail('private_folder_must_not_be_group_or_world_writable');
        if(!is_writable($directory))Support::fail('private_folder_not_writable',503);
        if(file_exists($directory.'/keyring.json'))Support::fail('existing_private_folder_use_restore',409);
        $created=[];$archive=null;$pointerWritten=false;$archiveName='copied-notifications-'.$operation.'.ndjson';$archivePath=$directory.'/'.$archiveName;
        try{
            $active=self::keyFile($directory,'encryption',random_bytes(32));$created[]=$directory.'/'.$active;
            $identity=self::keyFile($directory,'identity',random_bytes(32));$created[]=$directory.'/'.$identity;
            $ring=['version'=>1,'tenant'=>Support::tenant(),'revision'=>1,'active'=>$active,'identity'=>$identity,'old'=>[],'configuration'=>$configuration,'updatedAt'=>time(),'operations'=>[['id'=>$operation,'payloadHash'=>$payloadHash,'actor'=>(string)$actor,'action'=>'initialize','at'=>time()]]];
            $candidate=['version'=>1,'tenant'=>Support::tenant(),'generation'=>bin2hex(random_bytes(16)),'privateDirectory'=>$directory,'publicRoot'=>realpath($_SERVER['DOCUMENT_ROOT']??BASE_PATH)?:BASE_PATH,'identityKeyId'=>substr($identity,9,16)];
            $mask=umask(0077);try{$archive=@fopen($archivePath,'xb');}finally{umask($mask);}if(!$archive)Support::fail('private_archive_not_writable',503);$created[]=$archivePath;
            $bytes=0;$hash=hash_init('sha256');$write=function($record)use($archive,&$bytes,$hash){$line=Support::json($record)."\n";$bytes+=strlen($line);if($bytes>67108864)Support::fail('copied_notification_archive_limit',409);if(fwrite($archive,$line)!==strlen($line))Support::fail('private_file_write_failed',503);hash_update($hash,$line);};
            $write(['type'=>'header','fromTenant'=>$foreign['tenant'],'tenant'=>Support::tenant(),'locator'=>$foreign,'actor'=>(string)$actor,'at'=>time()]);
            $counts=Store::tx(function()use($actor,$operation,$write,$archive,&$hash,$archiveName,$foreign,$directory,$ring,$candidate,$pointer,&$pointerWritten,&$created){
                Policy::globalGate();$counts=[];$total=0;
                foreach(Store::TABLES as $table){$counts[$table]=0;do{$rows=Store::rows($table,[],500);foreach($rows as $row){if(++$total>10000)Support::fail('copied_notification_archive_limit',409);$write(['type'=>'record','table'=>$table,'record'=>$row]);Store::checked(\SOSSData::Delete(Store::ns($table),(object)['id'=>$row['id']]));$counts[$table]++;}}while(count($rows)===500);}
                $digest=hash_final($hash);$footer=Support::json(['type'=>'footer','counts'=>$counts,'sha256'=>$digest])."\n";
                if(fwrite($archive,$footer)!==strlen($footer)||!fflush($archive))Support::fail('private_file_write_failed',503);if(function_exists('fsync')&&!fsync($archive))Support::fail('private_file_write_failed',503);
                $created[]=$directory.'/keyring.json';self::writeAtomic($directory.'/keyring.json',Support::json($ring));
                self::writeAtomic($pointer,Support::json($candidate));$pointerWritten=true;
                Store::audit($actor,'new_website_setup',$operation,['fromTenant'=>$foreign['tenant'],'archive'=>$archiveName,'archived'=>$counts,'paused'=>true]);return $counts;
            });
        }catch(\Throwable $error){
            $restored=true;if($pointerWritten){try{self::writeAtomic($pointer,$original);}catch(\Throwable $restoreError){$restored=false;Support::log('fresh_setup_recovery_needed');}}
            if(is_resource($archive))fclose($archive);$archive=null;
            if($restored)foreach(array_reverse($created) as $file)if(is_file($file)&&!is_link($file))@unlink($file);
            throw $error;
        }finally{if(is_resource($archive))fclose($archive);}
        $out=self::status();$out['freshInstallation']=true;$out['archivedRecords']=array_sum($counts);return $out;
    }
    public static function mutate($action,$in,$actor): array {
        if(!in_array($action,['initialize','save','rotate','restore'],true))Support::fail('invalid_key_setup_action');
        $operation=Support::text($in['operation']??'',80,true);if(!preg_match('/^[a-f0-9]{48}$/D',$operation))Support::fail('invalid_setup_operation');
        $configuration=self::config($in,$action==='initialize');$configuration['adminOrigin']=self::requestOrigin();$directory=self::directory($in['privateDirectory']??'');$payloadHash=hash('sha256',Support::json([$action,$directory,$configuration]));$lockPath=self::configDirectory().'/.notification-setup.lock';
        if(is_link($lockPath))Support::fail('private_configuration_link_denied');$lock=@fopen($lockPath,'c');if(!$lock)Support::fail('tenant_configuration_folder_not_writable',503);
        try{if(!flock($lock,LOCK_EX|LOCK_NB))Support::fail('key_setup_busy',409);
            $current=self::status();if($action==='initialize'&&!empty($current['foreignSetup']))return self::initializeCopiedWebsite($in,$actor,$current,$directory,$configuration,$operation,$payloadHash);try{$locator=self::locator();$oldRing=self::ring($locator);}catch(Fault $e){if($action!=='restore')throw $e;$locator=null;$oldRing=null;}
            foreach($oldRing['operations']??[] as $op)if(hash_equals($op['id'],$operation)){if(!hash_equals($op['payloadHash'],$payloadHash))Support::fail('setup_operation_payload_mismatch',409);return self::status();}
            if(!is_string($in['revision']??null)||!hash_equals($current['revision'],$in['revision']))Support::fail('key_setup_changed_refresh',409);
            if($locator&&$action!=='restore'&&self::normal($directory)!==self::normal($locator['privateDirectory']))Support::fail('use_restore_to_change_private_key_folder');
            if($action==='restore'){
                $candidate=['version'=>1,'tenant'=>Support::tenant(),'generation'=>bin2hex(random_bytes(16)),'privateDirectory'=>$directory,'publicRoot'=>realpath($_SERVER['DOCUMENT_ROOT']??BASE_PATH)?:BASE_PATH];$ring=self::ring($candidate);$keys=[];foreach(array_merge([$ring['active']],$ring['old']) as $name)$keys[]=Support::readPrivateKey($directory.'/'.$name);$restoredIdentity=Support::readPrivateKey($directory.'/'.$ring['identity']);$expectedIdentity=$locator['identityKeyId']??($current['identityKeyId']??null);if($expectedIdentity&&!hash_equals($expectedIdentity,substr(hash('sha256',$restoredIdentity),0,16)))Support::fail('identity_key_must_be_preserved',409);$candidate['identityKeyId']=substr(hash('sha256',$restoredIdentity),0,16);self::probe($keys);
            }elseif($oldRing){$ring=$oldRing;$candidate=$locator;if($action==='initialize')return self::status();}
            else {
                if($action!=='initialize')Support::fail('initialize_private_keys_first',409);
                $active=null;$identity=null;$retained=[];
                if(getenv('DAVVAG_NOTIFICATION_KEY_FILE')){try{$active=Support::key();$identity=Support::identityKey();$retained=Support::decryptionKeys();self::probe($retained);}catch(Fault $e){if(self::hasEncryptedData())Support::fail('restore_original_keys_before_generating',409);$active=null;$identity=null;$retained=[];}}
                elseif(self::hasEncryptedData())Support::fail('restore_original_keys_before_generating',409);
                $active=$active??random_bytes(32);$identity=$identity??random_bytes(32);
                if(file_exists($directory.'/keyring.json'))Support::fail('existing_private_folder_use_restore',409);
                $ring=['version'=>1,'tenant'=>Support::tenant(),'revision'=>0,'active'=>'','identity'=>'','old'=>[],'configuration'=>[],'operations'=>[]];$candidate=['version'=>1,'tenant'=>Support::tenant(),'generation'=>bin2hex(random_bytes(16)),'privateDirectory'=>$directory,'publicRoot'=>realpath($_SERVER['DOCUMENT_ROOT']??BASE_PATH)?:BASE_PATH];
            }
            if($action==='rotate'&&count($ring['old'])>=5)Support::fail('retained_key_limit_keep_old_keys',409);
            Store::tx(fn()=>Store::audit($actor,'key_setup_requested',$operation,['action'=>$action,'previousRevision'=>$current['revision']]));
            $oldMask=umask(0077);try{if(!is_dir($directory)&&!@mkdir($directory,0700,true)&&!is_dir($directory))Support::fail('private_folder_not_writable',503);}finally{umask($oldMask);}
            self::assertPrivate(realpath($directory)?:$directory);if(PHP_OS_FAMILY!=='Windows'&&((fileperms($directory)&0022)!==0))Support::fail('private_folder_must_not_be_group_or_world_writable');if(!is_writable($directory))Support::fail('private_folder_not_writable',503);
            if(!$oldRing&&$action==='initialize'){$ring['active']=self::keyFile($directory,'encryption',$active);$ring['identity']=self::keyFile($directory,'identity',$identity);foreach($retained as $key){$name=self::keyFile($directory,'encryption',$key);if($name!==$ring['active'])$ring['old'][]=$name;}$ring['old']=array_values(array_unique($ring['old']));}
            if($action==='rotate'){$ring['old']=array_values(array_unique(array_merge([$ring['active']],$ring['old'])));$ring['active']=self::keyFile($directory,'encryption',random_bytes(32));}
            $candidate['identityKeyId']=$candidate['identityKeyId']??substr(hash('sha256',Support::readPrivateKey($directory.'/'.$ring['identity'])),0,16);$ring['configuration']=$configuration;$ring['revision']++;$ring['updatedAt']=time();$ring['operations'][]=['id'=>$operation,'payloadHash'=>$payloadHash,'actor'=>(string)$actor,'action'=>$action,'at'=>time()];$ring['operations']=array_slice($ring['operations'],-10);
            self::writeAtomic($directory.'/keyring.json',Support::json($ring));
            if(!$locator||$action==='restore')self::writeAtomic(self::configDirectory().'/'.self::LOCATOR,Support::json($candidate));
            $auditPending=false;try{Store::tx(fn()=>Store::audit($actor,'key_setup_completed',$operation,['action'=>$action,'keyId'=>substr($ring['active'],11,16),'revision'=>$ring['revision']]));}catch(\Throwable $e){$auditPending=true;Support::log('key_setup_audit_pending');}
            $out=self::status();$out['auditPending']=$auditPending;return $out;
        }finally{flock($lock,LOCK_UN);fclose($lock);}
    }
    public static function reencrypt($limit=100): array {
        $limit=Support::integer($limit,1,100);$prefix='v1:'.substr(hash('sha256',Support::key()),0,16).':';$changed=0;$scanned=0;
        foreach(['settings'=>'content','templates'=>'content','deliveries'=>'payload','provider_events'=>'payload'] as $table=>$field){
            $where=[Store::eq($field,'','!='),Store::eq($field,$prefix.'%','NOT LIKE')];if($table==='deliveries')$where[]=Store::eq('state','processing','!=');
            foreach(Store::rows($table,$where,min($limit-$scanned,100)) as $row){$scanned++;try{Store::tx(function()use($table,$field,$row){$row[$field]=Support::encrypt(Support::decrypt($row[$field]));Store::change($table,$row,$table==='deliveries'?['state'=>$row['state']]:[]);});$changed++;}catch(Fault $e){if($e->reason!=='conflict')throw $e;}if($scanned>=$limit)return ['reencrypted'=>$changed,'scanned'=>$scanned,'moreMayRemain'=>true];}
        }
        return ['reencrypted'=>$changed,'scanned'=>$scanned,'moreMayRemain'=>false];
    }
}
