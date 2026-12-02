<?php
declare(strict_types=1);

/** Backwards-compatible summary for the previous dashboard; authoritative data now lives in analytics.php. */
require_once '/var/www/RwandaFlix/backend/src/api_bootstrap.php';
apiHeaders();
apiMethod('GET');

try {
    $pdo = apiDb();
    apiRequireAdmin($pdo);
    $stats = $pdo->query(
        'SELECT
           (SELECT COUNT(*) FROM movies) AS totalMovies,
           (SELECT ROUND(AVG(rating),2) FROM movies) AS averageRating,
           (SELECT COUNT(*) FROM users) AS totalUsers,
           (SELECT COUNT(*) FROM movies WHERE is_featured = 1) AS featuredMovies'
    )->fetch();
    apiJson(200, ['stats' => $stats]);
} catch (Throwable $e) {
    apiHandleError($e, 'admin stats');
}
