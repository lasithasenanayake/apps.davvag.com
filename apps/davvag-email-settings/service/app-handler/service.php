<?php
require_once TENANT_RESOURCE_LOCATION.'/apps/davvag-notifcation/lib/bootstrap.php';
class appService {
    private function retired($res) {
        header('Cache-Control: no-store');
        try {\davvag_notification\Service::admin();http_response_code(410);$res->SetError(['code'=>'USE_DAVVAG_NOTIFICATIONS','message'=>'Use DAVVAG Notifications for masked settings and queued POST test sends.']);}
        catch(\davvag_notification\Fault $e){http_response_code($e->status);$res->SetError(['code'=>$e->reason]);}
        return null;
    }
    public function postSave($req,$res){return $this->retired($res);}
    public function getSettings($req,$res){return $this->retired($res);}
    public function getTestMail($req,$res){return $this->retired($res);}
    public function getTest($req,$res){return $this->retired($res);}
}
