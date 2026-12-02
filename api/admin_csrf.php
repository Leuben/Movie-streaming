<?php
declare(strict_types=1);

/** Backwards-compatible alias of csrf.php for the original admin workflow. */
require_once '/var/www/RwandaFlix/backend/src/api_bootstrap.php';
apiHeaders();
apiMethod('GET');

try {
    apiRequireAdmin(apiDb());
    apiJson(200, ['csrfToken' => apiCsrfToken()]);
} catch (Throwable $e) {
    apiHandleError($e, 'admin csrf');
}
