<?php
declare(strict_types=1);

require_once '/var/www/RwandaFlix/backend/src/movie_api_common.php';
apiHeaders();
// Status can change while a URL stays constant. Never let a browser or shared
// intermediary reuse a previously public response after content is withdrawn.
header('Cache-Control: private, no-store, max-age=0');

if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    apiJson(405, ['error' => 'Method not allowed']);
}
$id = apiPositiveId($_GET['id'] ?? null);
$type = $_GET['type'] ?? '';
if (!in_array($type, ['poster', 'movie'], true)) {
    apiJson(400, ['error' => 'Invalid media type']);
}

try {
    $pdo = apiDb();
    $stmt = $pdo->prepare(
        'SELECT poster_file, movie_file, publication_status, availability
         FROM movies WHERE id = ? LIMIT 1'
    );
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        apiJson(404, ['error' => 'Media not found']);
    }
    // Apply the same rule to posters and videos before touching storage or
    // interpreting Range. Administrators are checked against the live DB role.
    apiRequireMovieVisibility($pdo, $row);

    $name = $type === 'poster' ? $row['poster_file'] : $row['movie_file'];
    if (!is_string($name) || !preg_match('/^[a-f0-9]{40}\.(?:jpg|png|webp|mp4|webm)$/D', $name)) {
        apiJson(404, ['error' => 'Media not found']);
    }
    $kind = $type === 'poster' ? 'posters' : 'movies';
    $path = apiStorageDir($kind) . '/' . $name;
    if (!is_file($path) || !is_readable($path)) {
        apiJson(404, ['error' => 'Media file unavailable']);
    }
    $ext = pathinfo($name, PATHINFO_EXTENSION);
    $mime = [
        'jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp',
        'mp4' => 'video/mp4', 'webm' => 'video/webm',
    ][$ext];
    $size = filesize($path);
    if ($size === false || $size < 1) {
        apiJson(404, ['error' => 'Media file unavailable']);
    }
    $start = 0;
    $end = $size - 1;
    $range = $_SERVER['HTTP_RANGE'] ?? '';
    if ($range !== '') {
        if (!preg_match('/^bytes=(\d*)-(\d*)$/D', $range, $matches)
            || ($matches[1] === '' && $matches[2] === '')) {
            header('Content-Range: bytes */' . $size);
            apiJson(416, ['error' => 'Unsupported byte range']);
        }
        // Compare decimal strings to a bounded integer before casting. This
        // avoids overflow while allowing valid oversized ends/suffixes to clamp.
        $compareOffset = static function (string $digits, int $bound): int {
            $normalized = ltrim($digits, '0');
            $normalized = $normalized === '' ? '0' : $normalized;
            $boundText = (string) $bound;
            if (strlen($normalized) !== strlen($boundText)) {
                return strlen($normalized) <=> strlen($boundText);
            }
            return strcmp($normalized, $boundText) <=> 0;
        };

        if ($matches[1] === '') {
            $suffixText = ltrim($matches[2], '0');
            if ($suffixText === '') {
                header('Content-Range: bytes */' . $size);
                apiJson(416, ['error' => 'Invalid byte range']);
            }
            $start = $compareOffset($suffixText, $size) >= 0
                ? 0
                : $size - (int) $suffixText;
        } else {
            $startText = ltrim($matches[1], '0');
            $startText = $startText === '' ? '0' : $startText;
            if ($compareOffset($startText, $size - 1) > 0) {
                header('Content-Range: bytes */' . $size);
                apiJson(416, ['error' => 'Invalid byte range']);
            }
            $start = (int) $startText;
            if ($matches[2] !== '') {
                $end = $compareOffset($matches[2], $size - 1) > 0
                    ? $size - 1
                    : (int) ltrim($matches[2], '0');
            }
        }
        if ($start >= $size || $end < $start) {
            header('Content-Range: bytes */' . $size);
            apiJson(416, ['error' => 'Invalid byte range']);
        }
        http_response_code(206);
        header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
    }
    header('Content-Type: ' . $mime);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store, max-age=0');
    header('Accept-Ranges: bytes');
    header('Content-Length: ' . ($end - $start + 1));
    header('Content-Disposition: inline');
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'HEAD') {
        exit;
    }
    $handle = fopen($path, 'rb');
    if ($handle === false) {
        exit;
    }
    if ($start > 0) {
        fseek($handle, $start);
    }
    $remaining = $end - $start + 1;
    while ($remaining > 0 && !feof($handle) && !connection_aborted()) {
        $chunk = fread($handle, min(1024 * 1024, $remaining));
        if ($chunk === false || $chunk === '') {
            break;
        }
        $remaining -= strlen($chunk);
        echo $chunk;
        flush();
    }
    fclose($handle);
    exit;
} catch (Throwable $e) {
    error_log('RwandaFlix media: ' . $e->getMessage());
    apiJson(500, ['error' => 'Unable to serve media']);
}
