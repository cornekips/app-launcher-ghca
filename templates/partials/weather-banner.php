<?php
/**
 * Weather banner for the launcher. Expects $weather (see Ghca\Platforms\Weather\Forecast::build()).
 * All colours/sizes come from app.css; no inline styles (the site's CSP forbids them).
 *
 * @var array<string,mixed> $weather
 */
$iconNames = ['sun' => 'Sunny', 'part' => 'Partly cloudy', 'cloud' => 'Cloudy', 'rain' => 'Rain'];
$icon = static fn (string $name): string =>
    '<svg class="weather__icon" viewBox="0 0 32 32" aria-hidden="true" focusable="false"><use href="#wx-' . h($name) . '"></use></svg>';
?>
<svg class="weather-sprite" width="0" height="0" aria-hidden="true" focusable="false">
    <defs>
        <symbol id="wx-sun" viewBox="0 0 32 32"><circle cx="16" cy="16" r="6" fill="#f5b301"/><g stroke="#f5b301" stroke-width="2" stroke-linecap="round"><path d="M16 3v4M16 25v4M3 16h4M25 16h4M6.8 6.8l2.8 2.8M22.4 22.4l2.8 2.8M6.8 25.2l2.8-2.8M22.4 9.6l2.8-2.8"/></g></symbol>
        <symbol id="wx-part" viewBox="0 0 32 32"><circle cx="11" cy="11" r="5" fill="#f5b301"/><g stroke="#f5b301" stroke-width="2" stroke-linecap="round"><path d="M11 2v3M2 11h3M4.6 4.6l2 2M17.4 4.6l-2 2"/></g><path d="M11 27h12a5 5 0 0 0 .6-9.96A7 7 0 0 0 10.2 19 4.2 4.2 0 0 0 11 27z" fill="#94a3b8"/></symbol>
        <symbol id="wx-cloud" viewBox="0 0 32 32"><path d="M9 26h14a5.5 5.5 0 0 0 .7-10.95A8 8 0 0 0 8.2 17 4.6 4.6 0 0 0 9 26z" fill="#94a3b8"/></symbol>
        <symbol id="wx-rain" viewBox="0 0 32 32"><path d="M9 20h14a5.5 5.5 0 0 0 .7-10.95A8 8 0 0 0 8.2 11 4.6 4.6 0 0 0 9 20z" fill="#94a3b8"/><g stroke="#3b82f6" stroke-width="2.2" stroke-linecap="round"><path d="M11 23l-1.5 4M16.5 23L15 27M22 23l-1.5 4"/></g></symbol>
    </defs>
</svg>
<section class="weather" aria-label="<?= h($weather['place'] . ' forecast, ' . strtolower((string) $weather['when'])) ?>">
    <div class="weather__main">
        <?= $icon((string) $weather['icon']) ?>
        <div class="weather__temp">
            <b><?= (int) $weather['high'] ?>&deg;<span class="sr-only"> high</span></b>
            <span><?= (int) $weather['low'] ?>&deg;<span class="sr-only"> low</span></span>
        </div>
        <div class="weather__summary">
            <b><?= h((string) $weather['summary']) ?></b>
            <span><?= h((string) $weather['place']) ?></span>
            <span><?= h((string) $weather['when']) ?> &middot; <?= h((string) $weather['date']) ?></span>
        </div>
    </div>
    <ul class="weather__parts">
        <?php foreach ($weather['parts'] as $part): ?>
            <li class="weather-part">
                <span class="weather-part__time"><?= h((string) $part['label']) ?></span>
                <?= $icon((string) $part['icon']) ?>
                <span class="sr-only"><?= h($iconNames[$part['icon']] ?? '') ?></span>
                <b class="weather-part__temp"><?= (int) $part['low'] ?>&ndash;<?= (int) $part['high'] ?>&deg;</b>
                <span class="weather-part__rain"><?= (int) $part['rain'] ?>% rain</span>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
<?php if (!empty($weather['note']['text'])): ?>
    <p class="weather-note">
        <?php if (!empty($weather['note']['url'])): ?>
            <a href="<?= h((string) $weather['note']['url']) ?>" target="_blank" rel="noopener noreferrer"><?= h((string) $weather['note']['text']) ?></a>
        <?php else: ?>
            <?= h((string) $weather['note']['text']) ?>
        <?php endif; ?>
    </p>
<?php endif; ?>
