<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit('This script can only run in the terminal.');
}

require_once __DIR__ . '/../config/database.php';

$email = trim(readline('Enter email: '));
$name = trim(readline('Enter full name: '));

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $name === '' || strlen($name) > 100) {
    exit("Invalid email or name.\n");
}

if (!function_exists('shell_exec')) {
    exit("Hidden password input is unavailable.\n");
}

echo 'Enter password (hidden): ';
shell_exec('stty -echo');

try {
    $password = rtrim(fgets(STDIN) ?: '', "\r\n");
} finally {
    shell_exec('stty echo');
    echo "\n";
}

if (strlen($password) < 12) {
    exit("Password must contain at least 12 characters.\n");
}

try {
    $pdo = getDatabaseConnection();

    $stmt = $pdo->prepare(
        'INSERT INTO users (name, email, password_hash, role)
         VALUES (?, ?, ?, ?)'
    );

    $stmt->execute([
        $name,
        $email,
        password_hash($password, PASSWORD_DEFAULT),
        'user'
    ]);

    unset($password);

    echo "RwandaFlix account created successfully!\n";

} catch (PDOException $error) {
    unset($password);

    if ($error->getCode() === '23000') {
        echo "This email may already be registered.\n";
    } else {
        echo "Unable to create account. Check the database configuration.\n";
    }
    exit(1);
}
