<?php
declare(strict_types=1);

/**
 * Subscription/payment integration suite. It mutates the configured application
 * database, so it refuses to run until an explicit isolated database is named
 * and SELECT DATABASE() confirms the connection is using that exact database.
 * CLI: RF_SUBSCRIPTION_TEST_ISOLATED=1, RF_SUBSCRIPTION_TEST_DATABASE_NAME=..._test,
 * RF_SUBSCRIPTION_TEST_BASE_URL, RF_TEST_DATABASE_IDENTITY_TOKEN.
 * HTTP process: RF_TEST_MODE=1, RF_TEST_DATABASE_IDENTITY_ENABLED=1,
 * RF_TEST_DATABASE_NAME matching the isolated database, and the same token.
 * Plans are selected from the configured test database; no credentials are read
 * from command-line arguments or printed.
 */
require_once __DIR__ . '/../backend/config/database.php';
require_once __DIR__ . '/../backend/src/api_bootstrap.php';
require_once __DIR__ . '/../backend/src/subscription_integrity.php';
require_once __DIR__ . '/database_isolation.php';
require_once __DIR__ . '/test_runtime.php';

$isolated = getenv('RF_SUBSCRIPTION_TEST_ISOLATED') ?: '';
$expectedDatabase = getenv('RF_SUBSCRIPTION_TEST_DATABASE_NAME') ?: '';
$baseUrl = rtrim(getenv('RF_SUBSCRIPTION_TEST_BASE_URL') ?: '', '/');
$identityToken = getenv('RF_TEST_DATABASE_IDENTITY_TOKEN') ?: '';
if ($isolated !== '1' || $expectedDatabase === '' || $baseUrl === '' || $identityToken === '') {
    fwrite(STDERR, "NOT RUN: explicit isolated database, local HTTP target, and test-only HTTP identity token are required.\n");
    exit(2);
}
$testWorkDir = rfPrivateTestWorkDir();

try {
    $pdo = getDatabaseConnection();
    rfVerifyIsolatedHttpDatabase($pdo, $expectedDatabase, $baseUrl, $identityToken);
    if (!rfCheckIsolationGuardFailures($pdo, $expectedDatabase, $baseUrl, $identityToken)) {
        throw new RuntimeException('Isolation guard negative checks did not fail closed');
    }
} catch (Throwable $e) {
    fwrite(STDERR, "NOT RUN: CLI and HTTP database targets could not both be positively verified.\n");
    exit(2);
}

