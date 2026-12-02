<?php
declare(strict_types=1);

/** Read-only CLI/HTTP identity check. It does not run an integration suite. */
require_once __DIR__ . '/../backend/config/database.php';
require_once __DIR__ . '/database_isolation.php';
require_once __DIR__ . '/test_runtime.php';

try {
    rfPrivateTestWorkDir();
    $pdo = getDatabaseConnection();
    $baseUrl = rtrim(getenv('RF_API_TEST_BASE_URL') ?: '', '/');
    $token = getenv('RF_TEST_DATABASE_IDENTITY_TOKEN') ?: '';
    rfVerifyIsolatedHttpDatabase($pdo, RF_TEST_DATABASE_NAME, $baseUrl, $token);
    if (!rfCheckIsolationGuardFailures($pdo, RF_TEST_DATABASE_NAME, $baseUrl, $token)) {
        throw new RuntimeException('Identity endpoint negative checks did not fail closed.');
    }
    fwrite(STDOUT, "Verified isolated CLI and HTTP database/account identities.\n");
} catch (Throwable $e) {
    fwrite(STDERR, "Test database identity verification failed closed.\n");
    exit(2);
}
