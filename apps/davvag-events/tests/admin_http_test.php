<?php
// Read-only HTTP verification plus rejected writes; no tenant settings are changed.
if(PHP_SAPI!=='cli')exit;
ob_start();
require dirname(__DIR__).'/bin/bootstrap.php';
$sessions=[];$checks=0;
function settingsHttp($path,$cookie='',$body=null){
    $ch=curl_init('http://localhost/davvag-core/'.$path);
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15,CURLOPT_COOKIE=>$cookie,CURLOPT_HTTPHEADER=>['Accept: application/json','Content-Type: application/json']]);
    if($body!==null)curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($body)]);
    $raw=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_HTTP_CODE);return ['status'=>$status,'body'=>json_decode($raw,true)];
}
function settingsSession($group){
    global $sessions;$id=bin2hex(random_bytes(16));session_id($id);if(!session_start())throw new RuntimeException('Unable to create temporary HTTP test session.');
    $_SESSION=['authData'=>(object)['userid'=>'events-settings-http-fixture','token'=>bin2hex(random_bytes(32)),'group'=>$group],'viewObjects'=>[0],'viewObjects_e'=>[0],'viewObjects_f'=>[0]];
    session_write_close();$sessions[]=$id;return 'PHPSESSID='.$id;
}
function settingsCheck($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks++;echo 'PASS '.$label.PHP_EOL;}
try{
    $admin=settingsSession('sysadmin');$reader=settingsSession('web_user');
    $r=settingsHttp('components/davvag-events/events/service/AdminSettings',$admin);
    settingsCheck($r['status']===200&&!empty($r['body']['success']),'Admin settings load through the real framework dispatcher');
    $settings=$r['body']['result'];settingsCheck($settings['google']['clientSecret']===''&&isset($settings['google']['hasSecret']),'HTTP response masks Google credentials');
    settingsCheck(count($settings['occasions'])>=5&&is_int($settings['revision']),'HTTP response includes persisted occasion catalogue and revision');
    $r=settingsHttp('components/davvag-events/admin-settings-view/object?object=desc',$admin);settingsCheck($r['status']===200&&isset($r['body']['result']['resources']['files']),'Admin settings component descriptor is served');
    $r=settingsHttp('components/davvag-events/events/service/AdminSettings',$reader);settingsCheck(empty($r['body']['success'])&&!isset($r['body']['result']['google']),'Non-admin HTTP access is denied (status '.$r['status'].')');
    $r=settingsHttp('components/davvag-events/events/service/SaveAdminSettings',$admin,['section'=>'occasions','revision'=>$settings['revision'],'occasions'=>[]]);settingsCheck($r['status']===403&&($r['body']['result']['code']??'')==='CSRF','HTTP writes without CSRF are rejected');
    echo $checks.' admin HTTP checks passed.'.PHP_EOL;
    echo 'Apache encryption key ready: '.($settings['google']['keyReady']?'yes':'no').PHP_EOL;
}finally{foreach($sessions as $id){session_id($id);session_start();session_destroy();}}
