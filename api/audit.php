<?php
declare(strict_types=1);

require_once '/var/www/RwandaFlix/backend/src/api_bootstrap.php';
apiHeaders();
apiMethod('GET');

try {
    $pdo = apiDb();
    apiRequireAdmin($pdo);
    [$page, $limit] = apiPagination($_GET, 20, 50);
    $offset = ($page - 1) * $limit;
    $where = '1=1';
    $params = [];
    $action = trim((string) ($_GET['action'] ?? ''));
    if ($action !== '') {
        $where .= ' AND a.action LIKE ?';
        $params[] = '%' . mb_substr($action, 0, 100) . '%';
    }
    $search = trim((string) ($_GET['q'] ?? ''));
    if ($search !== '') {
        $where .= ' AND (a.entity_type LIKE ? OR a.entity_id LIKE ? OR u.name LIKE ?)';
        $like = '%' . mb_substr($search, 0, 100) . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }
    $base = "FROM audit_trail a LEFT JOIN users u ON u.id = a.actor_id WHERE $where";
    $count = $pdo->prepare("SELECT COUNT(*) $base");
    $count->execute($params);
    $total = (int) $count->fetchColumn();
    $stmt = $pdo->prepare(
        "SELECT a.id, a.action, a.entity_type, a.entity_id, a.details, a.ip, a.created_at,\n               u.name AS actor_name, u.email AS actor_email\n         $base ORDER BY a.created_at DESC, a.id DESC LIMIT $limit OFFSET $offset"
    );
    $stmt->execute($params);
    apiJson(200, [
        'entries' => $stmt->fetchAll(),
        'total' => $total,
        'page' => $page,
        'pages' => (int) ceil($total / $limit),
    ]);
} catch (Throwable $e) {
    apiHandleError($e, 'audit');
}
