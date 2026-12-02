<?php
declare(strict_types=1);

/**
 * Read-only media authorization regression tests.
 *
 * Requires pre-existing fixtures in an isolated database. The test performs
 * SELECT queries and HTTP GET/HEAD requests only; it never changes DB rows or
 * uploaded files. Run only after confirming the configured application DB is
 * the disposable database named by RF_MEDIA_TEST_DATABASE_NAME.
 *
 * Required environment:
 *   RF_MEDIA_TEST_ISOLATED_DATABASE=1
 *   RF_MEDIA_TEST_DATABASE_NAME=rwandaflix_test
 *   RF_MEDIA_TEST_BASE_URL=http://127.0.0.1:8008/RwandaFlix
 *   RF_TEST_DATABASE_IDENTITY_TOKEN=<protected token>
 *   RF_MEDIA_TEST_ADMIN_COOKIE='RWANDAFLIXSESSID=...'
 *   RF_MEDIA_TEST_USER_COOKIE='RWANDAFLIXSESSID=...'
 *   RF_MEDIA_TEST_DEMOTED_ADMIN_COOKIE='RWANDAFLIXSESSID=...'
 *   RF_MEDIA_TEST_DEMOTED_ADMIN_USER_ID=123
 *   RF_MEDIA_TEST_PUBLISHED_ID, RF_MEDIA_TEST_DRAFT_ID,
 *   RF_MEDIA_TEST_ARCHIVED_ID, RF_MEDIA_TEST_UNAVAILABLE_ID
 *   RF_MEDIA_TEST_PUBLISHED_THUMBNAIL, RF_MEDIA_TEST_DRAFT_THUMBNAIL,
 *   RF_MEDIA_TEST_ARCHIVED_THUMBNAIL, RF_MEDIA_TEST_UNAVAILABLE_THUMBNAIL
 *
 * Each movie fixture must have a poster, video, and thumbnail. The configured
 * test DB identity and the base URL must be loopback. The API fixture states are compared with direct reads from the
 * same database config used by the PHP API before any access tests run.
 */

$required = [
    'RF_MEDIA_TEST_ISOLATED_DATABASE',
    'RF_MEDIA_TEST_DATABASE_NAME',
    'RF_MEDIA_TEST_BASE_URL',
    'RF_TEST_DATABASE_IDENTITY_TOKEN',
    'RF_MEDIA_TEST_ADMIN_COOKIE',
    'RF_MEDIA_TEST_USER_COOKIE',
    'RF_MEDIA_TEST_DEMOTED_ADMIN_COOKIE',
    'RF_MEDIA_TEST_DEMOTED_ADMIN_USER_ID',
    'RF_MEDIA_TEST_PUBLISHED_ID',
    'RF_MEDIA_TEST_DRAFT_ID',
    'RF_MEDIA_TEST_ARCHIVED_ID',
    'RF_MEDIA_TEST_UNAVAILABLE_ID',
    'RF_MEDIA_TEST_PUBLISHED_THUMBNAIL',
    'RF_MEDIA_TEST_DRAFT_THUMBNAIL',
    'RF_MEDIA_TEST_ARCHIVED_THUMBNAIL',
    'RF_MEDIA_TEST_UNAVAILABLE_THUMBNAIL',
];
$config = [];
foreach ($required as $key) {
    $value = getenv($key);
    if (!is_string($value) || $value === '') {
        fwrite(STDERR, "Not run: missing required isolated-test setting {$key}.\n");
        exit(2);
    }
    $config[$key] = $value;
}
if ($config['RF_MEDIA_TEST_ISOLATED_DATABASE'] !== '1'
    || !preg_match('/^[A-Za-z0-9_]+_(?:test|testing)$/i', $config['RF_MEDIA_TEST_DATABASE_NAME'])) {
    fwrite(STDERR, "Not run: explicit isolated acknowledgement and a *_test/*_testing database name are required.\n");
    exit(2);
}
if (!function_exists('curl_init')) {
    fwrite(STDERR, "Not run: PHP cURL extension is required.\n");
    exit(2);
}

