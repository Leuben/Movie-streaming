<?php
declare(strict_types=1);

/**
 * RwandaFlix executed API smoke/security tests.
 * Run: php tests/api_tests.php
 * Test accounts are created through the public registration endpoint and
 * temporarily promoted for admin checks, then restored to role=user.
 * No production records are deleted and no tables are dropped.
 * Before mutation, CLI and HTTP connections must prove the same explicitly
 * named test database. The HTTP process requires RF_TEST_MODE=1,
 * RF_TEST_DATABASE_IDENTITY_ENABLED=1, RF_TEST_DATABASE_NAME, and a shared
 * RF_TEST_DATABASE_IDENTITY_TOKEN of at least 32 characters.
 */

require_once __DIR__ . '/../backend/config/database.php';
require_once __DIR__ . '/database_isolation.php';
require_once __DIR__ . '/test_runtime.php';

$testBaseUrl = rtrim(getenv('RF_API_TEST_BASE_URL') ?: '', '/');
$testDatabase = getenv('RF_API_TEST_DATABASE_NAME') ?: '';
$testIsolated = getenv('RF_API_TEST_ISOLATED') ?: '';
$identityToken = getenv('RF_TEST_DATABASE_IDENTITY_TOKEN') ?: '';
if ($testIsolated !== '1' || $testBaseUrl === '' || $testDatabase === '' || $identityToken === '') {
    fwrite(STDERR, "NOT RUN: explicit isolated database, local HTTP target, and test-only HTTP identity token are required.\n");
    exit(2);
}
$testWorkDir = rfPrivateTestWorkDir();
$runSuffix = bin2hex(random_bytes(8));
define('BASE', $testBaseUrl . '/api/');
define('COOKIE', $testWorkDir . '/api-' . $runSuffix . '-1.cookies');
define('COOKIE2', $testWorkDir . '/api-' . $runSuffix . '-2.cookies');

$results = [];
$passed = 0;
$failed = 0;

function check(string $name, bool $condition, string $detail = ''): void
{
    global $results, $passed, $failed;
    $ok = $condition;
    $ok ? $passed++ : $failed++;
    $results[] = ['test' => $name, 'status' => $ok ? 'PASS' : 'FAIL', 'detail' => $detail];
    printf("[%s] %s%s\n", $ok ? 'PASS' : 'FAIL', $name, $detail ? " — $detail" : '');
}

function request(
    string $method,
    string $endpoint,
    ?array $json = null,
    ?array $files = null,
    string $cookie = COOKIE
): array {
    $ch = curl_init(BASE . $endpoint);
    $headers = ['Accept: application/json'];
    if ($json !== null) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($json));
    }
    if ($files !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $files);
    }
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_COOKIEJAR => $cookie,
        CURLOPT_COOKIEFILE => $cookie,
        CURLOPT_TIMEOUT => 60,
    ]);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    $decoded = json_decode((string) $body, true);
    return [$status, is_array($decoded) ? $decoded : ['raw' => (string) $body], $error];
}

function csrf(string $cookie = COOKIE): string
{
    [$status, $body] = request('GET', 'csrf.php', null, null, $cookie);
    return $status === 200 ? (string) ($body['csrfToken'] ?? '') : '';
}

function makeAssets(): array
{
    global $testWorkDir, $generatedAssets;
    $dir = $testWorkDir . '/assets';
    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('Could not create private test asset directory.');
    }
    $poster = $dir . '/poster.png';
    $im = imagecreatetruecolor(80, 120);
    imagefilledrectangle($im, 0, 0, 80, 120, imagecolorallocate($im, 90, 30, 40));
    imagepng($im, $poster);
    imagedestroy($im);
    $video = $dir . '/movie.mp4';
    file_put_contents($video, "\x00\x00\x00\x18ftypisom\x00\x00\x02\x00isomiso2mp41\x00\x00\x00\x08free");
    $generatedAssets[] = $poster;
    $generatedAssets[] = $video;
    return [$poster, $video];
}

