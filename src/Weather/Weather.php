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
     * @param array{provider?:string,timezone?:string} $config
     * @return array<string,mixed>|null
     */
    public static function forLauncher(array $config, ?DateTimeImmutable $now = null): ?array
    {
        $providerName = strtolower((string) ($config['provider'] ?? 'off'));
        if ($providerName === '' || $providerName === 'off') {
            return null;
        }

        try {
            $provider = self::provider($providerName);
            if ($provider === null) {
                error_log('[GHCA] Unknown WEATHER_PROVIDER "' . $providerName . '"; weather banner hidden.');
                return null;
            }

            $tz = new DateTimeZone((string) ($config['timezone'] ?? 'Australia/Sydney'));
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

    private static function provider(string $name): ?WeatherProvider
    {
        return match ($name) {
            'sample' => new SampleWeatherProvider(),
            default => null,
        };
    }
}