$base = rtrim($config['RF_MEDIA_TEST_BASE_URL'], '/');
$baseParts = parse_url($base);
$host = strtolower((string) ($baseParts['host'] ?? ''));
$isLocalHost = in_array($host, ['localhost', '127.0.0.1', '::1'], true);
if (!$isLocalHost || !in_array(($baseParts['scheme'] ?? ''), ['http', 'https'], true)
    || isset($baseParts['user']) || isset($baseParts['pass'])) {
    fwrite(STDERR, "Not run: base URL must be credential-free and use loopback or a .test host.\n");
    exit(2);
}
foreach (['RF_MEDIA_TEST_ADMIN_COOKIE', 'RF_MEDIA_TEST_USER_COOKIE', 'RF_MEDIA_TEST_DEMOTED_ADMIN_COOKIE'] as $key) {
    if (str_contains($config[$key], "\r") || str_contains($config[$key], "\n")) {
        fwrite(STDERR, "Not run: invalid cookie value.\n");
        exit(2);
    }
}

require_once __DIR__ . '/../backend/config/database.php';
require_once __DIR__ . '/database_isolation.php';
require_once __DIR__ . '/test_runtime.php';
$identityToken = getenv('RF_TEST_DATABASE_IDENTITY_TOKEN') ?: '';
try {
    rfPrivateTestWorkDir();
    $pdo = getDatabaseConnection();
    rfVerifyIsolatedHttpDatabase($pdo, $config['RF_MEDIA_TEST_DATABASE_NAME'], $base, $identityToken);
    if (!rfCheckIsolationGuardFailures($pdo, $config['RF_MEDIA_TEST_DATABASE_NAME'], $base, $identityToken)) {
        throw new RuntimeException('Isolation guard negative checks did not fail closed');
    }
} catch (Throwable $e) {
    fwrite(STDERR, "Not run: CLI and HTTP database/account identities could not both be positively verified.\n");
    exit(2);
}
$fixtures = [
    'published' => [
        'id' => $config['RF_MEDIA_TEST_PUBLISHED_ID'],
        'thumbnail' => $config['RF_MEDIA_TEST_PUBLISHED_THUMBNAIL'],
        'expectedPublication' => 'published',
        'expectedAvailability' => 'available',
    ],
    'draft' => [
        'id' => $config['RF_MEDIA_TEST_DRAFT_ID'],
        'thumbnail' => $config['RF_MEDIA_TEST_DRAFT_THUMBNAIL'],
        'expectedPublication' => 'draft',
        'expectedAvailability' => 'available',
    ],
    'archived' => [
        'id' => $config['RF_MEDIA_TEST_ARCHIVED_ID'],
        'thumbnail' => $config['RF_MEDIA_TEST_ARCHIVED_THUMBNAIL'],
        'expectedPublication' => 'archived',
        'expectedAvailability' => 'available',
    ],
    'unavailable' => [
        'id' => $config['RF_MEDIA_TEST_UNAVAILABLE_ID'],
        'thumbnail' => $config['RF_MEDIA_TEST_UNAVAILABLE_THUMBNAIL'],
        'expectedPublication' => 'published',
        'expectedAvailability' => 'unavailable',
    ],
];
foreach ($fixtures as $state => &$fixture) {
    if (!ctype_digit($fixture['id']) || (int) $fixture['id'] < 1
        || !preg_match('/^[a-f0-9]{40}\.(?:jpg|jpeg|png|webp)$/D', $fixture['thumbnail'])) {
        fwrite(STDERR, "Not run: invalid {$state} fixture ID or thumbnail filename.\n");
        exit(2);
    }
    $stmt = $pdo->prepare(
        'SELECT id, title, poster_file, movie_file, publication_status, availability
         FROM movies WHERE id = ? LIMIT 1'
    );
    $stmt->execute([(int) $fixture['id']]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row
        || $row['publication_status'] !== $fixture['expectedPublication']
        || ($fixture['expectedAvailability'] !== null
            && $row['availability'] !== $fixture['expectedAvailability'])
        || !is_string($row['poster_file'])
        || !preg_match('/^[a-f0-9]{40}\.(?:jpg|png|webp)$/D', $row['poster_file'])
        || !is_string($row['movie_file'])
        || !preg_match('/^[a-f0-9]{40}\.(?:mp4|webm)$/D', $row['movie_file'])) {
        fwrite(STDERR, "Not run: {$state} fixture does not match its declared DB state or media requirements.\n");
        exit(2);
    }
    $thumbStmt = $pdo->prepare(
        'SELECT COUNT(*) FROM movie_images WHERE movie_id = ? AND file_name = ?'
    );
    $thumbStmt->execute([(int) $fixture['id'], $fixture['thumbnail']]);
    if ((int) $thumbStmt->fetchColumn() !== 1) {
        fwrite(STDERR, "Not run: {$state} thumbnail is not associated with its declared movie.\n");
        exit(2);
    }
    $fixture['poster'] = $row['poster_file'];
    $fixture['actualPublication'] = $row['publication_status'];
    $fixture['actualAvailability'] = $row['availability'];
    $fixture['title'] = $row['title'];
}
unset($fixture);

