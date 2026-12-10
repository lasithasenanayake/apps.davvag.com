# DAVVAG Credits

Tenant-local PHP plugin, version 1.1. The static `DavvagCredits` facade uses the
existing Credit Points ledger, programs, wallets, lots, reservations, and audit
trail. Credit Points remains the owner of purchasing, rewards, coupons, and
administration. There is one implementation of credit accounting.

```php
require_once PLUGIN_PATH_LOCAL . '/davvag-credits/davvag-credits.php';

$balance = DavvagCredits::Balance('my-app', $profile); // availableBalance, etc.
$enough = DavvagCredits::Check('my-app', $profile, 10); // boolean, advisory
$charge = DavvagCredits::Spend('my-app', $profile, 10, 'job:123');
$refund = DavvagCredits::Refund('my-app', $profile, $charge->transactionId, 'Job cancelled');
```

Replace `my-app` with your installed app's constant code. `$profile` is a positive
profile ID, a profile object with `id`, or an array with `id`. Check authorization
and load the price and business reference from your server's records. Authenticate,
authorize the source action, and enforce CSRF in your service before charging or
refunding. Never map a browser request directly to these methods or accept the
app code, price, callbacks, options, or refund approval from the request body.
The plugin is a server library, not a new HTTP endpoint. Importing it does not
initialize schemas or change a balance.

Wallet reads and mutations in web calls require authentication and bind the supplied
profile to the signed-in profile. Administrators may operate on another profile; the actor is still the
signed-in administrator. Trusted CLI workers may pass the profile authorized by
their durable job. The application code identifies installed server code and
audit ownership; it is not an authentication secret.

## Declare the dependency

Add `davvag-credits` to `app.json` under `dependencies.plugins.local` and retain
`davvag-credit-points` under `dependencies.apps`. In each service descriptor:

```json
{
  "dependency": {
    "plugins": [
      {"type":"php","plugin_location":"local","location":"/davvag-credits/davvag-credits.php"}
    ]
  }
}
```

Merge with existing dependencies. Services do not import or instantiate the
Credit Points app's internal ledger class. Protected ledger namespaces are
initialized by the existing backend; no generic schema write permission is added.

## Retry and refund rules

`Spend` derives a stable idempotency key from the app, profile, program, reference
type, and business reference. Retry the same operation with the same parameters.
A changed amount or payload under that identity is rejected. Use a new reference
for a deliberate new purchase. A balance check is advisory: `Spend` performs the
authoritative check under transaction locks and cannot overdraw the wallet.

`Refund` accepts an original charge ID, not an amount. It verifies the application,
wallet owner, and original program, then posts a full linked reversal. Same-key
retries return the recorded result. Different keys cannot refund the same charge
twice, including concurrent requests. Refunds restore the original lot allocations,
purchase/promotion classification, refundable flags, and expiry. Expired promotional
credits do not become spendable again. Suspended wallets can receive a refund but
cannot spend. Original transactions and entries remain unchanged.

These methods return credit units to the wallet. Provider/cash refunds, partial
refunds, cancellation eligibility, and administrative approval remain application
policies. There is no generic mint-credit method for consuming apps. Credit issuance
remains with verified payments, configured rewards/coupons, and credit administrators.

Optional `Spend`/`Refund` options: `programCode` (default `CREDIT`), `referenceType`
(default `external`), `description`, `metadata` (up to 16 KB), and `idempotencyKey`.
Legacy integrations retain their existing keys so historical purchases are not
charged again. `actorProfileId` supports trusted CLI audit attribution; web calls
cannot impersonate another actor. Refunds always use the original program and
the required reason as their description.

`FindSpend($app,$profile,$reference,$referenceType='external')` returns a matching
posted, unreversed charge or null. `ActiveTransactions($app,$profile,$ids)` checks
recorded charge IDs in one batch. Both enforce application and wallet ownership.
These two server-side entitlement lookups accept the resource owner's profile,
including when a guest uses a host's purchased feature or staff inspect a learner's
access. They return only matching charge IDs, never balances or ledger details.
The calling service must authorize its resource first and derive the owner and
charge IDs from that resource. Do not expose either method as a generic HTTP lookup.

