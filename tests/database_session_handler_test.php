<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/database_session_handler.php';
require_once __DIR__ . '/../includes/helpers.php';

ini_set('session.use_cookies', '0');
session_cache_limiter('');

$databaseFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dasw-session-test-' . bin2hex(random_bytes(8)) . '.sqlite';
$sessionId = bin2hex(random_bytes(16));

try {
    $firstConnection = new PDO('sqlite:' . $databaseFile);
    $firstConnection->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    session_set_save_handler(new DatabaseSessionHandler($firstConnection), true);
    session_id($sessionId);
    session_start();
    $token = csrf_token();
    session_write_close();

    $secondConnection = new PDO('sqlite:' . $databaseFile);
    $secondConnection->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    session_set_save_handler(new DatabaseSessionHandler($secondConnection), true);
    session_id($sessionId);
    session_start();
    if (csrf_token() !== $token) {
        throw new RuntimeException('CSRF token was not shared between session handler instances.');
    }

    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST['csrf_token'] = $token;
    csrf_protect();
    session_write_close();
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    session_set_save_handler(new SessionHandler(), true);
    unset($firstConnection, $secondConnection);
    if (is_file($databaseFile)) {
        unlink($databaseFile);
    }
}

echo "Database-backed session persistence passed.\n";