<?php

declare(strict_types=1);

use Ghca\Platforms\Auth\AdminAuth;
use Ghca\Platforms\Auth\RateLimiter;
use Ghca\Platforms\Auth\TwoFactor;
use Ghca\Platforms\Controllers\Admin\AccountController;
use Ghca\Platforms\Controllers\Admin\AppController;
use Ghca\Platforms\Controllers\Admin\AuditController;
use Ghca\Platforms\Controllers\Admin\AuthController;
use Ghca\Platforms\Controllers\Admin\CommunicationController;
use Ghca\Platforms\Controllers\Admin\DashboardController;
use Ghca\Platforms\Controllers\LauncherController;
use Ghca\Platforms\Core\Database;
use Ghca\Platforms\Core\ImageUploader;
use Ghca\Platforms\Core\Router;
use Ghca\Platforms\Core\Security;
use Ghca\Platforms\Models\Admin;
use Ghca\Platforms\Models\App;
use Ghca\Platforms\Models\AuditLog;
use Ghca\Platforms\Models\Communication;

require dirname(__DIR__) . '/vendor/autoload.php';

$config = require dirname(__DIR__) . '/config/config.php';

date_default_timezone_set($config['app']['timezone']);

$isProduction = $config['app']['env'] === 'production';
error_reporting(E_ALL);
ini_set('display_errors', $isProduction ? '0' : '1');
ini_set('log_errors', '1');
ini_set('error_log', dirname(__DIR__) . '/storage/logs/app.log');

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

if ($config['app']['force_https'] && !$isHttps) {
    $host = $_SERVER['HTTP_HOST'] ?? '';
    $uri = $_SERVER['REQUEST_URI'] ?? '/';
    header('Location: https://' . $host . $uri, true, 301);
    exit;
}

session_name($config['session']['name']);
ini_set('session.use_strict_mode', '1');
ini_set('session.cookie_httponly', '1');
ini_set('session.cookie_samesite', 'Strict');
ini_set('session.cookie_secure', $isHttps ? '1' : '0');
ini_set('session.use_only_cookies', '1');
session_start();

Security::applyHeaders($isHttps);

