<?php

declare(strict_types=1);

namespace Ghca\Platforms\Weather;

/**
 * Minimal, defensive HTTPS GET for the weather service. Returns the body only for an
 * HTTP 200, otherwise null (the caller treats that as "no forecast right now").
 *
 * Guardrails, so a misbehaving or compromised service cannot hurt the launcher:
 *  - https only, and TLS certificates are always verified;
 *  - redirects are never followed (so it cannot be bounced to another address);
 *  - the reply is cut off at $maxBytes (a real forecast is a few KB), so a huge or endless
 *    reply cannot use up the server's memory; this also applies to compressed replies;
 *  - short timeouts, so a slow server cannot hold up page loads.
 */
final class HttpFetcher
{
    private const USER_AGENT = 'GHCA-App-Launcher/1.0';

    /** The largest reply accepted. A real three-day forecast is about 4 KB. */
    public const MAX_BYTES = 262144;

    /** Short reason the most recent get() returned null (for diagnostics such as bin/weather-check.php). */
    public static ?string $lastError = null;

    /**
     * @param string $scheme only ever 'https' in production; tests pass 'http' to talk to a local fake server
     */
    public static function get(
        string $url,
        int $connectTimeout = 2,
        int $timeout = 4,
        int $maxBytes = self::MAX_BYTES,
        string $scheme = 'https'
    ): ?string {
        self::$lastError = null;

        if (strncmp($url, $scheme . '://', strlen($scheme) + 3) !== 0) {
            self::$lastError = 'not an https address';
            return null;
        }

        if (function_exists('curl_init')) {
            return self::viaCurl($url, $connectTimeout, $timeout, $maxBytes);
        }

        return self::viaStreams($url, $timeout, $maxBytes);
    }

    private static function viaCurl(string $url, int $connectTimeout, int $timeout, int $maxBytes): ?string
    {
        $ch = curl_init($url);
        if ($ch === false) {
            self::$lastError = 'could not start the request';
            return null;
        }

        $buffer = '';
        $tooBig = false;
        curl_setopt_array($ch, [
            CURLOPT_CONNECTTIMEOUT => $connectTimeout,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_USERAGENT => self::USER_AGENT,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            // Stop reading as soon as the reply is bigger than allowed (returning a short count aborts the transfer).
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$buffer, &$tooBig, $maxBytes): int {
                if (strlen($buffer) + strlen($chunk) > $maxBytes) {
                    $tooBig = true;
                    return 0;
                }
                $buffer .= $chunk;

                return strlen($chunk);
            },
        ]);

        $done = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $reason = $done === false ? curl_error($ch) : '';

        if ($tooBig) {
            self::$lastError = 'reply too large';
            error_log('[GHCA] Weather reply refused: larger than ' . $maxBytes . ' bytes.');
            return null;
        }
        if ($done === false || $status !== 200) {
            self::$lastError = $status > 0 ? 'HTTP ' . $status : ($reason !== '' ? $reason : 'no reply');
            error_log('[GHCA] Weather request failed: HTTP ' . $status . ($reason !== '' ? ' (' . $reason . ')' : ''));
            return null;
        }

        return $buffer;
    }

    private static function viaStreams(string $url, int $timeout, int $maxBytes): ?string
    {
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
        // Read at most one byte more than allowed, so an oversized reply is noticed without loading all of it.
        $body = @file_get_contents($url, false, $context, 0, $maxBytes + 1);
        $status = 0;
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
                $status = (int) $m[1];
            }
        }

        if ($body !== false && strlen($body) > $maxBytes) {
            self::$lastError = 'reply too large';
            error_log('[GHCA] Weather reply refused: larger than ' . $maxBytes . ' bytes.');
            return null;
        }
        if ($body === false || $status !== 200) {
            self::$lastError = $status > 0 ? 'HTTP ' . $status : 'no reply';
            error_log('[GHCA] Weather request failed: HTTP ' . $status);
            return null;
        }

        return $body;
    }
}
