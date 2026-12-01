<?php

declare(strict_types=1);

/**
 * Test-only web service for tests/weather_test.php, started with `php -S` on 127.0.0.1.
 * Each path behaves like a broken or hostile weather service. Never deploy or expose this.
 */

$path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);

switch ($path) {
    case '/ok':
        header('Content-Type: application/json');
        echo '{"hourly":{}}';
        break;

    case '/big':                       // 5 MB in one go
        header('Content-Type: application/json');
        echo str_repeat('a', 5 * 1024 * 1024);
        break;

    case '/endless':                   // streams until the client hangs up (capped at about 128 MB)
        ignore_user_abort(false);
        header('Content-Type: application/json');
        for ($i = 0; $i < 2000 && !connection_aborted(); $i++) {
            echo str_repeat('a', 65536);
            flush();
        }
        break;

    case '/redirect':
        header('Location: /ok', true, 302);
        break;

    case '/error':
        http_response_code(503);
        header('Content-Type: application/json');
        echo '{"reason":"The service is overloaded","error":true}';
        break;

    case '/slow':
        sleep(5);
        echo 'late';
        break;

    default:
        http_response_code(404);
}
