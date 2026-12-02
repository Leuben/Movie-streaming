<?php
declare(strict_types=1);

require_once '/var/www/RwandaFlix/backend/src/api_bootstrap.php';
apiHeaders();
apiMethod('POST');

$in = apiInput();
$email = $in['email'] ?? null;
$password = $in['password'] ?? null;

try {
    if (!is_string($email) || filter_var($email, FILTER_VALIDATE_EMAIL) === false
        || !is_string($password) || $password === '' || strlen($password) > 200) {
        apiJson(400, ['error' => 'Valid email and password are required']);
    }

    $pdo = apiDb();
    $stmt = $pdo->prepare(
        'SELECT id, name, username, email, password_hash, role, status FROM users WHERE email = ? LIMIT 1'
    );
    $stmt->execute([strtolower(trim($email))]);
    $user = $stmt->fetch();

    // Same response for unknown email and wrong password: no user enumeration.
    if (!$user || !password_verify($password, (string) $user['password_hash'])) {
        apiJson(401, ['error' => 'Invalid email or password']);
    }
    if (($user['status'] ?? 'active') !== 'active') {
        apiJson(403, ['error' => 'This account is suspended. Contact an administrator.']);
    }

    apiStartSession();
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['role'] = $user['role'];
    $_SESSION['last_activity'] = time();

    $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([(int) $user['id']]);
    apiAudit($pdo, (int) $user['id'], 'user.login', 'user', (string) $user['id']);

    apiJson(200, [
        'status' => 'success',
        'message' => 'Login successful',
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
    apiHandleError($e, 'login');
}
