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

    /** @return list<array{temp:int,rain:int,icon:string}>|null */
    public function parse(string $body, DateTimeImmutable $day): ?array
    {
        $data = json_decode($body, true);
        if (!is_array($data) || !empty($data['error']) || !isset($data['hourly']) || !is_array($data['hourly'])) {
            return null;
        }
        $hourly = $data['hourly'];
        foreach (['time', 'temperature_2m', 'weather_code'] as $key) {
            if (!isset($hourly[$key]) || !is_array($hourly[$key])) {
                return null;
            }
        }
        $rain = isset($hourly['precipitation_probability']) && is_array($hourly['precipitation_probability'])
            ? $hourly['precipitation_probability'] : [];

        $wantedDate = $day->setTimezone($this->tz)->format('Y-m-d');
        $points = [];
        foreach ($hourly['time'] as $i => $rawTime) {
            $time = $this->localTime($rawTime);
            if ($time === null || $time->format('Y-m-d') !== $wantedDate) {
                continue;
            }
            $hour = (int) $time->format('G');
            if ($hour < 6 || $hour > 18) {
                continue;
            }
            $temp = $hourly['temperature_2m'][$i] ?? null;
            $code = $hourly['weather_code'][$i] ?? null;
            if (!is_numeric($temp) || !is_numeric($code)) {
                return null;   // an incomplete hour makes the whole day unreliable
            }
            $chance = $rain[$i] ?? null;
            $points[$hour - 6] = [
                'temp' => (int) round((float) $temp),
                'rain' => is_numeric($chance) ? max(0, min(100, (int) round((float) $chance))) : 0,
                'icon' => self::iconFor((int) $code),
            ];
        }

        if (count($points) !== 13) {
            return null;
        }
        ksort($points);

        return array_values($points);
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

    private function localTime(mixed $raw): ?DateTimeImmutable
    {
        if (is_int($raw) || (is_string($raw) && ctype_digit($raw))) {
            return (new DateTimeImmutable('@' . (int) $raw))->setTimezone($this->tz);
        }
        if (is_string($raw)) {
            try {
                // ISO text without an offset is already local time; with an offset it is converted.
                return (new DateTimeImmutable($raw, $this->tz))->setTimezone($this->tz);
            } catch (\Exception) {
                return null;
            }
        }

        return null;
    }
}
