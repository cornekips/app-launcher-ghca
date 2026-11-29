<?php
/** @var ?array $app */
/** @var ?string $error */
$activeNav = 'apps';
require __DIR__ . '/../partials/header.php';
?>
<h1><?= $app ? 'Edit application' : 'Add application' ?></h1>

<?php if (!empty($error)): ?><p class="alert alert--error"><?= h($error) ?></p><?php endif; ?>

<form method="post"
      action="<?= $app ? '/admin/apps/' . (int) $app['id'] . '/edit' : '/admin/apps/create' ?>"
      enctype="multipart/form-data" class="stacked-form">
    <?= csrf_field() ?>

    <label for="name">Name</label>
    <input type="text" id="name" name="name" maxlength="100" required value="<?= h($app['name'] ?? '') ?>">

    <label for="url">URL</label>
    <input type="url" id="url" name="url" maxlength="2048" required placeholder="https://"
           value="<?= h($app['url'] ?? '') ?>">
    <p class="form-hint">Web apps use <code>https://</code>. Desktop apps can use an approved link such as
        <code>claude://claude.ai/new</code>, <code>slack://open</code> or <code>msteams://</code>.</p>

    <label for="icon">Icon (PNG, JPEG or WEBP, max 2&nbsp;MB)</label>
    <?php if (!empty($app['icon_path'])): ?>
        <div class="current-icon">
            <img src="/assets/uploads/<?= h($app['icon_path']) ?>" alt="" class="table-icon">
            <label class="checkbox-label"><input type="checkbox" name="remove_icon" value="1"> Remove current icon</label>
        </div>
    <?php endif; ?>
    <input type="file" id="icon" name="icon" accept="image/png,image/jpeg,image/webp">

    <?php $currentTag = $app['tag'] ?? ''; ?>
    <label for="tag">Tag (optional)</label>
    <select id="tag" name="tag">
        <option value="" <?= $currentTag === '' || $currentTag === null ? 'selected' : '' ?>>None</option>
        <option value="new" <?= $currentTag === 'new' ? 'selected' : '' ?>>New</option>
        <option value="beta" <?= $currentTag === 'beta' ? 'selected' : '' ?>>Beta</option>
        <option value="alpha" <?= $currentTag === 'alpha' ? 'selected' : '' ?>>Alpha</option>
        <option value="coming_soon" <?= $currentTag === 'coming_soon' ? 'selected' : '' ?>>Coming soon</option>
    </select>

    <label class="checkbox-label">
        <input type="checkbox" name="is_active" value="1" <?= (!$app || (int) ($app['is_active'] ?? 1) === 1) ? 'checked' : '' ?>>
        Visible on the launcher
    </label>

    <label class="checkbox-label">
        <input type="checkbox" name="open_in_new_tab" value="1" <?= (!$app || (int) ($app['open_in_new_tab'] ?? 1) === 1) ? 'checked' : '' ?>>
        Open in a new tab
    </label>

    <label for="sort_order">Sort order (lower numbers appear first)</label>
    <input type="number" id="sort_order" name="sort_order" value="<?= h((string) ($app['sort_order'] ?? 0)) ?>">

    <div class="form-actions">
        <button type="submit" class="button">Save</button>
        <a href="/admin/apps" class="button button--secondary">Cancel</a>
    </div>
</form>
<?php require __DIR__ . '/../partials/footer.php'; ?>
