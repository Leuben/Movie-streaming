<?php
declare(strict_types=1);

require_once '/var/www/RwandaFlix/backend/src/api_bootstrap.php';
apiHeaders();

try {
    $pdo = apiDb();
    $method = $_SERVER['REQUEST_METHOD'] ?? '';

    if ($method === 'GET') {
        $search = trim((string) ($_GET['q'] ?? ''));
        if ($search !== '' && mb_strlen($search) > 100) apiJson(422, ['error' => 'Search query is too long']);
        $sql = 'SELECT a.id, a.name, a.bio, a.photo_file,
                       (SELECT COUNT(*) FROM movie_cast c WHERE c.actor_id = a.id) AS movie_count
                FROM actors a';
        $params = [];
        if ($search !== '') {
            $sql .= ' WHERE a.name LIKE ?';
            $params[] = '%' . $search . '%';
        }
        $sql .= ' ORDER BY a.name ASC LIMIT 200';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $row['photoUrl'] = apiImageUrl($row['photo_file'] ?? null, 'profiles');
            unset($row['photo_file']);
        }
        apiJson(200, ['actors' => $rows]);
    }

    $admin = apiRequireAdmin($pdo);
    apiVerifyCsrf();
    $in = apiInput();
    // PHP populates $_FILES for multipart POSTs, but not multipart PUT bodies.
    // Restrict this method override to an authenticated, CSRF-protected update.
    if ($method === 'POST' && isset($in['_method'])) {
        if ($in['_method'] !== 'PUT') apiJson(400, ['error' => 'Unsupported method override']);
        $method = 'PUT';
    }

    if ($method === 'POST') {
        $name = apiString($in['name'] ?? null, 'actor name', 120);
        $bio = apiString($in['bio'] ?? '', 'biography', 2000, false);
        $photo = apiStoreImage($_FILES['photo'] ?? null, 'profiles', false, 5 * 1024 * 1024);
        $dup = $pdo->prepare('SELECT id FROM actors WHERE LOWER(name) = LOWER(?) LIMIT 1');
        $dup->execute([$name]);
        if ($dup->fetch()) {
            if ($photo) apiRemoveStorage($photo, 'profiles');
            apiJson(409, ['error' => 'That actor already exists']);
        }
        $pdo->prepare('INSERT INTO actors (name, bio, photo_file) VALUES (?, ?, ?)')
            ->execute([$name, $bio, $photo]);
        $id = (int) $pdo->lastInsertId();
        apiAudit($pdo, (int) $admin['id'], 'actor.create', 'actor', (string) $id, ['name' => $name]);
        apiJson(201, ['success' => true, 'actor' => ['id' => $id, 'name' => $name, 'bio' => $bio]]);
    }

    if ($method === 'PUT') {
        $id = apiPositiveId($in['id'] ?? null, 'actor id');
        $name = apiString($in['name'] ?? null, 'actor name', 120);
        $bio = apiString($in['bio'] ?? '', 'biography', 2000, false);
        $photo = apiStoreImage($_FILES['photo'] ?? null, 'profiles', false, 5 * 1024 * 1024);
        $stmt = $pdo->prepare('SELECT photo_file FROM actors WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $old = $stmt->fetchColumn();
        if (!$old) apiJson(404, ['error' => 'Actor not found']);
        $pdo->prepare('UPDATE actors SET name = ?, bio = ?, photo_file = ? WHERE id = ?')
            ->execute([$name, $bio, $photo ?? (string) $old, $id]);
        if ($photo) apiRemoveStorage((string) $old, 'profiles');
        apiAudit($pdo, (int) $admin['id'], 'actor.update', 'actor', (string) $id, ['name' => $name]);
        apiJson(200, ['success' => true, 'message' => 'Actor updated']);
    }

    if ($method === 'DELETE') {
        $id = apiPositiveId($in['id'] ?? ($_GET['id'] ?? null), 'actor id');
        $pdo->prepare('DELETE FROM actors WHERE id = ?')->execute([$id]);
        apiAudit($pdo, (int) $admin['id'], 'actor.delete', 'actor', (string) $id);
        apiJson(200, ['success' => true, 'message' => 'Actor deleted']);
    }

    apiJson(405, ['error' => 'Method not allowed']);
} catch (ApiUploadException $e) {
    apiJson($e->getCode() ?: 422, ['error' => $e->getMessage()]);
} catch (PDOException $e) {
    if ($e->getCode() === '23000') apiJson(409, ['error' => 'That actor name already exists']);
    apiHandleError($e, 'actors');
} catch (Throwable $e) {
    apiHandleError($e, 'actors');
}
