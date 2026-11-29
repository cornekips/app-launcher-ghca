<?php

declare(strict_types=1);

use Ghca\Platforms\Core\Security;

if (!function_exists('h')) {
    function h(?string $value): string
    {
        return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return Security::csrfField();
    }
}

if (!function_exists('asset_url')) {
    /**
     * Appends a cache-busting query string based on the file's mtime, so
     * browsers/CDNs (e.g. Cloudflare) never serve a stale CSS/JS asset
     * after a deploy without needing a manual cache purge.
     */
    function asset_url(string $path): string
    {
        $fullPath = dirname(__DIR__) . '/public' . $path;
        $version = is_file($fullPath) ? (string) filemtime($fullPath) : (string) time();
        return $path . '?v=' . $version;
    }
}

if (!function_exists('app_tag_label')) {
    function app_tag_label(?string $tag): ?string
    {
        return match ($tag) {
            'new' => 'New',
            'beta' => 'Beta',
            'alpha' => 'Alpha',
            'coming_soon' => 'Coming soon',
            default => null,
        };
    }
}

if (!function_exists('flash')) {
    /**
     * flash('success', 'Saved!') sets a message.
     * flash('success') reads and clears one bucket.
     * flash() reads and clears all buckets.
     *
     * @return string|array<string,string>|null
     */
    function flash(?string $type = null, ?string $message = null)
    {
        if ($type !== null && $message !== null) {
            $_SESSION['_flash'][$type] = $message;
            return null;
        }

        if ($type !== null) {
            $message = $_SESSION['_flash'][$type] ?? null;
            unset($_SESSION['_flash'][$type]);
            return $message;
        }

        $all = $_SESSION['_flash'] ?? [];
        $_SESSION['_flash'] = [];
        return $all;
    }
}
