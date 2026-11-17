<?php
declare(strict_types=1);

require_once '/var/www/RwandaFlix/backend/src/movie_api_common.php';
apiHeaders();
apiMethod('GET');

try {
    $pdo = getDatabaseConnection();
    apiRequireAdmin($pdo);
    if (!isset($_SESSION['rwandaflix_admin_csrf'])) {
        $_SESSION['rwandaflix_admin_csrf'] = bin2hex(random_bytes(32));
    }
    apiJson(200, ['csrfToken' => $_SESSION['rwandaflix_admin_csrf']]);
} catch (Throwable $e) {
    error_log('RwandaFlix admin CSRF: ' . $e->getMessage());
    apiJson(500, ['error' => 'Unable to prepare admin request']);
}
