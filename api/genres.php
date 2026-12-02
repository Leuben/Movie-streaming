<?php
declare(strict_types=1);

require_once '/var/www/RwandaFlix/backend/src/api_bootstrap.php';
apiHeaders();

try {
    $pdo = apiDb();
    $method = $_SERVER['REQUEST_METHOD'] ?? '';

    if ($method === 'GET') {
        $rows = $pdo->query(
            'SELECT g.id, g.name, g.description,
                    (SELECT COUNT(*) FROM movies m
                      WHERE m.genre = g.name
                        AND m.publication_status = \'published\'
                        AND m.availability = \'available\') AS movie_count
             FROM genres g ORDER BY g.name ASC'
        )->fetchAll();
        apiJson(200, ['genres' => $rows]);
    }

    $admin = apiRequireAdmin($pdo);
    apiVerifyCsrf();
    $in = apiInput();

    if ($method === 'POST') {
        $name = apiString($in['name'] ?? null, 'genre name', 80);
        $description = apiString($in['description'] ?? '', 'description', 255, false);
        $dup = $pdo->prepare('SELECT id FROM genres WHERE LOWER(name) = LOWER(?) LIMIT 1');
        $dup->execute([$name]);
        if ($dup->fetch()) apiJson(409, ['error' => 'That genre already exists']);
        $pdo->prepare('INSERT INTO genres (name, description) VALUES (?, ?)')->execute([$name, $description]);
        $id = (int) $pdo->lastInsertId();
        apiAudit($pdo, (int) $admin['id'], 'genre.create', 'genre', (string) $id, ['name' => $name]);
        apiJson(201, ['success' => true, 'genre' => ['id' => $id, 'name' => $name, 'description' => $description]]);
    }

    if ($method === 'PUT') {
        $id = apiPositiveId($in['id'] ?? null, 'genre id');
        $name = apiString($in['name'] ?? null, 'genre name', 80);
        $description = apiString($in['description'] ?? '', 'description', 255, false);
        $dup = $pdo->prepare('SELECT id FROM genres WHERE LOWER(name) = LOWER(?) AND id <> ? LIMIT 1');
        $dup->execute([$name, $id]);
        if ($dup->fetch()) apiJson(409, ['error' => 'That genre already exists']);
        $pdo->prepare('UPDATE genres SET name = ?, description = ? WHERE id = ?')->execute([$name, $description, $id]);
        apiAudit($pdo, (int) $admin['id'], 'genre.update', 'genre', (string) $id, ['name' => $name]);
        apiJson(200, ['success' => true, 'message' => 'Genre updated']);
    }

    if ($method === 'DELETE') {
        $id = apiPositiveId($in['id'] ?? ($_GET['id'] ?? null), 'genre id');
        $used = $pdo->prepare('SELECT COUNT(*) FROM movies WHERE genre = (SELECT name FROM genres WHERE id = ?)');
        $used->execute([$id]);
        if ((int) $used->fetchColumn() > 0) {
            apiJson(409, ['error' => 'This genre is still used by movies and cannot be deleted']);
        }
        $pdo->prepare('DELETE FROM genres WHERE id = ?')->execute([$id]);
        apiAudit($pdo, (int) $admin['id'], 'genre.delete', 'genre', (string) $id);
        apiJson(200, ['success' => true, 'message' => 'Genre deleted']);
    }

    apiJson(405, ['error' => 'Method not allowed']);
} catch (Throwable $e) {
    apiHandleError($e, 'genres');
}
