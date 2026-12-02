<?php
declare(strict_types=1);

require_once '/var/www/RwandaFlix/backend/src/api_bootstrap.php';

if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    apiJson(405, ['error' => 'Method not allowed']);
}

$name = $_GET['user'] ?? '';
if (!is_string($name) || !preg_match('/^[a-f0-9]{40}\.(?:jpg|jpeg|png|webp)$/D', $name)) {
    apiJson(404, ['error' => 'Photo not found']);
}
$path = apiStorageDir('profiles') . '/' . $name;
if (!is_file($path) || !is_readable($path)) {
    apiJson(404, ['error' => 'Photo not found']);
}
$mime = [
    'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp',
][strtolower(pathinfo($name, PATHINFO_EXTENSION))];

header('Content-Type: ' . $mime);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=300');
header('Content-Length: ' . filesize($path));
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'HEAD') exit;
readfile($path);
exit;
