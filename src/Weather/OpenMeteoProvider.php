<?php

declare(strict_types=1);

namespace Ghca\Platforms\Weather;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Hourly forecast for Parramatta from Open-Meteo's free API (https://open-meteo.com/).
 * No account or key is needed. The free API is for non-commercial use, and the data
 * is CC BY 4.0, so the page must show the attribution link returned by note().
 *
 * Times are requested as Unix timestamps and converted to Sydney time here, so
 * daylight-saving changeover days still give the right 6am to 6pm hours.
 */
final class OpenMeteoProvider implements WeatherProvider
{
    private const ENDPOINT = 'https://api.open-meteo.com/v1/forecast';
    private const LATITUDE = '-33.815';
    private const LONGITUDE = '151.0011';

    /** A three-day request has 72 hourly entries; anything far bigger is not a real reply. */
    private const MAX_ENTRIES = 200;
    private const MAX_JSON_DEPTH = 8;

    /** Plausible air temperatures for Sydney (deg C); outside this the reply is treated as corrupt. */
    private const TEMP_MIN = -20.0;
    private const TEMP_MAX = 60.0;

    /** @var callable(string):?string */
    private $fetch;
    private DateTimeZone $tz;

    /** @param callable(string):?string|null $fetch returns the response body for a URL, or null on failure */
    public function __construct(?callable $fetch = null, string $timezone = 'Australia/Sydney')
    {
        $this->fetch = $fetch ?? static fn (string $url): ?string => HttpFetcher::get($url);
        $this->tz = new DateTimeZone($timezone);
    }

    public function hourly(DateTimeImmutable $day): ?array
    {
        $body = ($this->fetch)($this->url($day));
        if ($body === null) {
            return null;
        }

        return $this->parse($body, $day);
    }

    public function note(): array
    {
        return ['text' => 'Weather data by Open-Meteo.com', 'url' => 'https://open-meteo.com/'];
    }

    public function url(DateTimeImmutable $day): string
    {
        $local = $day->setTimezone($this->tz);

        return self::ENDPOINT . '?' . http_build_query([
            'latitude' => self::LATITUDE,
            'longitude' => self::LONGITUDE,
            'hourly' => 'temperature_2m,precipitation_probability,weather_code',
            'timezone' => $this->tz->getName(),
            'timeformat' => 'unixtime',
            // One day either side, filtered in PHP, so a daylight-saving changeover cannot cut the window.
            'start_date' => $local->modify('-1 day')->format('Y-m-d'),
            'end_date' => $local->modify('+1 day')->format('Y-m-d'),
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Reads the reply defensively. Only three things are ever taken from it, each as a plain
     * number (never as text): the hour, the temperature and the weather code (plus the
     * rain chance). Anything else in the reply is ignored, so nothing the service sends can
     * reach the page as markup or text. A reply that is unusual in any way gives no forecast.
     *
     * @return list<array{temp:int,rain:int,icon:string}>|null
     */
    public function parse(string $body, DateTimeImmutable $day): ?array
    {
        $data = json_decode($body, true, self::MAX_JSON_DEPTH);
        if (!is_array($data) || !empty($data['error']) || !isset($data['hourly']) || !is_array($data['hourly'])) {
            return null;
        }
        $hourly = $data['hourly'];
        foreach (['time', 'temperature_2m', 'weather_code'] as $key) {
            if (!isset($hourly[$key]) || !is_array($hourly[$key]) || count($hourly[$key]) > self::MAX_ENTRIES) {
                return null;
            }
        }
        $rain = [];
        if (isset($hourly['precipitation_probability'])) {
            if (!is_array($hourly['precipitation_probability']) || count($hourly['precipitation_probability']) > self::MAX_ENTRIES) {
                return null;
            }
            $rain = $hourly['precipitation_probability'];
        }

        $local = $day->setTimezone($this->tz)->setTime(0, 0);
        $wantedDate = $local->format('Y-m-d');
        $windowStart = $local->modify('-3 days')->getTimestamp();
        $windowEnd = $local->modify('+4 days')->getTimestamp();

        $points = [];
        foreach ($hourly['time'] as $i => $rawTime) {
            $time = $this->localTime($rawTime, $windowStart, $windowEnd);
            if ($time === null || $time->format('Y-m-d') !== $wantedDate) {
                continue;
            }
            $hour = (int) $time->format('G');
            if ($hour < 6 || $hour > 18) {
                continue;
            }

            $temp = self::number($hourly['temperature_2m'][$i] ?? null, self::TEMP_MIN, self::TEMP_MAX);
            $code = self::number($hourly['weather_code'][$i] ?? null, -1e9, 1e9);
            if ($temp === null || $code === null) {
                return null;   // a missing, odd or absurd hour makes the whole day unreliable
            }
            $chance = 0.0;
            if (array_key_exists($i, $rain) && $rain[$i] !== null) {
                $chance = self::number($rain[$i], 0.0, 100.0);
                if ($chance === null) {
                    return null;
                }
            }

            $points[$hour - 6] = [
                'temp' => (int) round($temp),
                'rain' => (int) round($chance),
                'icon' => self::iconFor($code >= 0 && $code <= 99 ? (int) $code : -1),
            ];
        }

        if (count($points) !== 13) {
            return null;
        }
        ksort($points);

        return array_values($points);
    }

    /** A real JSON number (not text, not a list), finite, and between $min and $max; otherwise null. */
    private static function number(mixed $value, float $min, float $max): ?float
    {
        if (!is_int($value) && !is_float($value)) {
            return null;
        }
        $value = (float) $value;

        return (is_finite($value) && $value >= $min && $value <= $max) ? $value : null;
    }

    /** WMO weather interpretation codes, as listed in Open-Meteo's documentation. */
    public static function iconFor(int $code): string
    {
        return match (true) {
            $code === 0, $code === 1 => 'sun',
            $code === 2 => 'part',
            $code === 3, $code === 45, $code === 48 => 'cloud',
            ($code >= 51 && $code <= 67), ($code >= 71 && $code <= 77),
            ($code >= 80 && $code <= 86), ($code >= 95 && $code <= 99) => 'rain',   // any kind of precipitation or thunder
            default => 'cloud',
        };
    }

    /** Accepts only a Unix time near the wanted day, or ISO text in one strict format; anything else is skipped. */
    private function localTime(mixed $raw, int $windowStart, int $windowEnd): ?DateTimeImmutable
    {
        if (is_int($raw)) {
            return ($raw >= $windowStart && $raw <= $windowEnd)
                ? (new DateTimeImmutable('@' . $raw))->setTimezone($this->tz) : null;
        }
        if (is_string($raw) && strlen($raw) <= 32
            && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(?::\d{2})?(?:Z|[+-]\d{2}:?\d{2})?$/', $raw) === 1) {
            try {
                // ISO text without an offset is already local time; with an offset it is converted.
                $time = (new DateTimeImmutable($raw, $this->tz))->setTimezone($this->tz);
            } catch (\Exception) {
                return null;
            }

            return ($time->getTimestamp() >= $windowStart && $time->getTimestamp() <= $windowEnd) ? $time : null;
        }

        return null;
    }
}
