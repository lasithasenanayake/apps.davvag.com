<?php
namespace PHPMailer\PHPMailer {
    #[\AllowDynamicProperties]
    final class PHPMailer {
        public static int $calls=0;
        public function IsSMTP(){}public function IsHTML($v){}public function addAddress($email,$name){}
        public function Send(){self::$calls++;return true;}
    }
}
namespace {
require __DIR__.'/bootstrap.php';
use davvag_notification\{Store,Templates,Support,NotificationQueue};
$key=getenv('DAVVAG_NOTIFICATION_KEY_FILE');$checks=0;
function legacyCheck($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks++;echo 'PASS '.$label.PHP_EOL;}
try{
    mkdir(TENANT_RESOURCE_LOCATION.'/global/templetes/email',0700,true);file_put_contents(TENANT_RESOURCE_LOCATION.'/global/config/emailsmtp.conf',json_encode(['host'=>'fictional.example.invalid','username'=>'sender@example.invalid','password'=>'fixture','port'=>587,'companyname'=>'Fixture']));file_put_contents(TENANT_RESOURCE_LOCATION.'/global/config/globals.conf','{}');file_put_contents(TENANT_RESOURCE_LOCATION.'/global/templetes/email/fixture.tmp','#subject{Hello @name}#subject;#body{<p>Fixture @name</p>}#body;');
    require PLUGIN_PATH.'/notify/notify.php';ob_start();$result=Notify::sendEmailMessage('Fictional','legacy@example.invalid','fixture',(object)[],4);$output=ob_get_clean();legacyCheck($result===true&&\PHPMailer\PHPMailer\PHPMailer::$calls===1&&$output==='','global legacy compatibility makes one send call and emits no debug output');
    require_once dirname(__DIR__,3).'/plugins/notify/notify.php';Notify::sendEmailMessage('Fictional','legacy@example.invalid','fixture',(object)[],4);legacyCheck(\PHPMailer\PHPMailer\PHPMailer::$calls===2,'tenant shim loads the same class and does not double-send');
    Store::scope(function(){Store::tx(function(){});\davvag_notification\Settings::save(['revision'=>0,'legacyGlobals'=>[]],'fixture');Templates::save(testTemplate('qib-admision','transactional'),'fixture');Auth::$user=(object)['userid'=>'fixture-user','token'=>'fixture','group'=>'web_user'];file_put_contents(TENANT_RESOURCE_LOCATION.'/global/config/notification-rollout.json',json_encode(['mode'=>'queue','eventsMode'=>'legacy']));$before=\PHPMailer\PHPMailer\PHPMailer::$calls;$reply=Notify::sendEmailMessage('Fictional','admission@example.invalid','qib-admision',(object)[]);legacyCheck($reply===true&&count(Store::rows('deliveries'))===1&&\PHPMailer\PHPMailer\PHPMailer::$calls===$before,'emailstatus boolean remains true for durable queue acceptance with no web SMTP');$reply=Notify::sendEmailMessage('Fictional','payment@example.invalid','missing-template',(object)[]);legacyCheck($reply===false&&\PHPMailer\PHPMailer\PHPMailer::$calls===$before,'queue failure returns false and never falls back to SMTP');legacyCheck(!Notify::sendEmailMessage('Fictional','auth@example.invalid','auth-passwordresetcode',(object)[]),'untrusted callers cannot reserve authentication priority');});
    file_put_contents(TENANT_RESOURCE_LOCATION.'/global/config/notification-rollout.json','invalid');legacyCheck(Notify::sendEmailMessage('Fictional','legacy@example.invalid','fixture',(object)[])===false,'invalid rollout configuration fails closed');
    echo 'Verified '.$checks." legacy compatibility checks; fake PHPMailer only.\n";
}finally{try{[$db,$name]=testDb(false);$db->query('DROP DATABASE `'.$name.'`');$db->close();}catch(Throwable $ignored){}if(is_file($key))unlink($key);testCleanupTenant();}
}
