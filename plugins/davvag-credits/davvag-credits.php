<?php
/** Server-side credit facade. Importing this file performs no datastore writes. */
final class DavvagCredits
{
    private static $ledger;

    private static function ledger($injected = null)
    {
        if ($injected !== null) return $injected;
        if (self::$ledger === null) {
            $file = self::tenant() . '/apps/davvag-credit-points/lib/CreditLedgerService.php';
            if (!is_file($file)) throw new RuntimeException('DAVVAG Credits is unavailable.');
            require_once $file;
            self::$ledger = new \davvag_credit_points\CreditLedgerService();
        }
        return self::$ledger;
    }

    private static function tenant()
    {
        if (!defined('TENANT_RESOURCE_LOCATION')) throw new RuntimeException('A DAVVAG tenant is required.');
        return TENANT_RESOURCE_LOCATION;
    }

    private static function application($app)
    {
        if (!is_string($app) || !preg_match('/^[a-z0-9][a-z0-9_.-]{0,99}$/D', $app)
            || !is_file(self::tenant() . '/apps/' . $app . '/app.json')) {
            throw new InvalidArgumentException('An installed application code is required.');
        }
        return $app;
    }

    private static function id($value, $label = 'Profile')
    {
        if (is_object($value)) $value = $value->id ?? null;
        if (is_array($value)) $value = $value['id'] ?? null;
        if ((!is_int($value) && !is_string($value)) || !preg_match('/^[1-9][0-9]{0,9}$/D', (string)$value)
            || (int)$value > 2147483647) throw new InvalidArgumentException($label . ' must be a positive integer.');
        return (int)$value;
    }

    private static function profile($value)
    {
        $id = self::id($value);
        // CLI workers are trusted server code. Web calls always bind to the
        // authenticated profile; a submitted profile object grants no authority.
        if (PHP_SAPI === 'cli') return $id;
        if (!class_exists('Auth') && defined('PLUGIN_PATH')) require_once PLUGIN_PATH . '/auth/auth.php';
        if (!class_exists('Profile')) require_once self::tenant() . '/plugins/profile/profile.php';
        $user = \Auth::Autendicate();
        $role = strtolower((string)($user->group ?? 'anonymous'));
        if (!$user || empty($user->userid) || $role === 'anonymous') throw new RuntimeException('Sign in to use credits.');
        $stored = \Profile::getUserProfile();
        $current = (int)(($stored->profile ?? $stored)->id ?? 0);
        if ($current < 1 || ($id !== $current && !in_array($role, ['admin', 'sysadmin'], true))) {
            throw new RuntimeException('This credit profile is outside your permission scope.');
        }
        return $id;
    }

    private static function context($app, $profile, $reference, array $options, $operation)
    {
        $app = self::application($app);
        $profile = self::profile($profile);
        $allowed = ['programCode', 'referenceType', 'idempotencyKey', 'description', 'metadata', 'actorProfileId'];
        if (array_diff(array_keys($options), $allowed)) throw new InvalidArgumentException('Unknown credit option.');
        $reference = self::text($reference, 'Business reference', 190);
        $type = self::text($options['referenceType'] ?? 'external', 'Reference type', 80);
        $program = self::programCode($options['programCode'] ?? 'CREDIT');
        $metadata = $options['metadata'] ?? [];
        if ((!is_array($metadata) && !is_object($metadata)) || strlen(json_encode($metadata, JSON_THROW_ON_ERROR)) > 16000) {
            throw new InvalidArgumentException('Credit metadata must be an object or array within 16 KB.');
        }
        // The same business operation has one durable key, including across browser retries.
        $key = $options['idempotencyKey'] ?? ('davvag:' . $operation . ':' . hash('sha256', json_encode([$app, $profile, $program, $type, $reference])));
        $actor = self::id($options['actorProfileId'] ?? $profile);
        if (PHP_SAPI !== 'cli') {
            $stored = \Profile::getUserProfile();
            $actor = self::id(($stored->profile ?? $stored)->id ?? null);
            if (isset($options['actorProfileId']) && self::id($options['actorProfileId']) !== $actor) throw new InvalidArgumentException('Credit actor must match the signed-in profile.');
        }
        return [
            'programCode' => $program,
            'sourceApp' => $app,
            'referenceType' => $type,
            'referenceId' => $reference,
            'idempotencyKey' => self::text($key, 'Idempotency key', 190),
            'description' => self::text($options['description'] ?? ($operation . ' ' . $app . ': ' . $reference), 'Description', 1000),
            'metadata' => $metadata,
            'actorProfileId' => $actor
        ];
    }

    private static function text($value, $label, $limit)
    {
        if (!is_string($value) && !is_int($value)) throw new InvalidArgumentException($label . ' is required.');
        $value = trim((string)$value);
        if ($value === '' || strlen($value) > $limit) throw new InvalidArgumentException($label . ' is invalid.');
        return $value;
    }

