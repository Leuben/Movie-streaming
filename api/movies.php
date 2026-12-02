<?php
declare(strict_types=1);

/**
 * Public movie catalogue. All records come from MySQL; only published,
 * available movies are exposed unless an authenticated admin requests scope=all.
 */
require_once '/var/www/RwandaFlix/backend/src/movie_api_common.php';
apiHeaders();
apiMethod('GET');

try {
    $pdo = apiDb();
    $all = ($_GET['scope'] ?? '') === 'all' && apiRequireUser($pdo)['role'] === 'admin';
    $where = $all ? '1=1' : "m.publication_status = 'published' AND m.availability = 'available'";
    $params = [];

    $q = trim((string) ($_GET['q'] ?? ''));
    if ($q !== '' && mb_strlen($q) <= 200) {
        $where .= ' AND (m.title LIKE ? OR m.description LIKE ?)';
        $like = '%' . $q . '%';
        $params[] = $like;
        $params[] = $like;
    }
    $genre = trim((string) ($_GET['genre'] ?? ''));
    if ($genre !== '' && $genre !== 'All' && mb_strlen($genre) <= 80) {
        $where .= ' AND m.genre = ?';
        $params[] = $genre;
    }
    $minRating = $_GET['minRating'] ?? null;
    if ($minRating !== null && $minRating !== '') {
        $where .= ' AND m.rating >= ?';
        $params[] = apiFloat($minRating, 'minimum rating', 0, 10);
    }
    $maxRating = $_GET['maxRating'] ?? null;
    if ($maxRating !== null && $maxRating !== '') {
        $where .= ' AND m.rating <= ?';
        $params[] = apiFloat($maxRating, 'maximum rating', 0, 10);
    }
    $year = $_GET['year'] ?? null;
    if ($year !== null && $year !== '' && $year !== 'All') {
        $where .= ' AND YEAR(m.release_date) = ?';
        $params[] = apiInt($year, 'release year', 1900, 2100);
    }
    $availability = $_GET['availability'] ?? null;
    if ($availability !== null && $availability !== '' && $availability !== 'All' && $all) {
        $where .= ' AND m.availability = ?';
        $params[] = apiEnum($availability, ['available', 'unavailable'], 'availability');
    }

    $sortMap = [
        'title' => 'm.title ASC',
        'releaseDate' => 'm.release_date DESC',
        'rating' => 'm.rating DESC',
        'popularity' => 'm.popularity DESC, m.rating DESC',
        'newest' => 'm.created_at DESC, m.id DESC',
    ];
    $sort = (string) ($_GET['sort'] ?? 'popularity');
    $orderBy = $sortMap[$sort] ?? $sortMap['popularity'];
    if (($_GET['order'] ?? '') === 'asc') {
        $orderBy = str_replace(' DESC', ' ASC', $orderBy);
    }

    [$page, $limit] = apiPagination($_GET, 12, 48);
    $offset = ($page - 1) * $limit;

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM movies m WHERE $where");
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();

    $stmt = $pdo->prepare(
        "SELECT m.* FROM movies m WHERE $where ORDER BY $orderBy LIMIT $limit OFFSET $offset"
    );
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    apiJson(200, [
        'movies' => array_map('apiMovieArray', $rows),
        'total' => $total,
        'page' => $page,
        'limit' => $limit,
        'pages' => (int) ceil($total / $limit),
    ]);
} catch (Throwable $e) {
    apiHandleError($e, 'movies');
}
