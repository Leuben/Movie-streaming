<?php
declare(strict_types=1);

/**
 * Creates repeatable synthetic fixtures only in the guarded test database.
 * This is fixture preparation, not an integration test suite.
 */
require_once __DIR__ . '/../backend/config/database.php';
require_once __DIR__ . '/test_runtime.php';

function rfFixtureFile(string $directory, string $bytes, string $extension): string
{
    $name = sha1($bytes) . '.' . $extension;
    $path = $directory . '/' . $name;
    if (is_file($path)) {
        $existing = file_get_contents($path);
        if (!is_string($existing) || !hash_equals(hash('sha256', $bytes), hash('sha256', $existing))) {
            throw new RuntimeException('A fixture media path contains unexpected data.');
        }
        return $name;
    }
    $handle = @fopen($path, 'xb');
    if ($handle === false) throw new RuntimeException('Could not create isolated fixture media.');
    $written = fwrite($handle, $bytes);
    fclose($handle);
    if ($written !== strlen($bytes)) {
        @unlink($path);
        throw new RuntimeException('Could not write complete isolated fixture media.');
    }
    chmod($path, 0640);
    return $name;
}

function rfFixtureLogin(string $baseUrl, string $email, string $password, string $cookiePath): string
{
    $handle = curl_init(rtrim($baseUrl, '/') . '/api/login.php');
    curl_setopt_array($handle, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['email' => $email, 'password' => $password]),
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_COOKIEFILE => $cookiePath,
        CURLOPT_COOKIEJAR => $cookiePath,
        CURLOPT_TIMEOUT => 15,
    ]);
    $body = curl_exec($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    $cookies = curl_getinfo($handle, CURLINFO_COOKIELIST);
    $error = curl_errno($handle);
    curl_close($handle);
    if ($error !== 0 || $status !== 200 || !is_array($cookies)) {
        throw new RuntimeException('Could not create an isolated fixture session.');
    }
    foreach ($cookies as $line) {
        $fields = explode("\t", $line);
        if (count($fields) >= 7 && $fields[5] === 'RWANDAFLIXTESTSESSID'
            && preg_match('/^[A-Za-z0-9,-]+$/D', $fields[6])) {
            return 'RWANDAFLIXTESTSESSID=' . $fields[6];
        }
    }
    throw new RuntimeException('Test HTTP session cookie was not returned.');
}