    private static function programCode($code)
    {
        $code = strtoupper(self::text($code, 'Program code', 40));
        if (!preg_match('/^[A-Z0-9][A-Z0-9_-]{1,39}$/D', $code)) throw new InvalidArgumentException('Program code is invalid.');
        return $code;
    }

    public static function Balance($app, $profile, $program = 'CREDIT', $ledger = null)
    {
        self::application($app);
        $profile = self::profile($profile);
        return self::ledger($ledger)->summary($profile, self::programCode($program));
    }

    public static function Check($app, $profile, $amount, $program = 'CREDIT', $ledger = null)
    {
        self::application($app);
        $profile = self::profile($profile);
        return self::ledger($ledger)->canAfford($profile, $amount, self::programCode($program))->canAfford;
    }

    /** Charge and optional local DB callback commit together; exceptions roll back both. */
    public static function Spend($app, $profile, $amount, $reference, array $options = [], $onCommit = null, $ledger = null)
    {
        self::callback($onCommit);
        $context = self::context($app, $profile, $reference, $options, 'spend');
        return self::ledger($ledger)->debit(self::id($profile), $amount, $context, $onCommit);
    }

    /** Server-selected seller and commission; the calling service validates its stored offer. */
    public static function Purchase($app, $buyer, $seller, $amount, $reference, array $options = [], $onCommit = null, $ledger = null)
    {
        self::callback($onCommit);
        $seller = self::id($seller, 'Seller');
        $commission = $options['commissionBps'] ?? 0;
        unset($options['commissionBps']);
        if (!is_int($commission) || $commission < 0 || $commission > 10000) throw new InvalidArgumentException('Invalid marketplace commission.');
        $context = self::context($app, $buyer, $reference, $options, 'purchase');
        return self::ledger($ledger)->purchase(self::id($buyer), $seller, $amount, $context, $commission, $onCommit);
    }

    /** Server-side entitlement lookup. The caller authorizes access to its own resource.
     * Guests may use a host's paid feature without reading or changing that host's wallet.
     * Returns only a matching charge ID; refunded purchases confer no new access.
     */
    public static function FindSpend($app, $profile, $reference, $type = 'external', $includeRefunded = false, $program = 'CREDIT', $ledger = null)
    {
        self::application($app);
        $profile = self::id($profile);
        return self::ledger($ledger)->database()->one(
            "SELECT t.id FROM davvag_credit_transaction t JOIN davvag_credit_program p ON p.id=t.program_id " .
            "WHERE p.code=? AND t.source_app=? AND t.reference_type=? AND t.reference_id=? " .
            "AND t.status='POSTED' AND t.transaction_type IN ('SPEND','RESERVATION_CAPTURE') " .
            "AND EXISTS (SELECT 1 FROM davvag_credit_entry e JOIN davvag_credit_wallet w ON w.id=e.wallet_id " .
            "WHERE e.transaction_id=t.id AND e.direction='DEBIT' AND w.wallet_type='USER_WALLET' AND w.owner_profile_id=?)" .
            ($includeRefunded ? '' : " AND NOT EXISTS (SELECT 1 FROM davvag_credit_transaction r WHERE r.original_transaction_id=t.id AND r.status='POSTED')") .
            ' ORDER BY t.id DESC LIMIT 1', 'ssssi',
            [self::programCode($program), $app, self::text($type, 'Reference type', 80), self::text($reference, 'Business reference', 190), $profile]
        );
    }

    /** Full credit refund only: amount and program always come from the original charge. */
    public static function Refund($app, $profile, $transactionId, $reason, array $options = [], $onCommit = null, $ledger = null)
    {
        self::callback($onCommit);
        self::application($app);
        $profile = self::profile($profile);
        $transactionId = self::id($transactionId, 'Transaction');
        $ledger = self::ledger($ledger);
        $owned = $ledger->database()->one(
            "SELECT p.code FROM davvag_credit_transaction t JOIN davvag_credit_program p ON p.id=t.program_id " .
            "WHERE t.id=? AND t.source_app=? AND t.status='POSTED' AND t.transaction_type IN ('SPEND','RESERVATION_CAPTURE') " .
            "AND EXISTS (SELECT 1 FROM davvag_credit_entry e JOIN davvag_credit_wallet w ON w.id=e.wallet_id " .
            "WHERE e.transaction_id=t.id AND e.direction='DEBIT' AND w.wallet_type='USER_WALLET' AND w.owner_profile_id=?) LIMIT 1",
            'isi', [$transactionId, $app, $profile]
        );
        if (!$owned) throw new RuntimeException('A charge belonging to this application and profile is required.');
        if (isset($options['programCode']) && self::programCode($options['programCode']) !== $owned->code) throw new InvalidArgumentException('Refund program does not match the charge.');
        $options['programCode'] = $owned->code;
        $options['description'] = self::text($reason, 'Refund reason', 1000);
        $context = self::context($app, $profile, $transactionId, $options, 'refund');
        $context['refundProfileId'] = $profile;
        $context['refundSourceApp'] = $app;
        return $ledger->reverse($transactionId, $context, $onCommit);
    }