$results = [];
$failures = 0;
$runId = bin2hex(random_bytes(6));
$cookieFiles = [];
function checkResult(string $name, bool $condition, string $detail = ''): void
{
    global $results, $failures;
    $results[] = ['test' => $name, 'passed' => $condition, 'detail' => $detail];
    if (!$condition) $failures++;
    printf("[%s] %s%s\n", $condition ? 'PASS' : 'FAIL', $name, $detail === '' ? '' : ' — ' . $detail);
}
function apiRequest(string $method, string $path, ?array $body, string $cookie, array $extraHeaders = []): array
{
    global $baseUrl;
    $curl = curl_init($baseUrl . '/api/' . ltrim($path, '/'));
    $headers = array_merge(['Accept: application/json'], $extraHeaders);
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($body));
    }
    curl_setopt_array($curl, [
        CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $cookie,
        CURLOPT_COOKIEJAR => $cookie, CURLOPT_TIMEOUT => 30,
    ]);
    $raw = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $error = curl_error($curl);
    curl_close($curl);
    return [$status, json_decode((string) $raw, true) ?: [], $error];
}
function createTestUser(string $label): array
{
    global $runId, $cookieFiles, $testWorkDir;
    $cookie = $testWorkDir . '/sub-' . $runId . '-' . $label . '.cookies';
    $cookieFiles[] = $cookie;
    $email = "sub_{$runId}_{$label}@example.test";
    [$status, $body] = apiRequest('POST', 'register.php', [
        'username' => "sub_{$runId}_{$label}", 'name' => 'Subscription Fixture',
        'email' => $email, 'password' => 'Subtest1234', 'confirmPassword' => 'Subtest1234',
    ], $cookie);
    if ($status !== 201 || empty($body['user']['id'])) throw new RuntimeException('Isolated fixture registration failed');
    [$csrfStatus, $csrf] = apiRequest('GET', 'csrf.php', null, $cookie);
    if ($csrfStatus !== 200 || empty($csrf['csrfToken'])) throw new RuntimeException('Could not obtain fixture CSRF token');
    return ['id' => (int) $body['user']['id'], 'cookie' => $cookie, 'csrf' => $csrf['csrfToken'], 'email' => $email, 'password' => 'Subtest1234'];
}
function secondSession(array $fixture, string $label): array
{
    global $runId, $cookieFiles, $testWorkDir;
    $cookie = $testWorkDir . '/sub-' . $runId . '-' . $label . '.cookies';
    $cookieFiles[] = $cookie;
    [$status] = apiRequest('POST', 'login.php', ['email' => $fixture['email'], 'password' => $fixture['password']], $cookie);
    [$csrfStatus, $csrf] = apiRequest('GET', 'csrf.php', null, $cookie);
    if ($status !== 200 || $csrfStatus !== 200 || empty($csrf['csrfToken'])) throw new RuntimeException('Could not establish a second fixture session');
    return ['id' => $fixture['id'], 'cookie' => $cookie, 'csrf' => $csrf['csrfToken'], 'email' => $fixture['email'], 'password' => $fixture['password']];
}
function postJson(array $fixture, string $path, array $body): array
{
    $body['csrf_token'] = $fixture['csrf'];
    return apiRequest('POST', $path, $body, $fixture['cookie']);
}
function concurrentCreate(array $fixture, array $body): array
{
    global $baseUrl;
    $multi = curl_multi_init();
    $handles = [];
    for ($i = 0; $i < 2; $i++) {
        $curl = curl_init($baseUrl . '/api/subscriptions.php');
        curl_setopt_array($curl, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body),
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $fixture['cookie'],
            CURLOPT_COOKIEJAR => $fixture['cookie'], CURLOPT_TIMEOUT => 30,
        ]);
        curl_multi_add_handle($multi, $curl);
        $handles[] = $curl;
    }
    do {
        $state = curl_multi_exec($multi, $active);
        if ($active) curl_multi_select($multi, 0.5);
    } while ($active && $state === CURLM_OK);
    $responses = [];
    foreach ($handles as $curl) {
        $responses[] = [(int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE), json_decode((string) curl_multi_getcontent($curl), true) ?: []];
        curl_multi_remove_handle($multi, $curl);
        curl_close($curl);
    }
    curl_multi_close($multi);
    return $responses;
}
function concurrentPost(array $fixtures, string $path, array $body, array $extraHeaders = []): array
{
    global $baseUrl;
    $multi = curl_multi_init();
    $handles = [];
    foreach ($fixtures as $fixture) {
        $requestBody = $body;
        $requestBody['csrf_token'] = $fixture['csrf'];
        $curl = curl_init($baseUrl . '/api/' . ltrim($path, '/'));
        curl_setopt_array($curl, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($requestBody),
            CURLOPT_HTTPHEADER => array_merge(['Accept: application/json', 'Content-Type: application/json'], $extraHeaders),
            CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $fixture['cookie'],
            CURLOPT_COOKIEJAR => $fixture['cookie'], CURLOPT_TIMEOUT => 30,
        ]);
        curl_multi_add_handle($multi, $curl);
        $handles[] = $curl;
    }
    do { $state = curl_multi_exec($multi, $active); if ($active) curl_multi_select($multi, 0.5); }
    while ($active && $state === CURLM_OK);
    $responses = [];
    foreach ($handles as $curl) {
        $responses[] = [(int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE), json_decode((string) curl_multi_getcontent($curl), true) ?: []];
        curl_multi_remove_handle($multi, $curl); curl_close($curl);
    }
    curl_multi_close($multi);
    return $responses;
}
function createAndPay(array $fixture, int $planId, string $key, string $outcome = 'success'): array
{
    [$status, $created] = postJson($fixture, 'subscriptions.php', [
        'action' => 'subscribe', 'planId' => $planId, 'idempotencyKey' => $key,
    ]);
    if ($status !== 201) throw new RuntimeException('Could not create subscription fixture: ' . $status);
    [$payStatus, $payment] = postJson($fixture, 'payment.php', [
        'reference' => $created['billing']['reference'], 'outcome' => $outcome, 'idempotencyKey' => $key,
    ]);
    return [$created, $payStatus, $payment];
}

