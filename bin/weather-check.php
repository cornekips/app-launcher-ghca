#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Checks that the server can fetch the live weather forecast, without touching the cache.
 * Run it from Plesk (Scheduled Tasks, "Run a PHP script") or: php bin/weather-check.php
 * Prints a short report (the verdict first, so it fits Plesk's small output dialog) and
 * exits 0 on success, 1 on failure.
 */

use Ghca\Platforms\Weather\CheckReport;
use Ghca\Platforms\Weather\Forecast;
use Ghca\Platforms\Weather\HttpFetcher;
use Ghca\Platforms\Weather\OpenMeteoProvider;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script may only be run from the command line.\n");
    exit(1);
}

require __DIR__ . '/../vendor/autoload.php';

$config = require __DIR__ . '/../config/config.php';
$weather = $config['weather'];

$cacheDir = (string) $weather['cache_dir'];
$cache = is_dir($cacheDir)
    ? (is_writable($cacheDir) ? 'writable' : 'NOT writable')
    : (is_writable(dirname($cacheDir)) ? 'will be created' : 'cannot be created');

$tz = new DateTimeZone((string) $weather['timezone']);
$now = new DateTimeImmutable('now', $tz);
[$day, $isToday] = Forecast::dayToShow($now);

$body = null;
$provider = new OpenMeteoProvider(static function (string $url) use (&$body): ?string {
    $body = HttpFetcher::get($url);

    return $body;
}, $tz->getName());
$points = $provider->hourly($day);

$reason = null;
if ($points === null) {
    $reason = $body === null ? (HttpFetcher::$lastError ?? 'no reply') : 'reply was not in the expected format';
}

[$text, $ok] = CheckReport::build([
    'php' => PHP_VERSION,
    'curl' => function_exists('curl_init'),
    'fopen' => (bool) ini_get('allow_url_fopen'),
    'provider' => (string) $weather['provider'],
    'cache' => $cache,
    'day' => $day->format('D j M') . ($isToday ? ' (today)' : ' (tomorrow)'),
], $points, $reason);

echo $text;
exit($ok ? 0 : 1);
