<?php
declare(strict_types=1);

require_once '/var/www/RwandaFlix/backend/src/movie_api_common.php';
apiHeaders();

/** PHP-side matching rules: favourites + viewing + watchlist + popularity + rating. */
function rfGenerateRecommendations(PDO $pdo, int $userId): array
{
    $prefStmt = $pdo->prepare('SELECT favourite_genres FROM user_preferences WHERE user_id = ? LIMIT 1');
    $prefStmt->execute([$userId]);
    $favourites = json_decode((string) ($prefStmt->fetchColumn() ?: '[]'), true) ?: [];

    $viewedStmt = $pdo->prepare(
        'SELECT DISTINCT m.genre FROM viewing_history v JOIN movies m ON m.id = v.movie_id
         WHERE v.user_id = ? ORDER BY v.viewed_at DESC LIMIT 50'
    );
    $viewedStmt->execute([$userId]);
    $viewedGenres = $viewedStmt->fetchAll(PDO::FETCH_COLUMN);

    $watchStmt = $pdo->prepare(
        'SELECT DISTINCT m.genre, wi.movie_id FROM watchlist_items wi
         JOIN watchlists w ON w.id = wi.watchlist_id
         JOIN movies m ON m.id = wi.movie_id
         WHERE w.user_id = ?'
    );
    $watchStmt->execute([$userId]);
    $watchRows = $watchStmt->fetchAll();
    $watchGenres = array_column($watchRows, 'genre');
    $watchMovieIds = array_map('intval', array_column($watchRows, 'movie_id'));

    $candidateStmt = $pdo->query(
        "SELECT * FROM movies
         WHERE publication_status = 'published' AND availability = 'available'
         ORDER BY popularity DESC, rating DESC LIMIT 300"
    );
    $candidates = $candidateStmt->fetchAll();

    $scored = [];
    foreach ($candidates as $movie) {
        if (in_array((int) $movie['id'], $watchMovieIds, true)) continue; // already saved
        $score = 0;
        $reasons = [];
        if (in_array($movie['genre'], $favourites, true)) {
            $score += 10;
            $reasons[] = 'Matches your favourite genre';
        }
        if (in_array($movie['genre'], $viewedGenres, true)) {
            $score += 5;
            $reasons[] = 'Similar to movies you viewed';
        }
        if (in_array($movie['genre'], $watchGenres, true)) {
            $score += 4;
            $reasons[] = 'Similar to your watchlist';
        }
        $score += (int) min(10, (int) $movie['popularity'] / 2);
        if ((int) $movie['popularity'] >= 5) $reasons[] = 'Popular on RwandaFlix';
        $score += (float) $movie['rating'] * 0.5;
        if ((float) $movie['rating'] >= 8) $reasons[] = 'Highly rated';
        if (!$reasons) $reasons[] = 'Worth discovering';

        $scored[] = [
            'movie' => $movie,
            'score' => (int) round($score),
            'reason' => implode(' • ', array_slice($reasons, 0, 3)),
        ];
    }

    usort($scored, static fn($a, $b) => $b['score'] <=> $a['score']);
    $top = array_slice($scored, 0, 12);

    $pdo->beginTransaction();
    try {
        $runStmt = $pdo->prepare(
            'INSERT INTO recommendation_runs (user_id, algorithm_version) VALUES (?, \'v1\')'
        );
        $runStmt->execute([$userId]);
        $runId = (int) $pdo->lastInsertId();
        $logStmt = $pdo->prepare(
            'INSERT INTO recommendation_logs (run_id, user_id, movie_id, score, reason)
             VALUES (?, ?, ?, ?, ?)'
        );
        foreach ($top as $item) {
            $logStmt->execute([
                $runId,
                $userId,
                (int) $item['movie']['id'],
                $item['score'],
                substr($item['reason'], 0, 255),
            ]);
        }
        apiAudit($pdo, $userId, 'recommendation.generate', 'user', (string) $userId, ['count' => count($top)]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }

    $out = [];
    foreach ($top as $item) {
        $movie = apiMovieArray($item['movie']);
        $out[] = [
            'id' => $movie['id'],
            'title' => $movie['title'],
            'genre' => $movie['genre'],
            'poster' => $movie['poster'],
            'rating' => $movie['rating'],
            'popularity' => $movie['popularity'],
            'score' => $item['score'],
            'reason' => $item['reason'],
        ];
    }
    return ['runId' => $runId, 'generatedAt' => date('c'), 'items' => $out];
}

try {
    $pdo = apiDb();
    $user = apiRequireUser($pdo);
    $method = $_SERVER['REQUEST_METHOD'] ?? '';

    if ($method === 'POST') {
        apiVerifyCsrf();
        apiJson(201, ['success' => true] + rfGenerateRecommendations($pdo, (int) $user['id']));
    }

    apiMethod('GET');

    // Administrator monitoring of recommendation activity.
    if (($_GET['scope'] ?? '') === 'admin') {
        if (($user['role'] ?? '') !== 'admin') apiJson(403, ['error' => 'Administrator access required']);
        $runs = $pdo->query(
            'SELECT r.id, r.generated_at, r.algorithm_version, u.name AS user_name, u.email,
                    (SELECT COUNT(*) FROM recommendation_logs l WHERE l.run_id = r.id) AS recommendations
             FROM recommendation_runs r JOIN users u ON u.id = r.user_id
             ORDER BY r.generated_at DESC LIMIT 100'
        )->fetchAll();
        apiJson(200, ['runs' => $runs]);
    }

    $stmt = $pdo->prepare(
        'SELECT id, generated_at FROM recommendation_runs WHERE user_id = ? ORDER BY generated_at DESC, id DESC LIMIT 1'
    );
    $stmt->execute([(int) $user['id']]);
    $run = $stmt->fetch();
    if (!$run) {
        apiJson(200, ['recommendations' => [], 'generatedAt' => null, 'autoGenerated' => false]);
    }

    $logStmt = $pdo->prepare(
        'SELECT l.movie_id, l.score, l.reason, m.title, m.genre, m.rating, m.popularity
         FROM recommendation_logs l JOIN movies m ON m.id = l.movie_id
         WHERE l.run_id = ? ORDER BY l.score DESC, l.id ASC LIMIT 12'
    );
    $logStmt->execute([(int) $run['id']]);
    $items = [];
    foreach ($logStmt->fetchAll() as $row) {
        $items[] = [
            'id' => (int) $row['movie_id'],
            'title' => $row['title'],
            'genre' => $row['genre'],
            'poster' => '/RwandaFlix/api/media.php?id=' . (int) $row['movie_id'] . '&type=poster',
            'rating' => (float) $row['rating'],
            'popularity' => (int) $row['popularity'],
            'score' => (int) $row['score'],
            'reason' => $row['reason'],
        ];
    }
    apiJson(200, ['recommendations' => $items, 'generatedAt' => $run['generated_at'], 'autoGenerated' => true]);
} catch (Throwable $e) {
    apiHandleError($e, 'recommendations');
}
