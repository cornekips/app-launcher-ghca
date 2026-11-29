<?php

declare(strict_types=1);

namespace Ghca\Platforms\Core;

/**
 * Validates the URL an application tile opens.
 *
 * Web apps use http(s). Desktop apps can use an allow-listed custom URL scheme
 * (for example claude://claude.ai/new or slack://open). Schemes that can run
 * script or expose local data are always refused, even if listed in config.
 */
final class AppUrl
{
    /** Custom schemes accepted by default. Extend with APP_URL_SCHEMES (comma-separated). */
    private const DEFAULT_SCHEMES = [
        'claude', 'slack', 'msteams', 'ms-teams', 'zoommtg', 'zoomus',
        'ms-word', 'ms-excel', 'ms-powerpoint', 'ms-outlook', 'outlook', 'onenote',
        'notion', 'vscode',
    ];

    /** Never allowed, regardless of configuration. */
    private const BLOCKED_SCHEMES = [
        'javascript', 'data', 'vbscript', 'file', 'blob', 'about', 'ftp', 'jar', 'view-source',
    ];

    public const MAX_LENGTH = 2048;

    /** @return list<string> */
    public static function allowedCustomSchemes(?string $extra = null): array
    {
        $extra ??= (string) ($_ENV['APP_URL_SCHEMES'] ?? $_SERVER['APP_URL_SCHEMES'] ?? getenv('APP_URL_SCHEMES') ?: '');
        $schemes = self::DEFAULT_SCHEMES;
        foreach (explode(',', strtolower($extra)) as $scheme) {
            $scheme = trim($scheme);
            if (preg_match('/^[a-z][a-z0-9+.\-]{1,30}$/', $scheme)) {
                $schemes[] = $scheme;
            }
        }

        return array_values(array_diff(array_unique($schemes), self::BLOCKED_SCHEMES));
    }

    public static function isValid(string $url, ?string $extraSchemes = null): bool
    {
        if ($url === '' || strlen($url) > self::MAX_LENGTH || preg_match('/[\x00-\x20\x7f"\'<>\\\\]/', $url)) {
            return false;
        }

        if (preg_match('#^https?://#i', $url)) {
            return filter_var($url, FILTER_VALIDATE_URL) !== false;
        }

        if (!preg_match('#^([a-z][a-z0-9+.\-]{1,30})://(\S+)$#i', $url, $m)) {
            return false;
        }

        return in_array(strtolower($m[1]), self::allowedCustomSchemes($extraSchemes), true);
    }

    public static function isWebUrl(string $url): bool
    {
        return (bool) preg_match('#^https?://#i', $url);
    }
}
