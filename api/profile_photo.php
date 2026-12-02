<?php
declare(strict_types=1);

require_once '/var/www/RwandaFlix/backend/src/api_bootstrap.php';
apiHeaders();
apiMethod('POST');
apiVerifyCsrf();

try {
    $pdo = apiDb();
    $user = apiRequireUser($pdo);
    $stored = apiStoreImage($_FILES['photo'] ?? null, 'profiles', true, 5 * 1024 * 1024);

    $stmt = $pdo->prepare('SELECT photo_file FROM user_profiles WHERE user_id = ? LIMIT 1');
    $stmt->execute([(int) $user['id']]);
    $old = $stmt->fetchColumn();

    $pdo->prepare(
        'INSERT INTO user_profiles (user_id, photo_file, photo_mime, photo_size)
         VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE photo_file = VALUES(photo_file),
                                photo_mime = VALUES(photo_mime),
                                photo_size = VALUES(photo_size)'
    )->execute([
        (int) $user['id'],
        $stored,
        mime_content_type(apiStorageDir('profiles') . '/' . $stored) ?: 'image/jpeg',
        (int) ($_FILES['photo']['size'] ?? 0),
    ]);

    if ($old) apiRemoveStorage((string) $old, 'profiles');
    apiAudit($pdo, (int) $user['id'], 'profile.photo_upload', 'user', (string) $user['id']);

    apiJson(200, [
        'success' => true,
        'message' => 'Profile photo uploaded',
        'photoUrl' => apiImageUrl($stored, 'profiles'),
    ]);
} catch (ApiUploadException $e) {
    apiJson($e->getCode() ?: 422, ['error' => $e->getMessage()]);
} catch (Throwable $e) {
    apiHandleError($e, 'profile_photo');
}
