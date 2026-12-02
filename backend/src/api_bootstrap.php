<?php
declare(strict_types=1);

/**
 * Shared, private bootstrap for every RwandaFlix REST endpoint.
 * This file lives outside Apache's DocumentRoot.
 */

require_once __DIR__ . '/../config/database.php';

const RF_SESSION_LIFETIME = 1800; // 30 minutes of inactivity

function apiHeaders(): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
}

function apiJson(int $code, array $payload): never
{
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function apiMethod(string ...$allowed): void
{
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', $allowed, true)) {
        header('Allow: ' . implode(', ', $allowed));
        apiJson(405, ['error' => 'Method not allowed']);
    }
}

function apiDb(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = getDatabaseConnection();
    }
    return $pdo;
}

/** Read JSON bodies and multipart/urlencoded form bodies through one interface. */
function apiInput(): array
{
    static $input = null;
    if ($input !== null) {
        return $input;
    }
    $contentType = strtolower($_SERVER['CONTENT_TYPE'] ?? '');
    if (str_contains($contentType, 'application/json')) {
        $raw = file_get_contents('php://input');
        if ($raw === false || strlen($raw) > 1048576) {
            apiJson(400, ['error' => 'Invalid or oversized request']);
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            apiJson(400, ['error' => 'Invalid JSON body']);
        }
        $input = $decoded;
    } else {
        $input = $_POST;
    }
    return $input;
}

function apiStartSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', (string) RF_SESSION_LIFETIME);
    // Cookie names are not scoped by TCP port. Keep the local test vhost's
    // sessions separate from production even when both use loopback.
    $testContext = rfDatabaseExecutionContext() !== null;
    session_name($testContext ? 'RWANDAFLIXTESTSESSID' : 'RWANDAFLIXSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/RwandaFlix/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    if (!session_start()) {
        apiJson(500, ['error' => 'Session unavailable']);
    }

    $now = time();
    $last = $_SESSION['last_activity'] ?? null;
    if (is_int($last) && ($now - $last) > RF_SESSION_LIFETIME) {
        $_SESSION = [];
        session_destroy();
        apiJson(401, ['error' => 'Session expired. Please log in again.']);
    }
    $_SESSION['last_activity'] = $now;
}

function apiCsrfToken(): string
{
    apiStartSession();
    if (!isset($_SESSION['rwandaflix_csrf']) || !is_string($_SESSION['rwandaflix_csrf'])) {
        $_SESSION['rwandaflix_csrf'] = bin2hex(random_bytes(32));
    }
    // Backwards compatibility with the original admin token endpoint.
    $_SESSION['rwandaflix_admin_csrf'] = $_SESSION['rwandaflix_csrf'];
    return $_SESSION['rwandaflix_csrf'];
}

function apiVerifyCsrf(?array $input = null): void
{
    apiStartSession();
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    $host = $_SERVER['HTTP_HOST'] ?? '';
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    if ($origin !== '' && !hash_equals($scheme . '://' . $host, $origin)) {
        apiJson(403, ['error' => 'Cross-origin request rejected']);
    }
    $site = strtolower($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '');
    if ($site !== '' && !in_array($site, ['same-origin', 'none'], true)) {
        apiJson(403, ['error' => 'Cross-site request rejected']);
    }
    $expected = $_SESSION['rwandaflix_csrf'] ?? null;
    $given = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
    if ($given === null) {
        $input ??= apiInput();
        $given = $input['csrf_token'] ?? null;
    }
    if (!is_string($expected) || !is_string($given) || !hash_equals($expected, $given)) {
        apiJson(403, ['error' => 'Invalid security token. Refresh the page and retry.']);
    }
}

function apiRequireUser(PDO $pdo): array
{
    apiStartSession();
    $id = $_SESSION['user_id'] ?? null;
    if (!(is_int($id) || (is_string($id) && ctype_digit($id)))) {
        apiJson(401, ['error' => 'Please log in first']);
    }
    $stmt = $pdo->prepare(
        'SELECT id, name, username, email, role, status FROM users WHERE id = ? LIMIT 1'
    );
    $stmt->execute([(int) $id]);
    $user = $stmt->fetch();
    if (!$user) {
        $_SESSION = [];
        session_destroy();
        apiJson(401, ['error' => 'Please log in first']);
    }
    if (($user['status'] ?? 'active') !== 'active') {
        apiJson(403, ['error' => 'This account is suspended']);
    }
    return $user;
}

