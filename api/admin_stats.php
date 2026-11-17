<?php
declare(strict_types=1);

require_once '/var/www/RwandaFlix/backend/src/movie_api_common.php';
apiHeaders();
apiMethod('GET');

try {
    $pdo = getDatabaseConnection();
    apiRequireAdmin($pdo);

    $movies = $pdo->query(
        'SELECT COUNT(*) AS total_movies,
                COALESCE(AVG(rating), 0) AS average_rating,
                COALESCE(SUM(is_featured), 0) AS featured_movies
         FROM movies'
    )->fetch();
    $users = $pdo->query(
        "SELECT COUNT(*) AS total_users,
                COALESCE(SUM(role = 'admin'), 0) AS administrators
         FROM users"
    )->fetch();

    apiJson(200, [
        'stats' => [
            'totalMovies' => (int) $movies['total_movies'],
            'averageRating' => round((float) $movies['average_rating'], 1),
            'featuredMovies' => (int) $movies['featured_movies'],
            'totalUsers' => (int) $users['total_users'],
            'administrators' => (int) $users['administrators'],
        ],
    ]);
} catch (Throwable $e) {
    error_log('RwandaFlix admin stats: ' . $e->getMessage());
    apiJson(500, ['error' => 'Dashboard statistics unavailable']);
}
