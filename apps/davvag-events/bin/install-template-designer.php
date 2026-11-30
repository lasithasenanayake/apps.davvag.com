<?php
// Add only the two authenticated method grants required by the designer.
require __DIR__.'/bootstrap.php';
foreach(['TemplateWallet','UnlockTemplate'] as $method){
    $group='web_user';$id=md5($group.'-'.AUTH_DOMAIN.'-davvag-events--service-events-'.$method);
    $old=SOSSData::Query('usergroup_permission',['conditions'=>[['column'=>'keyid','operator'=>'=','value'=>$id]],'pageSize'=>1,'pageFrom'=>0],null,'ASC',1,0,AUTH_DOMAIN,false);
    if(empty($old->success))throw new RuntimeException('Unable to inspect template method permissions.');
    if(count($old->result)>0){echo $method." permission already installed.\n";continue;}
    $row=(object)['keyid'=>$id,'groupid'=>$group,'domain'=>AUTH_DOMAIN,'appCode'=>'davvag-events','type'=>'service','code'=>'events','operation'=>$method,'description'=>'DAVVAG Events template wallet access'];
    $result=SOSSData::Insert('usergroup_permission',$row,AUTH_DOMAIN);if(empty($result->success))throw new RuntimeException('Unable to install template method permission.');
    echo $method." permission installed.\n";
}
