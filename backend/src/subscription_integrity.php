<?php
declare(strict_types=1);

/**
 * Subscription expiry and date helpers shared by the API and the scheduled CLI.
 */

function rfUtcNow(): DateTimeImmutable
{
    return new DateTimeImmutable('now', new DateTimeZone('UTC'));
}

function rfDateTimeString(DateTimeImmutable $date): string
{
    return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
}

function rfActiveSubscriptionSql(string $alias): string
{
    if (!preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $alias)) {
        throw new InvalidArgumentException('Invalid subscription query alias');
    }
    return "{$alias}.status = 'active' AND ({$alias}.expiry_date IS NULL OR {$alias}.expiry_date > UTC_TIMESTAMP())";
}

function rfExpiredSubscriptionSql(string $alias): string
{
    if (!preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $alias)) {
        throw new InvalidArgumentException('Invalid subscription query alias');
    }
    return "({$alias}.status = 'expired' OR ({$alias}.status = 'active' AND {$alias}.expiry_date IS NOT NULL AND {$alias}.expiry_date <= UTC_TIMESTAMP()))";
}

/** Audit writes for subscription state changes must succeed or roll back the transaction. */
function rfSubscriptionAudit(PDO $pdo, ?int $actorId, string $action, string $entityType, ?string $entityId, array $details = []): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO audit_trail (actor_id, action, entity_type, entity_id, details, ip)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $actorId, substr($action, 0, 100), substr($entityType, 0, 60),
        $entityId === null ? null : substr($entityId, 0, 60),
        $details ? json_encode($details, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) : null,
        substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 45) ?: null,
    ]);
}

/** Expire a bounded batch of active subscriptions; caller owns the transaction. */
function rfExpireSubscriptionBatch(PDO $pdo, DateTimeImmutable $now, int $limit = 100): int
{
    $limit = max(1, min(500, $limit));
    $stmt = $pdo->prepare(
        "SELECT s.id, s.user_id, s.plan_id
         FROM subscriptions s
         WHERE s.status = 'active' AND s.expiry_date IS NOT NULL AND s.expiry_date <= ?
         ORDER BY s.expiry_date, s.id LIMIT {$limit} FOR UPDATE"
    );
    $stmt->execute([rfDateTimeString($now)]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) return 0;

    $update = $pdo->prepare(
        "UPDATE subscriptions SET status = 'expired'
         WHERE id = ? AND status = 'active' AND expiry_date <= ?"
    );
    $history = $pdo->prepare(
        "INSERT INTO subscription_changes
         (subscription_id, user_id, previous_plan_id, new_plan_id, change_type,
          effective_date, billing_adjustment, details)
         VALUES (?, ?, ?, ?, 'status', ?, 0, ?)"
    );
    foreach ($rows as $row) {
        $update->execute([(int) $row['id'], rfDateTimeString($now)]);
        if ($update->rowCount() !== 1) continue;
        $details = json_encode(['reason' => 'expiry', 'processedAt' => rfDateTimeString($now)]);
        $history->execute([
            (int) $row['id'], (int) $row['user_id'], (int) $row['plan_id'],
            (int) $row['plan_id'], rfDateTimeString($now), $details,
        ]);
        rfSubscriptionAudit($pdo, null, 'subscription.expire', 'subscription', (string) $row['id'], [
            'userId' => (int) $row['user_id'],
            'planId' => (int) $row['plan_id'],
        ]);
    }
    return count($rows);
}

function rfSubscriptionRequestHash(string $action, ?int $planId): string
{
    return hash('sha256', json_encode(['action' => $action, 'planId' => $planId]));
}

/** Deliberate rollback hook for isolated integration tests; inert unless test-only server config matches. */
function rfTestPaymentFailurePoint(PDO $pdo): void
{
    $database = getenv('RF_TEST_DATABASE_NAME', true) ?: '';
    $token = getenv('RF_TEST_DATABASE_IDENTITY_TOKEN', true) ?: '';
    $configured = $_SERVER['HTTP_X_RF_TEST_FAILPOINT'] ?? '';
    try {
        $testContext = rfDatabaseExecutionContext();
    } catch (Throwable $e) {
        return;
    }
    if ($testContext !== 'http'
        || (getenv('RF_TEST_DATABASE_IDENTITY_ENABLED', true) ?: '') !== '1'
        || (getenv('RF_TEST_MODE', true) ?: '') !== '1'
        || !preg_match('/^[A-Za-z0-9_]+_(?:test|testing)$/i', $database) || strlen($token) < 32) return;
    $identity = $pdo->query('SELECT DATABASE(), CURRENT_USER()')->fetch(PDO::FETCH_NUM);
    if (!is_array($identity)
        || !hash_equals($database, (string) ($identity[0] ?? ''))
        || !hash_equals(RF_TEST_DATABASE_ACCOUNT, (string) ($identity[1] ?? ''))) return;
    $expected = hash_hmac('sha256', 'payment-finalization-after-writes', $token);
    if (is_string($configured) && hash_equals($expected, $configured)) {
        throw new RuntimeException('Test-only payment finalization rollback requested');
    }
}
