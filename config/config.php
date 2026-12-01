<?php

declare(strict_types=1);

use Dotenv\Dotenv;

$rootPath = dirname(__DIR__);

if (file_exists($rootPath . '/.env')) {
    $dotenv = Dotenv::createImmutable($rootPath);
    $dotenv->safeLoad();
}

$get = static function (string $key, $default = null) {
    $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
    if ($value === false || $value === null || $value === '') {
        return $default;
    }
    if (is_string($value)) {
        $lower = strtolower($value);
        if ($lower === 'true') {
            return true;
        }
        if ($lower === 'false') {
            return false;
        }
    }
    return $value;
};

return [
    'app' => [
        'name' => $get('APP_NAME', 'GHCA Systems'),
        'env' => $get('APP_ENV', 'production'),
        'url' => rtrim((string) $get('APP_URL', ''), '/'),
        'force_https' => (bool) $get('APP_FORCE_HTTPS', true),
        'timezone' => $get('APP_TIMEZONE', 'UTC'),
        'root_path' => $rootPath,
    ],
    'db' => [
        'host' => $get('DB_HOST', '127.0.0.1'),
        'port' => $get('DB_PORT', '3306'),
        'database' => $get('DB_DATABASE', ''),
        'username' => $get('DB_USERNAME', ''),
        'password' => $get('DB_PASSWORD', ''),
        'charset' => $get('DB_CHARSET', 'utf8mb4'),
    ],
    'session' => [
        'name' => $get('SESSION_NAME', 'ghca_admin_session'),
        'lifetime_minutes' => (int) $get('SESSION_LIFETIME_MINUTES', 20),
        'absolute_lifetime_minutes' => (int) $get('SESSION_ABSOLUTE_LIFETIME_MINUTES', 480),
    ],
    'totp' => [
        'issuer' => $get('TOTP_ISSUER', 'GHCA Systems'),
    ],
    'upload' => [
        'max_bytes' => (int) $get('UPLOAD_MAX_BYTES', 2097152),
    ],
    'weather' => [
        // off (default) hides the banner. sample shows clearly-labelled made-up figures.
        // openmeteo shows a real forecast from Open-Meteo's free (non-commercial) API.
        'provider' => strtolower((string) $get('WEATHER_PROVIDER', 'off')),
        'timezone' => $get('WEATHER_TIMEZONE', 'Australia/Sydney'),
        'cache_dir' => $rootPath . '/storage/cache/weather',
    ],
    'login' => [
        'max_attempts' => (int) $get('LOGIN_MAX_ATTEMPTS', 5),
        'lockout_minutes' => (int) $get('LOGIN_LOCKOUT_MINUTES', 15),
    ],
];
