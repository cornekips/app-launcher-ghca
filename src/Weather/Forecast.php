<?php

declare(strict_types=1);

namespace Ghca\Platforms\Weather;

use DateTimeImmutable;

/**
 * Turns 13 hourly points (6am to 6pm) into the model the banner template shows.
 */
final class Forecast
{
    public const ICONS = ['sun', 'part', 'cloud', 'rain'];

    /** Hour of the day (local time) from which the banner shows tomorrow instead of today. */
    public const SWITCH_HOUR = 18;

    private const PARTS = [
        ['6–9am', 0, 3],
        ['9am–12pm', 3, 6],
        ['12–3pm', 6, 9],
        ['3–6pm', 9, 12],
    ];

    /** Which day to show: today until 6pm, then tomorrow. Time is the visitor-independent local time. */
    public static function dayToShow(DateTimeImmutable $nowLocal): array
    {
        $isToday = (int) $nowLocal->format('G') < self::SWITCH_HOUR;
        $day = $isToday ? $nowLocal : $nowLocal->modify('+1 day');

        return [$day->setTime(0, 0), $isToday];
    }

    /**
     * True only for exactly 13 points that are whole numbers in a plausible range with icons from
     * our own list. Used for every provider and for data read back from the cache, so nothing else
     * can ever reach the page.
     */
    public static function validPoints(mixed $points): bool
    {
        if (!is_array($points) || count($points) !== 13 || !array_is_list($points)) {
            return false;
        }
        foreach ($points as $p) {
            if (!is_array($p) || !isset($p['temp'], $p['rain'], $p['icon'])
                || !is_int($p['temp']) || $p['temp'] < -20 || $p['temp'] > 60
                || !is_int($p['rain']) || $p['rain'] < 0 || $p['rain'] > 100
                || !is_string($p['icon']) || !in_array($p['icon'], self::ICONS, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<array{temp:int,rain:int,icon:string}> $points
     * @return array<string,mixed>|null null when the points are not usable
     */
    public static function build(array $points, DateTimeImmutable $day, bool $isToday, string $place): ?array
    {
        if (!self::validPoints($points)) {
            return null;
        }

        $temps = array_column($points, 'temp');
        $icons = array_column($points, 'icon');

        $parts = [];
        foreach (self::PARTS as [$label, $from, $to]) {
            $slice = array_slice($points, $from, $to - $from + 1);
            $sliceTemps = array_column($slice, 'temp');
            $parts[] = [
                'label' => $label,
                'icon' => self::dominantIcon(array_column($slice, 'icon')),
                'low' => min($sliceTemps),
                'high' => max($sliceTemps),
                'rain' => max(array_column($slice, 'rain')),
            ];
        }

        return [
            'place' => $place,
            'when' => $isToday ? 'Today' : 'Tomorrow',
            'date' => $day->format('D j M'),
            'high' => max($temps),
            'low' => min($temps),
            'summary' => self::summary($icons),
            'icon' => self::summaryIcon($icons),
            'parts' => $parts,
        ];
    }

    /** @param list<string> $icons */
    private static function summary(array $icons): string
    {
        $count = array_count_values($icons);
        $rainy = $count['rain'] ?? 0;
        $sun = $count['sun'] ?? 0;
        $cloud = $count['cloud'] ?? 0;
        $sunnyish = $sun + ($count['part'] ?? 0);

        return match (true) {
            $rainy >= 6 => 'Rain',
            $rainy >= 2 => 'Showers',
            $sun >= 8 => 'Sunny',
            $sunnyish >= 8 => 'Mostly sunny',
            $cloud >= 8 => 'Cloudy',
            default => 'Partly cloudy',
        };
    }

    /** @param list<string> $icons */
    private static function summaryIcon(array $icons): string
    {
        $count = array_count_values($icons);

        return match (true) {
            ($count['rain'] ?? 0) >= 2 => 'rain',
            ($count['sun'] ?? 0) >= 8 => 'sun',
            ($count['sun'] ?? 0) + ($count['part'] ?? 0) >= 8 => 'part',
            ($count['cloud'] ?? 0) >= 8 => 'cloud',
            default => 'part',
        };
    }

    /**
     * Most common icon in a block of hours; on a tie the "worse" weather wins
     * (rain, then cloud, then part-cloud, then sun).
     *
     * @param list<string> $icons
     */
    private static function dominantIcon(array $icons): string
    {
        $count = array_count_values($icons);
        $best = 'sun';
        $bestCount = -1;
        foreach (['sun', 'part', 'cloud', 'rain'] as $icon) {   // later (worse) icons win ties
            $n = $count[$icon] ?? 0;
            if ($n >= $bestCount && $n > 0) {
                $best = $icon;
                $bestCount = $n;
            }
        }

        return $best;
    }
}
