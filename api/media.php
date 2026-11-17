<?php
declare(strict_types=1);

require_once '/var/www/RwandaFlix/backend/src/movie_api_common.php';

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
    $pdo = getDatabaseConnection();
    $stmt = $pdo->prepare('SELECT poster_file, movie_file FROM movies WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        apiJson(404, ['error' => 'Media not found']);
    }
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
        if ($matches[1] === '') {
            $suffix = (int) $matches[2];
            if ($suffix < 1) {
                header('Content-Range: bytes */' . $size);
                apiJson(416, ['error' => 'Invalid byte range']);
            }
            $start = max(0, $size - $suffix);
        } else {
            $start = (int) $matches[1];
            if ($matches[2] !== '') {
                $end = min($end, (int) $matches[2]);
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
    header('Cache-Control: public, max-age=300');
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
