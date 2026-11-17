<?php
declare(strict_types=1);

require_once '/var/www/RwandaFlix/backend/src/movie_api_common.php';
apiHeaders();
apiMethod('POST');

// If the PHP post_max_size is exceeded, $_POST and $_FILES will be empty.
if (empty($_POST) && !empty($_SERVER['CONTENT_LENGTH']) && (int) $_SERVER['CONTENT_LENGTH'] > 0) {
    apiJson(413, ['error' => 'Upload is too large for server configuration']);
}

try {
    $pdo = getDatabaseConnection();
    apiRequireAdmin($pdo);
    apiVerifyAdminMutation();

    $action = $_POST['action'] ?? '';
    if (!is_string($action) || !in_array($action, ['create', 'update', 'delete'], true)) {
        apiJson(400, ['error' => 'Invalid movie action']);
    }

    if ($action === 'delete') {
        $id = apiPositiveId($_POST['id'] ?? null);
        $stmt = $pdo->prepare('SELECT poster_file, movie_file FROM movies WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $old = $stmt->fetch();
        if (!$old) {
            apiJson(404, ['error' => 'Movie not found']);
        }
        $stmt = $pdo->prepare('DELETE FROM movies WHERE id = ?');
        $stmt->execute([$id]);
        apiRemoveStorage($old['poster_file'], 'posters');
        apiRemoveStorage($old['movie_file'], 'movies');
        apiJson(200, ['success' => true, 'message' => 'Movie deleted']);
    }

    $id = $action === 'update' ? apiPositiveId($_POST['id'] ?? null) : 0;
    $old = null;
    if ($action === 'update') {
        $stmt = $pdo->prepare('SELECT * FROM movies WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $old = $stmt->fetch();
        if (!$old) {
            apiJson(404, ['error' => 'Movie not found']);
        }
    }

    foreach (['title', 'genre', 'description', 'trailerUrl'] as $field) {
        if (isset($_POST[$field]) && !is_string($_POST[$field])) {
            apiJson(422, ['error' => 'Invalid ' . $field . ' field']);
        }
    }
    $title = trim($_POST['title'] ?? '');
    $genre = trim($_POST['genre'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $ratingInput = $_POST['rating'] ?? null;
    $rating = is_scalar($ratingInput) ? filter_var($ratingInput, FILTER_VALIDATE_FLOAT) : false;
    $validGenres = ['Action', 'Drama', 'Sci-Fi', 'Comedy', 'Thriller', 'Documentary', 'Romance', 'Horror', 'Animation', 'Other'];
    if ($title === '' || strlen($title) > 200 || !in_array($genre, $validGenres, true)
        || $description === '' || strlen($description) > 10000
        || $rating === false || $rating < 0 || $rating > 10) {
        apiJson(422, ['error' => 'Check title, genre, description, and rating (0–10)']);
    }
    $trailer = apiYoutubeUrl($_POST['trailerUrl'] ?? '');
    $featured = ($_POST['isFeatured'] ?? '') === '1' ? 1 : 0;

    $newPoster = null;
    $newMovie = null;
    try {
        $newPoster = apiStoreUpload($_FILES['poster'] ?? null, 'posters', $action === 'create');
        $newMovie = apiStoreUpload($_FILES['movie'] ?? null, 'movies', $action === 'create');

        $posterFile = $newPoster ?? ($old['poster_file'] ?? null);
        $movieFile = $newMovie ?? ($old['movie_file'] ?? null);
        if ($action === 'create') {
            $stmt = $pdo->prepare(
                'INSERT INTO movies (title, genre, description, rating, trailer_url,
                                     poster_file, movie_file, is_featured)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([$title, $genre, $description, round($rating, 1),
                            $trailer, $posterFile, $movieFile, $featured]);
            $id = (int) $pdo->lastInsertId();
        } else {
            $stmt = $pdo->prepare(
                'UPDATE movies SET title = ?, genre = ?, description = ?, rating = ?,
                  trailer_url = ?, poster_file = ?, movie_file = ?, is_featured = ?
                 WHERE id = ?'
            );
            $stmt->execute([$title, $genre, $description, round($rating, 1), $trailer,
                            $posterFile, $movieFile, $featured, $id]);
        }
    } catch (Throwable $e) {
        apiRemoveStorage($newPoster, 'posters');
        apiRemoveStorage($newMovie, 'movies');
        throw $e;
    }

    if ($old) {
        if ($newPoster !== null) {
            apiRemoveStorage($old['poster_file'], 'posters');
        }
        if ($newMovie !== null) {
            apiRemoveStorage($old['movie_file'], 'movies');
        }
    }
    $stmt = $pdo->prepare(
        'SELECT id, title, genre, rating, description, poster_file, movie_file,
                trailer_url, is_featured, created_at FROM movies WHERE id = ? LIMIT 1'
    );
    $stmt->execute([$id]);
    apiJson($action === 'create' ? 201 : 200, [
        'success' => true,
        'message' => $action === 'create' ? 'Movie uploaded' : 'Movie updated',
        'movie' => apiMovieArray($stmt->fetch()),
    ]);
} catch (ApiUploadException $e) {
    apiJson($e->getCode() ?: 422, ['error' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('RwandaFlix admin movie: ' . $e->getMessage());
    apiJson(500, ['error' => 'Unable to save movie. Check server logs.']);
}
