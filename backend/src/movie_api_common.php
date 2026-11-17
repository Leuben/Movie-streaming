<?php
declare(strict_types=1);

// Private helpers. NEVER put this file or database.env inside Apache's DocumentRoot.
require_once __DIR__ . '/../config/database.php';

function apiHeaders(): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
}

function apiJson(int $code, array $payload): never
{
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function apiMethod(string $expected): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== $expected) {
        header('Allow: ' . $expected);
        apiJson(405, ['error' => 'Method not allowed']);
    }
}

function apiStartSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('RWANDAFLIXSESSID');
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
}

/** Re-check the database role for EVERY administrative request. */
function apiRequireAdmin(PDO $pdo): array
{
    apiStartSession();
    $id = $_SESSION['user_id'] ?? null;
    if (!is_int($id) && !(is_string($id) && ctype_digit($id))) {
        apiJson(401, ['error' => 'Please log in first']);
    }
    $stmt = $pdo->prepare('SELECT id, name, role FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([(int) $id]);
    $user = $stmt->fetch();
    if (!$user || $user['role'] !== 'admin') {
        apiJson(403, ['error' => 'Administrator access required']);
    }
    return $user;
}

/** CSRF token is required in addition to an authenticated admin session. */
function apiVerifyAdminMutation(): void
{
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    $host = $_SERVER['HTTP_HOST'] ?? '';
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    if ($origin !== '' && !hash_equals($scheme . '://' . $host, $origin)) {
        apiJson(403, ['error' => 'Cross-origin request rejected']);
    }
    $fetchSite = strtolower($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '');
    if ($fetchSite !== '' && !in_array($fetchSite, ['same-origin', 'none'], true)) {
        apiJson(403, ['error' => 'Cross-site request rejected']);
    }
    $givenToken = $_POST['csrf_token'] ?? null;
    $sessionToken = $_SESSION['rwandaflix_admin_csrf'] ?? null;
    if (!is_string($givenToken) || !is_string($sessionToken)
        || !hash_equals($sessionToken, $givenToken)) {
        apiJson(403, ['error' => 'Invalid security token. Please refresh and retry.']);
    }
}

/** A DB record never exposes its private on-disk filenames to the frontend. */
function apiMovieArray(array $row): array
{
    $id = (int) $row['id'];
    $root = '/RwandaFlix/api/media.php?id=' . $id . '&type=';
    return [
        'id' => $id,
        'title' => $row['title'],
        'genre' => $row['genre'],
        'rating' => (float) $row['rating'],
        'description' => $row['description'],
        'poster' => $root . 'poster',
        'video' => $root . 'movie',
        'trailerUrl' => $row['trailer_url'] ?? '',
        'isFeatured' => (bool) $row['is_featured'],
        'createdAt' => $row['created_at'] ?? null,
    ];
}

function apiPositiveId(mixed $value): int
{
    if (!is_scalar($value) || filter_var($value, FILTER_VALIDATE_INT) === false
        || (int) $value < 1) {
        apiJson(400, ['error' => 'A valid movie ID is required']);
    }
    return (int) $value;
}

/** Only accept genuine YouTube links and normalize to youtube.com/watch?v=<id>. */
function apiYoutubeUrl(string $input): string
{
    $input = trim($input);
    if ($input === '') {
        return '';
    }
    if (strlen($input) > 500 || filter_var($input, FILTER_VALIDATE_URL) === false) {
        apiJson(422, ['error' => 'Enter a valid YouTube trailer URL']);
    }
    $url = parse_url($input);
    if (!is_array($url) || ($url['scheme'] ?? '') !== 'https'
        || isset($url['user']) || isset($url['pass']) || isset($url['port'])) {
        apiJson(422, ['error' => 'Use a standard HTTPS YouTube trailer link']);
    }
    $host = strtolower($url['host'] ?? '');
    $path = $url['path'] ?? '';
    $id = '';
    if (in_array($host, ['youtu.be', 'www.youtu.be'], true)) {
        $id = trim($path, '/');
    } elseif (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com'], true)) {
        if ($path === '/watch') {
            parse_str($url['query'] ?? '', $params);
            $id = is_string($params['v'] ?? null) ? $params['v'] : '';
        } elseif (preg_match('~^/(?:shorts|embed)/([A-Za-z0-9_-]{11})/?$~D', $path, $match)) {
            $id = $match[1];
        }
    }
    if (!preg_match('/^[A-Za-z0-9_-]{11}$/D', $id)) {
        apiJson(422, ['error' => 'The trailer must be a valid YouTube video link']);
    }
    return 'https://www.youtube.com/watch?v=' . $id;
}

function apiStorageDir(string $kind): string
{
    return '/var/www/RwandaFlix/storage/' . $kind;
}

class ApiUploadException extends RuntimeException {}

/** Validates MIME, size, and actual upload before moving to private storage. */
function apiStoreUpload(?array $file, string $kind, bool $required): ?string
{
    if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        if ($required) {
            throw new ApiUploadException('Please select a ' . ($kind === 'movies' ? 'movie video' : 'poster'), 422);
        }
        return null;
    }
    if (!is_int($file['error'] ?? null) || $file['error'] !== UPLOAD_ERR_OK) {
        if (($file['error'] ?? null) === UPLOAD_ERR_INI_SIZE
            || ($file['error'] ?? null) === UPLOAD_ERR_FORM_SIZE) {
            throw new ApiUploadException('File exceeds the PHP upload limit', 413);
        }
        throw new ApiUploadException('File upload failed; please try again', 422);
    }
    $isVideo = $kind === 'movies';
    $maxBytes = $isVideo ? 1024 * 1024 * 1024 : 5 * 1024 * 1024;
    if (!is_int($file['size'] ?? null) || $file['size'] <= 0 || $file['size'] > $maxBytes) {
        throw new ApiUploadException($isVideo ? 'Video must be 1 GB or smaller' : 'Poster must be 5 MB or smaller', 413);
    }
    $tmp = $file['tmp_name'] ?? '';
    if (!is_string($tmp) || !is_uploaded_file($tmp)) {
        throw new ApiUploadException('Invalid upload', 422);
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    $allowed = $isVideo
        ? ['video/mp4' => 'mp4', 'video/webm' => 'webm']
        : ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!is_string($mime) || !array_key_exists($mime, $allowed)) {
        throw new ApiUploadException($isVideo ? 'Use an MP4 or WebM movie' : 'Use a JPEG, PNG, or WebP poster', 422);
    }
    if (!$isVideo) {
        $imageInfo = @getimagesize($tmp);
        if ($imageInfo === false) {
            throw new ApiUploadException('Poster is not a valid image', 422);
        }
    }
    $dir = apiStorageDir($kind);
    if (!is_dir($dir) || !is_writable($dir)) {
        error_log('RwandaFlix storage unavailable: ' . $dir);
        throw new ApiUploadException('Upload storage is not configured', 500);
    }
    $name = bin2hex(random_bytes(20)) . '.' . $allowed[$mime];
    $destination = $dir . '/' . $name;
    // Copy into a newly created destination file instead of renaming a /tmp
    // upload: the destination must inherit the persistent SELinux directory label.
    $source = @fopen($tmp, 'rb');
    if ($source === false) {
        error_log('RwandaFlix failed to read temporary upload');
        throw new ApiUploadException('Could not read uploaded file', 500);
    }
    $target = @fopen($destination, 'xb');
    if ($target === false) {
        fclose($source);
        error_log('RwandaFlix failed to create private destination file');
        throw new ApiUploadException('Could not save uploaded file', 500);
    }
    $written = stream_copy_to_stream($source, $target);
    fclose($source);
    fclose($target);
    if ($written !== $file['size']) {
        @unlink($destination);
        error_log('RwandaFlix failed to copy full upload');
        throw new ApiUploadException('Could not save complete uploaded file', 500);
    }
    chmod($destination, 0640);
    return $name;
}

function apiRemoveStorage(?string $name, string $kind): void
{
    if ($name !== null && preg_match('/^[a-f0-9]{40}\.(?:jpg|png|webp|mp4|webm)$/D', $name)) {
        $path = apiStorageDir($kind) . '/' . $name;
        if (is_file($path) && !unlink($path)) {
            error_log('RwandaFlix could not remove old media file');
        }
    }
}
