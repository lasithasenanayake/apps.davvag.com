<?php
require __DIR__.'/bootstrap.php';
use davvag_notification\{Store,Support,Settings,Providers,Worker};
$report=['tenantPath'=>realpath(TENANT_RESOURCE_LOCATION),'frameworkPath'=>realpath(BASE_PATH),'php'=>PHP_VERSION,'schemaReady'=>false,'keyReady'=>false,'trustedPublicUrl'=>false,'providerDependencies'=>class_exists(\libphonenumber\PhoneNumberUtil::class)&&class_exists(\Twilio\Security\RequestValidator::class)];
try{Store::scope(fn()=>Store::tx(function(){}));$report['schemaReady']=true;}catch(Throwable $e){$report['schemaError']='SOSSData/InnoDB/index support unavailable';}
try{Support::key();Support::identityKey();$report['keyReady']=true;}catch(Throwable $e){}
try{Support::baseUrl();$report['trustedPublicUrl']=true;}catch(Throwable $e){}
echo json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;exit($report['schemaReady']&&$report['keyReady']&&$report['trustedPublicUrl']&&$report['providerDependencies']?0:2);
