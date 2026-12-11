<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';

$error = null;
try {
    assert_db_user_is_not_tls_mode('REQUIRED');
} catch (RuntimeException $e) {
    $error = $e;
}

if ($error === null || !str_contains($error->getMessage(), 'DB_USER')) {
    throw new RuntimeException('A TLS mode in DB_USER was not reported as a configuration error.');
}

echo "Database configuration validation passed.\n";