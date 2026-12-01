<?php

declare(strict_types=1);

namespace Ghca\Platforms\Weather;

use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Entry point used by the launcher page. Returns null (so the banner is simply
 * not shown) when weather is switched off, misconfigured, or the provider fails.
 */
final class Weather
{
    public const PLACE = 'Parramatta';

    /**
     * @param array{provider?:string,timezone?:string,cache_dir?:string} $config
     * @param callable(string):?string|null $fetch replaces the web request (for tests)
     * @return array<string,mixed>|null
     */
    public static function forLauncher(array $config, ?DateTimeImmutable $now = null, ?callable $fetch = null): ?array
    {
        $providerName = strtolower((string) ($config['provider'] ?? 'off'));
        if ($providerName === '' || $providerName === 'off') {
            return null;
        }

        try {
            $timezone = (string) ($config['timezone'] ?? 'Australia/Sydney');
            $provider = self::provider($providerName, $timezone, (string) ($config['cache_dir'] ?? ''), $fetch);
            if ($provider === null) {
                error_log('[GHCA] Unknown WEATHER_PROVIDER "' . $providerName . '"; weather banner hidden.');
                return null;
            }

            $tz = new DateTimeZone($timezone);
            $nowLocal = ($now ?? new DateTimeImmutable('now'))->setTimezone($tz);
            [$day, $isToday] = Forecast::dayToShow($nowLocal);

            $points = $provider->hourly($day);
            if ($points === null) {
                return null;
            }
            $model = Forecast::build($points, $day, $isToday, self::PLACE);
            if ($model === null) {
                return null;
            }
            $model['note'] = $provider->note();

            return $model;
        } catch (Throwable $e) {
            error_log('[GHCA] Weather banner failed: ' . $e->getMessage());
            return null;
        }
    }

    private static function provider(string $name, string $timezone, string $cacheDir, ?callable $fetch): ?WeatherProvider
    {
        return match ($name) {
            'sample' => new SampleWeatherProvider(),
            'openmeteo' => $cacheDir === '' ? null : new CachedWeatherProvider(new OpenMeteoProvider($fetch, $timezone), $cacheDir),
            default => null,
        };
    }
}
