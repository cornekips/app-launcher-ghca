<?php

declare(strict_types=1);

namespace Ghca\Platforms\Weather;

/**
 * Builds the text printed by bin/weather-check.php.
 *
 * Plesk's "Run Now" dialog cuts long output after roughly 500 characters, so the verdict
 * and the key facts come first in a few short lines, and the hour-by-hour list comes last.
 */
final class CheckReport
{
    /** Everything before the hourly list must stay under this many characters. */
    public const HEAD_LIMIT = 400;

    /**
     * @param array{php:string,curl:bool,fopen:bool,provider:string,cache:string,day:string} $facts
     * @param list<array{temp:int,rain:int,icon:string}>|null $points
     * @return array{0:string,1:bool} the text, and whether the check passed
     */
    public static function build(array $facts, ?array $points, ?string $reason): array
    {
        $lines = [];
        $ok = $points !== null;

        if ($ok) {
            $temps = array_column($points, 'temp');
            $lines[] = 'RESULT: OK, live forecast received (' . count($points) . ' hours)';
            $lines[] = sprintf('%s: %d to %d C, rain up to %d%%', $facts['day'], min($temps), max($temps), max(array_column($points, 'rain')));
        } else {
            $lines[] = 'RESULT: FAILED, no usable forecast';
            $lines[] = 'Reason: ' . self::cut($reason ?? 'unknown', 70);
            $lines[] = 'Likely: cannot reach api.open-meteo.com, service busy (503), or odd reply';
            $lines[] = 'Forecast day: ' . $facts['day'];
        }

        $lines[] = 'Provider setting: ' . $facts['provider'] . ($facts['provider'] === 'openmeteo' ? '' : ' (set openmeteo to show it)');
        $lines[] = 'Cache folder: ' . $facts['cache'];
        $lines[] = 'PHP ' . $facts['php'] . ', curl: ' . ($facts['curl'] ? 'yes' : 'no') . ', url_fopen: ' . ($facts['fopen'] ? 'on' : 'off');

        if ($ok) {
            $lines[] = 'Hourly (Sydney time):';
            foreach ($points as $i => $p) {
                $lines[] = sprintf('%s  %d C  rain %d%%  %s', self::hourLabel(6 + $i), $p['temp'], $p['rain'], $p['icon']);
            }
        }

        return [implode("\n", $lines) . "\n", $ok];
    }

    private static function hourLabel(int $hour): string
    {
        return ($hour % 12 === 0 ? 12 : $hour % 12) . ($hour < 12 ? 'am' : 'pm');
    }

    private static function cut(string $text, int $max): string
    {
        $text = trim((string) preg_replace('/\s+/', ' ', $text));

        return mb_strlen($text) > $max ? mb_substr($text, 0, $max - 1) . '…' : $text;
    }
}
