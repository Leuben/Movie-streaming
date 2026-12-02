<?php
declare(strict_types=1);

require_once '/var/www/RwandaFlix/backend/src/api_bootstrap.php';
apiHeaders();
apiMethod('POST');
apiVerifyCsrf();

apiStartSession();
$cookieName = session_name();
$cookie = session_get_cookie_params();
$_SESSION = [];
session_destroy();

setcookie($cookieName, '', [
    'expires' => time() - 3600,
    'path' => $cookie['path'] ?: '/RwandaFlix/',
    'domain' => $cookie['domain'],
    'secure' => (bool) $cookie['secure'],
    'httponly' => (bool) $cookie['httponly'],
    'samesite' => $cookie['samesite'] ?: 'Lax',
]);

apiJson(200, ['status' => 'success', 'message' => 'Logged out successfully']);
