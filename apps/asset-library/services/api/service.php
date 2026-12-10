<?php
namespace asset_library;

require_once PLUGIN_PATH.'/sossdata/SOSSData.php';
if (!class_exists('Auth')) require_once PLUGIN_PATH.'/auth/auth.php';
if (!class_exists('Profile')) require_once PLUGIN_PATH_LOCAL.'/profile/profile.php';
require_once dirname(__DIR__,4).'/plugins/davvag-assets/davvag-assets.php';

use davvag_assets\{Data,Fault,Library,Rules,Settings,S3};

final class ApiService {
    private function actor() {
        if (session_status()===PHP_SESSION_NONE && !@session_start()) throw new Fault('Your session is unavailable. Please retry after the server session folder is configured.',503);
        $user = \Auth::Autendicate();
        if (!$user || empty($user->userid) || strtolower($user->group ?? 'anonymous')==='anonymous') throw new Fault('Sign in to browse, upload or download assets.',401);
        $stored = \Profile::getUserProfile(); $profile = $stored->profile ?? $stored;
        return ['id'=>Rules::profile($profile->id ?? 0), 'name'=>mb_substr(trim($profile->name ?? $profile->fullname ?? 'Creator'),0,160) ?: 'Creator',
            'admin'=>in_array(strtolower($user->group ?? ''),['admin','sysadmin'],true)];
    }
    private function body($req) {
        $body = $req->Body(true);
        if (is_object($body)) return get_object_vars($body);
        if (is_array($body)) return $body;
        return [];
    }
    private function run($req,$res,$callback,$write=false,$multipart=false) {
        try {
            $actor = $this->actor();
            $input = $multipart ? $_POST : $this->body($req);
            if ($write) {
                $token = $_SERVER['HTTP_X_DAVVAG_CSRF'] ?? ($input['csrf'] ?? '');
                if (!is_string($token) || empty($_SESSION['davvag_assets_csrf']) || !hash_equals($_SESSION['davvag_assets_csrf'],$token)) throw new Fault('Your form session expired. Reload and retry.',403);
                session_write_close();
            }
            Data::ensure();
            return $callback($actor,$input,new Library());
        } catch (\Throwable $error) {
            $status = 503; $message = 'Asset Library could not complete this request. Please retry.';
            if ($error instanceof Fault) { $status = $error->status; $message = $error->getMessage(); }
            elseif ($error instanceof \davvag_credit_points\CreditException && str_contains($error->getMessage(),'Insufficient')) { $status=409; $message='Your wallet needs more credits for this asset.'; }
            else error_log('Asset Library failure: '.get_class($error));
            http_response_code($status); $res->SetError($message);
            return null;
        }
    }
    public function getBootstrap($req,$res) {
        return $this->run($req,$res,function($actor,$input,$library) {
            $_SESSION['davvag_assets_csrf'] ??= bin2hex(random_bytes(32));
            $wallet = null;
            try { $balance = \DavvagCredits::Balance('asset-library',$actor['id']); $wallet=['availableBalance'=>$balance->availableBalance,'status'=>$balance->status]; } catch(\Throwable $error) {}
            $config = Settings::read();
            return ['actor'=>$actor,'csrf'=>$_SESSION['davvag_assets_csrf'],'categories'=>$library->categories(),
                'wallet'=>$wallet,'commissionBps'=>(int)$config['commissionBps'],'watermarkText'=>$config['watermarkText'],
                'settings'=>$actor['admin']?Settings::publicView():null,
                'limits'=>['maxBytes'=>$this->uploadLimit(),'formats'=>['svg','png','jpg','webp']]];
        });
    }
    private function uploadLimit() {
        $bytes = function($value) { $value=trim($value); $number=(int)$value; return $number*(match(strtolower(substr($value,-1))){'g'=>1073741824,'m'=>1048576,'k'=>1024,default=>1}); };
        $limit = Rules::MAX_BYTES;
        foreach (['upload_max_filesize','post_max_size'] as $key) { $setting=$bytes(ini_get($key)); if($setting>0)$limit=min($limit,$setting-($key==='post_max_size'?1572864:0)); }
        return max(1024,$limit);
    }
    public function postList($req,$res) { return $this->run($req,$res,fn($actor,$input,$library)=>$library->listing($actor['id'],$input)); }
    public function postUpload($req,$res) {
        return $this->run($req,$res,function($actor,$input,$library) {
            $file = $_FILES['asset'] ?? null;
            if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) throw new Fault('Upload failed. Check the file size and PHP upload limits.');
            if (filesize($file['tmp_name'])>$this->uploadLimit()) throw new Fault('The file exceeds this server’s upload limit.');
            $metadata = json_decode($input['metadata'] ?? '',true,32,JSON_THROW_ON_ERROR);
            return ['asset'=>$library->publish($actor['id'],$actor['name'],file_get_contents($file['tmp_name']),$input['preview'] ?? '',$metadata)];
        },true,true);
    }
    public function postAcquire($req,$res) { return $this->run($req,$res,fn($actor,$input,$library)=>$library->acquire($actor['id'],$input),true); }
    public function postChange($req,$res) { return $this->run($req,$res,fn($actor,$input,$library)=>['asset'=>$library->change($actor['id'],$actor['admin'],$input)],true); }
    public function getPreview($req,$res) { return $this->serve($req,$res,true); }
    public function getDownload($req,$res) { return $this->serve($req,$res,false); }
    private function serve($req,$res,$preview) {
        return $this->run($req,$res,function($actor,$input,$library) use($preview) {
            if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
            $result = $library->read($actor['id'],$_GET['id'] ?? '',$preview,$actor['admin']);
            if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
            header('Content-Type: '.$result['mime']);
            header('X-Content-Type-Options: nosniff');
            header("Content-Security-Policy: sandbox; default-src 'none'; img-src data:; style-src 'unsafe-inline'");
            header('Cache-Control: private, no-store');
            header('Content-Length: '.strlen($result['bytes']));
            if (!$preview) {
                $asset=$result['asset']; $filename=preg_replace('/[^a-zA-Z0-9_-]+/','-', $asset->title) ?: 'asset';
                header('Content-Disposition: attachment; filename="'.$filename.'.'.$asset->extension.'"');
            }
            echo $result['bytes']; exit;
        });
    }
    public function postSaveSettings($req,$res) {
        return $this->run($req,$res,function($actor,$input) {
            if (!$actor['admin']) throw new Fault('Only administrators can change storage and commission settings.',403);
            return ['settings'=>Settings::save($input)];
        },true);
    }
    public function postTestStorage($req,$res) {
        return $this->run($req,$res,function($actor) {
            if (!$actor['admin']) throw new Fault('Only administrators can test storage.',403);
            $config=Settings::read(); $storage=$config['profiles'][$config['active']];
            if($storage['driver']==='s3') {
                (new S3($storage))->request('HEAD','','','application/octet-stream',true);
                if(!empty($storage['previewBucket'])&&$storage['previewBucket']!==$storage['bucket']) {
                    $preview=$storage;$preview['bucket']=$storage['previewBucket'];
                    (new S3($preview))->request('HEAD','','','application/octet-stream',true);
                }
            }
            else { $root=\davvag_assets\Storage::root(); $path=$root; while(!file_exists($path)&&dirname($path)!==$path)$path=dirname($path); if(!is_writable($path))throw new Fault('The DAVVAG media folder is not writable.',503); }
            return ['message'=>'Storage connection is available.'];
        },true);
    }
}
