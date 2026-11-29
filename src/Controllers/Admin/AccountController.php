<?php

declare(strict_types=1);

namespace Ghca\Platforms\Controllers\Admin;

use Ghca\Platforms\Auth\AdminAuth;
use Ghca\Platforms\Core\Security;
use Ghca\Platforms\Core\View;
use Ghca\Platforms\Models\Admin;
use Ghca\Platforms\Models\AuditLog;

final class AccountController
{
    public function __construct(
        private Admin $adminModel,
        private AdminAuth $auth,
        private AuditLog $auditLog
    ) {
    }

    public function edit(): void
    {
        View::render('admin/account', [
            'success' => flash('success'),
            'error' => flash('error'),
        ]);
    }

    public function changePassword(): void
    {
        $this->requireCsrf();

        $adminId = (int) $this->auth->id();
        $admin = $this->adminModel->findById($adminId);

        $currentPassword = (string) ($_POST['current_password'] ?? '');
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        if ($admin === null || !password_verify($currentPassword, $admin['password_hash'])) {
            flash('error', 'Your current password is incorrect.');
            $this->redirect('/admin/account');
        }

        if (mb_strlen($newPassword) < 12 || $newPassword !== $confirmPassword) {
            flash('error', 'New password must be at least 12 characters and match its confirmation.');
            $this->redirect('/admin/account');
        }

        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        $this->adminModel->updatePassword($adminId, password_hash($newPassword, $algo));
        $this->auditLog->record($adminId, $this->auth->username(), 'password_changed');

        flash('success', 'Password updated.');
        $this->redirect('/admin/account');
    }

    public function resetTwoFactor(): void
    {
        $this->requireCsrf();

        $adminId = (int) $this->auth->id();
        $admin = $this->adminModel->findById($adminId);
        $currentPassword = (string) ($_POST['current_password'] ?? '');

        if ($admin === null || !password_verify($currentPassword, $admin['password_hash'])) {
            flash('error', 'Your current password is incorrect.');
            $this->redirect('/admin/account');
        }

        $this->adminModel->clearTotp($adminId);
        $this->auditLog->record($adminId, $this->auth->username(), 'two_factor_reset');
        $this->auth->logout();

        flash('success', 'Two-factor authentication has been reset. Please sign in again to set it up.');
        $this->redirect('/admin/login');
    }

    private function requireCsrf(): void
    {
        if (!Security::verifyCsrf($_POST['_csrf'] ?? null)) {
            flash('error', 'Your session expired. Please try again.');
            $this->redirect('/admin/account');
        }
    }

    private function redirect(string $path): never
    {
        header('Location: ' . $path, true, 302);
        exit;
    }
}
