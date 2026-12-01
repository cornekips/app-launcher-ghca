<?php

declare(strict_types=1);

namespace Ghca\Platforms\Weather;

/**
 * Minimal HTTPS GET for the weather service. Returns the body only for an HTTP 200,
 * otherwise null (the caller treats that as "no forecast right now").
 * TLS certificates are always verified.
 */
final class HttpFetcher
{
    private const USER_AGENT = 'GHCA-App-Launcher/1.0';

    /** Short reason the most recent get() returned null (for diagnostics such as bin/weather-check.php). */
    public static ?string $lastError = null;

    public static function get(string $url, int $connectTimeout = 2, int $timeout = 4): ?string
    {
        self::$lastError = null;

        if (strncmp($url, 'https://', 8) !== 0) {
            self::$lastError = 'not an https address';
            return null;
        }

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                return null;
            }
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => $connectTimeout,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_USERAGENT => self::USER_AGENT,
                CURLOPT_HTTPHEADER => ['Accept: application/json'],
            ]);
            $body = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            if ($body === false || $status !== 200) {
                $reason = $body === false ? curl_error($ch) : '';
                self::$lastError = $status > 0 ? 'HTTP ' . $status : ($reason !== '' ? $reason : 'no reply');
                error_log('[GHCA] Weather request failed: HTTP ' . $status . ($reason !== '' ? ' (' . $reason . ')' : ''));
                return null;
            }

            return (string) $body;
        }

        if (!ini_get('allow_url_fopen')) {
            self::$lastError = 'no curl extension and allow_url_fopen is off';
            error_log('[GHCA] Weather request not possible: neither the curl extension nor allow_url_fopen is available.');
            return null;
        }

        $context = stream_context_create(['http' => [
            'method' => 'GET',
            'timeout' => $timeout,
            'ignore_errors' => true,
            'follow_location' => 0,
            'header' => "Accept: application/json\r\nUser-Agent: " . self::USER_AGENT . "\r\n",
        ]]);
        $body = @file_get_contents($url, false, $context);
        $status = 0;
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
                $status = (int) $m[1];
            }
        }
        if ($body === false || $status !== 200) {
            self::$lastError = $status > 0 ? 'HTTP ' . $status : 'no reply';
            error_log('[GHCA] Weather request failed: HTTP ' . $status);
            return null;
        }

        return $body;
    }
}