## Commit an entitlement with the charge

The optional sixth argument is a transaction callback using the ledger's provided
database connection. Keep it local and deterministic; throw on failure. Do not
start another transaction, use a separate SOSSData connection for writes, or call
an external provider inside this callback. Matching replays skip the callback.

```php
$charge = DavvagCredits::Spend('my-app', $profile, $serverPrice, 'order:'.$order->id,
    ['referenceType'=>'order'],
    function ($db, $transaction) use ($order) {
        // Recheck the authorized order under locks and record its entitlement.
        $db->updateById('my_app_order', $order->id,
            ['credit_transaction_id'=>(int)$transaction->id, 'status'=>'active']);
    });

DavvagCredits::Refund('my-app', $profile, $charge->transactionId, 'Order cancelled', [],
    function ($db, $refundTransaction) use ($order) {
        $db->updateById('my_app_order', $order->id, ['status'=>'refunded']);
    });
```

Callbacks commit or roll back with the ledger entries and balance projections.
Each app must revoke its own entitlements on refund, or check the original charge
on access. Events now uses the shared unreversed-charge lookup. Lesson Manager
checks recorded standalone and Marketplace charges before granting learning access;
legacy grants without a recorded charge retain their existing interpretation.
Marketplace still commits payment and package/cohort grants in one transaction.
Archived content and existing non-credit/course grants keep their established rules.

## Reserve credits for asynchronous work

```php
$hold = DavvagCredits::Reserve('my-app', $profile, 10, 'job:123');
// After successful work:
$charge = DavvagCredits::Capture('my-app', $profile, $hold->reservationId);
// Or, if the work is cancelled before capture:
DavvagCredits::Release('my-app', $profile, $hold->reservationId);
```

Default expiry is 15 minutes. `Reserve` accepts options, then an optional future
`Y-m-d H:i:s` expiry in the server's PHP timezone. Expired holds cannot be captured;
the owning app/worker must release abandoned holds, including expired ones. Capture
and release are retry-safe and verify application/profile ownership. After capture,
use `Refund` on the resulting charge. `Capture` accepts an optional local commit
callback after its options. `Program($app,$code='CREDIT')` reads configured program
metadata. `UnlockLesson` preserves Lesson Manager's existing durable unlock contract.

Advanced integration tests may inject the existing ledger as the final argument;
production callers use the default backend. Backend exceptions propagate to the
service's standard error handler. Map expected insufficient-credit errors to a
safe message and log unexpected errors server-side; never fall back to a free
purchase or grant on failure.

## Verification

From the framework root (CLI tests create and remove only a fresh random test DB):

```powershell
C:\xampp\php\php.exe -d xdebug.mode=off davvag-core\localhost\plugins\davvag-credits\tests\integration_test.php
```

Tests cover stable retries, changed payload rejection, application/profile/program
isolation, callback rollback, allocation/expiry preservation, reservation lifecycle,
suspension, real concurrent spending/refunds, and double-entry reconciliation.
`tests/web_guard_test.php` runs through `php-cgi` to verify web identity enforcement
with a fake backend and fictional profiles, without touching live funds.

## Atomic marketplace purchases (1.1)

`Purchase($app, $buyer, $seller, $amount, $businessReference, $options, $onCommit)`
charges the authenticated buyer, settles seller earnings, and commits the optional
local entitlement callback together. The server chooses the seller, stored price
and `commissionBps` option (integer 0–10000). Full payment uses zero commission;
otherwise commission rounds down to whole credits and remains in SPEND_DESTINATION.
The seller receives a non-expiring SALE lot. Application, seller, amount, commission
and context participate in idempotency. Replays skip settlement and the callback.
This is a PHP server contract, not a new generic HTTP operation.

Multi-party purchases are deliberately rejected by the generic Refund/reverse path.
A coordinated refund must recover the seller payment and commission as well as the
buyer debit; never mint a one-sided refund for such a transaction.
