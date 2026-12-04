<?php
// Additive and repeat-safe. Does not change host policy, tier assignments or balances.
require __DIR__.'/bootstrap.php';
$grants=['web_user'=>['events'=>['FeatureAccess','UnlockFeature','ValidateDesign'],'public'=>['Join']],
    'anonymous'=>['public'=>['Join']],
    'sysadmin'=>['events'=>['FeatureAccess','UnlockFeature','ValidateDesign','HostProfiles','SaveHostTier']]];
foreach($grants as $group=>$services)foreach($services as $service=>$methods)foreach($methods as $method){
    $id=md5($group.'-'.AUTH_DOMAIN.'-davvag-events--service-'.$service.'-'.$method);
    $old=SOSSData::Query('usergroup_permission',['conditions'=>[['column'=>'keyid','operator'=>'=','value'=>$id]],'pageSize'=>1,'pageFrom'=>0],null,'ASC',1,0,AUTH_DOMAIN,false);
    if(empty($old->success))throw new RuntimeException('Unable to inspect occasion method permissions.');
    if(count($old->result)>0){echo "$group $service/$method already installed.\n";continue;}
    $row=(object)['keyid'=>$id,'groupid'=>$group,'domain'=>AUTH_DOMAIN,'appCode'=>'davvag-events','type'=>'service','code'=>$service,'operation'=>$method,'description'=>'DAVVAG Events occasion and feature access'];
    $result=SOSSData::Insert('usergroup_permission',$row,AUTH_DOMAIN);if(empty($result->success))throw new RuntimeException('Unable to install occasion method permission.');
    echo "$group $service/$method installed.\n";
}
