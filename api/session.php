<?php
declare(strict_types=1);

require_once '/var/www/RwandaFlix/backend/src/api_bootstrap.php';
apiHeaders();
apiMethod('GET');

try {
    $pdo = apiDb();
    apiStartSession();
    if (empty($_SESSION['user_id'])) {
        apiJson(200, ['authenticated' => false]);
    }
    $stmt = $pdo->prepare(
        'SELECT id, name, username, email, role, status FROM users WHERE id = ? LIMIT 1'
    );
    $stmt->execute([(int) $_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user || ($user['status'] ?? 'active') !== 'active') {
        $_SESSION = [];
        session_destroy();
        apiJson(200, ['authenticated' => false]);
    }
    apiJson(200, [
        'authenticated' => true,
        'user' => [
            'id' => (int) $user['id'],
            'name' => $user['name'],
            'username' => $user['username'],
            'email' => $user['email'],
            'role' => $user['role'],
            'status' => $user['status'],
        ],
    ]);
} catch (Throwable $e) {
    apiHandleError($e, 'session');
}
