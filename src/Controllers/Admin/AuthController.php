<?php

declare(strict_types=1);

namespace Ghca\Platforms\Controllers\Admin;

use Ghca\Platforms\Auth\AdminAuth;
use Ghca\Platforms\Auth\RateLimiter;
use Ghca\Platforms\Auth\TwoFactor;
use Ghca\Platforms\Core\Security;
use Ghca\Platforms\Core\View;
use Ghca\Platforms\Models\Admin;
use Ghca\Platforms\Models\AuditLog;

final class AuthController
{
    public function __construct(
        private Admin $adminModel,
        private AdminAuth $auth,
        private RateLimiter $rateLimiter,
        private TwoFactor $twoFactor,
        private AuditLog $auditLog
    ) {
    }

    public function showLogin(): void
    {
        if ($this->auth->check()) {
            $this->redirect('/admin');
        }
        View::render('admin/login', ['error' => flash('error')]);
    }

    public function login(): void
    {
        if (!Security::verifyCsrf($_POST['_csrf'] ?? null)) {
            flash('error', 'Your session expired. Please try again.');
            $this->redirect('/admin/login');
        }

        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

        if ($username === '' || $password === '') {
            flash('error', 'Please enter your username and password.');
            $this->redirect('/admin/login');
        }

        if ($this->rateLimiter->isLocked($username, $ip)) {
            $this->auditLog->record(null, $username, 'login_locked_out');
            flash('error', 'Too many failed attempts. Please try again later.');
            $this->redirect('/admin/login');
        }

        $admin = $this->adminModel->findByUsername($username);
        $valid = $admin !== null
            && (int) $admin['is_active'] === 1
            && password_verify($password, $admin['password_hash']);

        $this->rateLimiter->recordAttempt($username, $ip, $valid);

        if (!$valid) {
            $this->auditLog->record($admin['id'] ?? null, $username, 'login_failed');
            flash('error', 'Invalid username or password.');
            $this->redirect('/admin/login');
        }

        $this->rateLimiter->clear($username, $ip);
        $this->auth->setPending((int) $admin['id']);
        $this->auditLog->record((int) $admin['id'], $username, 'login_password_ok');

        if (empty($admin['totp_confirmed_at'])) {
            $this->redirect('/admin/setup-2fa');
        }

        $this->redirect('/admin/verify-2fa');
    }

    public function showSetupTwoFactor(): void
    {
        $adminId = $this->auth->getPendingAdminId();
        if ($adminId === null) {
            $this->redirect('/admin/login');
        }

        $admin = $this->adminModel->findById($adminId);
        if ($admin === null) {
            $this->redirect('/admin/login');
        }

        if (!empty($admin['totp_confirmed_at'])) {
            $this->redirect('/admin/verify-2fa');
        }

        if (empty($_SESSION['pending_totp_secret'])) {
            $totp = $this->twoFactor->generateSecret($admin['username']);
            $_SESSION['pending_totp_secret'] = $totp->getSecret();
        } else {
            $totp = $this->twoFactor->fromSecret($_SESSION['pending_totp_secret'], $admin['username']);
        }

        View::render('admin/setup-2fa', [
            'qrSvg' => $this->twoFactor->qrCodeSvg($totp),
            'secret' => $totp->getSecret(),
            'error' => flash('error'),
        ]);
    }

    public function confirmSetupTwoFactor(): void
    {
        $adminId = $this->auth->getPendingAdminId();
        if ($adminId === null) {
            $this->redirect('/admin/login');
        }

        if (!Security::verifyCsrf($_POST['_csrf'] ?? null)) {
            flash('error', 'Your session expired. Please try again.');
            $this->redirect('/admin/setup-2fa');
        }

        $secret = $_SESSION['pending_totp_secret'] ?? null;
        $code = trim((string) ($_POST['code'] ?? ''));
        $admin = $this->adminModel->findById($adminId);

        if ($secret === null || $admin === null || !$this->twoFactor->verify($secret, $admin['username'], $code)) {
            flash('error', 'That code is invalid. Please try again.');
            $this->redirect('/admin/setup-2fa');
        }

        $this->adminModel->setTotpSecret($adminId, $secret);
        $this->adminModel->confirmTotp($adminId);

        $this->auth->login($adminId, $admin['username']);
        $this->adminModel->recordSuccessfulLogin($adminId);
        $this->auditLog->record($adminId, $admin['username'], 'two_factor_enrolled');

        $this->redirect('/admin');
    }

    public function showVerifyTwoFactor(): void
    {
        $adminId = $this->auth->getPendingAdminId();
        if ($adminId === null) {
            $this->redirect('/admin/login');
        }
        View::render('admin/verify-2fa', ['error' => flash('error')]);
    }

    public function verifyTwoFactor(): void
    {
        $adminId = $this->auth->getPendingAdminId();
        if ($adminId === null) {
            $this->redirect('/admin/login');
        }

        if (!Security::verifyCsrf($_POST['_csrf'] ?? null)) {
            flash('error', 'Your session expired. Please try again.');
            $this->redirect('/admin/verify-2fa');
        }

        $admin = $this->adminModel->findById($adminId);
        $code = trim((string) ($_POST['code'] ?? ''));
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $rateLimitKey = 'totp:' . ($admin['username'] ?? (string) $adminId);

        if ($this->rateLimiter->isLocked($rateLimitKey, $ip)) {
            $this->auditLog->record($adminId, $admin['username'] ?? null, 'login_2fa_locked_out');
            flash('error', 'Too many failed codes. Please try again later.');
            $this->redirect('/admin/verify-2fa');
        }

        $valid = $admin !== null
            && !empty($admin['totp_secret'])
            && $this->twoFactor->verify($admin['totp_secret'], $admin['username'], $code);

        $this->rateLimiter->recordAttempt($rateLimitKey, $ip, $valid);

        if (!$valid) {
            $this->auditLog->record($adminId, $admin['username'] ?? null, 'login_2fa_failed');
            flash('error', 'That code is invalid. Please try again.');
            $this->redirect('/admin/verify-2fa');
        }

        $this->rateLimiter->clear($rateLimitKey, $ip);
        $this->auth->login($adminId, $admin['username']);
        $this->adminModel->recordSuccessfulLogin($adminId);
        $this->auditLog->record($adminId, $admin['username'], 'login_success');

        $this->redirect('/admin');
    }

    public function logout(): void
    {
        $adminId = $this->auth->id();
        $username = $this->auth->username();
        if ($adminId !== null) {
            $this->auditLog->record($adminId, $username, 'logout');
        }
        $this->auth->logout();
        $this->redirect('/admin/login');
    }

    private function redirect(string $path): never
    {
        header('Location: ' . $path, true, 302);
        exit;
    }
}
