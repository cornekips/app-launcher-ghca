#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Checks that the server can fetch the live weather forecast, without touching the cache.
 * Run it from Plesk (Scheduled Tasks, "Run a PHP script") or: php bin/weather-check.php
 * Prints what it found and exits 0 on success, 1 on failure.
 */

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

echo 'PHP ', PHP_VERSION, ', curl extension: ', function_exists('curl_init') ? 'yes' : 'no',
    ', allow_url_fopen: ', ini_get('allow_url_fopen') ? 'on' : 'off', "\n";
echo 'WEATHER_PROVIDER in .env: ', $weather['provider'], "\n";
echo 'Cache folder: ', $weather['cache_dir'], ' (',
    is_dir($weather['cache_dir']) ? (is_writable($weather['cache_dir']) ? 'exists, writable' : 'exists, NOT writable')
        : (is_writable(dirname($weather['cache_dir'])) ? 'will be created on first use' : 'cannot be created: parent folder not writable'), ")\n";

$tz = new DateTimeZone((string) $weather['timezone']);
$now = new DateTimeImmutable('now', $tz);
[$day, $isToday] = Forecast::dayToShow($now);
echo 'Time in ', $tz->getName(), ': ', $now->format('D j M Y H:i'), ' -> forecast for ', $day->format('D j M'), $isToday ? ' (today)' : ' (tomorrow)', "\n";

$provider = new OpenMeteoProvider(null, $tz->getName());
echo 'Requesting: ', $provider->url($day), "\n";
$points = $provider->hourly($day);

if ($points === null) {
    echo "FAILED: no usable forecast. Possible causes: this server cannot reach api.open-meteo.com over HTTPS, the service is busy (it answers 503 when overloaded), or its reply was not in the expected format. The HTTP status, if any, is printed just above this line or recorded in the PHP error log.\n";
    exit(1);
}

foreach ($points as $i => $p) {
    printf("%2d:00  %3d C  rain %3d%%  %s\n", 6 + $i, $p['temp'], $p['rain'], $p['icon']);
}
echo "OK: live forecast received (", count($points), " hours). Set WEATHER_PROVIDER=openmeteo in .env to show it on the launcher.\n";
exit(0);
