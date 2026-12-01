<?php
/** @var array $apps */
/** @var array $communication */
/** @var array|null $weather */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>GHCA Systems &mdash; App Launcher</title>
    <link rel="stylesheet" href="<?= h(asset_url('/assets/css/app.css')) ?>">
</head>
<body>
<div class="launcher">
    <main class="launcher__apps">
        <header class="launcher__header">
            <div class="brand">
                <img class="brand__mark" src="<?= h(asset_url('/assets/img/logo.png')) ?>" alt="GHCA Systems">
                <span class="brand__name">GHCA Systems</span>
            </div>
            <?php if (!empty($apps)): ?>
                <div class="search-box">
                    <input type="search" id="app-search" placeholder="Search applications..." aria-label="Search applications">
                </div>
            <?php endif; ?>
        </header>

        <div class="hero-row">
            <div class="hero-row__greet">
                <h1 class="launcher__title" id="greeting">Welcome</h1>
                <p class="launcher__subtitle" id="greeting-sub">Select an application to get started.</p>
            </div>
            <?php if (!empty($weather)): ?>
                <div class="hero-row__weather">
                    <?php include __DIR__ . '/partials/weather-banner.php'; ?>
                </div>
            <?php endif; ?>
        </div>

        <section class="launcher__section" id="recent" aria-labelledby="recent-heading" hidden>
            <h2 class="section-title" id="recent-heading">Recently used</h2>
            <div class="recent-list" id="recent-list"></div>
        </section>

        <?php if (empty($apps)): ?>
            <p class="empty-state">No applications have been published yet. Please check back soon.</p>
        <?php else: ?>
            <h2 class="section-title" id="all-heading">All applications</h2>
            <div class="app-grid" id="app-grid" aria-labelledby="all-heading">
                <?php foreach ($apps as $app): ?>
                    <a class="app-tile"
                       data-id="<?= (int) $app['id'] ?>"
                       data-tag="<?= h((string) ($app['tag'] ?? '')) ?>"
                       data-name="<?= h(mb_strtolower($app['name'])) ?>"
                       href="<?= h($app['url']) ?>"
                       <?= !empty($app['open_in_new_tab']) && \Ghca\Platforms\Core\AppUrl::isWebUrl((string) $app['url']) ? 'target="_blank" rel="noopener noreferrer"' : '' ?>>
                        <?php if ($tagLabel = app_tag_label($app['tag'] ?? null)): ?>
                            <span class="tag-badge tag-badge--<?= h($app['tag']) ?>"><?= h($tagLabel) ?></span>
                        <?php endif; ?>
                        <span class="app-tile__icon">
                            <?php if (!empty($app['icon_path'])): ?>
                                <img src="/assets/uploads/<?= h($app['icon_path']) ?>" alt="" loading="lazy">
                            <?php else: ?>
                                <span class="app-tile__fallback"><?= h(mb_substr($app['name'], 0, 1)) ?></span>
                            <?php endif; ?>
                        </span>
                        <span class="app-tile__name"><?= h($app['name']) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>

    <aside class="launcher__comms">
        <?php if (!empty($communication['banner_image_path'])): ?>
            <?php
                $bannerImg = '<img src="/assets/uploads/' . h($communication['banner_image_path'])
                    . '" alt="' . h($communication['banner_alt_text'] ?? '') . '" class="comms__banner-img">';
            ?>
            <?php if (!empty($communication['banner_link_url'])): ?>
                <a href="<?= h($communication['banner_link_url']) ?>" target="_blank" rel="noopener noreferrer" class="comms__banner-link">
                    <?= $bannerImg ?>
                </a>
            <?php else: ?>
                <?= $bannerImg ?>
            <?php endif; ?>
        <?php endif; ?>

        <div class="comms__card">
            <?php /* html_content is sanitized with HTMLPurifier at save time in CommunicationController — safe to output raw here. */ ?>
            <div class="comms__content"><?= $communication['html_content'] ?? '' ?></div>

            <?php if (!empty($communication['updated_at'])): ?>
                <p class="comms__updated">Last updated <?= h(date('M j, Y', strtotime((string) $communication['updated_at']))) ?></p>
            <?php endif; ?>
        </div>
    </aside>
</div>
<script src="<?= h(asset_url('/assets/js/launcher.js')) ?>" defer></script>
</body>
</html>