try {
    $pdo = Database::connection($config['db']);

    $router = new Router();

    // ---- Public route ----
    $router->get('/', function () use ($pdo, $config): void {
        (new LauncherController(new App($pdo), new Communication($pdo), $config['weather']))->index();
    });

    // ---- Shared services ----
    $auth = new AdminAuth($config['session']['lifetime_minutes'], $config['session']['absolute_lifetime_minutes']);
    $auditLog = new AuditLog($pdo);
    $uploadsDir = dirname(__DIR__) . '/public/assets/uploads';
    $imageUploader = new ImageUploader($uploadsDir, $config['upload']['max_bytes']);

    $requireAuth = static function () use ($auth): void {
        if (!$auth->check()) {
            header('Location: /admin/login', true, 302);
            exit;
        }
    };

    // ---- Admin auth routes (unauthenticated) ----
    $authController = new AuthController(
        new Admin($pdo),
        $auth,
        new RateLimiter($pdo, $config['login']['max_attempts'], $config['login']['lockout_minutes']),
        new TwoFactor($config['totp']['issuer']),
        $auditLog
    );

    $router->get('/admin/login', static fn () => $authController->showLogin());
    $router->post('/admin/login', static fn () => $authController->login());
    $router->get('/admin/setup-2fa', static fn () => $authController->showSetupTwoFactor());
    $router->post('/admin/setup-2fa', static fn () => $authController->confirmSetupTwoFactor());
    $router->get('/admin/verify-2fa', static fn () => $authController->showVerifyTwoFactor());
    $router->post('/admin/verify-2fa', static fn () => $authController->verifyTwoFactor());
    $router->post('/admin/logout', static fn () => $authController->logout());

    // ---- Admin protected routes ----
    $router->get('/admin', function () use ($requireAuth, $pdo): void {
        $requireAuth();
        (new DashboardController(new App($pdo)))->index();
    });

    $router->get('/admin/apps', function () use ($requireAuth, $pdo, $imageUploader, $auth, $auditLog): void {
        $requireAuth();
        (new AppController(new App($pdo), $imageUploader, $auth, $auditLog))->index();
    });
    $router->get('/admin/apps/create', function () use ($requireAuth, $pdo, $imageUploader, $auth, $auditLog): void {
        $requireAuth();
        (new AppController(new App($pdo), $imageUploader, $auth, $auditLog))->showCreate();
    });
    $router->post('/admin/apps/create', function () use ($requireAuth, $pdo, $imageUploader, $auth, $auditLog): void {
        $requireAuth();
        (new AppController(new App($pdo), $imageUploader, $auth, $auditLog))->store();
    });
    $router->get('/admin/apps/{id}/edit', function (array $params) use ($requireAuth, $pdo, $imageUploader, $auth, $auditLog): void {
        $requireAuth();
        (new AppController(new App($pdo), $imageUploader, $auth, $auditLog))->showEdit($params);
    });
    $router->post('/admin/apps/{id}/edit', function (array $params) use ($requireAuth, $pdo, $imageUploader, $auth, $auditLog): void {
        $requireAuth();
        (new AppController(new App($pdo), $imageUploader, $auth, $auditLog))->update($params);
    });
    $router->post('/admin/apps/{id}/delete', function (array $params) use ($requireAuth, $pdo, $imageUploader, $auth, $auditLog): void {
        $requireAuth();
        (new AppController(new App($pdo), $imageUploader, $auth, $auditLog))->destroy($params);
    });
    $router->post('/admin/apps/{id}/move-up', function (array $params) use ($requireAuth, $pdo, $imageUploader, $auth, $auditLog): void {
        $requireAuth();
        (new AppController(new App($pdo), $imageUploader, $auth, $auditLog))->moveUp($params);
    });
    $router->post('/admin/apps/{id}/move-down', function (array $params) use ($requireAuth, $pdo, $imageUploader, $auth, $auditLog): void {
        $requireAuth();
        (new AppController(new App($pdo), $imageUploader, $auth, $auditLog))->moveDown($params);
    });

    $router->get('/admin/communications', function () use ($requireAuth, $pdo, $imageUploader, $auth, $auditLog): void {
        $requireAuth();
        (new CommunicationController(new Communication($pdo), $imageUploader, $auth, $auditLog))->edit();
    });
    $router->post('/admin/communications', function () use ($requireAuth, $pdo, $imageUploader, $auth, $auditLog): void {
        $requireAuth();
        (new CommunicationController(new Communication($pdo), $imageUploader, $auth, $auditLog))->update();
    });

    $router->get('/admin/audit-log', function () use ($requireAuth, $pdo): void {
        $requireAuth();
        (new AuditController(new AuditLog($pdo)))->index();
    });

    $router->get('/admin/account', function () use ($requireAuth, $pdo, $auth, $auditLog): void {
        $requireAuth();
        (new AccountController(new Admin($pdo), $auth, $auditLog))->edit();
    });
    $router->post('/admin/account/password', function () use ($requireAuth, $pdo, $auth, $auditLog): void {
        $requireAuth();
        (new AccountController(new Admin($pdo), $auth, $auditLog))->changePassword();
    });
    $router->post('/admin/account/reset-2fa', function () use ($requireAuth, $pdo, $auth, $auditLog): void {
        $requireAuth();
        (new AccountController(new Admin($pdo), $auth, $auditLog))->resetTwoFactor();
    });

    $router->dispatch($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI'] ?? '/');
} catch (\Throwable $e) {
    error_log('[GHCA] Unhandled exception: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
    }
    require dirname(__DIR__) . '/templates/errors/500.php';
    exit;
}
