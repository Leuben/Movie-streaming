<?php
declare(strict_types=1);

require_once '/var/www/RwandaFlix/backend/src/movie_api_common.php';
apiHeaders();
apiMethod('GET');

try {
    $pdo = apiDb();
    $id = apiPositiveId($_GET['id'] ?? null);
    $stmt = $pdo->prepare('SELECT * FROM movies WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $movie = $stmt->fetch();
    if (!$movie) apiJson(404, ['error' => 'Movie not found']);
    apiRequireMovieVisibility($pdo, $movie);

    $castStmt = $pdo->prepare(
        'SELECT c.id, c.role_name, a.id AS actor_id, a.name AS actor_name, a.photo_file
         FROM movie_cast c JOIN actors a ON a.id = c.actor_id
         WHERE c.movie_id = ? ORDER BY c.sort_order, c.id'
    );
    $castStmt->execute([$id]);
    $cast = $castStmt->fetchAll();
    foreach ($cast as &$member) {
        $member['photoUrl'] = apiImageUrl($member['photo_file'] ?? null, 'profiles');
        unset($member['photo_file']);
    }

    $imgStmt = $pdo->prepare(
        'SELECT id, kind, mime, size_bytes, sort_order, file_name FROM movie_images
         WHERE movie_id = ? ORDER BY sort_order, id'
    );
    $imgStmt->execute([$id]);
    $images = [];
    foreach ($imgStmt->fetchAll() as $image) {
        $images[] = [
            'id' => (int) $image['id'],
            'kind' => $image['kind'],
            'url' => apiImageUrl($image['file_name'], 'images'),
            'mime' => $image['mime'],
            'sizeBytes' => (int) $image['size_bytes'],
        ];
    }

    $statsStmt = $pdo->prepare(
        'SELECT
           (SELECT COUNT(*) FROM viewing_history WHERE movie_id = ?) AS view_count,
           (SELECT COALESCE(AVG(simulated_duration_seconds),0) FROM viewing_history WHERE movie_id = ?) AS avg_duration,
           (SELECT COUNT(*) FROM watchlist_items wi JOIN watchlists w ON w.id = wi.watchlist_id WHERE wi.movie_id = ?) AS watchlist_count'
    );
    $statsStmt->execute([$id, $id, $id]);
    $stats = $statsStmt->fetch() ?: [];

    apiJson(200, [
        'movie' => apiMovieArray($movie),
        'cast' => $cast,
        'images' => $images,
        'stats' => [
            'viewCount' => (int) ($stats['view_count'] ?? 0),
            'averageSimulatedDurationSeconds' => (int) ($stats['avg_duration'] ?? 0),
            'watchlistCount' => (int) ($stats['watchlist_count'] ?? 0),
        ],
    ]);
} catch (Throwable $e) {
    apiHandleError($e, 'movie details');
}