$request = static function (string $path, ?string $cookie = null, ?string $range = null, string $method = 'GET') use ($base): array {
    $handle = curl_init($base . $path);
    $headers = ['Accept: */*'];
    if ($cookie !== null) $headers[] = 'Cookie: ' . $cookie;
    if ($range !== null) $headers[] = 'Range: ' . $range;
    $responseHeaders = [];
    curl_setopt_array($handle, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$responseHeaders): int {
            $length = strlen($line);
            if (str_contains($line, ':')) {
                [$key, $value] = explode(':', $line, 2);
                $responseHeaders[strtolower(trim($key))] = trim($value);
            }
            return $length;
        },
    ]);
    $body = curl_exec($handle);
    $error = curl_error($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    curl_close($handle);
    return [
        'status' => $body === false ? 0 : $status,
        'body' => $body === false ? '' : (string) $body,
        'headers' => $responseHeaders,
        'error' => $body === false ? $error : '',
    ];
};

$total = 0;
$failed = 0;
$assert = static function (string $label, bool $ok) use (&$total, &$failed): void {
    $total++;
    if (!$ok) $failed++;
    printf("[%s] %s\n", $ok ? 'PASS' : 'FAIL', $label);
};
$isJson = static fn(array $response): bool => str_starts_with(
    strtolower($response['headers']['content-type'] ?? ''),
    'application/json'
);
$isNoStore = static fn(array $response): bool => str_contains(
    strtolower($response['headers']['cache-control'] ?? ''),
    'no-store'
);

// Confirm the HTTP API is reading the same fixture states as the explicitly
// verified application DB, not merely a second local app pointed elsewhere.
foreach ($fixtures as $state => $fixture) {
    $response = $request('/api/movie.php?id=' . rawurlencode($fixture['id']), $config['RF_MEDIA_TEST_ADMIN_COOKIE']);
    $payload = json_decode($response['body'], true);
    if ($response['status'] !== 200
        || ($payload['movie']['id'] ?? null) !== (int) $fixture['id']
        || ($payload['movie']['title'] ?? null) !== $fixture['title']
        || ($payload['movie']['publicationStatus'] ?? null) !== $fixture['actualPublication']
        || ($payload['movie']['availability'] ?? null) !== $fixture['actualAvailability']) {
        fwrite(STDERR, "Not run: HTTP API database identity/state did not match the verified application DB for {$state}.\n");
        exit(2);
    }
}

// The stale cookie must resolve to this exact active account, now demoted in DB.
$demotedId = (int) $config['RF_MEDIA_TEST_DEMOTED_ADMIN_USER_ID'];
if ($demotedId < 1) {
    fwrite(STDERR, "Not run: invalid demoted administrator user ID.\n");
    exit(2);
}
$demotedStmt = $pdo->prepare('SELECT role, status FROM users WHERE id = ? LIMIT 1');
$demotedStmt->execute([$demotedId]);
$demotedUser = $demotedStmt->fetch(PDO::FETCH_ASSOC);
if (!$demotedUser || $demotedUser['role'] === 'admin' || $demotedUser['status'] !== 'active') {
    fwrite(STDERR, "Not run: demoted administrator fixture must be an active non-admin account.\n");
    exit(2);
}
$sessionResponse = $request('/api/session.php', $config['RF_MEDIA_TEST_DEMOTED_ADMIN_COOKIE']);
$sessionPayload = json_decode($sessionResponse['body'], true);
if ($sessionResponse['status'] !== 200
    || ($sessionPayload['authenticated'] ?? false) !== true
    || ($sessionPayload['user']['id'] ?? null) !== $demotedId
    || ($sessionPayload['user']['role'] ?? null) !== $demotedUser['role']) {
    fwrite(STDERR, "Not run: demoted administrator cookie is not paired with the declared DB account.\n");
    exit(2);
}