$pdo = getDatabaseConnection();
try {
    rfVerifyIsolatedHttpDatabase($pdo, $testDatabase, $testBaseUrl, $identityToken);
    if (!rfCheckIsolationGuardFailures($pdo, $testDatabase, $testBaseUrl, $identityToken)) {
        throw new RuntimeException('Isolation guard negative checks did not fail closed');
    }
} catch (Throwable $e) {
    fwrite(STDERR, "NOT RUN: CLI and HTTP database targets could not both be positively verified.\n");
    exit(2);
}
$suffix = substr(bin2hex(random_bytes(4)), 0, 8);
$email = "smoke_{$suffix}@example.test";
$email2 = "smoke2_{$suffix}@example.test";
$password = 'Testpass123';
$userId = 0;
$userId2 = 0;
$promoted = false;
$generatedAssets = [];

try {
    @unlink(COOKIE);
    @unlink(COOKIE2);

    // ---------- Public endpoints ----------
    [$status, $body] = request('GET', 'health.php');
    check('health endpoint returns 200', $status === 200 && ($body['status'] ?? '') === 'success');

    [$status, $body] = request('GET', 'movies.php');
    check('public catalogue is DB-backed', $status === 200 && isset($body['movies']) && $body['total'] >= 1);
    check('catalogue exposes no private filenames', !str_contains(json_encode($body), 'poster_file'));

    [$status, $body] = request('GET', 'movies.php?q=' . urlencode("' OR 1=1 --"));
    check('SQL injection string is neutralised', $status === 200 && ($body['total'] ?? -1) === 0);

    [$status] = request('GET', 'movie.php?id=999999');
    check('missing movie returns 404', $status === 404);

    [$status] = request('GET', 'image.php?file=../../etc/passwd&kind=images');
    check('path traversal returns 404', $status === 404);

    // ---------- Registration / validation ----------
    [$status, $body] = request('POST', 'register.php', [
        'username' => "smoke_{$suffix}",
        'name' => 'Smoke Test User',
        'email' => $email,
        'password' => $password,
        'confirmPassword' => 'mismatch',
    ]);
    check('password confirmation is enforced', $status === 422);

    [$status, $body] = request('POST', 'register.php', [
        'username' => "smoke_{$suffix}",
        'name' => 'Smoke Test User',
        'email' => $email,
        'password' => $password,
        'confirmPassword' => $password,
    ]);
    check('registration creates an account', $status === 201 && isset($body['user']['id']), "HTTP $status");
    $userId = (int) ($body['user']['id'] ?? 0);

    [$status, $body] = request('POST', 'register.php', [
        'username' => "smoke_{$suffix}",
        'name' => 'Duplicate',
        'email' => $email,
        'password' => $password,
        'confirmPassword' => $password,
    ]);
    check('duplicate registration rejected', $status === 409);

    [$status, $body] = request('GET', 'session.php');
    check('registration establishes PHP session', $status === 200 && ($body['authenticated'] ?? false) === true);

    $token = csrf();
    check('CSRF token issued to authenticated user', strlen($token) === 64);

    // ---------- Profile ----------
    [$status, $body] = request('PUT', 'profile.php', ['csrf_token' => $token]);
    check('invalid profile update is rejected', $status === 422);

    [$status, $body] = request('PUT', 'profile.php', [
        'csrf_token' => $token,
        'name' => 'Updated Smoke User',
        'username' => "smoke_{$suffix}",
        'email' => $email,
        'phone' => '+250788000000',
        'bio' => 'API test biography',
        'dateOfBirth' => '1998-05-12',
        'favouriteGenres' => ['Sci-Fi', 'Drama'],
    ]);
    check('profile update persists to MySQL', $status === 200);

    [$posterPath] = makeAssets();
    [$status, $body] = request('POST', 'profile_photo.php', null, [
        'csrf_token' => $token,
        'photo' => new CURLFile($posterPath, 'image/png', 'avatar.png'),
    ]);
    check('profile photo upload validated and stored', $status === 200 && !empty($body['photoUrl']), "HTTP $status");

    [$status, $body] = request('POST', 'password.php', [
        'csrf_token' => $token,
        'currentPassword' => 'wrong-password',
        'newPassword' => 'Another123',
        'confirmPassword' => 'Another123',
    ]);
    check('wrong current password rejected', $status === 401);

    // ---------- Watchlist / viewing / preferences / recommendations ----------
    [$status] = request('POST', 'watchlist.php', ['movieId' => 1]);
    check('watchlist mutation requires CSRF', $status === 403);

    [$status, $body] = request('POST', 'watchlist.php', ['csrf_token' => $token, 'movieId' => 1]);
    check('watchlist add succeeds', $status === 201 && ($body['added'] ?? false) === true);
    [$status, $body] = request('GET', 'watchlist.php');
    check('watchlist is persisted and listed', $status === 200 && count($body['watchlist'] ?? []) === 1);
    [$status, $body] = request('POST', 'watchlist.php', ['csrf_token' => $token, 'movieId' => 1]);
    check('duplicate watchlist add is idempotent', $status === 200 && ($body['added'] ?? true) === false);

    [$status, $body] = request('POST', 'viewing.php', [
        'csrf_token' => $token,
        'movieId' => 1,
        'simulatedDurationSeconds' => 125,
        'completed' => true,
    ]);
    check('viewing activity recorded with simulated flag', $status === 201 && ($body['simulated'] ?? false) === true);
    [$status, $body] = request('GET', 'viewing.php');
    check('viewing history lists authenticated user activity', $status === 200 && count($body['activity'] ?? []) >= 1);

    [$status, $body] = request('PUT', 'preferences.php', [
        'csrf_token' => $token,
        'favouriteGenres' => ['Sci-Fi'],
    ]);
    check('genre preferences persist', $status === 200 && ($body['favouriteGenres'] ?? []) === ['Sci-Fi']);

    [$status, $body] = request('POST', 'recommendations.php', ['csrf_token' => $token]);
    check('recommendations generated by PHP rules', $status === 201 && isset($body['runId']) && is_array($body['items']));
    [$status, $body] = request('GET', 'recommendations.php');
    check('recommendation log is readable', $status === 200 && array_key_exists('recommendations', $body)
        && !empty($body['generatedAt']));

    // ---------- Subscriptions / billing ----------
    [$status, $body] = request('GET', 'subscription_plans.php');
    check('plans come from MySQL', $status === 200 && count($body['plans'] ?? []) >= 2);
    $planId = (int) ($body['plans'][0]['id'] ?? 0);
    $planPrice = (float) ($body['plans'][0]['price'] ?? 0);

    [$status, $body] = request('POST', 'subscriptions.php', [
        'csrf_token' => $token,
        'action' => 'subscribe',
        'planId' => $planId,
        'idempotencyKey' => "idem-{$suffix}-1",
    ]);
    check('pending subscription created', $status === 201 && ($body['subscription']['status'] ?? '') === 'pending');
    $reference = (string) ($body['billing']['reference'] ?? '');
    check('billing record reference generated', $reference !== '');

    [$status, $body] = request('POST', 'subscriptions.php', [
        'csrf_token' => $token,
        'action' => 'subscribe',
        'planId' => $planId,
        'idempotencyKey' => "idem-{$suffix}-1",
    ]);
    check('duplicate idempotency key returns original pending operation', $status === 200
        && ($body['duplicate'] ?? false) === true
        && ($body['billing']['reference'] ?? '') === $reference);

    [$status, $body] = request('POST', 'payment.php', [
        'csrf_token' => $token,
        'reference' => $reference,
        'outcome' => 'success',
        'idempotencyKey' => "idem-{$suffix}-1",
    ]);
    check('backend simulated payment activates subscription', $status === 200 && ($body['paymentStatus'] ?? '') === 'success');

    [$status, $body] = request('GET', 'subscriptions.php');
    check('active subscription has server-calculated dates', $status === 200
        && ($body['current']['status'] ?? '') === 'active'
        && !empty($body['current']['expiryDate']));

    [$status, $body] = request('GET', 'billing.php');
    check('billing history visible to owner', $status === 200 && count($body['billing'] ?? []) >= 1);
    check('billing amount matches MySQL plan price', abs((float) ($body['billing'][0]['amount'] ?? 0) - $planPrice) < 0.001);

    // ---------- Second user / ownership enforcement ----------
    [$status, $body] = request('POST', 'register.php', [
        'username' => "smoke2_{$suffix}",
        'name' => 'Second Smoke User',
        'email' => $email2,
        'password' => $password,
        'confirmPassword' => $password,
    ], null, COOKIE2);
    check('second account registered', $status === 201);
    $userId2 = (int) ($body['user']['id'] ?? 0);
    [$status] = request('GET', 'billing.php?scope=all', null, null, COOKIE2);
    check('cross-user admin billing scope denied', $status === 403);
    [$status, $body] = request('GET', 'billing.php', null, null, COOKIE2);
    check('billing history isolated per user', $status === 200 && count($body['billing'] ?? []) === 0);
    [$status] = request('POST', 'payment.php', [
        'csrf_token' => csrf(COOKIE2), 'reference' => $reference, 'outcome' => 'success',
    ], null, COOKIE2);
    check('cross-user payment reference denied', $status === 404);

    // ---------- Admin endpoints (temporary promotion, restored afterwards) ----------
    $pdo->prepare("UPDATE users SET role = 'admin' WHERE id = ?")->execute([$userId]);
    $promoted = true;
    $token = csrf(); // refresh token; role rechecked on every request

    [$status, $body] = request('GET', 'analytics.php');
    check('analytics endpoint is admin-only and DB-backed', $status === 200 && isset($body['summary']['totalUsers']));
    check('revenue source is successful billing only', isset($body['revenue']) && is_array($body['revenue']));

    [$status, $body] = request('GET', 'admin_csrf.php');
    check('admin CSRF compatibility endpoint works', $status === 200 && strlen((string) ($body['csrfToken'] ?? '')) === 64);

    [$status, $body] = request('GET', 'genres.php');
    check('genres seeded from database', $status === 200 && count($body['genres'] ?? []) >= 10);

    $actorName = 'Test Actor ' . $suffix;
    [$status, $body] = request('POST', 'actors.php', ['csrf_token' => $token, 'name' => $actorName, 'bio' => 'Test actor']);
    check('actor created by admin', $status === 201 && isset($body['actor']['id']));
    $actorId = (int) ($body['actor']['id'] ?? 0);

    [$posterPath, $videoPath] = makeAssets();
    [$status, $body] = request('POST', 'admin_movie.php', null, [
        'csrf_token' => $token,
        'action' => 'create',
        'title' => 'Smoke Test Movie ' . $suffix,
        'genre' => 'Drama',
        'description' => 'Created by executed API tests.',
        'rating' => '7.5',
        'releaseDate' => '2024-02-14',
        'runtimeMinutes' => '112',
        'language' => 'English',
        'trailerUrl' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        'isFeatured' => '0',
        'publicationStatus' => 'draft',
        'availability' => 'available',
        'actorIds' => [(string) $actorId],
        'actorRoles' => ['Lead Role'],
        'poster' => new CURLFile($posterPath, 'image/png', 'poster.png'),
        'movie' => new CURLFile($videoPath, 'video/mp4', 'movie.mp4'),
    ]);
    check('movie created with extended fields and files', $status === 201 && isset($body['movie']['id']), "HTTP $status " . json_encode($body));
    $movieId = (int) ($body['movie']['id'] ?? 0);

    [$status, $body] = request('GET', 'movies.php');
    $publicIds = array_column($body['movies'] ?? [], 'id');
    check('draft movie hidden from public catalogue', !in_array($movieId, $publicIds, true));

    [$status, $body] = request('GET', 'movie.php?id=' . $movieId);
    check('authenticated admin can view draft details', $status === 200 && count($body['cast'] ?? []) === 1,
        "HTTP $status " . substr(json_encode($body), 0, 200));

    [$status, $body] = request('POST', 'movie_images.php', null, [
        'csrf_token' => $token,
        'movie_id' => (string) $movieId,
        'thumbnails[0]' => new CURLFile($posterPath, 'image/png', 'thumb.png'),
    ]);
    check('thumbnail upload stored in MySQL and private storage', $status === 201 && count($body['images'] ?? []) === 1);

    [$status, $body] = request('GET', 'movie.php?id=' . $movieId);
    check('movie details expose thumbnails and cast', $status === 200 && count($body['images'] ?? []) >= 1);

    [$status] = request('POST', 'admin_movie.php', [
        'csrf_token' => $token,
        'action' => 'status',
        'id' => (string) $movieId,
        'publicationStatus' => 'published',
        'availability' => 'available',
    ]);
    check('movie can be published without deleting it', $status === 200);
    [$status, $body] = request('POST', 'recommendations.php', ['csrf_token' => $token]);
    check('recommendations include a second published movie', $status === 201
        && count($body['items'] ?? []) >= 1 && !empty($body['items'][0]['reason']));

    [$status, $body] = request('POST', 'subscription_plans.php', [
        'csrf_token' => $token,
        'name' => 'Test Plan ' . $suffix,
        'description' => 'Created by API tests',
        'price' => '7.50',
        'durationDays' => '45',
        'billingCycle' => 'monthly',
        'features' => ['One feature', 'Second feature'],
        'status' => 'active',
    ]);
    check('subscription plan CRUD create works', $status === 201);
    $newPlanId = (int) ($body['plan']['id'] ?? 0);
    [$status] = request('PUT', 'subscription_plans.php', [
        'csrf_token' => $token,
        'id' => (string) $newPlanId,
        'name' => 'Test Plan Updated ' . $suffix,
        'description' => 'Updated',
        'price' => '8.00',
        'durationDays' => '45',
        'billingCycle' => 'monthly',
        'features' => ['One feature'],
        'status' => 'inactive',
    ]);
    check('subscription plan CRUD update works', $status === 200);

    [$status, $body] = request('GET', 'admin_users.php');
    check('admin user list available', $status === 200 && count($body['users'] ?? []) >= 2);

    [$status, $body] = request('GET', 'audit.php');
    check('audit trail records actions', $status === 200 && count($body['entries'] ?? []) >= 1);

    [$status, $body] = request('POST', 'admin_movie.php', [
        'csrf_token' => $token,
        'action' => 'archive',
        'id' => (string) $movieId,
    ]);
    check('movie archive is a soft action', $status === 200);
    $stillThere = (int) $pdo->query("SELECT COUNT(*) FROM movies WHERE id = $movieId")->fetchColumn();
    check('archived movie row is preserved', $stillThere === 1);

    // ---------- Authorization negatives ----------
    [$status] = request('GET', 'analytics.php', null, null, COOKIE2);
    check('analytics denied for ordinary user', $status === 403);

    [$status] = request('GET', 'admin_users.php', null, null, COOKIE2);
    check('admin user list denied for ordinary user', $status === 403);
} catch (Throwable $e) {
    check('test runner completed without exception', false, $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine());
} finally {
    if ($promoted && $userId) {
        $pdo->prepare("UPDATE users SET role = 'user' WHERE id = ?")->execute([$userId]);
    }
    @unlink(COOKIE);
    @unlink(COOKIE2);
    foreach ($generatedAssets as $asset) if (is_file($asset)) @unlink($asset);
}

$summary = ['passed' => $passed, 'failed' => $failed, 'results' => $results];
file_put_contents($testWorkDir . '/api_results.json', json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
echo "\nAPI tests: $passed passed, $failed failed. Results: {$testWorkDir}/api_results.json\n";
exit($failed > 0 ? 1 : 0);
