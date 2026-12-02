<?php
declare(strict_types=1);

require_once '/var/www/RwandaFlix/backend/src/api_bootstrap.php';
require_once '/var/www/RwandaFlix/backend/src/subscription_integrity.php';
apiHeaders();

try {
    $pdo = apiDb();
    $admin = apiRequireAdmin($pdo);
    $method = $_SERVER['REQUEST_METHOD'] ?? '';

    if ($method === 'GET') {
        $activeSubscriptionCondition = rfActiveSubscriptionSql('s');
        $rows = $pdo->query(
            "SELECT u.id, u.name, u.username, u.email, u.role, u.status, u.last_login_at, u.created_at,
                    (SELECT COUNT(*) FROM subscriptions s WHERE s.user_id = u.id AND {$activeSubscriptionCondition}) AS active_subscriptions,
                    (SELECT COUNT(*) FROM viewing_history v WHERE v.user_id = u.id) AS views
             FROM users u ORDER BY u.created_at DESC, u.id DESC LIMIT 500"
        )->fetchAll();
        apiJson(200, ['users' => $rows]);
    }

    apiMethod('PUT');
    apiVerifyCsrf();
    $in = apiInput();
    $id = apiPositiveId($in['id'] ?? null, 'user id');
    if ($id === (int) $admin['id']) apiJson(409, ['error' => 'You cannot change your own administrator account here']);

    $check = $pdo->prepare('SELECT id, role FROM users WHERE id = ? LIMIT 1');
    $check->execute([$id]);
    if (!$check->fetch()) apiJson(404, ['error' => 'User not found']);

    $updates = [];
    $params = [];
    if (isset($in['role'])) {
        $updates[] = 'role = ?';
        $params[] = apiEnum($in['role'], ['user', 'admin'], 'role');
    }
    if (isset($in['status'])) {
        $updates[] = 'status = ?';
        $params[] = apiEnum($in['status'], ['active', 'suspended'], 'status');
    }
    if (!$updates) apiJson(422, ['error' => 'No changes submitted']);
    $params[] = $id;
    $pdo->prepare('UPDATE users SET ' . implode(', ', $updates) . ' WHERE id = ?')->execute($params);
    apiAudit($pdo, (int) $admin['id'], 'user.update', 'user', (string) $id, $in);
    apiJson(200, ['success' => true, 'message' => 'User account updated']);
} catch (Throwable $e) {
    apiHandleError($e, 'admin users');
}
