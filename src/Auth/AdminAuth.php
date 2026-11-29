<?php

declare(strict_types=1);

namespace Ghca\Platforms\Auth;

/**
 * Session-based admin authentication state.
 *
 * Tracks a two-step login: a "pending" state after password verification
 * but before TOTP verification, and a fully authenticated state. Enforces
 * both an idle timeout and an absolute session lifetime.
 */
final class AdminAuth
{
    private const PENDING_WINDOW_SECONDS = 300;

    public function __construct(
        private int $idleLifetimeMinutes,
        private int $absoluteLifetimeMinutes
    ) {
    }

    public function setPending(int $adminId): void
    {
        session_regenerate_id(true);
        $_SESSION['pending_admin_id'] = $adminId;
        $_SESSION['pending_at'] = time();
    }

    public function getPendingAdminId(): ?int
    {
        if (empty($_SESSION['pending_admin_id']) || empty($_SESSION['pending_at'])) {
            return null;
        }
        if (time() - (int) $_SESSION['pending_at'] > self::PENDING_WINDOW_SECONDS) {
            $this->clearPending();
            return null;
        }
        return (int) $_SESSION['pending_admin_id'];
    }

    public function clearPending(): void
    {
        unset($_SESSION['pending_admin_id'], $_SESSION['pending_at'], $_SESSION['pending_totp_secret']);
    }

    public function login(int $adminId, string $username): void
    {
        $this->clearPending();
        session_regenerate_id(true);
        $_SESSION['admin_id'] = $adminId;
        $_SESSION['admin_username'] = $username;
        $_SESSION['auth_time'] = time();
        $_SESSION['last_activity'] = time();
    }

    public function check(): bool
    {
        if (empty($_SESSION['admin_id'])) {
            return false;
        }

        $now = time();

        if (!empty($_SESSION['auth_time']) && ($now - (int) $_SESSION['auth_time']) > $this->absoluteLifetimeMinutes * 60) {
            $this->logout();
            return false;
        }

        if (!empty($_SESSION['last_activity']) && ($now - (int) $_SESSION['last_activity']) > $this->idleLifetimeMinutes * 60) {
            $this->logout();
            return false;
        }

        $_SESSION['last_activity'] = $now;
        return true;
    }

    public function id(): ?int
    {
        return $this->check() ? (int) $_SESSION['admin_id'] : null;
    }

    public function username(): ?string
    {
        return $this->check() ? (string) ($_SESSION['admin_username'] ?? '') : null;
    }

    public function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }
        session_destroy();
    }
}
