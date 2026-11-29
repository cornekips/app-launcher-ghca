<?php
/** @var int $appCount */
/** @var int $activeCount */
$activeNav = 'dashboard';
require __DIR__ . '/partials/header.php';
?>
<h1>Dashboard</h1>
<div class="stat-cards">
    <div class="stat-card">
        <span class="stat-card__value"><?= (int) $appCount ?></span>
        <span class="stat-card__label">Total applications</span>
    </div>
    <div class="stat-card">
        <span class="stat-card__value"><?= (int) $activeCount ?></span>
        <span class="stat-card__label">Active &amp; visible</span>
    </div>
</div>
<div class="form-actions">
    <a class="button" href="/admin/apps">Manage applications</a>
    <a class="button button--secondary" href="/admin/communications">Edit communications panel</a>
</div>
<?php require __DIR__ . '/partials/footer.php'; ?>
