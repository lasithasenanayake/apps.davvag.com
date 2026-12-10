<?php
if(PHP_SAPI==='cli'){echo 'Run this fixture with php-cgi.';exit(1);}
define('TENANT_RESOURCE_LOCATION',getenv('DAVVAG_ASSETS_TEST_TENANT')?:dirname(__DIR__,3));
class Auth{public static $role='web_user';public static function Autendicate(){return(object)['userid'=>'fixture','group'=>self::$role];}}
class Profile{public static function getUserProfile(){return(object)['id'=>101];}}
require_once TENANT_RESOURCE_LOCATION.'/plugins/davvag-credits/davvag-credits.php';
class FixturePurchaseBackend{
    public $calls=0;
    public function purchase($buyer,$seller,$amount,$context,$commission,$callback){$this->calls++;return(object)['buyer'=>$buyer,'seller'=>$seller,'commission'=>$commission,'actor'=>$context['actorProfileId']];}
}
$backend=new FixturePurchaseBackend();$checks=0;
function checkWeb($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks++;}
function rejectWeb($fn){global $backend;$before=$backend->calls;try{$fn();}catch(Throwable $error){checkWeb($backend->calls===$before,'Invalid caller must be rejected before backend access.');return;}throw new RuntimeException('Expected authorization rejection.');}
$purchase=DavvagCredits::Purchase('asset-library',101,202,25,'fixture-asset',['commissionBps'=>1000],null,$backend);
checkWeb($purchase->buyer===101&&$purchase->seller===202&&$purchase->actor===101&&$purchase->commission===1000,'Authenticated buyer and server-selected seller are separated.');
rejectWeb(fn()=>DavvagCredits::Purchase('asset-library',202,303,1,'foreign-buyer',[],null,$backend));
rejectWeb(fn()=>DavvagCredits::Purchase('asset-library',101,202,1,'forged-actor',['actorProfileId'=>202],null,$backend));
rejectWeb(fn()=>DavvagCredits::Purchase('asset-library',101,202,1,'invalid-fee',['commissionBps'=>'1000'],null,$backend));
rejectWeb(fn()=>DavvagCredits::Purchase('asset-library',101,202,1,'excessive-fee',['commissionBps'=>10001],null,$backend));
rejectWeb(fn()=>DavvagCredits::Purchase('asset-library','101x',202,1,'invalid-profile',[],null,$backend));
rejectWeb(fn()=>DavvagCredits::Purchase('../asset-library',101,202,1,'invalid-app',[],null,$backend));
Auth::$role='anonymous';rejectWeb(fn()=>DavvagCredits::Purchase('asset-library',101,202,1,'anonymous',[],null,$backend));
header('Content-Type: text/plain');echo $checks.' marketplace web authorization checks passed.';
