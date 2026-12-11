<?php
declare(strict_types=1);

/**
 * Base configuration with environment variable support.
 * Environment variables override for cloud deployments (Render, etc.)
 * Local config lives in config/app.local.php (auto-detected by host).
 * See config/app.local.example.php.
 */

// Detect if running on Render
$isRender = isset($_SERVER['RENDER']) || (isset($_SERVER['HTTP_HOST']) && str_contains((string) $_SERVER['HTTP_HOST'], 'onrender.com'));
$dbHost = strtolower((string) (getenv('DB_HOST') ?: ''));
$dbSslCa = getenv('DB_SSL_CA') ?: (str_ends_with($dbHost, '.tidbcloud.com')
    ? __DIR__ . '/../certs/isrg-root-x1.pem'
    : '');

if ($isRender) {
    // Render: use environment variables, base_path must be empty since DocumentRoot points to DASW
    return [
        'db' => [
            'host' => getenv('DB_HOST') ?: '127.0.0.1',
            'port' => (int) (getenv('DB_PORT') ?: 3306),
            'name' => getenv('DB_NAME') ?: 'dasw',
            'user' => getenv('DB_USER') ?: 'root',
            'pass' => getenv('DB_PASS') ?: '',
            'charset' => 'utf8mb4',
            'ssl_mode' => getenv('DB_SSL_MODE') ?: '',
            'ssl_ca' => $dbSslCa,
        ],
        'app_name' => 'DASW',
        'base_path' => '', // Always empty on Render since DocumentRoot points to DASW
        'chat_provider' => getenv('CHAT_PROVIDER') ?: 'groq',
        'chat_api_key' => getenv('CHAT_API_KEY') ?: '',
        'chat_model' => getenv('CHAT_MODEL') ?: 'openai/gpt-oss-20b',
    ];
}

// Local XAMPP defaults
$host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
$isVercel = getenv('VERCEL') === '1'
    || isset($_SERVER['VERCEL'])
    || str_ends_with($host, '.vercel.app');
$basePath = $isVercel ? '' : getenv('BASE_PATH');
if ($basePath === false) {
    $basePath = detect_app_env() === 'local' ? '/DASW' : '';
}

return [
    'db' => [
        'host' => getenv('DB_HOST') ?: '127.0.0.1',
        'port' => (int) (getenv('DB_PORT') ?: 3306),
        'name' => getenv('DB_NAME') ?: 'dasw',
        'user' => getenv('DB_USER') ?: 'root',
        'pass' => getenv('DB_PASS') ?: '',
        'charset' => 'utf8mb4',
        'ssl_mode' => getenv('DB_SSL_MODE') ?: '',
        'ssl_ca' => $dbSslCa,
    ],
    'app_name' => 'DASW',
    // Local XAMPP folder. Online subdomain root → use '' (empty string).
    'base_path' => $basePath,
    // Ask Warlen: groq (free, InfinityFree-friendly) or openai
    'chat_provider' => getenv('CHAT_PROVIDER') ?: 'groq',
    'chat_api_key' => getenv('CHAT_API_KEY') ?: '',
    'chat_model' => getenv('CHAT_MODEL') ?: 'openai/gpt-oss-20b',
];
