<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) {
    http_response_code(415);
    echo json_encode(['error' => 'Content-Type must be application/json']);
    exit;
}

$raw = file_get_contents('php://input');

if ($raw === false || strlen($raw) > 4096) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid request']);
    exit;
}

$data = json_decode($raw, true);

if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid JSON']);
    exit;
}

$email = $data['email'] ?? '';
$password = $data['password'] ?? '';

if (
    !is_string($email) ||
    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    !is_string($password) ||
    $password === ''
) {
    http_response_code(400);
    echo json_encode(['error' => 'Valid email and password are required']);
    exit;
}

try {
    require_once '/var/www/RwandaFlix/backend/config/database.php';

    $pdo = getDatabaseConnection();

    $stmt = $pdo->prepare(
        'SELECT id, name, email, password_hash, role
         FROM users
         WHERE email = ?
         LIMIT 1'
    );

    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        http_response_code(401);
        echo json_encode(['error' => 'Invalid email or password']);
        exit;
    }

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
        throw new RuntimeException('Session could not be started');
    }

    if (!session_regenerate_id(true)) {
        throw new RuntimeException('Session could not be renewed');
    }

    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['role'] = $user['role'];

    echo json_encode([
        'status' => 'success',
        'message' => 'Login successful',
        'user' => [
            'id' => (int) $user['id'],
            'name' => $user['name'],
            'email' => $user['email'],
            'role' => $user['role']
        ]
    ]);

} catch (Throwable $error) {
    error_log('RwandaFlix login: ' . $error->getMessage());

    http_response_code(500);
    echo json_encode(['error' => 'Internal server error']);
}
