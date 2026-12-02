<?php
declare(strict_types=1);

/**
 * Admin movie CRUD. Mutations require a DB-confirmed admin role and CSRF token.
 * Deletion is a soft archive: rows and uploaded media are never destroyed.
 */
require_once '/var/www/RwandaFlix/backend/src/movie_api_common.php';
apiHeaders();

try {
    $pdo = apiDb();
    $admin = apiRequireAdmin($pdo);
    $method = $_SERVER['REQUEST_METHOD'] ?? '';

    if ($method === 'GET') {
        $rows = $pdo->query(
            'SELECT m.*,
                    (SELECT COUNT(*) FROM viewing_history v WHERE v.movie_id = m.id) AS view_count,
                    (SELECT COUNT(*) FROM watchlist_items wi WHERE wi.movie_id = m.id) AS watchlist_count
             FROM movies m ORDER BY m.created_at DESC, m.id DESC'
        )->fetchAll();
        apiJson(200, ['movies' => array_map(static function (array $row): array {
            $movie = apiMovieArray($row);
            $movie['viewCount'] = (int) $row['view_count'];
            $movie['watchlistCount'] = (int) $row['watchlist_count'];
            $movie['archivedAt'] = $row['archived_at'] ?? null;
            $movie['posterFile'] = $row['poster_file'] ?? null;
            $movie['movieFile'] = $row['movie_file'] ?? null;
            return $movie;
        }, $rows)]);
    }

    apiVerifyCsrf();
    $in = apiInput();
    $action = apiEnum($in['action'] ?? '', ['create', 'update', 'archive', 'restore', 'status'], 'action');

    if ($action === 'create' || $action === 'update') {
        $id = $action === 'update' ? apiPositiveId($in['id'] ?? null, 'movie id') : 0;
        $title = apiString($in['title'] ?? null, 'title', 200);
        $genre = apiString($in['genre'] ?? null, 'genre', 80);
        $description = apiString($in['description'] ?? '', 'description', 10000, false);
        $rating = apiFloat($in['rating'] ?? 0, 'rating', 0, 10);
        $releaseDate = apiDate($in['releaseDate'] ?? null, 'release date', false);
        $runtime = isset($in['runtimeMinutes']) && $in['runtimeMinutes'] !== ''
            ? apiInt($in['runtimeMinutes'], 'runtime', 1, 1000) : null;
        $language = apiString($in['language'] ?? 'English', 'language', 60, false) ?: 'English';
        $trailer = apiYoutubeUrl(apiString($in['trailerUrl'] ?? '', 'trailer URL', 500, false));
        $featured = !empty($in['isFeatured']) || ($in['isFeatured'] ?? '') === '1' ? 1 : 0;
        $publication = apiEnum($in['publicationStatus'] ?? 'published', ['draft', 'published', 'archived'], 'publication status');
        $availability = apiEnum($in['availability'] ?? 'available', ['available', 'unavailable'], 'availability');
        $castIds = apiStringList($in['actorIds'] ?? [], 'cast', 20, 20);
        $castRoles = apiStringList($in['actorRoles'] ?? [], 'cast roles', 20, 120);

        $genreExists = $pdo->prepare('SELECT id FROM genres WHERE name = ? LIMIT 1');
        $genreExists->execute([$genre]);
        if (!$genreExists->fetch()) {
            $pdo->prepare('INSERT INTO genres (name, description) VALUES (?, ?)')
                ->execute([$genre, 'Created from movie administration']);
        }

        $old = null;
        if ($id) {
            $check = $pdo->prepare('SELECT * FROM movies WHERE id = ? LIMIT 1');
            $check->execute([$id]);
            $old = $check->fetch();
            if (!$old) apiJson(404, ['error' => 'Movie not found']);
        }

        $poster = null;
        $video = null;
        try {
            // Video uploads can be large: keep validation in the common helper.
            if (($_FILES['poster']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $poster = apiStoreImage($_FILES['poster'] ?? null, 'posters', true, 5 * 1024 * 1024);
            }
            if (($_FILES['movie']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $video = apiStoreUpload($_FILES['movie'] ?? null, 'movies', true);
            }
        } catch (ApiUploadException $e) {
            if ($poster) apiRemoveStorage($poster, 'posters');
            if ($video) apiRemoveStorage($video, 'movies');
            apiJson($e->getCode() ?: 422, ['error' => $e->getMessage()]);
        }

        if (!$id && (!$poster || !$video)) {
            if ($poster) apiRemoveStorage($poster, 'posters');
            if ($video) apiRemoveStorage($video, 'movies');
            apiJson(422, ['error' => 'A poster and a movie video are required for new movies']);
        }

        $pdo->beginTransaction();
        try {
            if ($id) {
                $pdo->prepare(
                    'UPDATE movies SET title = ?, genre = ?, description = ?, rating = ?, release_date = ?,
                            runtime_minutes = ?, language = ?, trailer_url = ?, is_featured = ?,
                            publication_status = ?, availability = ?,
                            poster_file = COALESCE(?, poster_file), movie_file = COALESCE(?, movie_file)
                     WHERE id = ?'
                )->execute([
                    $title, $genre, $description, $rating, $releaseDate, $runtime, $language,
                    $trailer, $featured, $publication, $availability, $poster, $video, $id,
                ]);
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO movies
                     (title, genre, description, rating, release_date, runtime_minutes, language,
                      trailer_url, poster_file, movie_file, is_featured, popularity, availability, publication_status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?)'
                );
                $stmt->execute([
                    $title, $genre, $description, $rating, $releaseDate, $runtime, $language,
                    $trailer, $poster, $video, $featured, $availability, $publication,
                ]);
                $id = (int) $pdo->lastInsertId();
            }

            if ($castIds) {
                $pdo->prepare('DELETE FROM movie_cast WHERE movie_id = ?')->execute([$id]);
                $insertCast = $pdo->prepare(
                    'INSERT INTO movie_cast (movie_id, actor_id, role_name, sort_order) VALUES (?, ?, ?, ?)'
                );
                foreach (array_values($castIds) as $index => $actorId) {
                    $actorId = apiPositiveId($actorId, 'actor id');
                    $exists = $pdo->prepare('SELECT id FROM actors WHERE id = ? LIMIT 1');
                    $exists->execute([$actorId]);
                    if (!$exists->fetch()) apiJson(422, ['error' => 'One of the selected actors does not exist']);
                    $role = $castRoles[$index] ?? 'Cast';
                    $insertCast->execute([$id, $actorId, apiString($role, 'role name', 120, false) ?: 'Cast', $index + 1]);
                }
            }

            apiAudit(
                $pdo,
                (int) $admin['id'],
                $action === 'create' ? 'movie.create' : 'movie.update',
                'movie',
                (string) $id,
                ['title' => $title, 'publication' => $publication]
            );
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }

        if ($old) {
            if ($poster && !empty($old['poster_file'])) apiRemoveStorage((string) $old['poster_file'], 'posters');
            if ($video && !empty($old['movie_file'])) apiRemoveStorage((string) $old['movie_file'], 'movies');
        }

        $stmt = $pdo->prepare('SELECT * FROM movies WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        apiJson($action === 'create' ? 201 : 200, [
            'success' => true,
            'message' => $action === 'create' ? 'Movie created' : 'Movie updated',
            'movie' => apiMovieArray($stmt->fetch()),
        ]);
    }

    $id = apiPositiveId($in['id'] ?? null, 'movie id');
    $check = $pdo->prepare('SELECT publication_status FROM movies WHERE id = ? LIMIT 1');
    $check->execute([$id]);
    $status = $check->fetchColumn();
    if (!$status) apiJson(404, ['error' => 'Movie not found']);

    if ($action === 'archive') {
        $pdo->prepare(
            "UPDATE movies SET publication_status = 'archived', availability = 'unavailable', archived_at = NOW() WHERE id = ?"
        )->execute([$id]);
    } elseif ($action === 'restore') {
        $pdo->prepare(
            "UPDATE movies SET publication_status = 'published', availability = 'available', archived_at = NULL WHERE id = ?"
        )->execute([$id]);
    } else {
        $publication = apiEnum($in['publicationStatus'] ?? 'draft', ['draft', 'published', 'archived'], 'publication status');
        $availability = apiEnum($in['availability'] ?? 'available', ['available', 'unavailable'], 'availability');
        $pdo->prepare('UPDATE movies SET publication_status = ?, availability = ? WHERE id = ?')
            ->execute([$publication, $availability, $id]);
    }
    apiAudit($pdo, (int) $admin['id'], 'movie.' . $action, 'movie', (string) $id);
    apiJson(200, ['success' => true, 'message' => 'Movie updated without deleting any records']);
} catch (ApiUploadException $e) {
    apiJson($e->getCode() ?: 422, ['error' => $e->getMessage()]);
} catch (PDOException $e) {
    if ($e->getCode() === '23000') apiJson(409, ['error' => 'A related record already exists']);
    apiHandleError($e, 'admin movie');
} catch (Throwable $e) {
    apiHandleError($e, 'admin movie');
}
