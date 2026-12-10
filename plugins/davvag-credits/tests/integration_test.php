<?php
putenv('DAVVAG_CREDITS_TEST_DOMAIN=davvag_credits_test_' . bin2hex(random_bytes(8)));
require __DIR__ . '/bootstrap.php';
use davvag_credit_points\CreditException;
use davvag_credit_points\CreditLedgerService;
$config = json_decode(file_get_contents(DB_CONFIG_FILE));
$database = $config->init_db . DATASTORE_DOMAIN;
if (!preg_match('/^[A-Za-z0-9_]*davvag_credits_test_[a-f0-9]{16}$/D', $database)) throw new RuntimeException('Unsafe test database name.');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$admin = new mysqli($config->mysql_server, $config->mysql_username, $config->mysql_password);
$exists = $admin->prepare('SELECT SCHEMA_NAME FROM information_schema.schemata WHERE SCHEMA_NAME=?');
$exists->bind_param('s', $database); $exists->execute();
if ($exists->get_result()->num_rows) throw new RuntimeException('Refusing to reuse a database.');
$exists->close();
$created = false;
$checks = 0;
function checkCredits($ok, $label) { global $checks; if (!$ok) throw new RuntimeException($label); $checks++; echo 'PASS ' . $label . PHP_EOL; }
function rejectsCredits($fn, $label) { try { $fn(); } catch (Throwable $error) { checkCredits(true, $label); return; } throw new RuntimeException('Expected rejection: ' . $label); }
function fundCredits($ledger, $id, $amount, $suffix, $type='PURCHASE', $expires=null) {
    return $ledger->credit($id,$amount,['sourceApp'=>'credit-test','referenceType'=>'fixture','referenceId'=>$suffix,'idempotencyKey'=>'fixture:'.$suffix,'description'=>'Fictional test credits'], $type, $expires, $type==='PURCHASE');
}
function raceCredits(array $inputs) {
    $children = [];
    foreach ($inputs as $input) {
        $pipes = [];
        $process = proc_open([PHP_BINARY,'-d','xdebug.mode=off',__DIR__.'/refund_worker.php'], [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes);
        fwrite($pipes[0], json_encode($input)."\n");
        $children[] = [$process,$pipes];
    }
    foreach ($children as [$process,$pipes]) if (trim(fgets($pipes[1]))!=='READY') throw new RuntimeException('Credit worker failed: '.stream_get_contents($pipes[2]));
    foreach ($children as [$process,$pipes]) { fwrite($pipes[0],"GO\n"); fclose($pipes[0]); }
    $out=[];
    foreach ($children as [$process,$pipes]) {
        $text=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
        if(proc_close($process)!==0)throw new RuntimeException('Worker failed: '.$error);
        $row=json_decode($text);if(!$row)throw new RuntimeException('Invalid worker response: '.$text);$out[]=$row;
    }
    return $out;
}
try {
    $admin->query('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4'); $created=true;
    $ledger = new CreditLedgerService(); $db=$ledger->database();
    $db->run('CREATE TABLE credit_test_access (id INT PRIMARY KEY, transaction_id INT NOT NULL)');
    fundCredits($ledger,101,60,'purchase');
    fundCredits($ledger,101,40,'promo','DAILY_REWARD',date('Y-m-d H:i:s',time()+3600));
    checkCredits(DavvagCredits::Check('davvag-events',(object)['id'=>101],100,'CREDIT',$ledger),'simple check accepts a profile object');
    rejectsCredits(fn()=>DavvagCredits::Spend('../other',101,1,'bad',[],null,$ledger),'application traversal rejected');
    rejectsCredits(fn()=>DavvagCredits::Spend('not-installed',101,1,'bad',[],null,$ledger),'uninstalled application rejected');
    rejectsCredits(fn()=>DavvagCredits::Spend('davvag-events','101x',1,'bad',[],null,$ledger),'malformed profile rejected');
    rejectsCredits(fn()=>DavvagCredits::Spend('davvag-events',101,0,'bad',[],null,$ledger),'zero charge rejected');
    rejectsCredits(fn()=>DavvagCredits::Check('davvag-events',101,'1.5','CREDIT',$ledger),'fractional credit amount rejected');
    rejectsCredits(fn()=>DavvagCredits::Spend('davvag-events',101,1,'bad',['sourceApp'=>'lesson-manager'],null,$ledger),'options cannot override application authority');
    $spend=DavvagCredits::Spend('davvag-events',101,25,'order:1',[],null,$ledger);
    $original=json_encode($ledger->transactionById($spend->transactionId));
    $repeat=DavvagCredits::Spend('davvag-events',101,25,'order:1',[],null,$ledger);
    checkCredits($repeat->idempotentReplay && $repeat->transactionId===$spend->transactionId,'retry charges once using a stable generated key');
    rejectsCredits(fn()=>DavvagCredits::Spend('davvag-events',101,26,'order:1',[],null,$ledger),'changed retry parameters rejected');
    checkCredits((int)DavvagCredits::FindSpend('davvag-events',101,'order:1','external',false,'CREDIT',$ledger)->id===$spend->transactionId,'shared purchase lookup finds the owner charge');
    checkCredits(!DavvagCredits::FindSpend('davvag-events',202,'order:1','external',false,'CREDIT',$ledger),'purchase lookup isolates the owner');
    rejectsCredits(fn()=>DavvagCredits::Refund('lesson-manager',101,$spend->transactionId,'wrong app',[],null,$ledger),'cross-app refund rejected');
    rejectsCredits(fn()=>DavvagCredits::Refund('davvag-events',202,$spend->transactionId,'wrong owner',[],null,$ledger),'cross-profile refund rejected');
    rejectsCredits(fn()=>DavvagCredits::Refund('davvag-events',101,$spend->transactionId,'wrong program',['programCode'=>'OTHER'],null,$ledger),'cross-program refund rejected');
    $refund=DavvagCredits::Refund('davvag-events',101,$spend->transactionId,'Cancelled order',[],null,$ledger);
    $replay=DavvagCredits::Refund('davvag-events',101,$spend->transactionId,'Cancelled order',[],null,$ledger);
    checkCredits($replay->idempotentReplay && $replay->transactionId===$refund->transactionId,'refund retries return the original refund');
    rejectsCredits(fn()=>DavvagCredits::Refund('davvag-events',101,$spend->transactionId,'Another refund',['idempotencyKey'=>'another-refund'],null,$ledger),'different keys cannot refund twice');
    rejectsCredits(fn()=>DavvagCredits::Refund('davvag-events',101,$refund->transactionId,'refund a refund',[],null,$ledger),'refund transactions cannot themselves be refunded');
    checkCredits(json_encode($ledger->transactionById($spend->transactionId))===$original,'original posted transaction and entries stay immutable');
    checkCredits(!DavvagCredits::FindSpend('davvag-events',101,'order:1','external',false,'CREDIT',$ledger),'refunded purchase no longer grants access');
    $promo=$db->one("SELECT * FROM davvag_credit_lot WHERE source_type='DAILY_REWARD' LIMIT 1");
    checkCredits((int)$promo->remaining_amount===40 && $promo->expires_at!==null && $promo->refundable==='false','refund restores the original promotion expiry and lot attributes');
    $purchase=$db->one("SELECT * FROM davvag_credit_lot WHERE source_type='PURCHASE' LIMIT 1");
    checkCredits((int)$purchase->remaining_amount===60 && $purchase->refundable==='true','purchased-credit lot is preserved');
    $mixed=DavvagCredits::Spend('davvag-events',101,70,'mixed-lots',[],null,$ledger);
    DavvagCredits::Refund('davvag-events',101,$mixed->transactionId,'Restore mixed allocation',[],null,$ledger);
    checkCredits((int)$db->one('SELECT remaining_amount FROM davvag_credit_lot WHERE id=?','i',[(int)$purchase->id])->remaining_amount===60
        && (int)$db->one('SELECT remaining_amount FROM davvag_credit_lot WHERE id=?','i',[(int)$promo->id])->remaining_amount===40,'refund restores a charge spanning promotional and purchased lots');
    rejectsCredits(fn()=>DavvagCredits::Spend('davvag-events',101,5,'rollback',[],function($db,$tx){$db->insert('credit_test_access',['id'=>1,'transaction_id'=>(int)$tx->id]);throw new RuntimeException('rollback');},$ledger),'application callback failure aborts charge');
    checkCredits(!$db->one('SELECT id FROM credit_test_access WHERE id=1') && DavvagCredits::Balance('davvag-events',101,'CREDIT',$ledger)->availableBalance===100,'failed charge rolls back local application data and balance');
    $charge=DavvagCredits::Spend('davvag-events',101,5,'atomic',[],function($db,$tx){$db->insert('credit_test_access',['id'=>2,'transaction_id'=>(int)$tx->id]);},$ledger);
    rejectsCredits(fn()=>DavvagCredits::Refund('davvag-events',101,$charge->transactionId,'Atomic refund',[],function($db){$db->run('DELETE FROM credit_test_access WHERE id=2');throw new RuntimeException('rollback');},$ledger),'application refund callback failure rolls back refund');
    checkCredits((bool)$db->one('SELECT id FROM credit_test_access WHERE id=2') && DavvagCredits::Balance('davvag-events',101,'CREDIT',$ledger)->availableBalance===95,'failed refund retains the charge and entitlement');
    DavvagCredits::Refund('davvag-events',101,$charge->transactionId,'Atomic refund',[],function($db){$db->run('DELETE FROM credit_test_access WHERE id=2');},$ledger);
    checkCredits(!$db->one('SELECT id FROM credit_test_access WHERE id=2'),'refund and entitlement revocation commit together');
    $reserve=DavvagCredits::Reserve('davvag-events',101,10,'work:1',[],null,$ledger);
    rejectsCredits(fn()=>DavvagCredits::Capture('lesson-manager',101,$reserve->reservationId,[],null,$ledger),'reservation capture isolates application');
    rejectsCredits(fn()=>DavvagCredits::Release('davvag-events',202,$reserve->reservationId,$ledger),'reservation release isolates owner');
    $capture=DavvagCredits::Capture('davvag-events',101,$reserve->reservationId,[],null,$ledger);
    checkCredits(DavvagCredits::Capture('davvag-events',101,$reserve->reservationId,[],null,$ledger)->idempotentReplay,'reservation capture is retry-safe');
    DavvagCredits::Refund('davvag-events',101,$capture->transactionId,'Cancelled work',[],null,$ledger);
    $expired=DavvagCredits::Reserve('davvag-events',101,10,'expired-work',[],null,$ledger);
    $db->updateById('davvag_credit_reservation',$expired->reservationId,['expires_at'=>date('Y-m-d H:i:s',time()-60)]);
    rejectsCredits(fn()=>DavvagCredits::Capture('davvag-events',101,$expired->reservationId,[],null,$ledger),'expired reservation cannot be captured');
    DavvagCredits::Release('davvag-events',101,$expired->reservationId,$ledger);
    checkCredits(DavvagCredits::Release('davvag-events',101,$expired->reservationId,$ledger)->idempotentReplay,'reservation release is retry-safe');
    $wallet=$ledger->wallet(101);$db->updateById('davvag_credit_wallet',$wallet->id,['status'=>'SUSPENDED']);
    checkCredits(!DavvagCredits::Check('davvag-events',101,1,'CREDIT',$ledger),'suspended wallet fails affordability check');
    rejectsCredits(fn()=>DavvagCredits::Spend('davvag-events',101,1,'suspended',[],null,$ledger),'suspended wallet cannot spend');
    $db->updateById('davvag_credit_wallet',$wallet->id,['status'=>'ACTIVE']);
    $db->updateById('davvag_credit_lot',$promo->id,['expires_at'=>date('Y-m-d H:i:s',time()-60)]);
    checkCredits(DavvagCredits::Balance('davvag-events',101,'CREDIT',$ledger)->availableBalance===60,'expired promotions are excluded before the expiry worker runs');
    rejectsCredits(fn()=>DavvagCredits::Reserve('davvag-events',101,61,'expired-credit-hold',[],null,$ledger),'expired credits cannot fund a new reservation');
    $ledger->expireDueLots();
    $programData=get_object_vars($ledger->program());unset($programData['id']);$programData['code']='OTHER';$programData['name']='Fictional alternate program';
    $db->insert('davvag_credit_program',$programData);
    $ledger->credit(101,15,['programCode'=>'OTHER','sourceApp'=>'credit-test','referenceType'=>'fixture','referenceId'=>'other-program','idempotencyKey'=>'fixture:other-program','description'=>'Fictional alternate credits']);
    $alternate=DavvagCredits::Spend('davvag-events',101,10,'alternate',['programCode'=>'OTHER'],null,$ledger);
    DavvagCredits::Refund('davvag-events',101,$alternate->transactionId,'Alternate program cancellation',[],null,$ledger);
    checkCredits(DavvagCredits::Balance('davvag-events',101,'OTHER',$ledger)->availableBalance===15
        && DavvagCredits::Balance('davvag-events',101,'CREDIT',$ledger)->availableBalance===60,'refund automatically restores the original nondefault program');
    fundCredits($ledger,505,10,'expiring-refund','DAILY_REWARD',date('Y-m-d H:i:s',time()+3600));
    $expiredCharge=DavvagCredits::Spend('davvag-events',505,10,'promotion-ended',[],null,$ledger);
    $expiredLot=$db->one('SELECT l.id FROM davvag_credit_lot l JOIN davvag_credit_wallet w ON w.id=l.wallet_id WHERE w.owner_profile_id=505 LIMIT 1');
    $db->updateById('davvag_credit_lot',$expiredLot->id,['expires_at'=>date('Y-m-d H:i:s',time()-60)]);
    DavvagCredits::Refund('davvag-events',505,$expiredCharge->transactionId,'Promotion ended before refund',[],null,$ledger);
    checkCredits(DavvagCredits::Balance('davvag-events',505,'CREDIT',$ledger)->availableBalance===0,'refunding an already-expired promotion cannot revive spendable credits');
    $ledger->expireDueLots();
    fundCredits($ledger,606,20,'partially-expired-refund','DAILY_REWARD',date('Y-m-d H:i:s',time()+3600));
    $partial=DavvagCredits::Spend('davvag-events',606,8,'partially-expired-refund',[],null,$ledger);
    $partialLot=$db->one('SELECT l.id FROM davvag_credit_lot l JOIN davvag_credit_wallet w ON w.id=l.wallet_id WHERE w.owner_profile_id=606 LIMIT 1');
    $db->updateById('davvag_credit_lot',$partialLot->id,['expires_at'=>date('Y-m-d H:i:s',time()-60)]);
    $firstExpiry=$ledger->expireDueLots();
    checkCredits($firstExpiry->processed===1 && $firstExpiry->lots[0]->amount===12,'unspent promotion expires before the spent portion is refunded');
    DavvagCredits::Refund('davvag-events',606,$partial->transactionId,'Refund after partial expiry',[],null,$ledger);
    $secondExpiry=$ledger->expireDueLots();
    checkCredits($secondExpiry->processed===1 && $secondExpiry->lots[0]->amount===8
        && $ledger->summary(606)->postedBalance===0 && $ledger->reconcile($ledger->wallet(606)->id)->balanced,
        'refunded expired allocations clear again without reusing the original expiry transaction key');
    checkCredits($ledger->expireDueLots()->processed===0,'repeated expiry processing is safe after an expired-lot refund');
    fundCredits($ledger,303,100,'race');
    $race=raceCredits([['action'=>'spend','profile'=>303,'amount'=>70,'reference'=>'race:1'],['action'=>'spend','profile'=>303,'amount'=>70,'reference'=>'race:2']]);
    checkCredits(count(array_filter($race,fn($r)=>$r->ok))===1 && $ledger->summary(303)->availableBalance===30,'concurrent spending cannot overdraw the wallet');
    $winner=array_values(array_filter($race,fn($r)=>$r->ok))[0]->result;
    $race=raceCredits([['action'=>'refund','profile'=>303,'transaction'=>$winner->transactionId,'key'=>'race:refund:1'],['action'=>'refund','profile'=>303,'transaction'=>$winner->transactionId,'key'=>'race:refund:2']]);
    checkCredits(count(array_filter($race,fn($r)=>$r->ok))===1 && $ledger->summary(303)->availableBalance===100,'concurrent different refund keys restore credits exactly once');
    fundCredits($ledger,404,30,'same-race');
    $same=DavvagCredits::Spend('davvag-events',404,10,'same-race',[],null,$ledger);
    $race=raceCredits([['action'=>'refund','profile'=>404,'transaction'=>$same->transactionId,'key'=>'race:refund:same'],['action'=>'refund','profile'=>404,'transaction'=>$same->transactionId,'key'=>'race:refund:same']]);
    checkCredits(count(array_filter($race,fn($r)=>$r->ok))===2 && count(array_filter($race,fn($r)=>$r->result->idempotentReplay))===1,'concurrent same-key refunds return one durable result');
    require_once $tenant.'/apps/lesson-manager/lib/LessonAccess.php';
    SOSSData::WithServiceNamespaces(['course_manager_enrollment','lmp_enrolment','lmp_attempt','lmp_grant'],function(){
        foreach(['course_manager_enrollment','lmp_enrolment','lmp_attempt','lmp_grant'] as $ns){
            $result=SOSSData::Query($ns,'',null,'asc',1,0,null,false);
            if(!$result||!$result->success)throw new RuntimeException('Learning test schema initialization failed.');
        }
    });
    $lesson=(object)['id'=>77,'course_id'=>55,'is_free'=>'false'];
    fundCredits($ledger,707,20,'standalone-refund');
    $unlock=DavvagCredits::UnlockLesson('lesson-manager',707,77,10,[],$ledger);
    checkCredits((new \lesson_manager\LessonAccess())->financiallyCovered($lesson,707),'standalone charge grants paid lesson access');
    DavvagCredits::Refund('lesson-manager',707,$unlock->transactionId,'Standalone cancelled',[],null,$ledger);
    checkCredits(!(new \lesson_manager\LessonAccess())->eligible($lesson,707),'standalone refund removes lesson access');
    rejectsCredits(fn()=>DavvagCredits::UnlockLesson('lesson-manager',707,77,10,[],$ledger),'refunded standalone retry cannot restore access');
    checkCredits($ledger->summary(707)->availableBalance===20,'refunded standalone retry cannot charge again');
    fundCredits($ledger,808,20,'package-refund');
    $packageCharge=DavvagCredits::Spend('lesson-market-place',808,10,'fixture-package',['referenceType'=>'enrolment'],null,$ledger);
    $enrolment=$db->insert('lmp_enrolment',['profile_id'=>808,'package_id'=>1,'current_attempt_id'=>0,'status'=>'active']);
    $attempt=$db->insert('lmp_attempt',['enrolment_id'=>(int)$enrolment,'attempt_number'=>1,'status'=>'active','transaction_id'=>$packageCharge->transactionId]);
    $db->updateById('lmp_enrolment',$enrolment,['current_attempt_id'=>(int)$attempt]);
    $db->insert('lmp_grant',['profile_id'=>808,'lesson_id'=>77,'enrolment_id'=>(int)$enrolment,'status'=>'active']);
    checkCredits((new \lesson_manager\LessonAccess())->financiallyCovered($lesson,808),'recorded Marketplace charge grants its package lesson');
    DavvagCredits::Refund('lesson-market-place',808,$packageCharge->transactionId,'Package cancelled',[],null,$ledger);
    checkCredits(!(new \lesson_manager\LessonAccess())->eligible($lesson,808),'Marketplace refund removes package lesson access');
    foreach([101,303,404] as $profile)checkCredits($ledger->reconcile($ledger->wallet($profile)->id)->balanced,'wallet '.$profile.' reconciles to ledger and reservations');
    foreach($db->all('SELECT transaction_id,SUM(CASE WHEN direction=\'CREDIT\' THEN amount ELSE -amount END) delta FROM davvag_credit_entry GROUP BY transaction_id') as $tx)if((int)$tx->delta!==0)throw new RuntimeException('Unbalanced transaction');
    checkCredits(true,'all posted transactions remain double-entry balanced');
    echo $checks.' DAVVAG Credits integration checks passed.'.PHP_EOL;
} finally {
    if($created)$admin->query('DROP DATABASE `'.$database.'`');
    $admin->close();
}
