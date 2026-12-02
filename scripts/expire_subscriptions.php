<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once '/var/www/RwandaFlix/backend/src/api_bootstrap.php';
require_once '/var/www/RwandaFlix/backend/src/subscription_integrity.php';

// When launched by the integration suite, never allow the child process to
// drop the trusted CLI marker and silently fall back to production settings.
if ((getenv('RF_TEST_EXPIRY_CHILD') ?: '') === '1'
    && rfDatabaseExecutionContext() !== 'cli') {
    fwrite(STDERR, "Test expiry child is missing its isolated execution context.\n");
    exit(2);
}

$batchSize = 100;
$total = 0;
$pdo = getDatabaseConnection();
$now = rfUtcNow();

try {
    do {
        $pdo->beginTransaction();
        $processed = rfExpireSubscriptionBatch($pdo, $now, $batchSize);
        $pdo->commit();
        $total += $processed;
    } while ($processed === $batchSize);
    fwrite(STDOUT, sprintf("Expired %d subscription(s) as of %s UTC.\n", $total, rfDateTimeString($now)));
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('RwandaFlix subscription expiry task failed: ' . $e->getMessage());
    fwrite(STDERR, "Subscription expiry task failed. See the application error log.\n");
    exit(1);
}
