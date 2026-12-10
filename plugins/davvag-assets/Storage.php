<?php
namespace davvag_assets;

final class Settings {
    const DEFAULT_WATERMARK = 'ASSET LIBRARY · PREVIEW';
    private static function watermark($value) {
        $text = Rules::text($value, 'watermark text', 80);
        if (preg_match('/[\r\n]/u', $text)) throw new Fault('Watermark text must fit on one line.');
        return $text;
    }
    private static function file() {
        return getenv('DAVVAG_ASSETS_CONFIG_FILE') ?: TENANT_RESOURCE_LOCATION.'/global/config/asset-library.json';
    }
    public static function read() {
        $file = self::file();
        if (!is_file($file)) return ['version'=>1, 'commissionBps'=>0, 'watermarkText'=>self::DEFAULT_WATERMARK, 'active'=>'local', 'profiles'=>['local'=>['driver'=>'local']]];
        $config = json_decode(file_get_contents($file), true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($config) || !isset($config['profiles'][$config['active']])) throw new Fault('Asset storage configuration is unavailable.', 503);
        $config['watermarkText'] = self::watermark($config['watermarkText'] ?? self::DEFAULT_WATERMARK);
        return $config;
    }
    public static function publicView() {
        $config = self::read(); $profile = $config['profiles'][$config['active']];
        unset($profile['secretKey'], $profile['sessionToken']);
        $profile['hasSecret'] = !empty($config['profiles'][$config['active']]['secretKey']);
        $profile['hasSessionToken'] = !empty($config['profiles'][$config['active']]['sessionToken']);
        return ['version'=>(int)$config['version'], 'commissionBps'=>(int)$config['commissionBps'], 'watermarkText'=>$config['watermarkText'], 'storage'=>$profile];
    }
    public static function profile($id) {
        $config = self::read();
        if (!isset($config['profiles'][$id])) throw new Fault('The storage profile for this asset is unavailable.', 503);
        return $config['profiles'][$id];
    }
    public static function https($url, $label) {
        $url = rtrim(Rules::text($url, $label, 500), '/'); $parts = parse_url($url);
        if (!$parts || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment']) || (isset($parts['port']) && $parts['port'] !== 443)) throw new Fault('Use an HTTPS '.$label.' without credentials, queries or fragments.');
        return $url;
    }
    public static function save($input) {
        if (!is_array($input)) throw new Fault('Storage settings are required.');
        $file = self::file(); $directory = dirname($file);
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) throw new Fault('Storage settings cannot be saved.', 503);
        if(!is_file($directory.'/.htaccess')&&file_put_contents($directory.'/.htaccess',"Require all denied\n")===false)throw new Fault('Storage settings could not be protected.',503);
        $lock = fopen($file.'.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX)) throw new Fault('Storage settings are busy. Retry shortly.', 503);
        try {
            $config = self::read();
            if (Rules::integer($input['version'] ?? 0, 1, 2147483646, 'settings version') !== (int)$config['version']) throw new Fault('Settings changed. Reload before saving.', 409);
            $commission = Rules::integer($input['commissionBps'] ?? 0, 0, 10000, 'commission');
            $watermark = self::watermark($input['watermarkText'] ?? $config['watermarkText']);
            $storage = $input['storage'] ?? []; $driver = $storage['driver'] ?? 'local';
            if (!in_array($driver, ['local','s3','r2'], true)) throw new Fault('Choose local media, Cloudflare R2 or S3-compatible storage.');
            $r2 = $driver === 'r2'; $account = '';
            if ($r2) {
                $account = strtolower(Rules::text($storage['accountId'] ?? '', 'Cloudflare account ID', 32));
                if (!preg_match('/^[a-f0-9]{32}$/D', $account)) throw new Fault('Enter the 32-character Cloudflare account ID.');
                $storage['endpoint'] = 'https://'.$account.'.r2.cloudflarestorage.com';
                $storage['region'] = 'auto'; $driver = 's3';
            }
            $id = 'local'; $profile = ['driver'=>'local'];
            if ($driver === 's3') {
                $endpoint = self::https($storage['endpoint'] ?? '', 'S3 endpoint');
                if (parse_url($endpoint, PHP_URL_PATH)) throw new Fault('Use the S3 endpoint origin without a bucket or path.');
                $bucket = Rules::text($storage['bucket'] ?? '', 'bucket', 63);
                if (!preg_match('/^[a-z0-9][a-z0-9.-]{1,61}[a-z0-9]$/D', $bucket) || str_contains($bucket, '..')) throw new Fault('Enter a valid bucket name.');
                $previewBucket = Rules::text($storage['previewBucket'] ?? '', 'preview bucket', 63, false);
                if ($previewBucket !== '' && (!preg_match('/^[a-z0-9][a-z0-9.-]{1,61}[a-z0-9]$/D', $previewBucket) || str_contains($previewBucket, '..'))) throw new Fault('Enter a valid preview bucket name.');
                $cdn = trim($storage['cdnBaseUrl'] ?? '');
                $isR2 = str_ends_with(strtolower(parse_url($endpoint, PHP_URL_HOST)), '.r2.cloudflarestorage.com');
                if (($r2 || $isR2) && $cdn !== '' && ($previewBucket === '' || $previewBucket === $bucket)) throw new Fault('For the R2 CDN, use a separate public preview bucket. Keep the originals bucket private.');
                if (($r2 || $isR2) && $cdn !== '') {
                    $cdnHost = strtolower(parse_url(self::https($cdn, 'CDN base URL'), PHP_URL_HOST));
                    if(str_ends_with($cdnHost,'.r2.dev') || str_ends_with($cdnHost,'.r2.cloudflarestorage.com')) throw new Fault('Use an R2 custom domain for CDN delivery; r2.dev and the S3 API endpoint are not CDN domains.');
                }
                $prefix = trim(Rules::text($storage['prefix'] ?? 'asset-library', 'object prefix', 150, false), '/');
                if ($prefix !== '' && !preg_match('/^[A-Za-z0-9_-]+(?:\/[A-Za-z0-9_-]+)*$/D', $prefix)) throw new Fault('Use letters, numbers, slashes, underscores and hyphens for the prefix.');
                // Namespace every bucket by tenant; an existing profile is retained for older assets.
                $prefix .= ($prefix === '' ? '' : '/').substr(hash('sha256', DATASTORE_DOMAIN), 0, 20);
                $id = substr(hash('sha256', $endpoint.'|'.$bucket.'|'.$prefix.($previewBucket !== '' ? '|previews:'.$previewBucket : '')), 0, 24);
                $old = $config['profiles'][$id] ?? [];
                $active = $config['profiles'][$config['active']];
                if (!$old && ($active['endpoint'] ?? '') === $endpoint && ($active['accessKey'] ?? '') === ($storage['accessKey'] ?? '')) $old = $active;
                $secret = Rules::text($storage['secretKey'] ?? '', 'secret key', 500, false) ?: ($old['secretKey'] ?? '');
                if ($secret === '') throw new Fault('Provide the storage secret access key.');
                $region = Rules::text($storage['region'] ?? '', 'region', 80);
                if (!preg_match('/^[a-z0-9-]+$/D', $region)) throw new Fault('Enter a valid storage region (use auto for R2).');
                $profile = ['driver'=>'s3', 'endpoint'=>$endpoint, 'bucket'=>$bucket, 'prefix'=>$prefix,
                    'provider'=>$r2 ? 'cloudflare-r2' : 's3-compatible', 'accountId'=>$account, 'previewBucket'=>$previewBucket,
                    'userPrefix'=>trim($storage['prefix'] ?? 'asset-library', '/'), 'region'=>$region,
                    'accessKey'=>Rules::text($storage['accessKey'] ?? '', 'access key', 200), 'secretKey'=>$secret,
                    'sessionToken'=>$r2 ? '' : (Rules::text($storage['sessionToken'] ?? '', 'session token', 2000, false) ?: ($old['sessionToken'] ?? '')),
                    'cdnBaseUrl'=>$cdn === '' ? '' : self::https($cdn, 'CDN base URL')];
                foreach (['accessKey','secretKey','sessionToken'] as $field) if (preg_match('/[\r\n]/',$profile[$field])) throw new Fault('Storage credentials must not contain line breaks.');
            }
            $config['active'] = $id; $config['profiles'][$id] = $profile; $config['commissionBps'] = $commission; $config['watermarkText'] = $watermark; $config['version']++;
            $temp = $file.'.'.bin2hex(random_bytes(8)).'.tmp';
            if (file_put_contents($temp, json_encode($config, JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR), LOCK_EX) === false) throw new Fault('Storage settings cannot be saved.', 503);
            @chmod($temp, 0600);
            if (!rename($temp, $file)) { @unlink($temp); throw new Fault('Storage settings cannot be replaced.', 503); }
            return self::publicView();
        } finally { flock($lock, LOCK_UN); fclose($lock); }
    }
}

/** S3 Signature Version 4, path-style API; supports S3, Spaces and Cloudflare R2. */
final class S3 {
    public function __construct(private array $config) {}
    public static function objectBucket($config, $key) {
        return str_starts_with($key, 'previews/') && !empty($config['previewBucket']) ? $config['previewBucket'] : $config['bucket'];
    }
    public static function signature($method, $uri, $host, $payloadHash, $date, $region, $access, $secret, $token = '') {
        $headers = ['host'=>$host, 'x-amz-content-sha256'=>$payloadHash, 'x-amz-date'=>$date];
        if ($token !== '') $headers['x-amz-security-token'] = $token;
        ksort($headers); $canonicalHeaders = '';
        foreach ($headers as $name=>$value) $canonicalHeaders .= $name.':'.trim($value)."\n";
        $signed = implode(';', array_keys($headers));
        $canonical = $method."\n".$uri."\n\n".$canonicalHeaders."\n".$signed."\n".$payloadHash;
        $day = substr($date, 0, 8); $scope = $day.'/'.$region.'/s3/aws4_request';
        $toSign = "AWS4-HMAC-SHA256\n".$date."\n".$scope."\n".hash('sha256', $canonical);
        $key = hash_hmac('sha256', $day, 'AWS4'.$secret, true);
        foreach ([$region, 's3', 'aws4_request'] as $part) $key = hash_hmac('sha256', $part, $key, true);
        $signature = hash_hmac('sha256', $toSign, $key);
        $headers['Authorization'] = 'AWS4-HMAC-SHA256 Credential='.$access.'/'.$scope.', SignedHeaders='.$signed.', Signature='.$signature;
        return $headers;
    }
    public function request($method, $key = '', $bytes = '', $mime = 'application/octet-stream', $bucketOnly = false) {
        $config = $this->config;
        $path = self::objectBucket($config, $key).($bucketOnly ? '' : '/'.$config['prefix'].'/'.$key);
        $uri = '/'.implode('/', array_map('rawurlencode', explode('/', $path)));
        $headers = self::signature($method, $uri, parse_url($config['endpoint'], PHP_URL_HOST), hash('sha256', $bytes), gmdate('Ymd\THis\Z'), $config['region'], $config['accessKey'], $config['secretKey'], $config['sessionToken'] ?? '');
        $list = []; foreach ($headers as $name=>$value) $list[] = $name.': '.$value;
        $list[] = 'Content-Type: '.$mime;
        if ($method === 'PUT') $list[] = 'Cache-Control: '.(str_starts_with($key, 'previews/') ? 'public, max-age=31536000, immutable' : 'private, no-store');
        $response = ''; $curl = curl_init($config['endpoint'].$uri);
        $options = [CURLOPT_CUSTOMREQUEST=>$method, CURLOPT_HTTPHEADER=>$list,
            CURLOPT_CONNECTTIMEOUT=>10, CURLOPT_TIMEOUT=>60, CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_WRITEFUNCTION=>function($handle, $chunk) use (&$response) { if (strlen($response)+strlen($chunk) > Rules::MAX_BYTES+1024) return 0; $response .= $chunk; return strlen($chunk); }];
        if(defined('CURLOPT_PROTOCOLS_STR'))$options[CURLOPT_PROTOCOLS_STR]='https';else $options[CURLOPT_PROTOCOLS]=CURLPROTO_HTTPS;
        curl_setopt_array($curl,$options);
        if ($method === 'HEAD') curl_setopt($curl, CURLOPT_NOBODY, true);
        if ($method === 'PUT') curl_setopt($curl, CURLOPT_POSTFIELDS, $bytes);
        $ok = curl_exec($curl); $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
        if ($ok === false || $status < 200 || $status >= 300) throw new Fault('Object storage could not complete the request. Check the endpoint, credentials and bucket permissions.', 503);
        return $response;
    }
}

final class Storage {
    public static function root() {
        if (!defined('MEDIA_FOLDER') || !defined('DATASTORE_DOMAIN')) throw new Fault('DAVVAG media storage is not configured.', 503);
        if (!preg_match('/^[A-Za-z0-9_-][A-Za-z0-9_.-]*$/D',DATASTORE_DOMAIN) || str_contains(DATASTORE_DOMAIN,'..')) throw new Fault('Invalid tenant storage configuration.',503);
        return rtrim(MEDIA_FOLDER, '/\\').'/'.DATASTORE_DOMAIN.'/asset_library_private';
    }
    private static function path($key) {
        if (!preg_match('/^(originals|previews)\/[a-f0-9]{32}\/[a-f0-9]{64}\.(png|jpg|webp|svg)$/D', $key)) throw new Fault('Invalid asset storage reference.', 500);
        return self::root().'/'.$key;
    }
    public static function put($profile, $key, $bytes, $mime) {
        $config = Settings::profile($profile);
        if ($config['driver'] === 's3') { (new S3($config))->request('PUT', $key, $bytes, $mime); return; }
        $path = self::path($key); $directory = dirname($path);
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) throw new Fault('The DAVVAG media folder is not writable.', 503);
        $guard = self::root().'/.htaccess';
        if (!is_file($guard) && file_put_contents($guard, "Require all denied\n") === false) throw new Fault('Private asset storage could not be protected.', 503);
        $temp = $path.'.'.bin2hex(random_bytes(8)).'.tmp';
        if (file_put_contents($temp, $bytes, LOCK_EX) !== strlen($bytes)) throw new Fault('The asset could not be stored.', 503);
        if (!rename($temp, $path)) { @unlink($temp); throw new Fault('The asset could not be stored.', 503); }
    }
    public static function get($profile, $key) {
        $config = Settings::profile($profile);
        if ($config['driver'] === 's3') return (new S3($config))->request('GET', $key);
        $path = self::path($key);
        if (!is_file($path) || filesize($path) > Rules::MAX_BYTES) throw new Fault('The stored asset is unavailable.', 503);
        return file_get_contents($path);
    }
    public static function previewUrl($profile, $key) {
        $config = Settings::profile($profile);
        if ($config['driver'] !== 's3' || empty($config['cdnBaseUrl'])) return null;
        return $config['cdnBaseUrl'].'/'.implode('/', array_map('rawurlencode', explode('/', $config['prefix'].'/'.$key)));
    }
}
