<?php

declare(strict_types=1);

/**
 * Plain-PHP tests for the weather banner logic. No Composer or framework needed:
 *
 *     php tests/weather_test.php
 *
 * Exits with status 1 if anything fails.
 */

use Ghca\Platforms\Weather\CachedWeatherProvider;
use Ghca\Platforms\Weather\CheckReport;
use Ghca\Platforms\Weather\Forecast;
use Ghca\Platforms\Weather\HttpFetcher;
use Ghca\Platforms\Weather\OpenMeteoProvider;
use Ghca\Platforms\Weather\SampleWeatherProvider;
use Ghca\Platforms\Weather\Weather;
use Ghca\Platforms\Weather\WeatherProvider;

spl_autoload_register(static function (string $class): void {
    $prefix = 'Ghca\\Platforms\\';
    if (strncmp($class, $prefix, strlen($prefix)) === 0) {
        $file = dirname(__DIR__) . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
require dirname(__DIR__) . '/src/helpers.php';

ini_set('error_log', '/dev/null'); // the "unknown provider" case logs on purpose

$failures = 0;
$checks = 0;
$check = static function (bool $ok, string $name) use (&$failures, &$checks): void {
    $checks++;
    if (!$ok) {
        $failures++;
        fwrite(STDERR, "FAIL  {$name}\n");
    }
};

$sydney = new DateTimeZone('Australia/Sydney');
$at = static fn (string $iso, DateTimeZone $tz): DateTimeImmutable => new DateTimeImmutable($iso, $tz);

// ---- Which day is shown: today until 6pm Sydney time, then tomorrow ----------
[$day, $today] = Forecast::dayToShow($at('2026-12-01 05:59', $sydney));
$check($today && $day->format('Y-m-d') === '2026-12-01', 'before 6am shows today');
[$day, $today] = Forecast::dayToShow($at('2026-12-01 17:59', $sydney));
$check($today && $day->format('Y-m-d') === '2026-12-01', '5:59pm shows today');
[$day, $today] = Forecast::dayToShow($at('2026-12-01 18:00', $sydney));
$check(!$today && $day->format('Y-m-d') === '2026-12-02', '6:00pm switches to tomorrow');
[$day, $today] = Forecast::dayToShow($at('2026-12-01 23:59', $sydney));
$check(!$today && $day->format('Y-m-d') === '2026-12-02', '11:59pm shows tomorrow');
[$day, $today] = Forecast::dayToShow($at('2026-12-02 00:00', $sydney));
$check($today && $day->format('Y-m-d') === '2026-12-02', 'midnight shows the new day as today');
[$day] = Forecast::dayToShow($at('2026-12-31 19:00', $sydney));
$check($day->format('Y-m-d') === '2027-01-01', 'tomorrow rolls over the year');

// ---- Weather::forLauncher: off / unknown / sample, and time zones ---------------
$cfg = ['provider' => 'sample', 'timezone' => 'Australia/Sydney'];
$check(Weather::forLauncher(['provider' => 'off']) === null, 'provider off hides the banner');
$check(Weather::forLauncher([]) === null, 'no provider setting hides the banner');
$check(Weather::forLauncher(['provider' => 'nonsense']) === null, 'unknown provider hides the banner');
$check(Weather::forLauncher(['provider' => 'sample', 'timezone' => 'Not/AZone']) === null, 'bad timezone hides the banner, no crash');

// December is daylight saving: Sydney is UTC+11. 06:59Z = 17:59 AEDT, 07:00Z = 18:00 AEDT.
$utc = new DateTimeZone('UTC');
$m = Weather::forLauncher($cfg, $at('2026-12-01 06:59', $utc));
$check($m !== null && $m['when'] === 'Today', 'UTC time converted to Sydney: 17:59 is today');
$m = Weather::forLauncher($cfg, $at('2026-12-01 07:00', $utc));
$check($m !== null && $m['when'] === 'Tomorrow' && $m['date'] === 'Wed 2 Dec', 'UTC time converted to Sydney: 18:00 is tomorrow');
// Winter: Sydney is UTC+10. 07:59Z = 17:59 AEST, 08:00Z = 18:00 AEST.
$m = Weather::forLauncher($cfg, $at('2026-07-01 07:59', $utc));
$check($m !== null && $m['when'] === 'Today', 'winter (no daylight saving): 17:59 is today');
$m = Weather::forLauncher($cfg, $at('2026-07-01 08:00', $utc));
$check($m !== null && $m['when'] === 'Tomorrow', 'winter (no daylight saving): 18:00 is tomorrow');

// ---- Sample model shape ---------------------------------------------------------
$m = Weather::forLauncher($cfg, $at('2026-12-01 10:00', $sydney));
$check($m !== null, 'sample provider gives a model');
$check($m['place'] === 'Parramatta' && $m['when'] === 'Today' && $m['date'] === 'Tue 1 Dec', 'place, label and date text');
$check(count($m['parts']) === 4, 'four time blocks');
$check(array_column($m['parts'], 'label') === ['6–9am', '9am–12pm', '12–3pm', '3–6pm'], 'time block labels');
$check($m['high'] >= $m['low'], 'high is not below low');
$check(in_array($m['icon'], Forecast::ICONS, true), 'summary icon is a known icon');
foreach ($m['parts'] as $p) {
    $check($p['high'] >= $p['low'] && $p['rain'] >= 0 && $p['rain'] <= 100 && in_array($p['icon'], Forecast::ICONS, true), 'part values are sane: ' . $p['label']);
}
$check(($m['note']['text'] ?? '') === 'Sample data, not a real forecast' && $m['note']['url'] === null, 'sample data is labelled as such');
$check($m === Weather::forLauncher($cfg, $at('2026-12-01 14:00', $sydney)), 'same day gives the same sample forecast');
$tomorrow = Weather::forLauncher($cfg, $at('2026-12-01 19:00', $sydney));
$check($tomorrow['date'] === 'Wed 2 Dec', 'after 6pm the model is for tomorrow');

// ---- Forecast::build validation and summaries -----------------------------------
$flat = static fn (string $icon, int $temp = 20, int $rain = 10): array => array_fill(0, 13, ['temp' => $temp, 'rain' => $rain, 'icon' => $icon]);
$day = $at('2026-12-01 00:00', $sydney);

$check(Forecast::build(array_slice($flat('sun'), 0, 12), $day, true, 'X') === null, '12 points are rejected');
$bad = $flat('sun');
$bad[3]['icon'] = 'tornado';
$check(Forecast::build($bad, $day, true, 'X') === null, 'unknown icon is rejected');
$bad = $flat('sun');
unset($bad[5]['temp']);
$check(Forecast::build($bad, $day, true, 'X') === null, 'missing temperature is rejected');

$check(Forecast::build($flat('sun'), $day, true, 'X')['summary'] === 'Sunny', 'all sun is Sunny');
$check(Forecast::build($flat('part'), $day, true, 'X')['summary'] === 'Mostly sunny', 'all part-cloud is Mostly sunny');
$check(Forecast::build($flat('cloud'), $day, true, 'X')['summary'] === 'Cloudy', 'all cloud is Cloudy');
$check(Forecast::build($flat('rain'), $day, true, 'X')['summary'] === 'Rain', 'all rain is Rain');
$some = $flat('sun');
$some[4]['icon'] = 'rain';
$some[5]['icon'] = 'rain';
$check(Forecast::build($some, $day, true, 'X')['summary'] === 'Showers', 'two rainy hours is Showers');
$check(Forecast::build($some, $day, true, 'X')['icon'] === 'rain', 'showers use the rain icon');

// Hours are split 6-9, 9-12, 12-3, 3-6 (hour indexes 0-3, 3-6, 6-9, 9-12); a block takes its most common icon, worse weather on a tie.
$mixed = $flat('sun');
$mixed[0]['icon'] = 'rain';           // 6am rain, 7am-9am sun: sun is most common in block 1
$check(Forecast::build($mixed, $day, true, 'X')['parts'][0]['icon'] === 'sun', 'block icon is the most common one');
$tie = $flat('sun');
$tie[0]['icon'] = 'rain';
$tie[1]['icon'] = 'rain';              // 2 rain vs 2 sun in 6-9am: rain wins the tie
$check(Forecast::build($tie, $day, true, 'X')['parts'][0]['icon'] === 'rain', 'worse weather wins a tie');

$ramp = [];
foreach ([10, 12, 14, 16, 18, 20, 22, 24, 26, 28, 26, 24, 22] as $i => $t) {
    $ramp[] = ['temp' => $t, 'rain' => $i * 5, 'icon' => 'sun'];
}
$built = Forecast::build($ramp, $day, false, 'X');
$check($built['high'] === 28 && $built['low'] === 10 && $built['when'] === 'Tomorrow', 'day high and low');
$check($built['parts'][0]['low'] === 10 && $built['parts'][0]['high'] === 16 && $built['parts'][0]['rain'] === 15, 'block 1 range (6-9am includes 9am)');
$check($built['parts'][3]['low'] === 22 && $built['parts'][3]['high'] === 28 && $built['parts'][3]['rain'] === 60, 'block 4 range (3-6pm includes 6pm)');

// ---- Template: no inline styles (the site's CSP blocks them), values are escaped -----
$weather = $m;
$weather['place'] = 'Para<script>alert(1)</script>';
$weather['note'] = ['text' => 'Weather data by <b>X</b>', 'url' => 'https://example.com/?a=1&b="2"'];
ob_start();
include dirname(__DIR__) . '/templates/partials/weather-banner.php';
$html = (string) ob_get_clean();
$check(stripos($html, ' style=') === false, 'banner markup has no inline style attributes');
$check(strpos($html, '<script') === false && strpos($html, '&lt;script&gt;') !== false, 'place name is escaped');
$check(strpos($html, '<b>X</b>') === false && strpos($html, 'href="https://example.com/?a=1&amp;b=&quot;2&quot;"') !== false, 'note text and link are escaped');
$check(substr_count($html, 'weather-part"') === 4, 'four blocks rendered');


// =================================================================================
// Open-Meteo provider (parsing the response format in Open-Meteo's documentation)
// =================================================================================

/** Builds a response like the API's: three local days of hourly data, times as Unix timestamps. */
$omBody = static function (string $dayYmd, ?callable $tweak = null, string $timeFormat = 'unix') use ($sydney): string {
    $mid = new DateTimeImmutable($dayYmd . ' 00:00', $sydney);
    $time = $temp = $rain = $code = [];
    for ($d = -1; $d <= 1; $d++) {
        for ($h = 0; $h < 24; $h++) {
            $local = $mid->modify(($d >= 0 ? '+' : '') . $d . ' day')->setTime($h, 0);
            $time[] = $timeFormat === 'unix' ? $local->getTimestamp() : $local->format('Y-m-d\TH:i');
            $temp[] = $h + ($d === 0 ? 0.0 : 100);      // on the wanted day the temperature equals the local hour
            $rain[] = $h * 4;
            $code[] = 0;
        }
    }
    $data = ['hourly' => ['time' => $time, 'temperature_2m' => $temp, 'precipitation_probability' => $rain, 'weather_code' => $code]];
    if ($tweak !== null) {
        $data = $tweak($data);
    }

    return json_encode($data);
};
$dayOf = static fn (string $ymd): DateTimeImmutable => new DateTimeImmutable($ymd . ' 00:00', $sydney);
$om = new OpenMeteoProvider(static fn (string $url): ?string => null);

// URL
$url = $om->url($dayOf('2026-12-01'));
$check(strpos($url, 'https://api.open-meteo.com/v1/forecast?') === 0, 'uses https and the forecast endpoint');
foreach (['latitude=-33.815', 'longitude=151.0011', 'hourly=temperature_2m%2Cprecipitation_probability%2Cweather_code',
          'timezone=Australia%2FSydney', 'timeformat=unixtime', 'start_date=2026-11-30', 'end_date=2026-12-02'] as $piece) {
    $check(strpos($url, $piece) !== false, 'url contains ' . $piece);
}
$check(strpos($url, 'apikey') === false, 'url has no API key (the free API needs none)');

// Normal parse
$pts = $om->parse($omBody('2026-12-01'), $dayOf('2026-12-01'));
$check($pts !== null && count($pts) === 13, 'parses 13 hourly points');
$check($pts[0]['temp'] === 6 && $pts[12]['temp'] === 18, 'points run from 6am to 6pm local time, on the wanted day only');
$check($pts[3]['rain'] === 36 && $pts[0]['icon'] === 'sun', 'rain chance and icon are carried through');

// Rounding, clamping, missing rain chance, code mapping
$tweaked = $om->parse($omBody('2026-12-01', static function (array $d): array {
    $base = 24;                                        // index of 00:00 on the wanted day
    $d['hourly']['temperature_2m'][$base + 6] = 23.6;
    $d['hourly']['temperature_2m'][$base + 7] = 22.4;
    $d['hourly']['temperature_2m'][$base + 8] = -1.6;
    $d['hourly']['precipitation_probability'][$base + 6] = 99.6;
    $d['hourly']['precipitation_probability'][$base + 7] = 0.4;
    $d['hourly']['precipitation_probability'][$base + 8] = null;
    foreach ([9 => 1, 10 => 2, 11 => 3, 12 => 45, 13 => 61, 14 => 80, 15 => 95, 16 => 999, 17 => 71, 18 => 53] as $hour => $c) {
        $d['hourly']['weather_code'][$base + $hour] = $c;
    }

    return $d;
}), $dayOf('2026-12-01'));
$check($tweaked[0]['temp'] === 24 && $tweaked[1]['temp'] === 22 && $tweaked[2]['temp'] === -2, 'temperatures are rounded');
$check($tweaked[0]['rain'] === 100 && $tweaked[1]['rain'] === 0 && $tweaked[2]['rain'] === 0, 'rain chance is rounded, a missing value counts as 0');
foreach ([120, -5, 'high', '50', [50], true] as $badRain) {
    $check($om->parse($omBody('2026-12-01', static function (array $d) use ($badRain): array { $d['hourly']['precipitation_probability'][24 + 9] = $badRain; return $d; }), $dayOf('2026-12-01')) === null, 'absurd rain chance gives no forecast: ' . json_encode($badRain));
}
$check(array_column(array_slice($tweaked, 3), 'icon') === ['sun', 'part', 'cloud', 'cloud', 'rain', 'rain', 'rain', 'cloud', 'rain', 'rain'], 'weather codes map to icons (unknown code falls back to cloud)');

// Daylight saving changeover days (clocks forward on 4 Oct 2026, back on 5 Apr 2026)
foreach (['2026-10-03', '2026-10-04', '2026-10-05', '2026-04-04', '2026-04-05', '2026-04-06'] as $ymd) {
    $p = $om->parse($omBody($ymd), $dayOf($ymd));
    $ok = $p !== null && $p[0]['temp'] === 6 && $p[12]['temp'] === 18;
    $check($ok, "daylight-saving boundary {$ymd}: 6am to 6pm local hours are right");
}

// ISO text times (fallback if the service sends them): local time without an offset
$iso = $om->parse($omBody('2026-12-01', null, 'iso'), $dayOf('2026-12-01'));
$check($iso !== null && $iso[0]['temp'] === 6 && $iso[12]['temp'] === 18, 'ISO text times are understood too');

// Bad or unusable responses
$check($om->parse('{"reason":"The service is overloaded","error":true}', $dayOf('2026-12-01')) === null, 'error response gives no forecast');
$check($om->parse('not json', $dayOf('2026-12-01')) === null, 'invalid JSON gives no forecast');
$check($om->parse('{}', $dayOf('2026-12-01')) === null, 'response without hourly data gives no forecast');
$check($om->parse($omBody('2026-12-01'), $dayOf('2026-12-20')) === null, 'a different day than the one in the response gives no forecast');
$check($om->parse($omBody('2026-12-01', static function (array $d): array { $d['hourly']['temperature_2m'][24 + 10] = null; return $d; }), $dayOf('2026-12-01')) === null, 'a missing temperature makes the day unusable');
$check($om->parse($omBody('2026-12-01', static function (array $d): array { $d['hourly']['weather_code'][24 + 12] = null; return $d; }), $dayOf('2026-12-01')) === null, 'a missing weather code makes the day unusable');
$check($om->parse($omBody('2026-12-01', static function (array $d): array {
    foreach ($d['hourly'] as $k => $v) { unset($d['hourly'][$k][24 + 18]); }
    return $d;
}), $dayOf('2026-12-01')) === null, 'a missing 6pm hour makes the day unusable');
$check($om->parse($omBody('2026-12-01', static function (array $d): array { unset($d['hourly']['precipitation_probability']); return $d; }), $dayOf('2026-12-01'))[0]['rain'] === 0, 'no rain-chance data at all counts as 0%');

// hourly() with an injected fetch
$seen = [];
$omFake = new OpenMeteoProvider(static function (string $u) use (&$seen, $omBody): ?string { $seen[] = $u; return $omBody('2026-12-01'); });
$check($omFake->hourly($dayOf('2026-12-01')) !== null && count($seen) === 1, 'hourly() makes one request and parses it');
$check((new OpenMeteoProvider(static fn (string $u): ?string => null))->hourly($dayOf('2026-12-01')) === null, 'failed request gives no forecast');
$check($om->note() === ['text' => 'Weather data by Open-Meteo.com', 'url' => 'https://open-meteo.com/'], 'attribution link is provided');

// =================================================================================
// A compromised or hostile service: nothing it sends can reach the page, and odd replies are refused
// =================================================================================

// Infinite numbers (a JSON literal such as 1e999 decodes to INF) are refused in every numeric field
foreach (['temperature_2m' => 24 + 10, 'precipitation_probability' => 24 + 9, 'weather_code' => 24 + 11] as $field => $idx) {
    foreach (['1e999', '-1e999'] as $literal) {
        $raw = str_replace('"INFPLACEHOLDER"', $literal, $omBody('2026-12-01', static function (array $d) use ($field, $idx): array {
            $d['hourly'][$field][$idx] = 'INFPLACEHOLDER';
            return $d;
        }));
        $check(strpos($raw, $literal) !== false && $om->parse($raw, $dayOf('2026-12-01')) === null, "infinite number in {$field} gives no forecast ({$literal})");
    }
}
// Absurd or wrongly typed temperatures and weather codes
foreach ([9999, -9999, 61, -21, 'warm', '23', [23], null, true] as $badTemp) {
    $check($om->parse($omBody('2026-12-01', static function (array $d) use ($badTemp): array { $d['hourly']['temperature_2m'][24 + 10] = $badTemp; return $d; }), $dayOf('2026-12-01')) === null, 'absurd temperature gives no forecast: ' . json_encode($badTemp));
}
foreach (['sun', [1], null, true, '3'] as $badCode) {
    $check($om->parse($omBody('2026-12-01', static function (array $d) use ($badCode): array { $d['hourly']['weather_code'][24 + 11] = $badCode; return $d; }), $dayOf('2026-12-01')) === null, 'wrongly typed weather code gives no forecast: ' . json_encode($badCode));
}
$extreme = $om->parse($omBody('2026-12-01', static function (array $d): array { $d['hourly']['temperature_2m'][24 + 10] = 47.3; $d['hourly']['temperature_2m'][24 + 11] = -3.0; return $d; }), $dayOf('2026-12-01'));
$check($extreme !== null && $extreme[4]['temp'] === 47 && $extreme[5]['temp'] === -3, 'genuinely extreme but possible temperatures are still accepted');

// Text and markup in every other field never reaches the result or the page
$evil = '<img src=x onerror=alert(1)><script>alert(document.cookie)</script>';
$hostile = $omBody('2026-12-01', static function (array $d) use ($evil): array {
    $d['hourly_units'] = ['temperature_2m' => $evil, 'time' => $evil];
    $d['timezone'] = $evil;
    $d['latitude'] = $evil;
    $d['reason'] = $evil;
    $d['constructor'] = $evil;
    $d['__proto__'] = ['polluted' => true];
    $d['hourly']['extra_field'] = array_fill(0, 72, $evil);
    $d['hourly']['weather_code_text'] = array_fill(0, 72, $evil);
    return $d;
});
$ptsHostile = $om->parse($hostile, $dayOf('2026-12-01'));
$check($ptsHostile !== null && count($ptsHostile) === 13, 'unexpected extra fields are ignored and the forecast still parses');
$encodedHostile = (string) json_encode($ptsHostile);
$check(strpos($encodedHostile, '<') === false && stripos($encodedHostile, 'script') === false && stripos($encodedHostile, 'onerror') === false, 'no text from the reply appears in the parsed result');
$onlySafeShapes = $ptsHostile !== null && Forecast::validPoints($ptsHostile) && array_reduce($ptsHostile, static fn (bool $c, array $p): bool => $c && array_keys($p) === ['temp', 'rain', 'icon'], true);
$check($onlySafeShapes, 'every point is two whole numbers and one icon word from our own list');

$cfgHostile = ['provider' => 'openmeteo', 'timezone' => 'Australia/Sydney', 'cache_dir' => sys_get_temp_dir() . '/ghca-weather-hostile-' . bin2hex(random_bytes(4))];
register_shutdown_function(static function () use ($cfgHostile): void {
    foreach (glob($cfgHostile['cache_dir'] . '/*') ?: [] as $f) { @unlink($f); }
    @rmdir($cfgHostile['cache_dir']);
});
$mHostile = Weather::forLauncher($cfgHostile, $at('2026-12-01 10:00', $sydney), static fn (string $u): ?string => $hostile);
$check($mHostile !== null, 'a reply full of hostile text still gives a banner (numbers only)');
$weather = $mHostile;
ob_start();
include dirname(__DIR__) . '/templates/partials/weather-banner.php';
$htmlHostile = (string) ob_get_clean();
$check(strpos($htmlHostile, 'onerror') === false && stripos($htmlHostile, '<script') === false && strpos($htmlHostile, 'alert(') === false && strpos($htmlHostile, 'document.cookie') === false, 'the page markup contains nothing the service sent');
$check(strpos($htmlHostile, 'href="https://open-meteo.com/"') !== false, 'the only link on the banner is our own attribution link');
$check(substr_count($htmlHostile, '<a ') === 1 && stripos($htmlHostile, '<img') === false && stripos($htmlHostile, '<iframe') === false && stripos($htmlHostile, '<script') === false && stripos($htmlHostile, 'src=') === false, 'no images, frames, scripts or other links in the banner (one attribution link only)');
$check(preg_match_all('/href="([^"]*)"/', $htmlHostile, $hrefs) > 0 && count(array_filter($hrefs[1], static fn (string $h): bool => $h[0] !== '#')) === 1, 'every other reference is an internal icon reference (#...)');

// Size and shape limits
$check($om->parse($omBody('2026-12-01', static function (array $d): array { $d['hourly']['time'] = array_pad($d['hourly']['time'], 201, 0); return $d; }), $dayOf('2026-12-01')) === null, 'more than 200 hourly entries is refused');
$check($om->parse($omBody('2026-12-01', static function (array $d): array { $d['hourly']['precipitation_probability'] = array_fill(0, 5000, 1); return $d; }), $dayOf('2026-12-01')) === null, 'thousands of rain entries are refused');
$deep = json_decode($omBody('2026-12-01'), true);
$deep['x'] = [[[[[[[[[[[1]]]]]]]]]]];
$check($om->parse((string) json_encode($deep), $dayOf('2026-12-01')) === null, 'deeply nested data is refused');
foreach (['', '[]', 'null', '123', '"text"', '{"hourly":"x"}', '{"hourly":[]}', '{"hourly":{"time":"x","temperature_2m":[],"weather_code":[]}}', str_repeat('[', 100000)] as $junk) {
    $check($om->parse($junk, $dayOf('2026-12-01')) === null, 'junk reply gives no forecast: ' . substr($junk, 0, 20));
}

// Hostile or odd time values are skipped, never interpreted (no "tomorrow", "+1 day", huge numbers...)
$weirdTimes = ['+1 day', 'tomorrow', 'now', '2026-12-01 10:00', '<script>', '2026-12-01T10:00; DROP TABLE', str_repeat('2026-12-01T10:00', 50), PHP_INT_MAX, -1, 0, 1.5e10, null, true, [1]];
$check($om->parse($omBody('2026-12-01', static function (array $d) use ($weirdTimes): array { $d['hourly']['time'] = array_fill(0, 72, $weirdTimes[0]); return $d; }), $dayOf('2026-12-01')) === null, 'a reply with only odd time text gives no forecast');
$mixedOk = true;
foreach ($weirdTimes as $weird) {
    $p = $om->parse($omBody('2026-12-01', static function (array $d) use ($weird): array {
        $d['hourly']['time'][] = $weird;                      // extra entry after the valid ones
        $d['hourly']['temperature_2m'][] = 1e9;
        $d['hourly']['weather_code'][] = 'x';
        return $d;
    }), $dayOf('2026-12-01'));
    $mixedOk = $mixedOk && $p !== null && count($p) === 13;
}
$check($mixedOk, 'an extra entry with an odd time is skipped without affecting the real hours');

// The fetcher against a local fake service that misbehaves (skipped if a local server cannot be started)
$fakePort = 0;
$fakeProc = null;
$probe = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
if ($probe !== false) {
    $fakePort = (int) substr((string) strrchr((string) stream_socket_get_name($probe, false), ':'), 1);
    fclose($probe);
    $fakeProc = @proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $fakePort, __DIR__ . '/fixtures/fake_weather_server.php'],
        [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, array_merge(getenv() ?: [], ['PHP_CLI_SERVER_WORKERS' => '4']));
    register_shutdown_function(static function () use (&$fakeProc): void {
        if (is_resource($fakeProc)) { @proc_terminate($fakeProc); }
    });
    for ($i = 0; $i < 60; $i++) {
        $c = @fsockopen('127.0.0.1', $fakePort, $e1, $e2, 0.1);
        if ($c) { fclose($c); break; }
        usleep(100000);
    }
}
if ($fakeProc !== null && is_resource($fakeProc) && @fsockopen('127.0.0.1', $fakePort, $e1, $e2, 0.5)) {
    $base = 'http://127.0.0.1:' . $fakePort;
    $get = static fn (string $p, int $timeout = 3): ?string => HttpFetcher::get($base . $p, 2, $timeout, HttpFetcher::MAX_BYTES, 'http');
    $check($get('/ok') === '{"hourly":{}}', 'fake service: a normal small reply is accepted');
    $before = memory_get_peak_usage();
    $t0 = microtime(true);
    $check($get('/big') === null && HttpFetcher::$lastError === 'reply too large', 'fake service: a 5 MB reply is refused');
    $check(memory_get_peak_usage() - $before < 1048576, 'fake service: refusing the 5 MB reply used under 1 MB of memory');
    $t0 = microtime(true);
    $check($get('/endless') === null && HttpFetcher::$lastError === 'reply too large' && microtime(true) - $t0 < 3.0, 'fake service: an endless reply is cut off quickly');
    $check($get('/redirect') === null && HttpFetcher::$lastError === 'HTTP 302', 'fake service: redirects are not followed');
    $check($get('/error') === null && HttpFetcher::$lastError === 'HTTP 503', 'fake service: HTTP 503 gives no forecast and the reason is recorded');
    $check($get('/missing') === null && HttpFetcher::$lastError === 'HTTP 404', 'fake service: HTTP 404 gives no forecast');
    $t0 = microtime(true);
    $check($get('/slow', 1) === null && microtime(true) - $t0 < 3.0, 'fake service: a slow reply is abandoned at the timeout');
    $check(HttpFetcher::get($base . '/ok', 2, 3, 5, 'http') === null && HttpFetcher::$lastError === 'reply too large', 'fake service: the size limit is applied as given');
} else {
    fwrite(STDERR, "SKIP  local fake-service checks (could not start a local PHP server)\n");
}

// HttpFetcher refuses anything but https
$check(HttpFetcher::get('http://example.com/') === null && HttpFetcher::get('file:///etc/passwd') === null && HttpFetcher::get('ftp://example.com/x') === null, 'fetcher only allows https URLs');

// =================================================================================
// Cache and back-off
// =================================================================================
$tmpRoot = sys_get_temp_dir() . '/ghca-weather-test-' . bin2hex(random_bytes(4));
register_shutdown_function(static function () use ($tmpRoot): void {
    $rm = static function (string $d) use (&$rm): void {
        foreach (glob($d . '/*') ?: [] as $f) { is_dir($f) ? $rm($f) : @unlink($f); }
        @rmdir($d);
    };
    $rm($tmpRoot);
});
$points = static fn (int $base): array => array_map(static fn (int $i): array => ['temp' => $base + $i, 'rain' => 10, 'icon' => 'sun'], range(0, 12));

$stub = new class implements WeatherProvider {
    public int $calls = 0;
    public ?array $result = null;
    public function hourly(DateTimeImmutable $day): ?array { $this->calls++; return $this->result; }
    public function note(): array { return ['text' => 'stub', 'url' => null]; }
};
$clock = 1_000_000;
$cache = new CachedWeatherProvider($stub, $tmpRoot . '/a', 1800, 21600, 300, static function () use (&$clock): int { return $clock; });
$d1 = $dayOf('2026-12-01');

$stub->result = $points(10);
$check($cache->hourly($d1) === $points(10) && $stub->calls === 1, 'first call fetches');
$clock += 1799;
$check($cache->hourly($d1) === $points(10) && $stub->calls === 1, 'within 30 minutes the cached forecast is used, no new request');
$check($cache->hourly($dayOf('2026-12-02')) === $points(10) && $stub->calls === 2, 'another day is cached separately');
$clock += 2;                                    // now 1801s after the first fetch
$stub->result = $points(20);
$check($cache->hourly($d1) === $points(20) && $stub->calls === 3, 'after 30 minutes it fetches a fresh forecast');

$clock += 1801;
$stub->result = null;                           // the service is now failing
$check($cache->hourly($d1) === $points(20) && $stub->calls === 4, 'service down: last good forecast is still shown');
$clock += 120;
$check($cache->hourly($d1) === $points(20) && $stub->calls === 4, 'service down: no new request for 5 minutes (back-off)');
$clock += 200;                                  // 320s since the failure
$check($cache->hourly($d1) === $points(20) && $stub->calls === 5, 'service down: tries again after 5 minutes');
$stub->result = $points(30);
$clock += 301;
$check($cache->hourly($d1) === $points(30) && $stub->calls === 6, 'service back: fresh forecast replaces the stale one');
$stub->result = null;
$clock += 1801 + 21600;                         // cached forecast older than 6 hours, service still down
$check($cache->hourly($d1) === null, 'service down for over 6 hours: banner is hidden rather than showing old data');

// no cached data at all and the service fails: hidden, and not retried straight away
$stub2 = new class implements WeatherProvider {
    public int $calls = 0;
    public function hourly(DateTimeImmutable $day): ?array { $this->calls++; return null; }
    public function note(): array { return ['text' => '', 'url' => null]; }
};
$c2 = new CachedWeatherProvider($stub2, $tmpRoot . '/b', 1800, 21600, 300, static function () use (&$clock): int { return $clock; });
$check($c2->hourly($d1) === null && $stub2->calls === 1, 'no cache and service down: no forecast');
$clock += 60;
$check($c2->hourly($d1) === null && $stub2->calls === 1, 'no cache and service down: not retried within 5 minutes');

// damaged cache file is ignored
@mkdir($tmpRoot . '/c', 0750, true);
file_put_contents($tmpRoot . '/c/forecast-2026-12-01.json', '{{{ garbage');
$stub->calls = 0;
$stub->result = $points(5);
$c3 = new CachedWeatherProvider($stub, $tmpRoot . '/c', 1800, 21600, 300, static function () use (&$clock): int { return $clock; });
$check($c3->hourly($d1) === $points(5) && $stub->calls === 1, 'damaged cache file is ignored and rewritten');
$check(is_array(json_decode((string) file_get_contents($tmpRoot . '/c/forecast-2026-12-01.json'), true)), 'cache file is valid JSON after the rewrite');
$check(glob($tmpRoot . '/c/*.tmp') === [], 'no temporary files left behind');

// tampered or oversized cache files are ignored, never shown
$tamper = static function (string $dirName, mixed $pointsValue) use ($tmpRoot, $stub, $d1, &$clock): array {
    @mkdir($tmpRoot . '/' . $dirName, 0750, true);
    file_put_contents($tmpRoot . '/' . $dirName . '/forecast-2026-12-01.json', json_encode(['fetched_at' => $clock, 'failed_at' => 0, 'points' => $pointsValue]));
    $stub->calls = 0;
    $stub->result = array_map(static fn (int $i): array => ['temp' => 20 + $i, 'rain' => 10, 'icon' => 'sun'], range(0, 12));
    $c = new CachedWeatherProvider($stub, $tmpRoot . '/' . $dirName, 1800, 21600, 300, static function () use (&$clock): int { return $clock; });

    return [$c->hourly($d1), $stub->calls];
};
$evilPoints = array_map(static fn (int $i): array => ['temp' => 20, 'rain' => 10, 'icon' => '<script>alert(1)</script>'], range(0, 12));
[$got, $calls] = $tamper('t1', $evilPoints);
$check($calls === 1 && $got !== null && $got[0]['icon'] === 'sun', 'cache with a script in an icon is ignored and refetched');
$floatPoints = array_map(static fn (int $i): array => ['temp' => 20.5, 'rain' => 10, 'icon' => 'sun'], range(0, 12));
[$got, $calls] = $tamper('t2', $floatPoints);
$check($calls === 1 && $got[0]['temp'] === 20, 'cache with non-whole temperatures is ignored and refetched');
$absurdPoints = array_map(static fn (int $i): array => ['temp' => 9999, 'rain' => 10, 'icon' => 'sun'], range(0, 12));
[$got, $calls] = $tamper('t3', $absurdPoints);
$check($calls === 1 && $got[0]['temp'] === 20, 'cache with an absurd temperature is ignored and refetched');
[$got, $calls] = $tamper('t4', 'not a list');
$check($calls === 1, 'cache with the wrong shape is ignored and refetched');
@mkdir($tmpRoot . '/t5', 0750, true);
file_put_contents($tmpRoot . '/t5/forecast-2026-12-01.json', str_repeat('x', 100000));
$stub->calls = 0;
$c5 = new CachedWeatherProvider($stub, $tmpRoot . '/t5', 1800, 21600, 300, static function () use (&$clock): int { return $clock; });
$check($c5->hourly($d1) !== null && $stub->calls === 1, 'an oversized cache file is ignored without being loaded');

// unusable cache folder: no forecast and no request (so the service is never hit on every page view)
file_put_contents($tmpRoot . '/afile', 'x');
$stub->calls = 0;
$c4 = new CachedWeatherProvider($stub, $tmpRoot . '/afile/sub', 1800, 21600, 300, static function () use (&$clock): int { return $clock; });
$check($c4->hourly($d1) === null && $stub->calls === 0, 'unusable cache folder: banner hidden and no request made');

// =================================================================================
// Weather::forLauncher with the Open-Meteo provider
// =================================================================================
$fetches = 0;
$fetch = static function (string $u) use (&$fetches, $omBody): ?string { $fetches++; return $omBody('2026-12-01'); };
$cfgOm = ['provider' => 'openmeteo', 'timezone' => 'Australia/Sydney', 'cache_dir' => $tmpRoot . '/launcher'];
$m = Weather::forLauncher($cfgOm, $at('2026-12-01 10:00', $sydney), $fetch);
$check($m !== null && $m['when'] === 'Today' && $m['date'] === 'Tue 1 Dec', 'openmeteo: banner model for today');
$check($m['note'] === ['text' => 'Weather data by Open-Meteo.com', 'url' => 'https://open-meteo.com/'], 'openmeteo: attribution link in the model');
$check($m['parts'][0]['low'] === 6 && $m['parts'][3]['high'] === 18, 'openmeteo: blocks use the 6am to 6pm hours');
Weather::forLauncher($cfgOm, $at('2026-12-01 11:00', $sydney), $fetch);
$check($fetches === 1, 'openmeteo: second page view is served from the cache');
$check(Weather::forLauncher(['provider' => 'openmeteo', 'timezone' => 'Australia/Sydney'], $at('2026-12-01 10:00', $sydney), $fetch) === null, 'openmeteo without a cache folder setting is hidden');
$check(Weather::forLauncher($cfgOm + [], $at('2026-12-01 10:00', $sydney), static fn (string $u): ?string => null) !== null, 'openmeteo: service failure still shows the cached forecast');
$cfgFresh = ['provider' => 'openmeteo', 'timezone' => 'Australia/Sydney', 'cache_dir' => $tmpRoot . '/launcher2'];
$check(Weather::forLauncher($cfgFresh, $at('2026-12-01 10:00', $sydney), static fn (string $u): ?string => null) === null, 'openmeteo: service failure with nothing cached hides the banner');
$m = Weather::forLauncher($cfgOm, $at('2026-12-01 19:00', $sydney), static fn (string $u): ?string => $omBody('2026-12-02'));
$check($m !== null && $m['when'] === 'Tomorrow' && $m['date'] === 'Wed 2 Dec', 'openmeteo: after 6pm Sydney time it asks for and shows tomorrow');

// =================================================================================
// bin/weather-check.php report: Plesk's dialog cuts output after ~500 characters
// =================================================================================
$facts = ['php' => '8.4.28', 'curl' => true, 'fopen' => true, 'provider' => 'off',
          'cache' => 'will be created', 'day' => 'Wed 2 Dec (today)'];
$headOf = static fn (string $text): string => substr($text, 0, (int) strpos($text, 'Hourly'));

[$text, $ok] = CheckReport::build($facts, $points(18), null);
$check($ok === true && strpos($text, "RESULT: OK, live forecast received (13 hours)\n") === 0, 'report: verdict is the first line (success)');
$check(strpos($text, 'Wed 2 Dec (today): 18 to 30 C, rain up to 10%') !== false, 'report: one-line summary of the day');
$check(strlen($headOf($text)) < CheckReport::HEAD_LIMIT, 'report: everything before the hourly list fits well inside the dialog (' . strlen($headOf($text)) . ' chars)');
$check(strpos($text, '6am  18 C') !== false && strpos($text, '12pm  24 C') !== false && strpos($text, '6pm  30 C') !== false, 'report: hourly list uses am/pm labels, 6am to 6pm');
$check(substr_count($text, "\n") === 19, 'report: six summary lines plus all 13 hours');
$check(strpos($text, 'Provider setting: off (set openmeteo to show it)') !== false, 'report: tells you how to switch it on');
[$textOn] = CheckReport::build(['provider' => 'openmeteo'] + $facts, $points(18), null);
$check(strpos($textOn, 'Provider setting: openmeteo' . "\n") !== false, 'report: no hint once openmeteo is set');

[$text, $ok] = CheckReport::build($facts, null, 'HTTP 503');
$check($ok === false && strpos($text, "RESULT: FAILED, no usable forecast\nReason: HTTP 503\n") === 0, 'report: verdict and reason come first (failure)');
$check(strlen($text) < CheckReport::HEAD_LIMIT, 'report: the whole failure report fits well inside the dialog (' . strlen($text) . ' chars)');
[$text] = CheckReport::build($facts, null, str_repeat('x', 500));
$check(strlen($text) < CheckReport::HEAD_LIMIT && strpos($text, '…') !== false, 'report: a very long reason is cut short');
[$text] = CheckReport::build($facts, null, null);
$check(strpos($text, 'Reason: unknown') !== false, 'report: missing reason is shown as unknown');

// The fetcher remembers why a request failed, and clears it on the next call
HttpFetcher::$lastError = 'stale';
$check(HttpFetcher::get('http://example.com/') === null && HttpFetcher::$lastError === 'not an https address', 'fetcher: reason recorded for a refused address');

echo $failures === 0 ? "OK: {$checks} checks passed\n" : "{$failures} of {$checks} checks FAILED\n";
exit($failures === 0 ? 0 : 1);