function apiRequireAdmin(PDO $pdo): array
{
    $user = apiRequireUser($pdo);
    if (($user['role'] ?? '') !== 'admin') {
        apiJson(403, ['error' => 'Administrator access required']);
    }
    return $user;
}

function apiVerifyAdminMutation(?array $input = null): void
{
    apiVerifyCsrf($input);
}

/* --------------------------- validation helpers --------------------------- */

function apiString(mixed $value, string $field, int $max = 255, bool $required = true): string
{
    if (!is_scalar($value)) {
        apiJson(422, ['error' => "Invalid {$field}"]);
    }
    $text = trim((string) $value);
    // Strip control characters; React escapes output, this prevents stored XSS payload artefacts.
    $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? '';
    if (($required && $text === '') || mb_strlen($text) > $max) {
        apiJson(422, ['error' => "Invalid or too long {$field} (max {$max} characters)"]);
    }
    return $text;
}

function apiInt(mixed $value, string $field, int $min = PHP_INT_MIN, int $max = PHP_INT_MAX): int
{
    if (!is_scalar($value) || filter_var($value, FILTER_VALIDATE_INT) === false) {
        apiJson(422, ['error' => "A valid integer is required for {$field}"]);
    }
    $number = (int) $value;
    if ($number < $min || $number > $max) {
        apiJson(422, ['error' => "{$field} is out of range"]);
    }
    return $number;
}

function apiPositiveId(mixed $value, string $field = 'id'): int
{
    return apiInt($value, $field, 1, PHP_INT_MAX);
}

function apiFloat(mixed $value, string $field, float $min, float $max): float
{
    if (!is_scalar($value) || filter_var($value, FILTER_VALIDATE_FLOAT) === false) {
        apiJson(422, ['error' => "A valid number is required for {$field}"]);
    }
    $number = (float) $value;
    if (!is_finite($number) || $number < $min || $number > $max) {
        apiJson(422, ['error' => "{$field} must be between {$min} and {$max}"]);
    }
    return $number;
}

function apiEmail(mixed $value): string
{
    $email = apiString($value, 'email', 254);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        apiJson(422, ['error' => 'Enter a valid email address']);
    }
    return strtolower($email);
}

function apiPassword(mixed $value, string $field = 'password'): string
{
    if (!is_string($value) || strlen($value) < 8 || strlen($value) > 200
        || !preg_match('/[A-Za-z]/', $value) || !preg_match('/[0-9]/', $value)) {
        apiJson(422, ['error' => ucfirst($field) . ' must be at least 8 characters and include a letter and a number']);
    }
    return $value;
}

function apiDate(mixed $value, string $field, bool $required = true): ?string
{
    if ((!is_scalar($value) || trim((string) $value) === '') && !$required) {
        return null;
    }
    $text = apiString($value, $field, 10);
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $text);
    if (!$parsed || $parsed->format('Y-m-d') !== $text) {
        apiJson(422, ['error' => "Enter a valid date for {$field} (YYYY-MM-DD)"]);
    }
    return $text;
}

function apiEnum(mixed $value, array $allowed, string $field): string
{
    $text = apiString($value, $field, 80);
    if (!in_array($text, $allowed, true)) {
        apiJson(422, ['error' => "Invalid {$field}"]);
    }
    return $text;
}

/** Accept a JSON array of short strings (used for plan features / favourite genres). */
function apiStringList(mixed $value, string $field, int $maxItems = 30, int $maxLength = 120): array
{
    if (is_string($value)) {
        $decoded = json_decode($value, true);
        $value = is_array($decoded) ? $decoded : array_filter(array_map('trim', explode(',', $value)), 'strlen');
    }
    if (!is_array($value) || count($value) > $maxItems) {
        apiJson(422, ['error' => "Invalid {$field} list"]);
    }
    $out = [];
    foreach ($value as $item) {
        $out[] = apiString($item, $field, $maxLength);
    }
    return array_values(array_unique($out));
}

function apiPagination(array $input, int $default = 12, int $max = 50): array
{
    $page = isset($input['page']) ? apiInt($input['page'], 'page', 1, 100000) : 1;
    $perPage = isset($input['limit']) ? apiInt($input['limit'], 'limit', 1, $max) : $default;
    return [$page, $perPage];
}

/* ------------------------------ storage ---------------------------------- */

