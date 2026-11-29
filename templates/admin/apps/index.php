<?php
/** @var array $apps */
/** @var ?string $success */
/** @var ?string $error */
$activeNav = 'apps';
require __DIR__ . '/../partials/header.php';
?>
<div class="page-header">
    <h1>Applications</h1>
    <a class="button" href="/admin/apps/create">Add application</a>
</div>

<?php if (!empty($success)): ?><p class="alert alert--success"><?= h($success) ?></p><?php endif; ?>
<?php if (!empty($error)): ?><p class="alert alert--error"><?= h($error) ?></p><?php endif; ?>

<?php if (empty($apps)): ?>
    <p>No applications yet. Add your first one above.</p>
<?php else: ?>
<div style="overflow-x:auto;">
<table class="data-table">
    <thead>
        <tr>
            <th>Icon</th>
            <th>Name</th>
            <th>Tag</th>
            <th>URL</th>
            <th>Status</th>
            <th>Order</th>
            <th></th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ($apps as $app): ?>
        <tr>
            <td>
                <?php if (!empty($app['icon_path'])): ?>
                    <img class="table-icon" src="/assets/uploads/<?= h($app['icon_path']) ?>" alt="">
                <?php endif; ?>
            </td>
            <td><?= h($app['name']) ?></td>
            <td>
                <?php if ($tagLabel = app_tag_label($app['tag'] ?? null)): ?>
                    <span class="tag-badge tag-badge--<?= h($app['tag']) ?>"><?= h($tagLabel) ?></span>
                <?php endif; ?>
            </td>
            <td class="truncate"><?= h($app['url']) ?></td>
            <td><?= (int) $app['is_active'] === 1 ? 'Active' : 'Hidden' ?></td>
            <td>
                <form method="post" action="/admin/apps/<?= (int) $app['id'] ?>/move-up" class="inline-form">
                    <?= csrf_field() ?>
                    <button type="submit" class="icon-button" aria-label="Move up">&uarr;</button>
                </form>
                <form method="post" action="/admin/apps/<?= (int) $app['id'] ?>/move-down" class="inline-form">
                    <?= csrf_field() ?>
                    <button type="submit" class="icon-button" aria-label="Move down">&darr;</button>
                </form>
            </td>
            <td class="actions">
                <a href="/admin/apps/<?= (int) $app['id'] ?>/edit">Edit</a>
                &nbsp;
                <form method="post" action="/admin/apps/<?= (int) $app['id'] ?>/delete" class="inline-form"
                      data-confirm="Remove this application from the launcher?">
                    <?= csrf_field() ?>
                    <button type="submit" class="link-button">Delete</button>
                </form>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php endif; ?>
<?php require __DIR__ . '/../partials/footer.php'; ?>
