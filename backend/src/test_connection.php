<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

try {
    $pdo = getDatabaseConnection();

    $statement = $pdo->query(
        'SELECT DATABASE() AS database_name'
    );

    $result = $statement->fetch();

    echo "RwandaFlix database connection successful!\n";
    echo "Connected database: "
        . $result['database_name'] . "\n";

} catch (Throwable $error) {

    echo "Database connection failed.\n";
    echo "Check the credentials and configuration.\n";

    exit(1);
}
