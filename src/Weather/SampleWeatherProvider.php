<?php

declare(strict_types=1);

namespace Ghca\Platforms\Weather;

use DateTimeImmutable;

/**
 * Made-up but stable figures (the same date always gives the same forecast).
 * For previewing the banner only: it is labelled "Sample data" on the page.
 */
final class SampleWeatherProvider implements WeatherProvider
{
    private const TEMPS = [18, 19, 21, 23, 24, 26, 27, 28, 28, 27, 26, 24, 22];
    private const RAIN = [5, 5, 5, 10, 10, 10, 15, 20, 30, 35, 30, 20, 15];

    public function hourly(DateTimeImmutable $day): ?array
    {
        $seed = crc32($day->format('Y-m-d'));
        $shift = ($seed % 5) - 2;                 // -2 .. +2 degrees
        $wet = (($seed >> 3) % 3) * 25;           // 0, 25 or 50 extra % chance of rain

        $points = [];
        foreach (self::TEMPS as $i => $temp) {
            $rain = min(95, self::RAIN[$i] + $wet);
            $points[] = [
                'temp' => $temp + $shift,
                'rain' => $rain,
                'icon' => match (true) {
                    $rain >= 60 => 'rain',
                    $rain >= 35 => 'cloud',
                    $rain >= 15 => 'part',
                    default => 'sun',
                },
            ];
        }

        return $points;
    }

    public function note(): array
    {
        return ['text' => 'Sample data, not a real forecast', 'url' => null];
    }
}
