<?php
// Run with php-cgi, not CLI, to exercise web authorization without real accounts.
if (PHP_SAPI === 'cli') { echo "Run this fixture with php-cgi.\n"; exit(1); }
define('TENANT_RESOURCE_LOCATION', getenv('DAVVAG_CREDITS_TEST_TENANT') ?: dirname(__DIR__,3));
class Auth {
    public static $role='web_user';
    public static function Autendicate(){return (object)['userid'=>'fixture','group'=>self::$role];}
}
class Profile {
    public static function getUserProfile(){return (object)['profile'=>(object)['id'=>101]];}
}
class TestCreditBackend {
    public $calls=0;
    public function summary($profile,$program){$this->calls++;return (object)['availableBalance'=>7];}
    public function debit($profile,$amount,$context,$onCommit){$this->calls++;return (object)['actor'=>$context['actorProfileId']];}
    public function database(){return $this;}
    public function one($sql,$types,$params){
        $this->calls++;
        if($types!=='ssssi'||array_slice($params,0,4)!==['CREDIT','davvag-events','occasion-feature','guest_media']
            || !str_contains($sql,"w.owner_profile_id=?") || !str_contains($sql,"original_transaction_id=t.id"))throw new RuntimeException('Entitlement query lost its application, owner or refund scope.');
        return $params[4]===202?(object)['id'=>17]:null;
    }
    public function all($sql,$types,$params){
        $this->calls++;
        if($types!=='siii'||$params!==['lesson-market-place',17,18,202]
            || !str_contains($sql,"w.owner_profile_id=?") || !str_contains($sql,"original_transaction_id=t.id"))throw new RuntimeException('Batch entitlement query lost its scope.');
        return [(object)['id'=>17]];
    }
}
require dirname(__DIR__).'/davvag-credits.php';
$ledger=new TestCreditBackend();$count=0;
function guardCheck($ok,$message){global $count;if(!$ok)throw new RuntimeException($message);$count++;}
function guardReject($fn){global $ledger;$before=$ledger->calls;try{$fn();}catch(Throwable $error){guardCheck($before===$ledger->calls,'Authorization must precede backend access');return;}throw new RuntimeException('Expected authorization rejection');}
guardCheck(DavvagCredits::Balance('davvag-events',101,'CREDIT',$ledger)->availableBalance===7,'Current profile allowed');
guardReject(fn()=>DavvagCredits::Balance('davvag-events',(object)['id'=>202],'CREDIT',$ledger));
guardReject(fn()=>DavvagCredits::Spend('davvag-events',202,1,'forged-profile',[],null,$ledger));
guardReject(fn()=>DavvagCredits::Spend('davvag-events',101,1,'forged-actor',['actorProfileId'=>202],null,$ledger));
Auth::$role='anonymous';
guardReject(fn()=>DavvagCredits::Balance('davvag-events',101,'CREDIT',$ledger));
guardCheck((int)DavvagCredits::FindSpend('davvag-events',202,'guest_media','occasion-feature',false,'CREDIT',$ledger)->id===17,'Guest resource checks can inspect the host entitlement without reading a wallet');
guardCheck(DavvagCredits::FindSpend('davvag-events',303,'guest_media','occasion-feature',false,'CREDIT',$ledger)===null,'Entitlement checks remain bound to the resource owner');
guardCheck(DavvagCredits::ActiveTransactions('lesson-market-place',202,[17,18],$ledger)===[17],'Authorized resource checks can verify recorded learner charges');
guardReject(fn()=>DavvagCredits::FindSpend('davvag-events','202x','guest_media','occasion-feature',false,'CREDIT',$ledger));
Auth::$role='sysadmin';
guardCheck(DavvagCredits::Balance('davvag-events',202,'CREDIT',$ledger)->availableBalance===7,'Administrator can inspect another profile');
$result=DavvagCredits::Spend('davvag-events',202,1,'admin-action',[],null,$ledger);
guardCheck($result->actor===101,'Administrator actor is audited separately from wallet owner');
header('Content-Type: text/plain');
echo $count.' web credit authorization checks passed.';