try {
    rfPrivateTestWorkDir();
    $pdo = getDatabaseConnection();
    if (!function_exists('curl_init') || !function_exists('imagecreatetruecolor')) {
        throw new RuntimeException('The cURL and GD PHP extensions are required for fixture preparation.');
    }
    $baseUrl = rtrim(getenv('RF_MEDIA_TEST_BASE_URL') ?: '', '/');
    if (!preg_match('#^http://127\.0\.0\.1(?::\d+)?/RwandaFlix$#D', $baseUrl)) {
        throw new RuntimeException('Fixture preparation requires the loopback-only test virtual host.');
    }

    $storage = '/var/lib/rwandaflix-test/storage';
    foreach (['posters', 'movies', 'profiles', 'images'] as $kind) {
        if (!is_dir($storage . '/' . $kind) || !is_writable($storage . '/' . $kind)) {
            throw new RuntimeException('Isolated media storage is not available.');
        }
    }

    $fixtureDefs = [
        ['title' => 'RF Isolated Fixture Published', 'genre' => 'Action', 'publication' => 'published', 'availability' => 'available', 'id' => 1],
        ['title' => 'RF Isolated Fixture Draft', 'genre' => 'Drama', 'publication' => 'draft', 'availability' => 'available', 'id' => null],
        ['title' => 'RF Isolated Fixture Archived', 'genre' => 'Sci-Fi', 'publication' => 'archived', 'availability' => 'available', 'id' => null],
        ['title' => 'RF Isolated Fixture Unavailable', 'genre' => 'Comedy', 'publication' => 'published', 'availability' => 'unavailable', 'id' => null],
    ];

    $media = [];
    foreach ($fixtureDefs as $index => $def) {
        $im = imagecreatetruecolor(8, 8);
        imagefilledrectangle($im, 0, 0, 7, 7, imagecolorallocate($im, 25 + $index * 45, 60 + $index * 25, 100 + $index * 20));
        ob_start();
        imagepng($im);
        $imageBytes = (string) ob_get_clean();
        imagedestroy($im);
        if ($imageBytes === '') throw new RuntimeException('Could not generate synthetic image bytes.');
        $poster = rfFixtureFile($storage . '/posters', $imageBytes, 'png');
        // Keep the thumbnail a valid PNG with a distinct hash for every movie.
        $thumbImage = imagecreatetruecolor(8, 8);
        imagefilledrectangle($thumbImage, 0, 0, 7, 7, imagecolorallocate($thumbImage, 30 + $index * 40, 130 - $index * 15, 45 + $index * 30));
        ob_start();
        imagepng($thumbImage);
        $thumbnailBytes = (string) ob_get_clean();
        imagedestroy($thumbImage);
        $thumbnail = rfFixtureFile($storage . '/images', $thumbnailBytes, 'png');
        $videoBytes = "\x00\x00\x00\x18ftypisom\x00\x00\x02\x00isomiso2mp41\x00\x00\x00\x08free" . chr($index);
        $video = rfFixtureFile($storage . '/movies', $videoBytes, 'mp4');
        $media[] = compact('poster', 'thumbnail', 'thumbnailBytes', 'video');
    }

    $credentialsPath = '/var/lib/rwandaflix-test/media-fixture-credentials.json';
    if (is_file($credentialsPath)) {
        $credentials = json_decode((string) file_get_contents($credentialsPath), true);
        if (!is_array($credentials)) throw new RuntimeException('Stored media fixture credentials are invalid.');
    } else {
        $credentials = [
            'admin' => bin2hex(random_bytes(24)),
            'user' => bin2hex(random_bytes(24)),
            'demoted' => bin2hex(random_bytes(24)),
        ];
        $credentialBytes = json_encode($credentials, JSON_THROW_ON_ERROR);
        $credentialHandle = @fopen($credentialsPath, 'xb');
        if ($credentialHandle === false) throw new RuntimeException('Could not create protected fixture credentials.');
        fwrite($credentialHandle, $credentialBytes);
        fclose($credentialHandle);
        chmod($credentialsPath, 0600);
    }
    foreach (['admin', 'user', 'demoted'] as $role) {
        if (!is_string($credentials[$role] ?? null) || strlen($credentials[$role]) < 24) {
            throw new RuntimeException('Stored fixture credentials are incomplete.');
        }
    }

    $pdo->beginTransaction();
    try {
        $genres = ['Action', 'Drama', 'Sci-Fi', 'Comedy', 'Thriller', 'Documentary', 'Romance', 'Horror', 'Animation', 'Other'];
        $genreInsert = $pdo->prepare('INSERT IGNORE INTO genres (name, description) VALUES (?, ?)');
        foreach ($genres as $genre) $genreInsert->execute([$genre, 'Synthetic isolated test fixture']);
        $planInsert = $pdo->prepare(
            "INSERT IGNORE INTO subscription_plans (name,description,price,duration_days,billing_cycle,features,status)
             VALUES (?, 'Synthetic isolated test fixture', ?, ?, ?, '[]', 'active')"
        );
        $planInsert->execute(['RF Isolated Basic Monthly', 5.00, 30, 'monthly']);
        $planInsert->execute(['RF Isolated Premium Yearly', 15.00, 365, 'yearly']);
        $planCheck = $pdo->prepare('SELECT price, duration_days, status FROM subscription_plans WHERE name = ?');
        foreach ([['RF Isolated Basic Monthly', '5.00', 30], ['RF Isolated Premium Yearly', '15.00', 365]] as [$name, $price, $days]) {
            $planCheck->execute([$name]);
            $plan = $planCheck->fetch(PDO::FETCH_ASSOC);
            if (!$plan || (float) $plan['price'] !== (float) $price || (int) $plan['duration_days'] !== $days || $plan['status'] !== 'active') {
                throw new RuntimeException('An existing subscription fixture plan differs from its expected terms.');
            }
        }

        $users = [
            ['name' => 'Isolated Test Administrator', 'username' => 'rf_isolated_admin', 'email' => 'rf-isolated-admin@example.test', 'role' => 'admin', 'key' => 'admin'],
            ['name' => 'Isolated Test User', 'username' => 'rf_isolated_user', 'email' => 'rf-isolated-user@example.test', 'role' => 'user', 'key' => 'user'],
            ['name' => 'Isolated Demotion Fixture', 'username' => 'rf_isolated_demoted', 'email' => 'rf-isolated-demoted@example.test', 'role' => 'admin', 'key' => 'demoted'],
        ];
        $userLookup = $pdo->prepare('SELECT id, username, status FROM users WHERE email = ? LIMIT 1');
        $userInsert = $pdo->prepare('INSERT INTO users (name,username,email,password_hash,role,status) VALUES (?,?,?,?,?,\'active\')');
        $userRole = $pdo->prepare('UPDATE users SET role = ? WHERE id = ?');
        foreach ($users as &$user) {
            $userLookup->execute([$user['email']]);
            $existing = $userLookup->fetch(PDO::FETCH_ASSOC);
            if (!$existing) {
                $userInsert->execute([
                    $user['name'], $user['username'], $user['email'],
                    password_hash($credentials[$user['key']], PASSWORD_DEFAULT), $user['role'],
                ]);
                $user['id'] = (int) $pdo->lastInsertId();
            } else {
                if ($existing['username'] !== $user['username'] || $existing['status'] !== 'active') {
                    throw new RuntimeException('An existing isolated media fixture user does not match.');
                }
                $user['id'] = (int) $existing['id'];
                $userRole->execute([$user['role'], $user['id']]);
                $passwordUpdate = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
                $passwordUpdate->execute([password_hash($credentials[$user['key']], PASSWORD_DEFAULT), $user['id']]);
            }
        }
        unset($user);

        $movieLookup = $pdo->prepare('SELECT id, genre, publication_status, availability, poster_file, movie_file FROM movies WHERE title = ? LIMIT 1');
        $movieById = $pdo->prepare('SELECT id, title FROM movies WHERE id = ? LIMIT 1');
        $movieInsert = $pdo->prepare(
            'INSERT INTO movies (id,title,genre,description,rating,release_date,runtime_minutes,language,trailer_url,poster_file,movie_file,is_featured,popularity,availability,publication_status)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,0,0,?,?)'
        );
        $imageLookup = $pdo->prepare('SELECT COUNT(*) FROM movie_images WHERE movie_id = ? AND file_name = ?');
        $imageInsert = $pdo->prepare('INSERT INTO movie_images (movie_id,kind,file_name,mime,size_bytes,sort_order) VALUES (?,\'thumbnail\',?,\'image/png\',?,0)');
        foreach ($fixtureDefs as $index => $def) {
            $movieLookup->execute([$def['title']]);
            $movie = $movieLookup->fetch(PDO::FETCH_ASSOC);
            if (!$movie && $def['id'] !== null) {
                $movieById->execute([$def['id']]);
                if ($movieById->fetch(PDO::FETCH_ASSOC)) {
                    throw new RuntimeException('Required movie ID 1 is occupied by a non-fixture record.');
                }
            }
            if (!$movie) {
                $movieInsert->execute([
                    $def['id'], $def['title'], $def['genre'], 'Synthetic isolated media authorization fixture.',
                    7.5 + $index * 0.1, '2024-01-01', 90 + $index, 'English', '',
                    $media[$index]['poster'], $media[$index]['video'], $def['availability'], $def['publication'],
                ]);
                $movieId = (int) ($def['id'] ?? $pdo->lastInsertId());
            } else {
                if (($def['id'] !== null && (int) $movie['id'] !== $def['id'])
                    || $movie['genre'] !== $def['genre'] || $movie['publication_status'] !== $def['publication']
                    || $movie['availability'] !== $def['availability']
                    || $movie['poster_file'] !== $media[$index]['poster']
                    || $movie['movie_file'] !== $media[$index]['video']) {
                    throw new RuntimeException('An existing isolated media fixture movie differs from its expected state.');
                }
                $movieId = (int) $movie['id'];
            }
            $imageLookup->execute([$movieId, $media[$index]['thumbnail']]);
            if ((int) $imageLookup->fetchColumn() === 0) {
                $imageInsert->execute([$movieId, $media[$index]['thumbnail'], strlen($media[$index]['thumbnailBytes'])]);
            }
            $fixtureDefs[$index]['id'] = $movieId;
            $fixtureDefs[$index]['thumbnail'] = $media[$index]['thumbnail'];
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }

    $workDir = rfPrivateTestWorkDir();
    $cookieFiles = [];
    $sessions = [];
    foreach ($users as $user) {
        $cookieFile = $workDir . '/fixture-session-' . $user['key'];
        $cookieFiles[] = $cookieFile;
        touch($cookieFile);
        chmod($cookieFile, 0600);
        $sessions[$user['key']] = rfFixtureLogin(
            $baseUrl,
            $user['email'],
            $credentials[$user['key']],
            $cookieFile
        );
    }
    $pdo->prepare("UPDATE users SET role = 'user' WHERE id = ?")->execute([$users[2]['id']]);

    $fixtures = [
        'RF_MEDIA_TEST_ADMIN_COOKIE' => $sessions['admin'],
        'RF_MEDIA_TEST_USER_COOKIE' => $sessions['user'],
        'RF_MEDIA_TEST_DEMOTED_ADMIN_COOKIE' => $sessions['demoted'],
        'RF_MEDIA_TEST_DEMOTED_ADMIN_USER_ID' => (string) $users[2]['id'],
        'RF_MEDIA_TEST_PUBLISHED_ID' => (string) $fixtureDefs[0]['id'],
        'RF_MEDIA_TEST_DRAFT_ID' => (string) $fixtureDefs[1]['id'],
        'RF_MEDIA_TEST_ARCHIVED_ID' => (string) $fixtureDefs[2]['id'],
        'RF_MEDIA_TEST_UNAVAILABLE_ID' => (string) $fixtureDefs[3]['id'],
        'RF_MEDIA_TEST_PUBLISHED_THUMBNAIL' => $fixtureDefs[0]['thumbnail'],
        'RF_MEDIA_TEST_DRAFT_THUMBNAIL' => $fixtureDefs[1]['thumbnail'],
        'RF_MEDIA_TEST_ARCHIVED_THUMBNAIL' => $fixtureDefs[2]['thumbnail'],
        'RF_MEDIA_TEST_UNAVAILABLE_THUMBNAIL' => $fixtureDefs[3]['thumbnail'],
    ];
    $envPath = '/var/lib/rwandaflix-test/media-fixtures.env';
    $envBytes = '';
    foreach ($fixtures as $key => $value) {
        if (!preg_match('/^[A-Za-z0-9_=-]+$/D', $value)) throw new RuntimeException('Invalid generated media fixture setting.');
        $envBytes .= $key . "='" . $value . "'\n";
    }
    $temporary = $envPath . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (file_put_contents($temporary, $envBytes, LOCK_EX) !== strlen($envBytes)) {
        @unlink($temporary);
        throw new RuntimeException('Could not save protected media fixture settings.');
    }
    chmod($temporary, 0600);
    if (!rename($temporary, $envPath)) throw new RuntimeException('Could not install protected media fixture settings.');
    foreach ($cookieFiles as $cookieFile) if (is_file($cookieFile)) @unlink($cookieFile);
    fwrite(STDOUT, "Synthetic test fixtures are prepared in the isolated environment. Session values were stored privately.\n");
} catch (Throwable $e) {
    fwrite(STDERR, "Fixture preparation failed closed; no production database or storage path is used.\n");
    exit(2);
}
