<?php
declare(strict_types=1);

/*
 * RwandaFlix Database Connection
 * Uses PDO to connect PHP to MariaDB.
 */

function getDatabaseConnection(): PDO
{
    $envFile = __DIR__ . '/database.env';

    if (!is_readable($envFile)) {
        throw new RuntimeException(
            'Database configuration is unavailable.'
        );
    }

    $config = parse_ini_file(
        $envFile,
        false,
        INI_SCANNER_RAW
    );

    if ($config === false) {
        throw new RuntimeException(
            'Unable to read database configuration.'
        );
    }

    foreach (['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASS'] as $key) {
        if (!isset($config[$key]) || $config[$key] === '') {
            throw new RuntimeException(
                'Database configuration is incomplete.'
            );
        }
    }

    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;charset=utf8mb4',
        $config['DB_HOST'],
        $config['DB_NAME']
    );

    return new PDO(
        $dsn,
        $config['DB_USER'],
        $config['DB_PASS'],
        [
            PDO::ATTR_ERRMODE =>
                PDO::ERRMODE_EXCEPTION,

            PDO::ATTR_DEFAULT_FETCH_MODE =>
                PDO::FETCH_ASSOC,

            PDO::ATTR_EMULATE_PREPARES =>
                false
        ]
    );
}
