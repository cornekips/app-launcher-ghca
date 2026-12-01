<?php

declare(strict_types=1);

namespace Ghca\Platforms\Weather;

use DateTimeImmutable;

/**
 * A source of hourly forecast data for the launcher's weather banner.
 *
 * To add a real provider, implement this interface and register it in
 * Weather::provider(). Nothing else in the launcher needs to change.
 */
interface WeatherProvider
{
    /**
     * Hourly points for the given local day, from 6am to 6pm inclusive:
     * exactly 13 entries, each ['temp' => int (deg C), 'rain' => int (0-100, % chance), 'icon' => string].
     * Icons are one of Forecast::ICONS. Return null if the forecast is unavailable.
     *
     * @return list<array{temp:int,rain:int,icon:string}>|null
     */
    public function hourly(DateTimeImmutable $day): ?array;

    /**
     * Text shown under the banner. 'url' is optional, and is required when the
     * provider's licence demands a link (for example CC BY attribution).
     *
     * @return array{text:string,url:?string}
     */
    public function note(): array;
}
