<?php
declare(strict_types=1);

require_once '/var/www/RwandaFlix/backend/src/api_bootstrap.php';
apiHeaders();

try {
    $pdo = apiDb();
    $user = apiRequireUser($pdo);

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
        $stmt = $pdo->prepare(
            'SELECT p.photo_file, p.bio, p.date_of_birth, p.updated_at AS profile_updated_at,
                    pr.favourite_genres
             FROM user_profiles p
             LEFT JOIN user_preferences pr ON pr.user_id = p.user_id
             WHERE p.user_id = ? LIMIT 1'
        );
        $stmt->execute([(int) $user['id']]);
        $extra = $stmt->fetch() ?: [];

        $counts = $pdo->prepare(
            'SELECT (SELECT COUNT(*) FROM watchlist_items wi JOIN watchlists w ON w.id = wi.watchlist_id WHERE w.user_id = ?) AS watchlist_count,
                    (SELECT COUNT(*) FROM viewing_history WHERE user_id = ?) AS views_count,
                    (SELECT COUNT(*) FROM billing_records WHERE user_id = ?) AS transactions_count'
        );
        $counts->execute([(int) $user['id'], (int) $user['id'], (int) $user['id']]);

        apiJson(200, [
            'user' => [
                'id' => (int) $user['id'],
                'name' => $user['name'],
                'username' => $user['username'],
                'email' => $user['email'],
                'role' => $user['role'],
                'status' => $user['status'],
                'photoUrl' => apiImageUrl($extra['photo_file'] ?? null, 'profiles'),
                'bio' => $extra['bio'] ?? '',
                'dateOfBirth' => $extra['date_of_birth'] ?? null,
                'favouriteGenres' => json_decode((string) ($extra['favourite_genres'] ?? '[]'), true) ?: [],
            ],
            'counts' => $counts->fetch() ?: [],
        ]);
    }

    apiMethod('PUT');
    apiVerifyCsrf();
    $in = apiInput();

    $name = apiString($in['name'] ?? null, 'name', 100);
    $username = apiString($in['username'] ?? null, 'username', 50);
    if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/D', $username)) {
        apiJson(422, ['error' => 'Invalid username format']);
    }
    $email = apiEmail($in['email'] ?? null);
    $phone = apiString($in['phone'] ?? '', 'phone', 30, false);
    $bio = apiString($in['bio'] ?? '', 'bio', 1000, false);
    $dob = apiDate($in['dateOfBirth'] ?? null, 'date of birth', false);
    $genres = apiStringList($in['favouriteGenres'] ?? [], 'favourite genres', 10, 60);

    $dup = $pdo->prepare('SELECT id FROM users WHERE (email = ? OR username = ?) AND id <> ? LIMIT 1');
    $dup->execute([$email, $username, (int) $user['id']]);
    if ($dup->fetch()) {
        apiJson(409, ['error' => 'That email or username is already in use']);
    }

    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE users SET name = ?, username = ?, email = ?, phone = ? WHERE id = ?')
            ->execute([$name, $username, $email, $phone, (int) $user['id']]);
        $pdo->prepare(
            'INSERT INTO user_profiles (user_id, bio, date_of_birth) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE bio = VALUES(bio), date_of_birth = VALUES(date_of_birth)'
        )->execute([(int) $user['id'], $bio, $dob]);
        $pdo->prepare(
            'INSERT INTO user_preferences (user_id, favourite_genres) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE favourite_genres = VALUES(favourite_genres)'
        )->execute([(int) $user['id'], json_encode($genres)]);
        apiAudit($pdo, (int) $user['id'], 'profile.update', 'user', (string) $user['id'], ['email' => $email]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }

    apiJson(200, ['success' => true, 'message' => 'Profile updated']);
} catch (Throwable $e) {
    apiHandleError($e, 'profile');
}
