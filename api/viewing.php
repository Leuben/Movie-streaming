<?php
declare(strict_types=1);

require_once '/var/www/RwandaFlix/backend/src/movie_api_common.php';
apiHeaders();

try {
    $pdo = apiDb();
    $user = apiRequireUser($pdo);
    $userId = (int) $user['id'];

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
        $stmt = $pdo->prepare(
            'SELECT v.id, v.movie_id, v.viewed_at, v.simulated_duration_seconds, v.device, v.completed,
                    m.title, m.genre, m.poster_file, m.rating
             FROM viewing_history v JOIN movies m ON m.id = v.movie_id
             WHERE v.user_id = ? ORDER BY v.viewed_at DESC LIMIT 200'
        );
        $stmt->execute([$userId]);
        $rows = [];
        foreach ($stmt->fetchAll() as $row) {
            $rows[] = [
                'id' => (int) $row['id'],
                'movieId' => (int) $row['movie_id'],
                'title' => $row['title'],
                'genre' => $row['genre'],
                'poster' => '/RwandaFlix/api/media.php?id=' . (int) $row['movie_id'] . '&type=poster',
                'rating' => (float) $row['rating'],
                'viewedAt' => $row['viewed_at'],
                'simulatedDurationSeconds' => (int) $row['simulated_duration_seconds'],
                'simulated' => true,
                'completed' => (bool) $row['completed'],
            ];
        }
        apiJson(200, ['activity' => $rows]);
    }

    apiMethod('POST');
    apiVerifyCsrf();
    $in = apiInput();
    $movieId = apiPositiveId($in['movieId'] ?? ($in['movie_id'] ?? null), 'movie id');
    $duration = apiInt($in['simulatedDurationSeconds'] ?? 0, 'simulated duration', 0, 14400);
    $completed = !empty($in['completed']) ? 1 : 0;
    $device = apiString($in['device'] ?? 'browser', 'device', 60, false);

    $check = $pdo->prepare('SELECT id FROM movies WHERE id = ? LIMIT 1');
    $check->execute([$movieId]);
    if (!$check->fetch()) apiJson(404, ['error' => 'Movie not found']);

    $pdo->beginTransaction();
    try {
        $pdo->prepare(
            'INSERT INTO viewing_history (user_id, movie_id, simulated_duration_seconds, device, completed)
             VALUES (?, ?, ?, ?, ?)'
        )->execute([$userId, $movieId, $duration, $device, $completed]);
        $pdo->prepare('UPDATE movies SET popularity = popularity + 1 WHERE id = ?')->execute([$movieId]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }

    apiJson(201, [
        'success' => true,
        'message' => 'Viewing activity recorded (simulated duration)',
        'simulated' => true,
        'simulatedDurationSeconds' => $duration,
    ]);
} catch (Throwable $e) {
    apiHandleError($e, 'viewing');
}
