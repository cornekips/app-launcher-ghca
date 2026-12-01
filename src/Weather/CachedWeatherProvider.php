<?php

declare(strict_types=1);

namespace Ghca\Platforms\Weather;

use DateTimeImmutable;

/**
 * Keeps forecasts on disk so the weather service is called only a few times an hour,
 * however many people open the launcher.
 *
 *  - A forecast is reused for $ttl seconds (default 30 minutes).
 *  - If the service fails, the last good forecast is still shown for up to $staleMax
 *    seconds (default 6 hours), and the service is not asked again for $retryAfter
 *    seconds (default 5 minutes), so an outage never means a call per page view.
 *  - If the cache folder cannot be used, no forecast is shown (and the problem is
 *    logged) rather than calling the service on every page view.
 */
final class CachedWeatherProvider implements WeatherProvider
{
    private const MAX_FILE_BYTES = 65536;

    /** @var callable():int */
    private $clock;

    /** @param callable():int|null $clock returns the current Unix time (for tests) */
    public function __construct(
        private WeatherProvider $inner,
        private string $dir,
        private int $ttl = 1800,
        private int $staleMax = 21600,
        private int $retryAfter = 300,
        ?callable $clock = null
    ) {
        $this->clock = $clock ?? static fn (): int => time();
    }

    public function hourly(DateTimeImmutable $day): ?array
    {
        if (!$this->ensureDir()) {
            return null;
        }

        $file = $this->dir . '/' . $this->key($day) . '.json';
        $now = ($this->clock)();
        $entry = $this->read($file);

        $points = $entry['points'] ?? null;
        if (!Forecast::validPoints($points)) {
            $points = null;   // damaged or tampered cache data is ignored, never shown
        }
        $fetchedAt = (int) ($entry['fetched_at'] ?? 0);
        $failedAt = (int) ($entry['failed_at'] ?? 0);

        if ($points !== null && $now - $fetchedAt < $this->ttl) {
            return $points;
        }
        if ($failedAt > 0 && $now - $failedAt < $this->retryAfter) {
            return $this->stale($points, $fetchedAt, $now);
        }

        $fresh = $this->inner->hourly($day);
        if ($fresh !== null) {
            $this->write($file, ['fetched_at' => $now, 'failed_at' => 0, 'points' => $fresh]);

            return $fresh;
        }

        $this->write($file, ['fetched_at' => $fetchedAt, 'failed_at' => $now, 'points' => $points]);

        return $this->stale($points, $fetchedAt, $now);
    }

    public function note(): array
    {
        return $this->inner->note();
    }

    /** @return list<array{temp:int,rain:int,icon:string}>|null */
    private function stale(?array $points, int $fetchedAt, int $now): ?array
    {
        return ($points !== null && $now - $fetchedAt < $this->staleMax) ? $points : null;
    }

    private function key(DateTimeImmutable $day): string
    {
        return 'forecast-' . $day->format('Y-m-d');
    }

    private function ensureDir(): bool
    {
        if (!is_dir($this->dir) && !@mkdir($this->dir, 0750, true) && !is_dir($this->dir)) {
            error_log('[GHCA] Weather cache folder cannot be created: ' . $this->dir . '; weather banner hidden.');
            return false;
        }
        if (!is_writable($this->dir)) {
            error_log('[GHCA] Weather cache folder is not writable: ' . $this->dir . '; weather banner hidden.');
            return false;
        }

        return true;
    }

    /** @return array<string,mixed> */
    private function read(string $file): array
    {
        // A real cache file is about 1 KB; ignore anything bigger rather than load it.
        $raw = @file_get_contents($file, false, null, 0, self::MAX_FILE_BYTES + 1);
        $data = ($raw === false || strlen($raw) > self::MAX_FILE_BYTES) ? null : json_decode($raw, true, 8);

        return is_array($data) ? $data : [];
    }

    /** @param array<string,mixed> $data */
    private function write(string $file, array $data): void
    {
        $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, json_encode($data)) === false || !@rename($tmp, $file)) {
            @unlink($tmp);
            error_log('[GHCA] Weather cache could not be written: ' . $file);
        }
    }
}