foreach ($fixtures as $state => $fixture) {
    $id = rawurlencode($fixture['id']);
    $thumbnail = rawurlencode($fixture['thumbnail']);
    $posterName = rawurlencode($fixture['poster']);
    $paths = [
        'details' => "/api/movie.php?id={$id}",
        'poster' => "/api/media.php?id={$id}&type=poster",
        'poster-image' => "/api/image.php?file={$posterName}&kind=posters",
        'video' => "/api/media.php?id={$id}&type=movie",
        'thumbnail' => "/api/image.php?file={$thumbnail}&kind=images",
    ];
    foreach ($paths as $type => $path) {
        $isVideo = $type === 'video';
        $publicExpected = $state === 'published' ? ($isVideo ? 206 : 200) : 404;
        foreach ([['anonymous', null], ['ordinary-user', $config['RF_MEDIA_TEST_USER_COOKIE']]] as [$audience, $cookie]) {
            $response = $request($path, $cookie, $isVideo ? 'bytes=0-0' : null);
            $bodyOk = $publicExpected === 404
                ? $isJson($response)
                : ($isVideo
                    ? strlen($response['body']) === 1
                        && str_starts_with(strtolower($response['headers']['content-type'] ?? ''), 'video/')
                    : $response['body'] !== '');
            $assert("{$audience} {$state} {$type} access returns {$publicExpected}",
                $response['status'] === $publicExpected && $bodyOk);
            if ($type !== 'details') {
                $assert("{$audience} {$state} {$type} is non-cacheable", $isNoStore($response));
            }
        }
        $adminResponse = $request($path, $config['RF_MEDIA_TEST_ADMIN_COOKIE'], $isVideo ? 'bytes=0-0' : null);
        $adminBodyOk = $isVideo
            ? strlen($adminResponse['body']) === 1
                && str_starts_with(strtolower($adminResponse['headers']['content-type'] ?? ''), 'video/')
            : $adminResponse['body'] !== '';
        $assert("administrator {$state} {$type} access is allowed",
            $adminResponse['status'] === ($isVideo ? 206 : 200) && $adminBodyOk);
    }
}

// A demoted account with an old administrator session must not access hidden content.
$demotedMovie = '/api/movie.php?id=' . rawurlencode($fixtures['draft']['id']);
$demotedDetails = $request($demotedMovie, $config['RF_MEDIA_TEST_DEMOTED_ADMIN_COOKIE']);
$demotedVideo = $request(
    '/api/media.php?id=' . rawurlencode($fixtures['draft']['id']) . '&type=movie',
    $config['RF_MEDIA_TEST_DEMOTED_ADMIN_COOKIE'],
    'bytes=0-0'
);
$demotedThumbnail = $request(
    '/api/image.php?file=' . rawurlencode($fixtures['draft']['thumbnail']) . '&kind=images',
    $config['RF_MEDIA_TEST_DEMOTED_ADMIN_COOKIE']
);
$assert('demoted administrator session cannot read draft details', $demotedDetails['status'] === 404 && $isJson($demotedDetails));
$assert('demoted administrator session cannot stream draft video',
    $demotedVideo['status'] === 404 && $isJson($demotedVideo)
    && !isset($demotedVideo['headers']['content-range']));
$assert('demoted administrator session cannot read draft thumbnail',
    $demotedThumbnail['status'] === 404 && $isJson($demotedThumbnail));

// Invalid names and traversal attempts must fail before filesystem access.
$invalidImagePaths = [
    '/api/image.php?file=not-a-hash.jpg&kind=images',
    '/api/image.php?file=..%2F..%2Fetc%2Fpasswd&kind=images',
    '/api/image.php?file=' . str_repeat('0', 40) . '.jpg&kind=unknown',
    '/api/image.php?file=' . str_repeat('0', 40) . '.jpg&kind=images',
];
foreach ($invalidImagePaths as $path) {
    $response = $request($path);
    $assert("invalid image path is rejected ({$path})", $response['status'] === 404 && $isJson($response));
}
$badMediaId = $request('/api/media.php?id=..%2F..%2Fetc%2Fpasswd&type=movie');
$assert('media ID traversal is rejected', in_array($badMediaId['status'], [400, 422], true) && $isJson($badMediaId));

