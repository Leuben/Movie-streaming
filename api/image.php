<?php
declare(strict_types=1);

require_once '/var/www/RwandaFlix/backend/src/movie_api_common.php';
apiHeaders();
// Images are status-sensitive too: do not serve a stale cached thumbnail after
// its movie has been unpublished, archived, or made unavailable.
header('Cache-Control: private, no-store, max-age=0');

if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    apiJson(405, ['error' => 'Method not allowed']);
}

$name = $_GET['file'] ?? '';
$kind = $_GET['kind'] ?? 'images';
if (!in_array($kind, ['images', 'posters'], true)
    || !is_string($name)
    || !preg_match('/^[a-f0-9]{40}\.(?:jpg|jpeg|png|webp)$/D', $name)) {
    apiJson(404, ['error' => 'Image not found']);
}

try {
    $pdo = apiDb();
    if ($kind === 'posters') {
        $stmt = $pdo->prepare(
            'SELECT publication_status, availability FROM movies WHERE poster_file = ?'
        );
    } else {
        $stmt = $pdo->prepare(
            'SELECT m.publication_status, m.availability
             FROM movie_images i JOIN movies m ON m.id = i.movie_id
             WHERE i.file_name = ?'
        );
    }
    $stmt->execute([$name]);
    $movies = $stmt->fetchAll();
    if (!$movies) {
        apiJson(404, ['error' => 'Image not found']);
    }

    $hasPublicMovie = false;
    foreach ($movies as $movie) {
        if (apiMovieIsPubliclyAvailable($movie)) {
            $hasPublicMovie = true;
            break;
        }
    }
    if (!$hasPublicMovie && !apiIsCurrentAdministrator($pdo)) {
        apiJson(404, ['error' => 'Image not found']);
    }

    $path = apiStorageDir($kind) . '/' . $name;
    if (!is_file($path) || !is_readable($path)) {
        apiJson(404, ['error' => 'Image not found']);
    }
    $mime = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp',
    ][strtolower(pathinfo($name, PATHINFO_EXTENSION))];
    $size = filesize($path);
    if ($size === false || $size < 1) {
        apiJson(404, ['error' => 'Image not found']);
    }

    header('Content-Type: ' . $mime);
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: ' . $size);
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'HEAD') {
        exit;
    }
    readfile($path);
    exit;
} catch (Throwable $e) {
    apiHandleError($e, 'movie image');
}
