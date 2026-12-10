<?php
require __DIR__ . '/bootstrap.php';
$ledger = new \davvag_credit_points\CreditLedgerService();
$input = json_decode(trim(fgets(STDIN)), true);
echo "READY\n";
fflush(STDOUT);
fgets(STDIN);
try {
    if ($input['action'] === 'spend') {
        $result = DavvagCredits::Spend('davvag-events', $input['profile'], $input['amount'], $input['reference'], [], null, $ledger);
    } else {
        $result = DavvagCredits::Refund('davvag-events', $input['profile'], $input['transaction'], 'Concurrent test refund', ['idempotencyKey'=>$input['key']], null, $ledger);
    }
    echo json_encode(['ok'=>true,'result'=>$result]);
} catch (\davvag_credit_points\CreditException $error) {
    echo json_encode(['ok'=>false,'message'=>$error->getMessage()]);
}
