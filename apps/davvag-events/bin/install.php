<?php
require __DIR__.'/bootstrap.php';
// Schema JSON and SOSSData own storage creation. This installs app permissions and mail only.
// Explicit runtime method permissions: phpauth checks these records, not group JSON alone.
$public=['events'=>['Session'],'public'=>['Exchange','Invitation','Unlock','Respond','Seat','Calendar','Join'],'greetings'=>['Wall','Submit'],'media'=>['Upload','Cancel'],'sales'=>['Types','Checkout','DisplayTickets','Admission'],'webhook'=>['Stripe']];
foreach(['anonymous','web_user'] as $group)foreach(glob(dirname(__DIR__).'/services/*/component.json') as $file){$desc=json_decode(file_get_contents($file));$service=basename(dirname($file));foreach($desc->serviceHandler->methods as $method=>$definition){if($group==='web_user'&&$service==='events'&&in_array($method,['HostProfiles','SaveHostTier'],true))continue;if($group==='anonymous'&&!in_array($method,$public[$service]??[],true))continue;$id=md5($group.'-'.AUTH_DOMAIN.'-davvag-events--service-'.$service.'-'.$method);$old=SOSSData::Query('usergroup_permission',['conditions'=>[['column'=>'keyid','operator'=>'=','value'=>$id]],'pageSize'=>1,'pageFrom'=>0],null,'ASC',1,0,AUTH_DOMAIN,false);if(!empty($old->success)&&count($old->result)>0)continue;$object=(object)['keyid'=>$id,'groupid'=>$group,'domain'=>AUTH_DOMAIN,'appCode'=>'davvag-events','type'=>'service','code'=>$service,'operation'=>$method,'description'=>'DAVVAG Events method access'];$r=SOSSData::Insert('usergroup_permission',$object,AUTH_DOMAIN);if(empty($r->success))throw new RuntimeException('Unable to install event method permissions.');}}
echo "Event method permissions installed.\n";
$template=TENANT_RESOURCE_LOCATION.'/global/templetes/email/davvag-events-invitation.tmp';
if(!is_file($template)){if(!is_dir(dirname($template)))mkdir(dirname($template),0750,true);if(!copy(dirname(__DIR__).'/templates/invitation.tmp',$template))throw new RuntimeException('Unable to install the event email template.');}

$template=TENANT_RESOURCE_LOCATION.'/global/templetes/email/davvag-events-greeting.tmp';
if(!is_file($template)&&!copy(dirname(__DIR__).'/templates/greeting.tmp',$template))throw new RuntimeException('Unable to install the greeting email template.');
