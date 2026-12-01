<?php

declare(strict_types=1);

/**
 * Plain-PHP tests for the weather banner logic. No Composer or framework needed:
 *
 *     php tests/weather_test.php
 *
 * Exits with status 1 if anything fails.
 */

use Ghca\Platforms\Weather\Forecast;
use Ghca\Platforms\Weather\SampleWeatherProvider;
use Ghca\Platforms\Weather\Weather;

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

echo $failures === 0 ? "OK: {$checks} checks passed\n" : "{$failures} of {$checks} checks FAILED\n";
exit($failures === 0 ? 0 : 1);
