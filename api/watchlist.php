<?php
declare(strict_types=1);

require_once '/var/www/RwandaFlix/backend/src/movie_api_common.php';
apiHeaders();

try {
    $pdo = apiDb();
    $user = apiRequireUser($pdo);
    $userId = (int) $user['id'];
    $method = $_SERVER['REQUEST_METHOD'] ?? '';

    $ensureList = static function (PDO $pdo, int $userId): int {
        $pdo->prepare('INSERT IGNORE INTO watchlists (user_id) VALUES (?)')->execute([$userId]);
        $stmt = $pdo->prepare('SELECT id FROM watchlists WHERE user_id = ? LIMIT 1');
        $stmt->execute([$userId]);
        return (int) $stmt->fetchColumn();
    };

    if ($method === 'GET') {
        $listId = $ensureList($pdo, $userId);
        $where = 'wi.watchlist_id = ?';
        $params = [$listId];
        $genre = trim((string) ($_GET['genre'] ?? ''));
        if ($genre !== '' && $genre !== 'All') {
            $where .= ' AND m.genre = ?';
            $params[] = $genre;
        }
        $minRating = $_GET['minRating'] ?? null;
        if ($minRating !== null && $minRating !== '') {
            $where .= ' AND m.rating >= ?';
            $params[] = apiFloat($minRating, 'minimum rating', 0, 10);
        }
        $from = $_GET['fromDate'] ?? null;
        if ($from) {
            $where .= ' AND m.release_date >= ?';
            $params[] = apiDate($from, 'from date', true);
        }
        $to = $_GET['toDate'] ?? null;
        if ($to) {
            $where .= ' AND m.release_date <= ?';
            $params[] = apiDate($to, 'to date', true);
        }
        $stmt = $pdo->prepare(
            "SELECT m.*, wi.added_at FROM watchlist_items wi
             JOIN movies m ON m.id = wi.movie_id
             WHERE $where ORDER BY wi.added_at DESC, m.id DESC"
        );
        $stmt->execute($params);
        $items = [];
        foreach ($stmt->fetchAll() as $row) {
            $movie = apiMovieArray($row);
            $movie['addedAt'] = $row['added_at'];
            $items[] = $movie;
        }
        apiJson(200, ['watchlist' => $items, 'count' => count($items)]);
    }

    apiVerifyCsrf();
    $in = apiInput();
    $movieId = apiPositiveId($in['movieId'] ?? ($in['movie_id'] ?? null), 'movie id');
    $check = $pdo->prepare('SELECT availability, publication_status FROM movies WHERE id = ? LIMIT 1');
    $check->execute([$movieId]);
    $movie = $check->fetch();
    if (!$movie) apiJson(404, ['error' => 'Movie not found']);

    $listId = $ensureList($pdo, $userId);

    if ($method === 'POST') {
        if ($movie['availability'] !== 'available' || $movie['publication_status'] === 'archived') {
            apiJson(409, ['error' => 'This movie is currently unavailable']);
        }
        $stmt = $pdo->prepare('INSERT IGNORE INTO watchlist_items (watchlist_id, movie_id) VALUES (?, ?)');
        $stmt->execute([$listId, $movieId]);
        $added = $stmt->rowCount() > 0;
        if ($added) {
            $pdo->prepare('UPDATE movies SET popularity = popularity + 2 WHERE id = ?')->execute([$movieId]);
            apiAudit($pdo, $userId, 'watchlist.add', 'movie', (string) $movieId);
        }
        apiJson($added ? 201 : 200, [
            'success' => true,
            'added' => $added,
            'message' => $added ? 'Added to your watchlist' : 'Movie is already in your watchlist',
        ]);
    }

    if ($method === 'DELETE') {
        $stmt = $pdo->prepare('DELETE FROM watchlist_items WHERE watchlist_id = ? AND movie_id = ?');
        $stmt->execute([$listId, $movieId]);
        apiAudit($pdo, $userId, 'watchlist.remove', 'movie', (string) $movieId);
        apiJson(200, ['success' => true, 'message' => 'Removed from your watchlist']);
    }

    apiJson(405, ['error' => 'Method not allowed']);
} catch (Throwable $e) {
    apiHandleError($e, 'watchlist');
}