function apiStorageDir(string $kind): string
{
    $root = rfDatabaseExecutionContext() !== null
        ? '/var/lib/rwandaflix-test/storage'
        : '/var/www/RwandaFlix/storage';
    $dirs = [
        'posters' => $root . '/posters',
        'movies' => $root . '/movies',
        'profiles' => $root . '/profiles',
        'images' => $root . '/images',
    ];
    if (!isset($dirs[$kind])) {
        throw new InvalidArgumentException('Unknown storage type');
    }
    return $dirs[$kind];
}

function apiRemoveStorage(?string $name, string $kind): void
{
    if (is_string($name) && preg_match('/^[a-f0-9]{40}\.(?:jpg|jpeg|png|webp|mp4|webm)$/D', $name)) {
        $path = apiStorageDir($kind) . '/' . $name;
        if (is_file($path) && !unlink($path)) {
            error_log('RwandaFlix could not remove old media file');
        }
    }
}

class ApiUploadException extends RuntimeException {}

/**
 * Validate an uploaded image by size, extension, declared MIME, real MIME,
 * and image contents. Returns the random stored filename.
 */
function apiStoreImage(?array $file, string $kind, bool $required, int $maxBytes = 5242880): ?string
{
    if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        if ($required) {
            throw new ApiUploadException('Please select an image', 422);
        }
        return null;
    }
    if (($file['error'] ?? null) !== UPLOAD_ERR_OK) {
        $code = in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 413 : 422;
        throw new ApiUploadException('Image upload failed', $code);
    }
    if (!is_int($file['size'] ?? null) || $file['size'] <= 0 || $file['size'] > $maxBytes) {
        throw new ApiUploadException('Image must be smaller than ' . round($maxBytes / 1048576) . ' MB', 413);
    }
    $tmp = $file['tmp_name'] ?? '';
    if (!is_string($tmp) || !is_uploaded_file($tmp)) {
        throw new ApiUploadException('Invalid upload', 422);
    }
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/jpg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    $extension = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp'];
    if (!is_string($mime) || !isset($allowed[$mime]) || !in_array($extension, $allowedExtensions, true)) {
        throw new ApiUploadException('Only JPG, JPEG, PNG, and WebP images are accepted', 422);
    }
    if (@getimagesize($tmp) === false) {
        throw new ApiUploadException('Uploaded file is not a valid image', 422);
    }

    $dir = apiStorageDir($kind);
    if (!is_dir($dir) || !is_writable($dir)) {
        error_log('RwandaFlix storage unavailable: ' . $dir);
        throw new ApiUploadException('Upload storage is not configured', 500);
    }
    $name = bin2hex(random_bytes(20)) . '.' . $allowed[$mime];
    $targetPath = $dir . '/' . $name;
    $source = @fopen($tmp, 'rb');
    $target = @fopen($targetPath, 'xb');
    if ($source === false || $target === false) {
        if ($source !== false) fclose($source);
        if ($target !== false) fclose($target);
        throw new ApiUploadException('Could not save uploaded image', 500);
    }
    $written = stream_copy_to_stream($source, $target);
    fclose($source);
    fclose($target);
    if ($written !== $file['size']) {
        @unlink($targetPath);
        throw new ApiUploadException('Could not save complete image', 500);
    }
    chmod($targetPath, 0640);
    return $name;
}

function apiImageUrl(?string $name, string $kind): string
{
    if (!$name) {
        return '';
    }
    $endpoint = $kind === 'profiles' ? 'avatar.php?user=' : 'image.php?file=';
    if ($kind === 'profiles') {
        return '/RwandaFlix/api/' . $endpoint . urlencode($name);
    }
    return '/RwandaFlix/api/' . $endpoint . urlencode($name) . '&kind=' . urlencode($kind);
}

/* ------------------------------- audit ----------------------------------- */

function apiAudit(
    PDO $pdo,
    ?int $actorId,
    string $action,
    string $entityType,
    ?string $entityId = null,
    array $details = []
): void {
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO audit_trail (actor_id, action, entity_type, entity_id, details, ip)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $actorId,
            substr($action, 0, 100),
            substr($entityType, 0, 60),
            $entityId === null ? null : substr($entityId, 0, 60),
            $details ? json_encode($details, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) : null,
            substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 45) ?: null,
        ]);
    } catch (Throwable $e) {
        error_log('RwandaFlix audit write failed: ' . $e->getMessage());
    }
}

function apiHandleError(Throwable $e, string $context): never
{
    error_log("RwandaFlix {$context}: " . $e->getMessage());
    apiJson(500, ['error' => 'Unable to complete the request. Please try again.']);
}
