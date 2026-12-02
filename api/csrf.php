<?php
declare(strict_types=1);

require_once '/var/www/RwandaFlix/backend/src/api_bootstrap.php';
apiHeaders();
apiMethod('GET');

try {
    $pdo = apiDb();
    apiRequireUser($pdo);
    apiJson(200, ['csrfToken' => apiCsrfToken()]);
} catch (Throwable $e) {
    apiHandleError($e, 'csrf');
}
