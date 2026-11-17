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


$expectedOrigin = (
    (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        ? 'https://'
        : 'http://'
) . ($_SERVER['HTTP_HOST'] ?? '');

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';

if ($origin !== '' && !hash_equals($expectedOrigin, $origin)) {
    http_response_code(403);
    echo json_encode(['error' => 'Cross-origin request rejected']);
    exit;
}

$fetchSite = strtolower($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '');

if ($fetchSite !== '' && !in_array(
    $fetchSite,
    ['same-origin', 'none'],
    true
)) {
    http_response_code(403);
    echo json_encode(['error' => 'Cross-site request rejected']);
    exit;
}

if ($origin === '' && $fetchSite === '') {
    http_response_code(403);
    echo json_encode(['error' => 'Request origin could not be verified']);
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
    http_response_code(500);
    echo json_encode(['error' => 'Session unavailable']);
    exit;
}

$_SESSION = [];

session_destroy();

setcookie('RWANDAFLIXSESSID', '', [
    'expires' => time() - 3600,
    'path' => '/RwandaFlix/',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'httponly' => true,
    'samesite' => 'Lax'
]);

echo json_encode([
    'status' => 'success',
    'message' => 'Logged out successfully'
]);
