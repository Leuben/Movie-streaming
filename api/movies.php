<?php
declare(strict_types=1);

require_once '/var/www/RwandaFlix/backend/src/movie_api_common.php';
apiHeaders();
apiMethod('GET');

try {
    $pdo = getDatabaseConnection();
    $rows = $pdo->query(
        'SELECT id, title, genre, rating, description, poster_file, movie_file,
                trailer_url, is_featured, created_at
         FROM movies ORDER BY created_at DESC, id DESC'
    )->fetchAll();
    apiJson(200, ['movies' => array_map('apiMovieArray', $rows)]);
} catch (Throwable $e) {
    error_log('RwandaFlix movies listing: ' . $e->getMessage());
    apiJson(500, ['error' => 'Movie library unavailable']);
}
