<?php
declare(strict_types=1);

/**
 * Fail-closed test target verification for mutating HTTP integration suites.
 * The HTTP application returns only a token proof match, never its DB name.
 */
function rfVerifyIsolatedHttpDatabase(PDO $cliPdo, string $expectedDatabase, string $baseUrl, string $token): void
{
    if ($expectedDatabase !== RF_TEST_DATABASE_NAME
        || !preg_match('#^https?://(?:localhost|127\.0\.0\.1)(?::\d+)?(?:/.*)?$#i', $baseUrl)
        || strlen($token) < 32 || !function_exists('curl_init')) {
        throw new RuntimeException('Test database isolation prerequisites are missing');
    }

    $identity = $cliPdo->query('SELECT DATABASE() AS db_name, CURRENT_USER() AS db_user')
        ->fetch(PDO::FETCH_ASSOC);
    if (!is_array($identity)
        || !hash_equals($expectedDatabase, (string) ($identity['db_name'] ?? ''))
        || !hash_equals(RF_TEST_DATABASE_ACCOUNT, (string) ($identity['db_user'] ?? ''))) {
        throw new RuntimeException('CLI database identity did not match the isolated test target');
    }

    $proof = hash_hmac(
        'sha256',
        $expectedDatabase . "\0" . RF_TEST_DATABASE_ACCOUNT,
        $token
    );
    [$status, $result] = rfTestDatabaseIdentityRequest(
        $baseUrl, $token, $proof, true
    );
    if ($status !== 200 || !is_array($result) || ($result['verified'] ?? false) !== true) {
        throw new RuntimeException('HTTP application database identity could not be positively verified');
    }
}

/** Request helper used only by isolation checks; it never emits response bodies or identity values. */
function rfTestDatabaseIdentityRequest(string $baseUrl, string $token, string $proof, bool $sendToken): array
{
    $curl = curl_init(rtrim($baseUrl, '/') . '/api/test_database_identity.php');
    $headers = ['Accept: application/json', 'Content-Type: application/json'];
    if ($sendToken) $headers[] = 'X-RF-Test-Database-Token: ' . $token;
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['expectedDatabaseProof' => $proof]),
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 10,
    ]);
    $response = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $curlError = curl_errno($curl);
    curl_close($curl);
    $result = json_decode(is_string($response) ? $response : '', true);
    if ($curlError !== 0) return [0, null];
    return [$status, is_array($result) ? $result : null];
}

/** Read-only negative checks. Invoke after the positive preflight, before any fixture mutation. */
function rfCheckIsolationGuardFailures(PDO $cliPdo, string $expectedDatabase, string $baseUrl, string $token): bool
{
    try {
        rfVerifyIsolatedHttpDatabase($cliPdo, $expectedDatabase . '_mismatch_test', $baseUrl, $token);
        return false;
    } catch (RuntimeException $e) {
        // A mismatch must fail before the HTTP request is attempted.
    }

    $wrongProof = hash_hmac('sha256', $expectedDatabase . '_mismatch' . "\0" . RF_TEST_DATABASE_ACCOUNT, $token);
    $wrongAccountProof = hash_hmac('sha256', $expectedDatabase . "\0wrong-account@localhost", $token);
    [$mismatchStatus, $mismatchBody] = rfTestDatabaseIdentityRequest($baseUrl, $token, $wrongProof, true);
    [$accountMismatchStatus] = rfTestDatabaseIdentityRequest($baseUrl, $token, $wrongAccountProof, true);
    [$missingTokenStatus] = rfTestDatabaseIdentityRequest(
        $baseUrl, $token,
        hash_hmac('sha256', $expectedDatabase . "\0" . RF_TEST_DATABASE_ACCOUNT, $token), false
    );
    $wrongToken = str_repeat('x', strlen($token));
    if (hash_equals($token, $wrongToken)) $wrongToken = str_repeat('y', strlen($token));
    [$wrongTokenStatus] = rfTestDatabaseIdentityRequest(
        $baseUrl, $wrongToken,
        hash_hmac('sha256', $expectedDatabase . "\0" . RF_TEST_DATABASE_ACCOUNT, $token), true
    );
    return $mismatchStatus === 403 && is_array($mismatchBody) && ($mismatchBody['verified'] ?? true) === false
        && $accountMismatchStatus === 403 && $missingTokenStatus === 404 && $wrongTokenStatus === 404;
}