try {
    $plans = $pdo->query("SELECT id,price,duration_days FROM subscription_plans WHERE status='active' ORDER BY price,id")->fetchAll(PDO::FETCH_ASSOC);
    if (count($plans) < 2) throw new RuntimeException('At least two active test plans are required');
    $low = $plans[0];
    $high = $plans[count($plans) - 1];
    if ((float) $high['price'] <= (float) $low['price']) throw new RuntimeException('Test database needs distinct plan prices');
    $lowId = (int) $low['id'];
    $highId = (int) $high['id'];

    // New subscription, bypass rejection, pending -> success, successful replay, conflicting result.
    $u = createTestUser('new');
    [$bypassStatus] = postJson($u, 'subscriptions.php', [
        'action' => 'subscribe', 'planId' => $lowId, 'paymentOutcome' => 'success',
        'idempotencyKey' => "bypass-{$runId}-key",
    ]);
    checkResult('payment-finalization bypass rejected', $bypassStatus === 422);
    $key = "initial-{$runId}-key";
    [$created, $createdStatus] = postJson($u, 'subscriptions.php', [
        'action' => 'subscribe', 'planId' => $lowId, 'idempotencyKey' => $key,
    ]);
    checkResult('new subscription is pending', $createdStatus === 201 && $created['subscription']['status'] === 'pending');
    [$replayStatus, $replay] = postJson($u, 'subscriptions.php', [
        'action' => 'subscribe', 'planId' => $lowId, 'idempotencyKey' => $key,
    ]);
    checkResult('duplicate creation key returns original reference', $replayStatus === 200
        && ($replay['billing']['reference'] ?? '') === ($created['billing']['reference'] ?? ''));
    [$keyReuseStatus] = postJson($u, 'subscriptions.php', [
        'action' => 'subscribe', 'planId' => $highId, 'idempotencyKey' => $key,
    ]);
    checkResult('creation key cannot be replayed with different parameters', $keyReuseStatus === 409);
    [$pendingStatus, $pending] = postJson($u, 'payment.php', [
        'reference' => $created['billing']['reference'], 'outcome' => 'pending', 'idempotencyKey' => $key,
    ]);
    checkResult('payment can remain pending', $pendingStatus === 200 && $pending['paymentStatus'] === 'pending');
    [$successStatus, $success] = postJson($u, 'payment.php', [
        'reference' => $created['billing']['reference'], 'outcome' => 'success', 'idempotencyKey' => $key,
    ]);
    checkResult('pending payment transitions to success', $successStatus === 200 && $success['paymentStatus'] === 'success');
    [$repeatedStatus, $repeated] = postJson($u, 'payment.php', [
        'reference' => $created['billing']['reference'], 'outcome' => 'success', 'idempotencyKey' => $key,
    ]);
    checkResult('same finalized outcome replays', $repeatedStatus === 200 && !empty($repeated['duplicate']));
    [$conflictStatus] = postJson($u, 'payment.php', [
        'reference' => $created['billing']['reference'], 'outcome' => 'failed', 'idempotencyKey' => $key,
    ]);
    checkResult('successful payment cannot become failed', $conflictStatus === 409);
    $counts = $pdo->prepare(
        "SELECT (SELECT COUNT(*) FROM subscription_changes WHERE subscription_id=?) AS changes_count,
                (SELECT COUNT(*) FROM audit_trail WHERE entity_type='billing' AND entity_id=? AND action='payment.success') AS audits_count,
                (SELECT COUNT(*) FROM billing_records WHERE reference=? AND payment_status='success') AS paid_count"
    );
    $counts->execute([(int) $created['subscription']['id'], $created['billing']['reference'], $created['billing']['reference']]);
    $beforeReplayCounts = $counts->fetch(PDO::FETCH_ASSOC);
    [$againStatus] = postJson($u, 'payment.php', [
        'reference' => $created['billing']['reference'], 'outcome' => 'success', 'idempotencyKey' => $key,
    ]);
    $counts->execute([(int) $created['subscription']['id'], $created['billing']['reference'], $created['billing']['reference']]);
    $afterReplayCounts = $counts->fetch(PDO::FETCH_ASSOC);
    checkResult('payment replay does not duplicate billing, history, or audit', $againStatus === 200
        && $beforeReplayCounts === $afterReplayCounts && (int) $afterReplayCounts['paid_count'] === 1);

    // Failed new payment and immutable failure.
    $f = createTestUser('failed');
    [$failedBill] = postJson($f, 'subscriptions.php', [
        'action' => 'subscribe', 'planId' => $lowId, 'idempotencyKey' => "failed-{$runId}-key",
    ]);
    [$failedStatus, $failedResult] = postJson($f, 'payment.php', [
        'reference' => $failedBill['billing']['reference'], 'outcome' => 'failed', 'idempotencyKey' => "failed-{$runId}-key",
    ]);
    [$failureConflict] = postJson($f, 'payment.php', [
        'reference' => $failedBill['billing']['reference'], 'outcome' => 'success', 'idempotencyKey' => "failed-{$runId}-key",
    ]);
    checkResult('pending payment transitions to failure', $failedStatus === 200 && $failedResult['paymentStatus'] === 'failed');
    checkResult('failed payment cannot become successful', $failureConflict === 409);
    $failedCounts = $pdo->prepare("SELECT (SELECT COUNT(*) FROM subscription_changes WHERE subscription_id=?) changes_count, (SELECT COUNT(*) FROM audit_trail WHERE entity_type='billing' AND entity_id=? AND action='payment.failed') audits_count");
    $failedSubId = (int) $failedBill['subscription']['id'];
    $failedCounts->execute([$failedSubId, $failedBill['billing']['reference']]);
    $failedBeforeReplay = $failedCounts->fetch(PDO::FETCH_ASSOC);
    [$failedReplayStatus, $failedReplay] = postJson($f, 'payment.php', [
        'reference' => $failedBill['billing']['reference'], 'outcome' => 'failed', 'idempotencyKey' => "failed-{$runId}-key",
    ]);
    $failedCounts->execute([$failedSubId, $failedBill['billing']['reference']]);
    checkResult('failed-to-failed replay is idempotent', $failedReplayStatus === 200 && !empty($failedReplay['duplicate'])
        && $failedBeforeReplay === $failedCounts->fetch(PDO::FETCH_ASSOC));

    // Successful and failed replacement operations retain the prior active entitlement unless success commits.
    foreach (['upgrade-fail' => ['upgrade', $highId, 'failed'], 'upgrade-success' => ['upgrade', $highId, 'success'],
              'downgrade-fail' => ['downgrade', $lowId, 'failed'], 'downgrade-success' => ['downgrade', $lowId, 'success']] as $label => [$action, $targetPlan, $outcome]) {
        $fixture = createTestUser($label);
        createAndPay($fixture, $action === 'upgrade' ? $lowId : $highId, "base-{$runId}-{$label}");
        [$before] = apiRequest('GET', 'subscriptions.php', null, $fixture['cookie']);
        $beforeId = (int) ($before['current']['id'] ?? 0);
        [$createStatus, $change] = postJson($fixture, 'subscriptions.php', [
            'action' => $action, 'planId' => $targetPlan, 'idempotencyKey' => "change-{$runId}-{$label}",
        ]);
        $afterCreate = $pdo->prepare('SELECT status FROM subscriptions WHERE id=?');
        $afterCreate->execute([$beforeId]);
        $keptActive = $afterCreate->fetchColumn() === 'active';
        [$payStatus] = postJson($fixture, 'payment.php', [
            'reference' => $change['billing']['reference'], 'outcome' => $outcome,
            'idempotencyKey' => "change-{$runId}-{$label}",
        ]);
        $afterPayment = $afterCreate;
        $afterPayment->execute([$beforeId]);
        $previousStatus = $afterPayment->fetchColumn();
        checkResult("{$label}: old entitlement preserved while payment pending", $createStatus === 201 && $keptActive);
        checkResult("{$label}: transition follows payment result", $payStatus === 200
            && ($outcome === 'failed' ? $previousStatus === 'active' : $previousStatus === 'cancelled'));
    }

    // Direction and server-side amount rules.
    $direction = createTestUser('direction');
    createAndPay($direction, $lowId, "direction-base-{$runId}");
    [$wrongDirection] = postJson($direction, 'subscriptions.php', [
        'action' => 'upgrade', 'planId' => $lowId, 'idempotencyKey' => "direction-wrong-{$runId}",
    ]);
    checkResult('same/incorrect upgrade direction is rejected', $wrongDirection === 422);
    [$lowerUpgrade] = postJson($direction, 'subscriptions.php', [
        'action' => 'upgrade', 'planId' => $lowId, 'idempotencyKey' => "direction-lower-{$runId}",
    ]);
    [$higherDowngrade] = postJson($direction, 'subscriptions.php', [
        'action' => 'downgrade', 'planId' => $highId, 'idempotencyKey' => "direction-higher-{$runId}",
    ]);
    checkResult('lower-priced upgrade and higher-priced downgrade are rejected', $lowerUpgrade === 422 && $higherDowngrade === 422);
    $downwardUpgrade = createTestUser('downward-upgrade');
    createAndPay($downwardUpgrade, $highId, "downward-upgrade-base-{$runId}");
    [$cheaperUpgradeStatus] = postJson($downwardUpgrade, 'subscriptions.php', [
        'action' => 'upgrade', 'planId' => $lowId, 'idempotencyKey' => "cheaper-upgrade-{$runId}",
    ]);
    checkResult('different lower-priced plan cannot be requested as an upgrade', $cheaperUpgradeStatus === 422);

    // Renewal uses current plan and expiry + duration, including expired subscription reactivation.
    foreach (['renew-active', 'renew-expired'] as $label) {
        $fixture = createTestUser($label);
        [$base] = createAndPay($fixture, $lowId, "renew-base-{$runId}-{$label}");
        $subId = (int) $base['subscription']['id'];
        $baseDate = $label === 'renew-active' ? 'DATE_ADD(UTC_TIMESTAMP(), INTERVAL 10 DAY)' : 'DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 DAY)';
        $renewStatusValue = $label === 'renew-expired' ? "'expired'" : "'active'";
        $pdo->exec("UPDATE subscriptions SET status={$renewStatusValue}, expiry_date={$baseDate}, renewal_date={$baseDate} WHERE id=" . $subId);
        [$renewStatus, $renew] = postJson($fixture, 'subscriptions.php', ['action' => 'renew', 'idempotencyKey' => "renew-{$runId}-{$label}"]);
        $renewalPayment = postJson($fixture, 'payment.php', [
            'reference' => $renew['billing']['reference'], 'outcome' => 'success', 'idempotencyKey' => "renew-{$runId}-{$label}",
        ]);
        $expiryStmt = $pdo->prepare('SELECT expiry_date FROM subscriptions WHERE id=?');
        $expiryStmt->execute([$subId]);
        $expiryValue = new DateTimeImmutable((string) $expiryStmt->fetchColumn(), new DateTimeZone('UTC'));
        $minimum = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $minimum = $minimum->modify(($label === 'renew-active' ? '+40' : '+30') . ' days');
        checkResult("{$label}: renewal succeeds without a new plan id", $renewStatus === 201 && $renewalPayment[0] === 200);
        checkResult("{$label}: renewal preserves the later expiry base", $expiryValue >= $minimum->modify('-2 minutes'));
    }
    $renewPreserve = createTestUser('renew-preserve');
    [$renewBase] = createAndPay($renewPreserve, $lowId, "renew-preserve-base-{$runId}");
    $renewSubId = (int) $renewBase['subscription']['id'];
    $expiryQuery = $pdo->prepare('SELECT expiry_date FROM subscriptions WHERE id=?');
    $expiryQuery->execute([$renewSubId]);
    $originalRenewExpiry = (string) $expiryQuery->fetchColumn();
    [$renewPendingStatus, $renewPending] = postJson($renewPreserve, 'subscriptions.php', ['action' => 'renew', 'idempotencyKey' => "renew-pending-{$runId}"]);
    [$renewPendingPayment] = postJson($renewPreserve, 'payment.php', ['reference' => $renewPending['billing']['reference'], 'outcome' => 'pending', 'idempotencyKey' => "renew-pending-{$runId}"]);
    $expiryQuery->execute([$renewSubId]);
    $pendingExpiryPreserved = (string) $expiryQuery->fetchColumn() === $originalRenewExpiry;
    [$renewFailedPayment] = postJson($renewPreserve, 'payment.php', ['reference' => $renewPending['billing']['reference'], 'outcome' => 'failed', 'idempotencyKey' => "renew-pending-{$runId}"]);
    $expiryQuery->execute([$renewSubId]);
    checkResult('pending and failed renewal preserve existing entitlement and expiry', $renewPendingStatus === 201
        && $renewPendingPayment === 200 && $renewFailedPayment[0] === 200 && $pendingExpiryPreserved
        && (string) $expiryQuery->fetchColumn() === $originalRenewExpiry);

    // Cancellation idempotency and payment ownership.
    $cancelRace = createTestUser('cancel-race');
    [$cancelRaceBase] = createAndPay($cancelRace, $lowId, "cancel-race-base-{$runId}");
    $cancelRaceSubId = (int) $cancelRaceBase['subscription']['id'];
    $cancelRaceSecond = secondSession($cancelRace, 'cancel-race-second');
    $cancelRaceKey = "cancel-race-{$runId}-key";
    $cancelRaceResponses = concurrentPost([$cancelRace, $cancelRaceSecond], 'subscriptions.php', [
        'action' => 'cancel', 'subscriptionId' => $cancelRaceSubId, 'idempotencyKey' => $cancelRaceKey,
    ]);
    $cancelRaceCounts = $pdo->prepare("SELECT (SELECT COUNT(*) FROM subscription_changes WHERE subscription_id=? AND change_type='cancel') changes_count, (SELECT COUNT(*) FROM audit_trail WHERE entity_type='subscription' AND entity_id=? AND action='subscription.cancel') audits_count");
    $cancelRaceCounts->execute([$cancelRaceSubId, (string) $cancelRaceSubId]);
    $cancelRaceRows = $cancelRaceCounts->fetch(PDO::FETCH_ASSOC);
    $cancelRaceDuplicates = count(array_filter($cancelRaceResponses, fn($item) => !empty($item[1]['duplicate'])));
    checkResult('concurrent first cancellation creates one history and audit entry', array_column($cancelRaceResponses, 0) === [200, 200]
        && $cancelRaceDuplicates === 1 && (int) $cancelRaceRows['changes_count'] === 1 && (int) $cancelRaceRows['audits_count'] === 1);

    $cancel = createTestUser('cancel');
    [$cancelBase] = createAndPay($cancel, $lowId, "cancel-base-{$runId}");
    $cancelKey = "cancel-{$runId}-key";
    $cancelSubId = (int) $cancelBase['subscription']['id'];
    $cancelCounts = $pdo->prepare("SELECT (SELECT COUNT(*) FROM subscription_changes WHERE subscription_id=? AND change_type='cancel') changes_count, (SELECT COUNT(*) FROM audit_trail WHERE entity_type='subscription' AND entity_id=? AND action='subscription.cancel') audits_count");
    [$cancelStatus] = postJson($cancel, 'subscriptions.php', ['action' => 'cancel', 'subscriptionId' => $cancelSubId, 'idempotencyKey' => $cancelKey]);
    $cancelCounts->execute([$cancelSubId, (string) $cancelSubId]);
    $cancelBeforeReplay = $cancelCounts->fetch(PDO::FETCH_ASSOC);
    // A fresh HTTP session models a reload; the persisted browser key and subscription id are replayed.
    $cancelReload = secondSession($cancel, 'cancel-reload');
    [$cancelReplayStatus, $cancelReplay] = postJson($cancelReload, 'subscriptions.php', ['action' => 'cancel', 'subscriptionId' => $cancelSubId, 'idempotencyKey' => $cancelKey]);
    $cancelCounts->execute([$cancelSubId, (string) $cancelSubId]);
    checkResult('cancellation reload retry returns original without duplicate history/audit', $cancelStatus === 200
        && $cancelReplayStatus === 200 && !empty($cancelReplay['duplicate'])
        && $cancelBeforeReplay === $cancelCounts->fetch(PDO::FETCH_ASSOC));
    $cancelParallelSession = secondSession($cancel, 'cancel-parallel');
    $cancelParallel = concurrentPost([$cancel, $cancelParallelSession], 'subscriptions.php', [
        'action' => 'cancel', 'subscriptionId' => $cancelSubId, 'idempotencyKey' => $cancelKey,
    ]);
    $cancelCounts->execute([$cancelSubId, (string) $cancelSubId]);
    checkResult('concurrent cancellation replay does not duplicate history/audit', array_column($cancelParallel, 0) === [200, 200]
        && $cancelBeforeReplay === $cancelCounts->fetch(PDO::FETCH_ASSOC));
    $other = createTestUser('owner');
    [$foreignPayment] = postJson($other, 'payment.php', [
        'reference' => $created['billing']['reference'], 'outcome' => 'success',
    ]);
    checkResult('payment reference is owner-scoped', $foreignPayment === 404);
    [$adminScope] = apiRequest('GET', 'billing.php?scope=all', null, $other['cookie']);
    checkResult('administrator billing scope denied to user', $adminScope === 403);
    $pdo->prepare("UPDATE users SET role='admin' WHERE id=?")->execute([$other['id']]);
    [$adminScopeAllowed] = apiRequest('GET', 'billing.php?scope=all', null, $other['cookie']);
    checkResult('administrator billing scope allowed from current database role', $adminScopeAllowed === 200);

    // Two concurrent copies of one request must return the same committed transaction.
    $concurrent = createTestUser('concurrent');
    $concurrentSecond = secondSession($concurrent, 'concurrent-second');
    $concurrentKey = "concurrent-{$runId}-key";
    $parallel = concurrentPost([$concurrent, $concurrentSecond], 'subscriptions.php', [
        'action' => 'subscribe', 'planId' => $lowId, 'idempotencyKey' => $concurrentKey,
    ]);
    $parallelStatuses = array_column($parallel, 0);
    $parallelRefs = array_map(fn($item) => $item[1]['billing']['reference'] ?? '', $parallel);
    $keyCount = $pdo->prepare('SELECT COUNT(*) FROM billing_records WHERE idempotency_key=?');
    $keyCount->execute([$concurrentKey]);
    sort($parallelStatuses);
    checkResult('concurrent duplicate creation returns one stable result', $parallelStatuses === [200, 201]
        && $parallelRefs[0] !== '' && $parallelRefs[0] === $parallelRefs[1] && (int) $keyCount->fetchColumn() === 1);

    $paymentFixture = createTestUser('payment-concurrent');
    $paymentSecond = secondSession($paymentFixture, 'payment-concurrent-second');
    $paymentKey = "payment-concurrent-{$runId}";
    [$paymentCheckout] = postJson($paymentFixture, 'subscriptions.php', ['action' => 'subscribe', 'planId' => $lowId, 'idempotencyKey' => $paymentKey]);
    $paymentParallel = concurrentPost([$paymentFixture, $paymentSecond], 'payment.php', [
        'reference' => $paymentCheckout['billing']['reference'], 'outcome' => 'success', 'idempotencyKey' => $paymentKey,
    ]);
    $paymentRows = $pdo->prepare("SELECT (SELECT COUNT(*) FROM subscription_changes WHERE subscription_id=?) changes_count, (SELECT COUNT(*) FROM audit_trail WHERE entity_type='billing' AND entity_id=? AND action='payment.success') audits_count, (SELECT COUNT(*) FROM billing_records WHERE reference=? AND payment_status='success') paid_count");
    $paymentRows->execute([(int) $paymentCheckout['subscription']['id'], $paymentCheckout['billing']['reference'], $paymentCheckout['billing']['reference']]);
    $paymentCounts = $paymentRows->fetch(PDO::FETCH_ASSOC);
    checkResult('concurrent payment finalization produces one consistent result', array_column($paymentParallel, 0) === [200, 200]
        && (int) $paymentCounts['changes_count'] === 1 && (int) $paymentCounts['audits_count'] === 1 && (int) $paymentCounts['paid_count'] === 1);

    $rollbackPayment = createTestUser('payment-rollback');
    $rollbackKey = "payment-rollback-{$runId}";
    [$rollbackCheckout] = postJson($rollbackPayment, 'subscriptions.php', ['action' => 'subscribe', 'planId' => $lowId, 'idempotencyKey' => $rollbackKey]);
    $rollbackSubId = (int) $rollbackCheckout['subscription']['id'];
    $rollbackRef = $rollbackCheckout['billing']['reference'];
    $rollbackCounts = $pdo->prepare("SELECT (SELECT payment_status FROM billing_records WHERE reference=?) payment_status, (SELECT status FROM subscriptions WHERE id=?) subscription_status, (SELECT COUNT(*) FROM subscription_changes WHERE subscription_id=?) history_count, (SELECT COUNT(*) FROM audit_trail WHERE entity_type='billing' AND entity_id=?) audit_count");
    $rollbackCounts->execute([$rollbackRef, $rollbackSubId, $rollbackSubId, $rollbackRef]);
    $rollbackBefore = $rollbackCounts->fetch(PDO::FETCH_ASSOC);
    $failpoint = hash_hmac('sha256', 'payment-finalization-after-writes', $identityToken);
    [$rollbackHttp] = apiRequest('POST', 'payment.php', [
        'csrf_token' => $rollbackPayment['csrf'], 'reference' => $rollbackRef,
        'outcome' => 'success', 'idempotencyKey' => $rollbackKey,
    ], $rollbackPayment['cookie'], ['X-RF-Test-Failpoint: ' . $failpoint]);
    $rollbackCounts->execute([$rollbackRef, $rollbackSubId, $rollbackSubId, $rollbackRef]);
    checkResult('forced finalization failure rolls back billing/subscription/history/audit together', $rollbackHttp >= 500
        && $rollbackBefore === $rollbackCounts->fetch(PDO::FETCH_ASSOC));

    // New fixture plan only: edit and archive it after checkout; settlement must honor its stored snapshot.
    $snapshotName = "Snapshot {$runId}";
    $snapshotPlanInsert = $pdo->prepare("INSERT INTO subscription_plans (name,description,price,duration_days,billing_cycle,features,status) VALUES (?, '', 73.25, 17, 'monthly', '[]', 'active')");
    $snapshotPlanInsert->execute([$snapshotName]);
    $snapshotPlanId = (int) $pdo->lastInsertId();
    $snapshotBuyer = createTestUser('snapshot');
    $snapshotKey = "snapshot-{$runId}-key";
    [$snapshotCheckout] = postJson($snapshotBuyer, 'subscriptions.php', ['action' => 'subscribe', 'planId' => $snapshotPlanId, 'idempotencyKey' => $snapshotKey]);
    $pdo->prepare("UPDATE subscription_plans SET price=99.99,duration_days=90,status='archived' WHERE id=?")->execute([$snapshotPlanId]);
    $archivedBuyer = createTestUser('archived-new-purchase');
    [$archivedPurchaseStatus] = postJson($archivedBuyer, 'subscriptions.php', [
        'action' => 'subscribe', 'planId' => $snapshotPlanId, 'idempotencyKey' => "archived-new-{$runId}-key",
    ]);
    [$pendingReadStatus, $pendingRead] = apiRequest('GET', 'subscriptions.php', null, $snapshotBuyer['cookie']);
    [$snapshotPayStatus] = postJson($snapshotBuyer, 'payment.php', [
        'reference' => $snapshotCheckout['billing']['reference'], 'outcome' => 'success', 'idempotencyKey' => $snapshotKey,
    ]);
    $snapshotExpiry = $pdo->prepare('SELECT expiry_date FROM subscriptions WHERE id=?');
    $snapshotExpiry->execute([(int) $snapshotCheckout['subscription']['id']]);
    $expiryDate = new DateTimeImmutable((string) $snapshotExpiry->fetchColumn(), new DateTimeZone('UTC'));
    $snapshotPaidAmount = $pdo->prepare('SELECT amount FROM billing_records WHERE reference=?');
    $snapshotPaidAmount->execute([$snapshotCheckout['billing']['reference']]);
    $snapshotDurationValid = $expiryDate >= (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('+16 days')
        && $expiryDate <= (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('+18 days');
    checkResult('archived pending plan resumes with persisted amount and duration snapshot', $pendingReadStatus === 200
        && ($pendingRead['pendingPayment']['planPrice'] ?? null) === 73.25
        && (int) ($pendingRead['pendingPayment']['durationDays'] ?? 0) === 17
        && $archivedPurchaseStatus === 422
        && $snapshotPayStatus === 200 && (float) $snapshotPaidAmount->fetchColumn() === 73.25
        && $snapshotDurationValid);

    // A rejected operation must not leave partial subscription or billing rows.
    $rollbackFixture = createTestUser('rollback');
    $beforeSubCount = (int) $pdo->query('SELECT COUNT(*) FROM subscriptions WHERE user_id=' . $rollbackFixture['id'])->fetchColumn();
    $beforeBillCount = (int) $pdo->query('SELECT COUNT(*) FROM billing_records WHERE user_id=' . $rollbackFixture['id'])->fetchColumn();
    [$invalidStatus] = postJson($rollbackFixture, 'subscriptions.php', [
        'action' => 'subscribe', 'planId' => 9223372036854775807, 'idempotencyKey' => "rollback-{$runId}-key",
    ]);
    $afterSubCount = (int) $pdo->query('SELECT COUNT(*) FROM subscriptions WHERE user_id=' . $rollbackFixture['id'])->fetchColumn();
    $afterBillCount = (int) $pdo->query('SELECT COUNT(*) FROM billing_records WHERE user_id=' . $rollbackFixture['id'])->fetchColumn();
    checkResult('rejected request rolls back subscription and billing writes', $invalidStatus === 422
        && $beforeSubCount === $afterSubCount && $beforeBillCount === $afterBillCount);

    // Direct transaction rollback check for the expiry helper, then run the actual CLI twice.
    $expiryFixture = createTestUser('expiry');
    [$expirySub] = createAndPay($expiryFixture, $lowId, "expiry-{$runId}-key");
    $expiryId = (int) $expirySub['subscription']['id'];
    $pdo->exec('UPDATE subscriptions SET expiry_date=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 SECOND) WHERE id=' . $expiryId);
    [$analyticsStatus, $analytics] = apiRequest('GET', 'analytics.php', null, $other['cookie']);
    checkResult('analytics excludes elapsed active entitlements before scheduled transition', $analyticsStatus === 200
        && (int) ($analytics['summary']['expiredSubscriptions'] ?? 0) >= 1);
    $pdo->beginTransaction();
    rfExpireSubscriptionBatch($pdo, rfUtcNow(), 100);
    $pdo->rollBack();
    $checkStatus = $pdo->prepare('SELECT status FROM subscriptions WHERE id=?');
    $checkStatus->execute([$expiryId]);
    checkResult('expiry batch work rolls back with its transaction', $checkStatus->fetchColumn() === 'active');
    $beforeHistory = $pdo->prepare("SELECT COUNT(*) FROM subscription_changes WHERE subscription_id=? AND JSON_UNQUOTE(JSON_EXTRACT(details,'$.reason'))='expiry'");
    $beforeHistory->execute([$expiryId]);
    $beforeCount = (int) $beforeHistory->fetchColumn();
    putenv('RF_TEST_EXPIRY_CHILD=1');
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../scripts/expire_subscriptions.php'), $cliOutput, $cliStatus);
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../scripts/expire_subscriptions.php'), $secondOutput, $secondStatus);
    putenv('RF_TEST_EXPIRY_CHILD');
    $checkStatus->execute([$expiryId]);
    $afterHistory = $beforeHistory;
    $afterHistory->execute([$expiryId]);
    checkResult('expiry task handles the boundary and repeated run', $cliStatus === 0 && $secondStatus === 0
        && $checkStatus->fetchColumn() === 'expired' && (int) $afterHistory->fetchColumn() === $beforeCount + 1);

    exit($failures === 0 ? 0 : 1);
} catch (Throwable $e) {
    fwrite(STDERR, "TEST ERROR: " . $e->getMessage() . "\n");
    exit(1);
} finally {
    foreach ($cookieFiles as $cookie) if (is_file($cookie)) @unlink($cookie);
}
