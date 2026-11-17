<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');

session_name('RWANDAFLIXSESSID');

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/RwandaFlix/',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'httponly' => true,
    'samesite' => 'Lax'
]);

if (!session_start()) {
    http_response_code(500);
    echo json_encode(['error' => 'Session unavailable']);
    exit;
}

if (empty($_SESSION['user_id'])) {
    echo json_encode(['authenticated' => false]);
    exit;
}

try {
    require_once '/var/www/RwandaFlix/backend/config/database.php';

    $pdo = getDatabaseConnection();

    $stmt = $pdo->prepare(
        'SELECT id, name, email, role FROM users WHERE id = ? LIMIT 1'
    );

    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();

    if (!$user) {
        $_SESSION = [];
        session_destroy();

        echo json_encode(['authenticated' => false]);
        exit;
    }

    echo json_encode([
        'authenticated' => true,
        'user' => [
            'id' => (int) $user['id'],
            'name' => $user['name'],
            'email' => $user['email'],
            'role' => $user['role']
        ]
    ]);

} catch (Throwable $error) {
    error_log('RwandaFlix session: ' . $error->getMessage());

    http_response_code(500);
    echo json_encode(['error' => 'Internal server error']);
}
