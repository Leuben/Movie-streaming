<?php
declare(strict_types=1);

/**
 * Movie-specific helpers. Generic session/auth/validation/upload helpers live
 * in api_bootstrap.php so that no logic is duplicated across endpoints.
 */
require_once __DIR__ . '/api_bootstrap.php';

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

/** Public movie representation: never exposes private on-disk filenames. */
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
        'isFeatured' => (bool) ($row['is_featured'] ?? false),
        'releaseDate' => $row['release_date'] ?? null,
        'runtimeMinutes' => isset($row['runtime_minutes']) ? (int) $row['runtime_minutes'] : null,
        'language' => $row['language'] ?? 'English',
        'popularity' => (int) ($row['popularity'] ?? 0),
        'availability' => $row['availability'] ?? 'available',
        'publicationStatus' => $row['publication_status'] ?? 'published',
        'createdAt' => $row['created_at'] ?? null,
    ];
}

/** A movie is publicly visible only when both publication and availability allow it. */
function apiMovieIsPubliclyAvailable(array $movie): bool
{
    return ($movie['publication_status'] ?? null) === 'published'
        && ($movie['availability'] ?? null) === 'available';
}

/**
 * Check the current session against the users table for an active administrator.
 * Never use a role supplied in request parameters or a stale session role.
 */
function apiIsCurrentAdministrator(PDO $pdo): bool
{
    apiStartSession();
    $id = $_SESSION['user_id'] ?? null;
    if (!(is_int($id) || (is_string($id) && ctype_digit($id)))) {
        return false;
    }

    $stmt = $pdo->prepare(
        'SELECT role, status FROM users WHERE id = ? LIMIT 1'
    );
    $stmt->execute([(int) $id]);
    $user = $stmt->fetch();

    return $user !== false
        && ($user['role'] ?? '') === 'admin'
        && ($user['status'] ?? '') === 'active';
}

/** Hide nonpublic movie existence from public callers; active DB admins may inspect it. */
function apiRequireMovieVisibility(PDO $pdo, array $movie): void
{
    if (apiMovieIsPubliclyAvailable($movie) || apiIsCurrentAdministrator($pdo)) {
        return;
    }
    apiJson(404, ['error' => 'Movie not found']);
}

/** Validate and store a movie video (MP4/WebM) in private storage. */
function apiStoreUpload(?array $file, string $kind, bool $required): ?string
{
    if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        if ($required) {
            throw new ApiUploadException('Please select a movie video', 422);
        }
        return null;
    }
    if (!is_int($file['error'] ?? null) || $file['error'] !== UPLOAD_ERR_OK) {
        $code = in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 413 : 422;
        throw new ApiUploadException('File upload failed; please try again', $code);
    }
    $maxBytes = 1024 * 1024 * 1024;
    if (!is_int($file['size'] ?? null) || $file['size'] <= 0 || $file['size'] > $maxBytes) {
        throw new ApiUploadException('Video must be 1 GB or smaller', 413);
    }
    $tmp = $file['tmp_name'] ?? '';
    if (!is_string($tmp) || !is_uploaded_file($tmp)) {
        throw new ApiUploadException('Invalid upload', 422);
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    $allowed = ['video/mp4' => 'mp4', 'video/webm' => 'webm'];
    if (!is_string($mime) || !array_key_exists($mime, $allowed)) {
        throw new ApiUploadException('Use an MP4 or WebM movie', 422);
    }
    $dir = apiStorageDir('movies');
    if (!is_dir($dir) || !is_writable($dir)) {
        error_log('RwandaFlix storage unavailable: ' . $dir);
        throw new ApiUploadException('Upload storage is not configured', 500);
    }
    $name = bin2hex(random_bytes(20)) . '.' . $allowed[$mime];
    $destination = $dir . '/' . $name;
    $source = @fopen($tmp, 'rb');
    $target = @fopen($destination, 'xb');
    if ($source === false || $target === false) {
        if ($source !== false) fclose($source);
        if ($target !== false) fclose($target);
        throw new ApiUploadException('Could not save uploaded file', 500);
    }
    $written = stream_copy_to_stream($source, $target);
    fclose($source);
    fclose($target);
    if ($written !== $file['size']) {
        @unlink($destination);
        throw new ApiUploadException('Could not save complete uploaded file', 500);
    }
    chmod($destination, 0640);
    return $name;
}
