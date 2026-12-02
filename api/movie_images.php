<?php
declare(strict_types=1);

require_once '/var/www/RwandaFlix/backend/src/api_bootstrap.php';
apiHeaders();

try {
    $pdo = apiDb();
    $admin = apiRequireAdmin($pdo);
    $method = $_SERVER['REQUEST_METHOD'] ?? '';

    if ($method === 'POST') {
        apiVerifyCsrf();
        $movieId = apiPositiveId($_POST['movie_id'] ?? null, 'movie id');
        $check = $pdo->prepare('SELECT id FROM movies WHERE id = ? LIMIT 1');
        $check->execute([$movieId]);
        if (!$check->fetch()) apiJson(404, ['error' => 'Movie not found']);

        $files = $_FILES['thumbnails'] ?? null;
        if (!is_array($files) || !isset($files['name'])) {
            apiJson(422, ['error' => 'Select at least one thumbnail']);
        }
        $names = is_array($files['name']) ? $files['name'] : [$files['name']];
        if (count($names) > 10) apiJson(422, ['error' => 'Upload at most 10 thumbnails at once']);

        $stored = [];
        $pdo->beginTransaction();
        try {
            foreach ($names as $index => $originalName) {
                $single = [
                    'name' => $names[$index],
                    'error' => is_array($files['error']) ? $files['error'][$index] : ($files['error'] ?? UPLOAD_ERR_OK),
                    'size' => is_array($files['size']) ? $files['size'][$index] : ($files['size'] ?? 0),
                    'tmp_name' => is_array($files['tmp_name']) ? $files['tmp_name'][$index] : ($files['tmp_name'] ?? ''),
                ];
                if (($single['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
                $name = apiStoreImage($single, 'images', true, 5 * 1024 * 1024);
                $stmt = $pdo->prepare(
                    'INSERT INTO movie_images (movie_id, kind, file_name, mime, size_bytes, sort_order)
                     VALUES (?, \'thumbnail\', ?, ?, ?, ?)'
                );
                $stmt->execute([
                    $movieId,
                    $name,
                    mime_content_type(apiStorageDir('images') . '/' . $name) ?: 'image/jpeg',
                    (int) $single['size'],
                    $index + 1,
                ]);
                $stored[] = [
                    'id' => (int) $pdo->lastInsertId(),
                    'url' => apiImageUrl($name, 'images'),
                ];
            }
            apiAudit($pdo, (int) $admin['id'], 'movie.image_upload', 'movie', (string) $movieId, ['count' => count($stored)]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            foreach ($stored as $item) {
                // Filename is embedded in the URL; remove only validated names.
                preg_match('/file=([^&]+)/', $item['url'], $m);
                if (isset($m[1])) apiRemoveStorage(urldecode($m[1]), 'images');
            }
            throw $e;
        }
        apiJson(201, ['success' => true, 'images' => $stored, 'message' => count($stored) . ' thumbnail(s) uploaded']);
    }

    apiMethod('DELETE');
    apiVerifyCsrf();
    $in = apiInput();
    $id = apiPositiveId($in['id'] ?? ($_GET['id'] ?? null), 'image id');
    $stmt = $pdo->prepare('SELECT file_name, movie_id FROM movie_images WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $image = $stmt->fetch();
    if (!$image) apiJson(404, ['error' => 'Image not found']);
    $pdo->prepare('DELETE FROM movie_images WHERE id = ?')->execute([$id]);
    apiRemoveStorage($image['file_name'], 'images');
    apiAudit($pdo, (int) $admin['id'], 'movie.image_delete', 'movie', (string) $image['movie_id'], ['image_id' => $id]);
    apiJson(200, ['success' => true, 'message' => 'Thumbnail deleted']);
} catch (ApiUploadException $e) {
    apiJson($e->getCode() ?: 422, ['error' => $e->getMessage()]);
} catch (Throwable $e) {
    apiHandleError($e, 'movie images');
}
