<?php
declare(strict_types=1);

require_once '/var/www/RwandaFlix/backend/src/api_bootstrap.php';
apiHeaders();

try {
    $pdo = apiDb();
    $user = apiRequireUser($pdo);
    apiMethod('PUT');
    apiVerifyCsrf();
    $in = apiInput();

    $genres = apiStringList($in['favouriteGenres'] ?? [], 'favourite genres', 10, 80);
    if ($genres) {
        $placeholders = implode(',', array_fill(0, count($genres), '?'));
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM genres WHERE name IN ($placeholders)");
        $stmt->execute($genres);
        if ((int) $stmt->fetchColumn() !== count($genres)) {
            apiJson(422, ['error' => 'One or more selected genres do not exist']);
        }
    }

    $pdo->prepare(
        'INSERT INTO user_preferences (user_id, favourite_genres) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE favourite_genres = VALUES(favourite_genres)'
    )->execute([(int) $user['id'], json_encode($genres)]);
    apiAudit($pdo, (int) $user['id'], 'preferences.update', 'user', (string) $user['id'], ['genres' => $genres]);

    apiJson(200, ['success' => true, 'favouriteGenres' => $genres]);
} catch (Throwable $e) {
    apiHandleError($e, 'preferences');
}
