<?php
declare(strict_types=1);

require_once '/var/www/RwandaFlix/backend/src/api_bootstrap.php';
apiHeaders();
apiMethod('POST');

$in = apiInput();

try {
    $username = apiString($in['username'] ?? null, 'username', 50);
    if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/D', $username)) {
        apiJson(422, ['error' => 'Username must be 3–50 characters: letters, numbers, dot, dash or underscore']);
    }
    $name = apiString($in['name'] ?? null, 'full name', 100);
    $email = apiEmail($in['email'] ?? null);
    $password = apiPassword($in['password'] ?? null);
    $confirm = $in['confirmPassword'] ?? ($in['confirm_password'] ?? null);
    if (!is_string($confirm) || !hash_equals($password, $confirm)) {
        apiJson(422, ['error' => 'Passwords do not match']);
    }

    $pdo = apiDb();
    $check = $pdo->prepare('SELECT id FROM users WHERE email = ? OR username = ? LIMIT 1');
    $check->execute([$email, $username]);
    if ($check->fetch()) {
        apiJson(409, ['error' => 'An account with that email or username already exists']);
    }

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO users (username, name, email, password_hash, role, status)
             VALUES (?, ?, ?, ?, \'user\', \'active\')'
        );
        $stmt->execute([$username, $name, $email, password_hash($password, PASSWORD_DEFAULT)]);
        $id = (int) $pdo->lastInsertId();

        $pdo->prepare('INSERT INTO user_preferences (user_id, favourite_genres) VALUES (?, NULL)')
            ->execute([$id]);

        apiAudit($pdo, $id, 'user.register', 'user', (string) $id, ['username' => $username]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }

    // Registration signs the user in immediately with a fresh session id.
    apiStartSession();
    session_regenerate_id(true);
    $_SESSION['user_id'] = $id;
    $_SESSION['role'] = 'user';

    apiJson(201, [
        'status' => 'success',
        'message' => 'Account created successfully',
        'user' => ['id' => $id, 'username' => $username, 'name' => $name, 'email' => $email, 'role' => 'user'],
    ]);
} catch (ApiUploadException $e) {
    apiJson($e->getCode() ?: 422, ['error' => $e->getMessage()]);
} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        apiJson(409, ['error' => 'An account with that email or username already exists']);
    }
    apiHandleError($e, 'register');
} catch (Throwable $e) {
    apiHandleError($e, 'register');
}