    public static function Reserve($app, $profile, $amount, $reference, array $options = [], $expiresAt = null, $ledger = null)
    {
        $context = self::context($app, $profile, $reference, $options, 'reserve');
        return self::ledger($ledger)->reserve(self::id($profile), $amount, $context, $expiresAt);
    }

    private static function reservation($app, $profile, $reservationId, $ledger)
    {
        self::application($app);
        $row = $ledger->database()->one(
            "SELECT r.*,p.code program_code FROM davvag_credit_reservation r JOIN davvag_credit_wallet w ON w.id=r.wallet_id " .
            'JOIN davvag_credit_program p ON p.id=r.program_id WHERE r.id=? AND r.source_app=? AND w.owner_profile_id=? LIMIT 1',
            'isi', [self::id($reservationId, 'Reservation'), $app, self::profile($profile)]
        );
        if (!$row) throw new RuntimeException('A reservation belonging to this application and profile is required.');
        return $row;
    }

    public static function Capture($app, $profile, $reservationId, array $options = [], $onCommit = null, $ledger = null)
    {
        self::callback($onCommit);
        self::application($app);
        $profile = self::profile($profile);
        $ledger = self::ledger($ledger);
        $reservation = self::reservation($app, $profile, $reservationId, $ledger);
        if (isset($options['programCode']) && self::programCode($options['programCode']) !== $reservation->program_code) throw new InvalidArgumentException('Reservation program mismatch.');
        $options['programCode'] = $reservation->program_code;
        $context = self::context($app, $profile, $reservationId, $options, 'capture');
        // Enforced again against the locked reservation during debit.
        return $ledger->captureReservation(self::id($profile), $reservationId, $context, $onCommit);
    }

    public static function Release($app, $profile, $reservationId, $ledger = null)
    {
        self::application($app);
        $profile = self::profile($profile);
        $ledger = self::ledger($ledger);
        $reservation = self::reservation($app, $profile, $reservationId, $ledger);
        $context = self::context($app, $profile, $reservationId, ['programCode'=>$reservation->program_code], 'release');
        return $ledger->releaseReservation(self::id($profile), $reservationId, $context['idempotencyKey']);
    }

    public static function Program($app, $program = 'CREDIT', $ledger = null)
    {
        self::application($app);
        return self::ledger($ledger)->program(self::programCode($program));
    }

    /** Server-side entitlement check for app-owned resources, including legacy app keys.
     * The caller authorizes the resource; no wallet balances or ledger details are returned.
     */
    public static function ActiveTransactions($app, $profile, array $transactionIds, $ledger = null)
    {
        self::application($app);
        $profile = self::id($profile);
        if (!$transactionIds) return [];
        if (count($transactionIds) > 10000) throw new InvalidArgumentException('Too many transaction IDs.');
        $ids = array_values(array_unique(array_map(function ($id) { return self::id($id, 'Transaction'); }, $transactionIds)));
        $rows = self::ledger($ledger)->database()->all(
            "SELECT t.id FROM davvag_credit_transaction t WHERE t.source_app=? AND t.status='POSTED' " .
            "AND t.transaction_type IN ('SPEND','RESERVATION_CAPTURE') AND t.id IN (" . implode(',', array_fill(0, count($ids), '?')) . ') ' .
            "AND EXISTS (SELECT 1 FROM davvag_credit_entry e JOIN davvag_credit_wallet w ON w.id=e.wallet_id " .
            "WHERE e.transaction_id=t.id AND e.direction='DEBIT' AND w.wallet_type='USER_WALLET' AND w.owner_profile_id=?) " .
            "AND NOT EXISTS (SELECT 1 FROM davvag_credit_transaction r WHERE r.original_transaction_id=t.id AND r.status='POSTED')",
            's' . str_repeat('i', count($ids)) . 'i', array_merge([$app], $ids, [$profile])
        );
        return array_map(function ($row) { return (int)$row->id; }, $rows);
    }

    private static function callback($callback)
    {
        if ($callback !== null && !is_callable($callback)) throw new InvalidArgumentException('Credit callback must be callable.');
    }

    /** Compatibility for Lesson Manager's existing durable lesson-unlock records. */
    public static function UnlockLesson($app, $profile, $lesson, $amount, array $options = [], $ledger = null)
    {
        if ($app !== 'lesson-manager') throw new InvalidArgumentException('Lesson unlocks belong to lesson-manager.');
        $lesson = self::id($lesson, 'Lesson');
        $options += ['referenceType'=>'lesson', 'idempotencyKey'=>'lesson-access:'.self::id($profile).':'.$lesson];
        $context = self::context($app, $profile, $lesson, $options, 'spend');
        return self::ledger($ledger)->unlockLesson(self::id($profile), $lesson, $amount, $context);
    }
}
