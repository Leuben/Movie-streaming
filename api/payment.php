<?php
declare(strict_types=1);

/** Only this endpoint finalizes simulated payments and entitlement changes. */
require_once '/var/www/RwandaFlix/backend/src/api_bootstrap.php';
require_once '/var/www/RwandaFlix/backend/src/subscription_integrity.php';
apiHeaders();
apiMethod('POST');
apiVerifyCsrf();

try {
    $pdo = apiDb();
    $user = apiRequireUser($pdo);
    $userId = (int) $user['id'];
    $in = apiInput();
    $outcome = apiEnum($in['outcome'] ?? '', ['pending', 'success', 'failed'], 'payment outcome');
    $reference = apiString($in['reference'] ?? '', 'transaction reference', 80);
    $idempotencyKey = apiString($in['idempotencyKey'] ?? '', 'idempotency key', 120, false) ?: null;

    $pdo->beginTransaction();
    try {
        // Every subscription mutation locks user -> subscription rows -> billing row.
        $userLock = $pdo->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE');
        $userLock->execute([$userId]);
        $peek = $pdo->prepare('SELECT subscription_id, details FROM billing_records WHERE reference = ? AND user_id = ? LIMIT 1');
        $peek->execute([$reference, $userId]);
        $metadata = $peek->fetch(PDO::FETCH_ASSOC);
        if (!$metadata) {
            $pdo->rollBack();
            apiJson(404, ['error' => 'Transaction not found']);
        }
        $details = json_decode((string) ($metadata['details'] ?? ''), true);
        if (!is_array($details)) $details = [];
        $subscriptionIds = [(int) $metadata['subscription_id']];
        if (!empty($details['previousSubscriptionId'])) $subscriptionIds[] = (int) $details['previousSubscriptionId'];
        $subscriptionIds = array_values(array_unique($subscriptionIds));
        sort($subscriptionIds, SORT_NUMERIC);
        $placeholders = implode(',', array_fill(0, count($subscriptionIds), '?'));
        $subLock = $pdo->prepare("SELECT id, user_id, plan_id, status, start_date, expiry_date FROM subscriptions WHERE user_id = ? AND id IN ({$placeholders}) ORDER BY id FOR UPDATE");
        $subLock->execute(array_merge([$userId], $subscriptionIds));
        $lockedSubs = [];
        foreach ($subLock->fetchAll(PDO::FETCH_ASSOC) as $row) $lockedSubs[(int) $row['id']] = $row;

        $billStmt = $pdo->prepare('SELECT * FROM billing_records WHERE reference = ? AND user_id = ? FOR UPDATE');
        $billStmt->execute([$reference, $userId]);
        $bill = $billStmt->fetch(PDO::FETCH_ASSOC);
        if (!$bill) {
            $pdo->rollBack();
            apiJson(404, ['error' => 'Transaction not found']);
        }
        if ($idempotencyKey !== null && !empty($bill['idempotency_key'])) {
            $expected = (string) $bill['idempotency_key'];
            $legacyExpected = 'pay-' . $expected;
            if (!hash_equals($expected, $idempotencyKey) && !hash_equals($legacyExpected, $idempotencyKey)) {
                $pdo->rollBack();
                apiJson(409, ['error' => 'Idempotency key does not match this payment operation']);
            }
        }

        $existingStatus = (string) $bill['payment_status'];
        if ($existingStatus !== 'pending') {
            if ($existingStatus === $outcome) {
                $pdo->commit();
                apiJson(200, [
                    'success' => true, 'duplicate' => true,
                    'message' => $outcome === 'success' ? 'Simulated payment confirmed' : 'Simulated payment failed',
                    'reference' => $reference, 'paymentStatus' => $existingStatus, 'simulated' => true,
                ]);
            }
            $pdo->rollBack();
            apiJson(409, ['error' => 'A finalized payment cannot be changed to a different outcome']);
        }
        if ($outcome === 'pending') {
            $pdo->commit();
            apiJson(200, [
                'success' => true, 'message' => 'Payment remains pending',
                'reference' => $reference, 'paymentStatus' => 'pending', 'simulated' => true,
            ]);
        }

        $subscriptionId = (int) $bill['subscription_id'];
        $target = $lockedSubs[$subscriptionId] ?? null;
        if (!$target) {
            $pdo->rollBack();
            apiJson(409, ['error' => 'The payment is not associated with a valid subscription']);
        }
        $type = (string) $bill['transaction_type'];
        $duration = isset($details['durationDays']) ? (int) $details['durationDays'] : 0;
        if ($duration <= 0) {
            // Legacy pending records have no terms snapshot; use their referenced plan as stored.
            $durationStmt = $pdo->prepare('SELECT duration_days FROM subscription_plans WHERE id = ?');
            $durationStmt->execute([(int) $bill['plan_id']]);
            $duration = (int) $durationStmt->fetchColumn();
        }
        if ($duration <= 0) {
            $pdo->rollBack();
            apiJson(409, ['error' => 'The payment has no valid subscription duration']);
        }
        if ($type === 'renewal' && (int) $bill['plan_id'] !== (int) $target['plan_id']) {
            $pdo->rollBack();
            apiJson(409, ['error' => 'Historical renewal plan does not match the subscription plan']);
        }
        if ($outcome === 'success' && $type !== 'renewal' && $target['status'] !== 'pending') {
            $pdo->rollBack();
            apiJson(409, ['error' => 'The pending subscription is no longer eligible for activation']);
        }
        if ($type === 'renewal' && !in_array($target['status'], ['active', 'expired'], true)) {
            $pdo->rollBack();
            apiJson(409, ['error' => 'The subscription is not eligible for renewal finalization']);
        }

        $now = rfUtcNow();
        $nowString = rfDateTimeString($now);
        $historyType = 'status';
        $previousPlanId = null;
        $newPlanId = (int) $bill['plan_id'];
        $effective = $nowString;
        if ($outcome === 'success') {
            $expiryBase = $now;
            if ($type === 'renewal' && !empty($target['expiry_date'])) {
                $oldExpiry = new DateTimeImmutable((string) $target['expiry_date'], new DateTimeZone('UTC'));
                if ($oldExpiry > $expiryBase) $expiryBase = $oldExpiry;
            }
            $expiry = $expiryBase->modify('+' . $duration . ' days');
            $expiryString = rfDateTimeString($expiry);
            $pdo->prepare('UPDATE billing_records SET payment_status = \'success\', paid_at = ? WHERE id = ? AND payment_status = \'pending\'')
                ->execute([$nowString, (int) $bill['id']]);

            if (in_array($type, ['upgrade', 'downgrade'], true)) {
                $previousSubscriptionId = (int) ($details['previousSubscriptionId'] ?? 0);
                $previous = $lockedSubs[$previousSubscriptionId] ?? null;
                if (!$previous || $previous['status'] !== 'active') {
                    $pdo->rollBack();
                    apiJson(409, ['error' => 'The prior active subscription is no longer eligible for replacement']);
                }
                $pdo->prepare("UPDATE subscriptions SET status='cancelled', cancelled_at=? WHERE id=? AND status='active'")
                    ->execute([$nowString, $previousSubscriptionId]);
                $previousPlanId = (int) $previous['plan_id'];
                $historyType = $type;
            } elseif ($type === 'renewal') {
                $historyType = 'renewal';
                $previousPlanId = (int) $target['plan_id'];
            } else {
                $historyType = 'initial';
            }
            $pdo->prepare(
                "UPDATE subscriptions SET status='active', start_date=COALESCE(start_date, ?),
                        expiry_date=?, renewal_date=?, effective_date=COALESCE(effective_date, ?), cancelled_at=NULL
                 WHERE id=?"
            )->execute([$nowString, $expiryString, $expiryString, $nowString, $subscriptionId]);
        } else {
            $pdo->prepare('UPDATE billing_records SET payment_status = \'failed\', paid_at = NULL WHERE id = ? AND payment_status = \'pending\'')
                ->execute([(int) $bill['id']]);
            if ($type !== 'renewal') {
                $pdo->prepare("UPDATE subscriptions SET status='cancelled', cancelled_at=? WHERE id=? AND status='pending'")
                    ->execute([$nowString, $subscriptionId]);
            }
            $historyType = 'status';
            $previousPlanId = isset($details['previousPlanId']) ? (int) $details['previousPlanId'] : null;
        }

        $changeDetails = [
            'reference' => $reference, 'paymentOutcome' => $outcome, 'transactionType' => $type,
            'durationDays' => $duration, 'simulated' => true,
        ];
        $history = $pdo->prepare(
            'INSERT INTO subscription_changes
             (subscription_id,user_id,previous_plan_id,new_plan_id,change_type,effective_date,billing_adjustment,details)
             VALUES (?,?,?,?,?,?,?,?)'
        );
        $history->execute([
            $subscriptionId, $userId, $previousPlanId, $newPlanId, $historyType, $effective,
            $outcome === 'success' ? (float) $bill['amount'] : 0.0,
            json_encode($changeDetails, JSON_UNESCAPED_SLASHES),
        ]);
        rfSubscriptionAudit($pdo, $userId, 'payment.' . $outcome, 'billing', $reference, [
            'amount' => (float) $bill['amount'], 'subscriptionId' => $subscriptionId,
            'transactionType' => $type,
        ]);
        rfTestPaymentFailurePoint($pdo);
        $pdo->commit();

        apiJson(200, [
            'success' => true,
            'message' => $outcome === 'success' ? 'Simulated payment confirmed' : 'Simulated payment failed',
            'reference' => $reference, 'paymentStatus' => $outcome, 'simulated' => true,
        ]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
} catch (Throwable $e) {
    apiHandleError($e, 'payment');
}
