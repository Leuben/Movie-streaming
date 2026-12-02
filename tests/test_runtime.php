<?php
declare(strict_types=1);

/** Shared guard for private, per-run integration-test files. */
function rfPrivateTestWorkDir(): string
{
    if (rfDatabaseExecutionContext() !== 'cli') {
        throw new RuntimeException('Integration suites must run through the isolated CLI context.');
    }
    $configured = getenv('RF_TEST_WORK_DIR') ?: '';
    $path = $configured !== '' ? realpath($configured) : false;
    if ($path === false || !is_dir($path) || !is_writable($path)) {
        throw new RuntimeException('Private test work directory is unavailable.');
    }
    $stat = stat($path);
    if (!is_array($stat)
        || !function_exists('posix_geteuid')
        || (int) $stat['uid'] !== posix_geteuid()
        || (((int) $stat['mode']) & 0077) !== 0) {
        throw new RuntimeException('Private test work directory permissions are unsafe.');
    }
    return $path;
}
