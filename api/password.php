<?php
declare(strict_types=1);

require_once '/var/www/RwandaFlix/backend/src/api_bootstrap.php';
apiHeaders();
apiMethod('POST');
apiVerifyCsrf();

$in = apiInput();
$current = $in['currentPassword'] ?? '';
$new = $in['newPassword'] ?? null;
$confirm = $in['confirmPassword'] ?? null;

try {
    if (!is_string($current) || $current === '') {
        apiJson(422, ['error' => 'Enter your current password']);
    }
    $new = apiPassword($new, 'new password');
    if (!is_string($confirm) || !hash_equals($new, $confirm)) {
        apiJson(422, ['error' => 'New passwords do not match']);
    }

    $pdo = apiDb();
    $user = apiRequireUser($pdo);
    $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([(int) $user['id']]);
    $hash = $stmt->fetchColumn();
    if (!$hash || !password_verify($current, (string) $hash)) {
        apiJson(401, ['error' => 'Current password is incorrect']);
    }
    if (password_verify($new, (string) $hash)) {
        apiJson(422, ['error' => 'Choose a password different from your current one']);
    }

    $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
        ->execute([password_hash($new, PASSWORD_DEFAULT), (int) $user['id']]);
    apiAudit($pdo, (int) $user['id'], 'user.password_change', 'user', (string) $user['id']);
    apiJson(200, ['success' => true, 'message' => 'Password changed successfully']);
} catch (Throwable $e) {
    apiHandleError($e, 'password');
}
