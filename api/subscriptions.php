<?php
declare(strict_types=1);

require_once '/var/www/RwandaFlix/backend/src/api_bootstrap.php';
require_once '/var/www/RwandaFlix/backend/src/subscription_integrity.php';
apiHeaders();

function rfSubscriptionArray(array $row): array
{
    $status = (string) $row['status'];
    $now = rfUtcNow()->format('Y-m-d H:i:s');
    if ($status === 'active' && !empty($row['expiry_date']) && $row['expiry_date'] <= $now) {
        $status = 'expired';
    }
    return [
        'id' => (int) $row['id'],
        'planId' => (int) $row['plan_id'],
        'planName' => $row['plan_name'] ?? null,
        'price' => isset($row['price']) ? (float) $row['price'] : null,
        'billingCycle' => $row['billing_cycle'] ?? null,
        'status' => $status,
        'startDate' => $row['start_date'] ?? null,
        'expiryDate' => $row['expiry_date'] ?? null,
        'renewalDate' => $row['renewal_date'] ?? null,
        'effectiveDate' => $row['effective_date'] ?? null,
        'previousPlanId' => isset($row['previous_plan_id']) ? (int) $row['previous_plan_id'] : null,
        'createdAt' => $row['created_at'] ?? null,
    ];
}

function rfFindBillingByKey(PDO $pdo, string $key): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM billing_records WHERE idempotency_key = ? LIMIT 1');
    $stmt->execute([$key]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function rfFindChangeByKey(PDO $pdo, int $userId, string $key): ?array
{
    // MySQL/MariaDB JSON functions safely compare a key stored in the existing TEXT details column.
    $stmt = $pdo->prepare(
        "SELECT c.*, s.plan_id AS current_plan_id
         FROM subscription_changes c JOIN subscriptions s ON s.id = c.subscription_id
         WHERE c.user_id = ? AND CASE WHEN JSON_VALID(c.details)
             THEN JSON_UNQUOTE(JSON_EXTRACT(c.details, '$.idempotencyKey')) ELSE NULL END = ?
         ORDER BY c.id DESC LIMIT 1"
    );
    $stmt->execute([$userId, $key]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function rfBillingOperationMatches(array $bill, int $userId, string $action, ?int $planId): bool
{
    if ((int) $bill['user_id'] !== $userId) return false;
    $expectedType = ['subscribe' => 'initial', 'renew' => 'renewal', 'upgrade' => 'upgrade', 'downgrade' => 'downgrade'][$action] ?? null;
    if ($expectedType !== $bill['transaction_type']) return false;
    if ($planId !== null && (int) $bill['plan_id'] !== $planId) return false;
    $details = json_decode((string) ($bill['details'] ?? ''), true);
    $normalizedPlanId = $action === 'renew' && $planId === null ? (int) $bill['plan_id'] : $planId;
    $hash = rfSubscriptionRequestHash($action, $normalizedPlanId);
    return !is_array($details) || empty($details['requestHash']) || hash_equals((string) $details['requestHash'], $hash);
}

try {
    $pdo = apiDb();
    $user = apiRequireUser($pdo);
    $userId = (int) $user['id'];

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
        $stmt = $pdo->prepare(
            'SELECT s.*, p.name AS plan_name, p.price, p.billing_cycle
             FROM subscriptions s JOIN subscription_plans p ON p.id = s.plan_id
             WHERE s.user_id = ? ORDER BY s.created_at DESC, s.id DESC'
        );
        $stmt->execute([$userId]);
        $all = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $current = null;
        $pendingSubscription = null;
        foreach ($all as $row) {
            $view = rfSubscriptionArray($row);
            if ($current === null && $view['status'] === 'active') $current = $view;
            if ($pendingSubscription === null && $view['status'] === 'pending') $pendingSubscription = $view;
        }
        if ($current === null && $pendingSubscription !== null) $current = $pendingSubscription;

        $pendingStmt = $pdo->prepare(
            "SELECT b.reference, b.amount, b.currency, b.payment_status, b.transaction_type,
                    b.plan_id, b.subscription_id, p.name AS plan_name, b.details
             FROM billing_records b JOIN subscription_plans p ON p.id = b.plan_id
             WHERE b.user_id = ? AND b.payment_status = 'pending'
             ORDER BY b.created_at DESC, b.id DESC LIMIT 1"
        );
        $pendingStmt->execute([$userId]);
        $pendingBill = $pendingStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($pendingBill) {
            $billDetails = json_decode((string) ($pendingBill['details'] ?? ''), true);
            $snapshot = is_array($billDetails) && is_array($billDetails['planSnapshot'] ?? null)
                ? $billDetails['planSnapshot'] : [];
            $pendingBill = [
                'reference' => $pendingBill['reference'],
                'amount' => (float) $pendingBill['amount'],
                'currency' => $pendingBill['currency'],
                'paymentStatus' => 'pending',
                'transactionType' => $pendingBill['transaction_type'],
                'planId' => (int) $pendingBill['plan_id'],
                'subscriptionId' => (int) $pendingBill['subscription_id'],
                'planName' => (string) ($snapshot['name'] ?? $pendingBill['plan_name']),
                'planPrice' => isset($snapshot['price']) ? (float) $snapshot['price'] : (float) $pendingBill['amount'],
                'durationDays' => isset($snapshot['durationDays']) ? (int) $snapshot['durationDays'] : (int) ($billDetails['durationDays'] ?? 0),
            ];
        }

        $changeStmt = $pdo->prepare(
            'SELECT c.*, oldp.name AS previous_plan_name, newp.name AS new_plan_name
             FROM subscription_changes c
             LEFT JOIN subscription_plans oldp ON oldp.id = c.previous_plan_id
             JOIN subscription_plans newp ON newp.id = c.new_plan_id
             WHERE c.user_id = ? ORDER BY c.created_at DESC, c.id DESC LIMIT 100'
        );
        $changeStmt->execute([$userId]);
        $changes = [];
        foreach ($changeStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $changes[] = [
                'id' => (int) $row['id'], 'changeType' => $row['change_type'],
                'previousPlan' => $row['previous_plan_name'], 'newPlan' => $row['new_plan_name'],
                'effectiveDate' => $row['effective_date'], 'billingAdjustment' => (float) $row['billing_adjustment'],
                'details' => $row['details'], 'createdAt' => $row['created_at'],
            ];
        }
        apiJson(200, [
            'current' => $current,
            'pendingPayment' => $pendingBill,
            'history' => array_map('rfSubscriptionArray', $all),
            'changes' => $changes,
        ]);
    }

    apiMethod('POST');
    apiVerifyCsrf();
    $in = apiInput();
    $action = apiEnum($in['action'] ?? '', ['subscribe', 'upgrade', 'downgrade', 'renew', 'cancel'], 'action');
    if (array_key_exists('paymentOutcome', $in)) {
        apiJson(422, ['error' => 'Payment outcomes must be submitted to the payment endpoint']);
    }
    $idempotencyKey = apiString($in['idempotencyKey'] ?? '', 'idempotency key', 120);
    if (!preg_match('/^[A-Za-z0-9._:-]{8,120}$/', $idempotencyKey)) {
        apiJson(422, ['error' => 'Invalid idempotency key']);
    }
    $subscriptionIdForCancel = $action === 'cancel'
        ? apiPositiveId($in['subscriptionId'] ?? null, 'subscription id') : null;
    $planId = $action === 'cancel' ? null : ($action === 'renew'
        ? (isset($in['planId']) || isset($in['plan_id']) ? apiPositiveId($in['planId'] ?? $in['plan_id'], 'plan id') : null)
        : apiPositiveId($in['planId'] ?? ($in['plan_id'] ?? null), 'plan id'));

    $pdo->beginTransaction();
    try {
        $lockUser = $pdo->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE');
        $lockUser->execute([$userId]);

        $existing = rfFindBillingByKey($pdo, $idempotencyKey);
        if ($existing) {
            if (!rfBillingOperationMatches($existing, $userId, $action, $planId)) {
                $pdo->rollBack();
                apiJson(409, ['error' => 'Idempotency key was already used for a different operation']);
            }
            $result = rfSubscriptionReplayResponse($pdo, $existing);
            $pdo->commit();
            apiJson(200, $result);
        }
        $existingChange = rfFindChangeByKey($pdo, $userId, $idempotencyKey);
        if ($existingChange) {
            $details = json_decode((string) ($existingChange['details'] ?? ''), true);
            $sameCancellation = $action === 'cancel'
                && $existingChange['change_type'] === 'cancel'
                && (int) $existingChange['subscription_id'] === $subscriptionIdForCancel
                && is_array($details)
                && ($details['action'] ?? '') === 'cancel'
                && (int) ($details['subscriptionId'] ?? 0) === $subscriptionIdForCancel;
            $pdo->rollBack();
            if (!$sameCancellation) apiJson(409, ['error' => 'Idempotency key was already used for a different operation']);
            apiJson(200, [
                'success' => true, 'duplicate' => true, 'message' => 'Subscription cancellation already recorded',
                'subscriptionId' => (int) $existingChange['subscription_id'],
            ]);
        }

        $now = rfUtcNow();
        $nowString = rfDateTimeString($now);
        $currentStmt = $pdo->prepare(
            "SELECT s.*, p.name AS plan_name, p.price AS old_price, p.duration_days AS old_duration_days
             FROM subscriptions s JOIN subscription_plans p ON p.id = s.plan_id
             WHERE s.user_id = ? AND s.status IN ('active','pending','expired')
             ORDER BY CASE WHEN s.status='active' AND (s.expiry_date IS NULL OR s.expiry_date > ?) THEN 0
                           WHEN s.status='pending' THEN 1 ELSE 2 END,
                      s.created_at DESC, s.id DESC LIMIT 1 FOR UPDATE"
        );
        $currentStmt->execute([$userId, $nowString]);
        $current = $currentStmt->fetch(PDO::FETCH_ASSOC) ?: null;

        $pendingCheck = $pdo->prepare("SELECT id FROM billing_records WHERE user_id = ? AND payment_status = 'pending' LIMIT 1");
        $pendingCheck->execute([$userId]);
        if ($pendingCheck->fetch()) {
            $pdo->rollBack();
            apiJson(409, ['error' => 'A payment is already pending; finalize or retry it first']);
        }

        if ($action === 'subscribe' && $current && in_array($current['status'], ['active', 'pending'], true)
            && ($current['status'] !== 'active' || empty($current['expiry_date']) || $current['expiry_date'] > $nowString)) {
            $pdo->rollBack();
            apiJson(409, ['error' => 'You already have an active or pending subscription']);
        }
        if (in_array($action, ['upgrade', 'downgrade'], true)
            && (!$current || $current['status'] !== 'active' || (!empty($current['expiry_date']) && $current['expiry_date'] <= $nowString))) {
            $pdo->rollBack();
            apiJson(409, ['error' => 'An unexpired active subscription is required for this change']);
        }
        if ($action === 'renew' && (!$current || !in_array($current['status'], ['active', 'expired'], true))) {
            $pdo->rollBack();
            apiJson(409, ['error' => 'An active or expired subscription is required for renewal']);
        }
        if ($action === 'cancel' && (!$current || (int) $current['id'] !== $subscriptionIdForCancel
            || !in_array($current['status'], ['active', 'expired'], true))) {
            $pdo->rollBack();
            apiJson(409, ['error' => 'There is no cancellable subscription']);
        }

        $plan = null;
        if ($action !== 'cancel') {
            if ($action === 'renew') {
                if ($planId !== null && $planId !== (int) $current['plan_id']) {
                    $pdo->rollBack();
                    apiJson(422, ['error' => 'Renewal must use the existing subscription plan']);
                }
                $planId = (int) $current['plan_id'];
                $planStmt = $pdo->prepare('SELECT * FROM subscription_plans WHERE id = ? FOR UPDATE');
            } else {
                $planStmt = $pdo->prepare("SELECT * FROM subscription_plans WHERE id = ? AND status = 'active' FOR UPDATE");
            }
            $planStmt->execute([$planId]);
            $plan = $planStmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!$plan || ($action !== 'renew' && $plan['status'] !== 'active')) {
                $pdo->rollBack();
                apiJson(422, ['error' => 'Selected plan is unavailable']);
            }
        }

        if (in_array($action, ['upgrade', 'downgrade'], true)) {
            if ((int) $current['plan_id'] === $planId) {
                $pdo->rollBack();
                apiJson(422, ['error' => 'Select a different plan']);
            }
            $delta = round((float) $plan['price'] - (float) $current['old_price'], 2);
            if (($action === 'upgrade' && $delta <= 0) || ($action === 'downgrade' && $delta >= 0)) {
                $pdo->rollBack();
                apiJson(422, ['error' => 'Selected plan price does not match the requested change']);
            }
        }

        $subscriptionId = 0;
        $previousSubscriptionId = null;
        $amount = 0.0;
        $adjustment = 0.0;
        $transactionType = ['subscribe' => 'initial', 'renew' => 'renewal', 'upgrade' => 'upgrade', 'downgrade' => 'downgrade'][$action] ?? null;
        $changeType = $action;
        if ($action === 'cancel') {
            $subscriptionId = (int) $current['id'];
            $pdo->prepare("UPDATE subscriptions SET status='cancelled', cancelled_at=? WHERE id=? AND status IN ('active','expired')")
                ->execute([$nowString, $subscriptionId]);
            $planId = (int) $current['plan_id'];
            $adjustment = 0.0;
            $changeDetails = json_encode([
                'idempotencyKey' => $idempotencyKey, 'requestHash' => rfSubscriptionRequestHash($action, null),
                'action' => 'cancel', 'subscriptionId' => $subscriptionId, 'effectiveImmediately' => true,
            ]);
            $history = $pdo->prepare(
                "INSERT INTO subscription_changes
                 (subscription_id,user_id,previous_plan_id,new_plan_id,change_type,effective_date,billing_adjustment,details)
                 VALUES (?,?,?,?, 'cancel', ?, 0, ?)"
            );
            $history->execute([$subscriptionId, $userId, $planId, $planId, $nowString, $changeDetails]);
            rfSubscriptionAudit($pdo, $userId, 'subscription.cancel', 'subscription', (string) $subscriptionId, ['idempotencyKey' => $idempotencyKey]);
            $pdo->commit();
            apiJson(200, ['success' => true, 'message' => 'Subscription cancelled', 'subscriptionId' => $subscriptionId]);
        }

        $durationDays = (int) $plan['duration_days'];
        if ($action === 'subscribe') {
            $insert = $pdo->prepare("INSERT INTO subscriptions (user_id,plan_id,status,start_date) VALUES (?,?,'pending',NULL)");
            $insert->execute([$userId, $planId]);
            $subscriptionId = (int) $pdo->lastInsertId();
            $amount = (float) $plan['price'];
            $adjustment = $amount;
        } elseif ($action === 'upgrade' || $action === 'downgrade') {
            $previousSubscriptionId = (int) $current['id'];
            $adjustment = round((float) $plan['price'] - (float) $current['old_price'], 2);
            $amount = $action === 'upgrade' ? $adjustment : 0.0;
            $insert = $pdo->prepare("INSERT INTO subscriptions (user_id,plan_id,previous_plan_id,status) VALUES (?,?,?,'pending')");
            $insert->execute([$userId, $planId, (int) $current['plan_id']]);
            $subscriptionId = (int) $pdo->lastInsertId();
        } else {
            $subscriptionId = (int) $current['id'];
            $amount = (float) $plan['price'];
            $adjustment = $amount;
        }

        $reference = 'RF-' . $now->format('Ymd') . '-' . strtoupper(bin2hex(random_bytes(8)));
        $details = [
            'action' => $action, 'requestHash' => rfSubscriptionRequestHash($action, $planId),
            'idempotencyKey' => $idempotencyKey, 'durationDays' => $durationDays,
            'planSnapshot' => ['id' => $planId, 'name' => $plan['name'], 'price' => (float) $plan['price'], 'durationDays' => $durationDays],
            'previousSubscriptionId' => $previousSubscriptionId,
            'previousPlanId' => $current ? (int) $current['plan_id'] : null,
            'previousExpiryDate' => $current['expiry_date'] ?? null,
        ];
        $bill = $pdo->prepare(
            "INSERT INTO billing_records
             (user_id,subscription_id,plan_id,reference,amount,currency,payment_status,payment_method,
              transaction_type,details,idempotency_key,paid_at)
             VALUES (?,?,?,?,?,'USD','pending','simulated',?,?,?,NULL)"
        );
        $bill->execute([
            $userId, $subscriptionId, $planId, $reference, $amount, $transactionType,
            json_encode($details, JSON_UNESCAPED_SLASHES), $idempotencyKey,
        ]);
        $billingId = (int) $pdo->lastInsertId();

        rfSubscriptionAudit($pdo, $userId, 'subscription.' . $action . '.pending', 'subscription', (string) $subscriptionId, [
            'reference' => $reference, 'amount' => $amount, 'idempotencyKey' => $idempotencyKey,
        ]);
        $pdo->commit();

        $stmt = $pdo->prepare('SELECT s.*, p.name AS plan_name, p.price, p.billing_cycle FROM subscriptions s JOIN subscription_plans p ON p.id=s.plan_id WHERE s.id=?');
        $stmt->execute([$subscriptionId]);
        apiJson(201, [
            'success' => true, 'message' => 'Pending subscription payment created',
            'subscription' => rfSubscriptionArray($stmt->fetch(PDO::FETCH_ASSOC) ?: []),
            'billing' => ['id' => $billingId, 'reference' => $reference, 'amount' => $amount, 'paymentStatus' => 'pending', 'simulated' => true],
        ]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        // The unique key is the concurrency backstop. Read the committed winner and
        // return its result for an identical request; all other conflicts are 409.
        if ($e instanceof PDOException && (string) $e->getCode() === '23000') {
            $winner = rfFindBillingByKey($pdo, $idempotencyKey);
            if ($winner && rfBillingOperationMatches($winner, $userId, $action, $planId)) {
                apiJson(200, rfSubscriptionReplayResponse($pdo, $winner));
            }
            apiJson(409, ['error' => 'Idempotency key or subscription state conflicts with an existing operation']);
        }
        throw $e;
    }
} catch (Throwable $e) {
    apiHandleError($e, 'subscriptions');
}

function rfSubscriptionReplayResponse(PDO $pdo, array $bill): array
{
    $stmt = $pdo->prepare(
        'SELECT s.*, p.name AS plan_name, p.price, p.billing_cycle
         FROM subscriptions s JOIN subscription_plans p ON p.id=s.plan_id WHERE s.id=? LIMIT 1'
    );
    $stmt->execute([(int) $bill['subscription_id']]);
    $subscription = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    return [
        'success' => true, 'duplicate' => true, 'message' => 'Original subscription operation returned',
        'subscription' => rfSubscriptionArray($subscription),
        'billing' => [
            'id' => (int) $bill['id'], 'reference' => $bill['reference'], 'amount' => (float) $bill['amount'],
            'paymentStatus' => $bill['payment_status'], 'simulated' => true,
        ],
    ];
}