// Video requests below always transfer at most one byte; no whole video is buffered.
$publicVideo = '/api/media.php?id=' . rawurlencode($fixtures['published']['id']) . '&type=movie';
$head = $request($publicVideo, null, null, 'HEAD');
$size = (int) ($head['headers']['content-length'] ?? 0);
$assert('public video HEAD returns 200, no body, and a positive length',
    $head['status'] === 200 && $head['body'] === '' && $size > 0 && $isNoStore($head));
$lastByte = $size - 1;

$single = $request($publicVideo, null, 'bytes=0-0');
$assert('single-byte GET range returns 206', $single['status'] === 206 && strlen($single['body']) === 1
    && ($single['headers']['content-range'] ?? '') === "bytes 0-0/{$size}");
$suffix = $request($publicVideo, null, 'bytes=-1');
$assert('suffix GET range returns 206 for final byte', $suffix['status'] === 206 && strlen($suffix['body']) === 1
    && ($suffix['headers']['content-range'] ?? '') === "bytes {$lastByte}-{$lastByte}/{$size}");
$openEnded = $request($publicVideo, null, "bytes={$lastByte}-");
$assert('open-ended GET range returns the final byte', $openEnded['status'] === 206
    && strlen($openEnded['body']) === 1
    && ($openEnded['headers']['content-range'] ?? '') === "bytes {$lastByte}-{$lastByte}/{$size}");
$oversizedEnd = $request($publicVideo, null, "bytes={$lastByte}-999999999999999999999999999999999999");
$assert('oversized end GET range clamps to final byte', $oversizedEnd['status'] === 206
    && strlen($oversizedEnd['body']) === 1
    && ($oversizedEnd['headers']['content-range'] ?? '') === "bytes {$lastByte}-{$lastByte}/{$size}");
$rangeHead = $request($publicVideo, null, "bytes={$lastByte}-999999999999999999999999999999999999", 'HEAD');
$assert('ranged video HEAD returns 206 headers without a body', $rangeHead['status'] === 206
    && $rangeHead['body'] === ''
    && ($rangeHead['headers']['content-range'] ?? '') === "bytes {$lastByte}-{$lastByte}/{$size}"
    && ($rangeHead['headers']['content-length'] ?? '') === '1');
$largeSuffixHead = $request($publicVideo, null, 'bytes=-999999999999999999999999999999999999', 'HEAD');
$assert('oversized suffix HEAD clamps to the full representation without a body',
    $largeSuffixHead['status'] === 206 && $largeSuffixHead['body'] === ''
    && ($largeSuffixHead['headers']['content-range'] ?? '') === "bytes 0-{$lastByte}/{$size}"
    && ($largeSuffixHead['headers']['content-length'] ?? '') === (string) $size);

$invalidRanges = [
    'bytes=1-0',
    "bytes={$size}-",
    'bytes=0-0,2-3',
    'bytes=999999999999999999999999999999999999-',
    'nibbles=0-1',
];
foreach ($invalidRanges as $range) {
    $response = $request($publicVideo, null, $range);
    $assert("unsatisfiable or malformed range returns 416 ({$range})",
        $response['status'] === 416 && $isJson($response)
        && str_starts_with($response['headers']['content-range'] ?? '', 'bytes */'));
}

foreach (['draft', 'archived', 'unavailable'] as $state) {
    $hiddenVideo = '/api/media.php?id=' . rawurlencode($fixtures[$state]['id']) . '&type=movie';
    foreach ([['anonymous', null], ['ordinary-user', $config['RF_MEDIA_TEST_USER_COOKIE']]] as [$audience, $cookie]) {
        $response = $request($hiddenVideo, $cookie, 'bytes=0-0');
        $assert("{$audience} {$state} video range is denied before streaming",
            $response['status'] === 404 && $isJson($response)
            && !isset($response['headers']['content-range']) && $isNoStore($response));
        $head = $request($hiddenVideo, $cookie, null, 'HEAD');
        $assert("{$audience} {$state} video HEAD is denied", $head['status'] === 404 && $head['body'] === '');
    }
}

printf("Media access tests: %d total, %d failed.\n", $total, $failed);
exit($failed === 0 ? 0 : 1);
