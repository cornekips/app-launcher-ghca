<?php
/** @var array $communication */
/** @var ?string $success */
/** @var ?string $error */
$activeNav = 'communications';
require __DIR__ . '/../partials/header.php';
?>
<h1>Communications panel</h1>
<p class="hint">This content appears on the right-hand side of the public launcher page.</p>

<?php if (!empty($success)): ?><p class="alert alert--success"><?= h($success) ?></p><?php endif; ?>
<?php if (!empty($error)): ?><p class="alert alert--error"><?= h($error) ?></p><?php endif; ?>

<form method="post" action="/admin/communications" enctype="multipart/form-data" class="stacked-form">
    <?= csrf_field() ?>

    <label for="banner_image">Banner image (PNG, JPEG or WEBP, max 2&nbsp;MB)</label>
    <?php if (!empty($communication['banner_image_path'])): ?>
        <div class="current-icon">
            <img src="/assets/uploads/<?= h($communication['banner_image_path']) ?>" alt="" class="banner-preview">
        </div>
        <label class="checkbox-label"><input type="checkbox" name="remove_banner" value="1"> Remove current banner</label>
    <?php endif; ?>
    <input type="file" id="banner_image" name="banner_image" accept="image/png,image/jpeg,image/webp">

    <label for="banner_alt_text">Banner alt text (for accessibility)</label>
    <input type="text" id="banner_alt_text" name="banner_alt_text" maxlength="255"
           value="<?= h($communication['banner_alt_text'] ?? '') ?>">

    <label for="banner_link_url">Banner link URL (optional)</label>
    <input type="url" id="banner_link_url" name="banner_link_url" maxlength="2048" placeholder="https://"
           value="<?= h($communication['banner_link_url'] ?? '') ?>">

    <label for="html_content">Announcement / HTML block</label>
    <p class="hint">
        You may paste a raw HTML block. It is sanitized on save (scripts and unknown tags are stripped) &mdash;
        allowed: text formatting, links, lists, images, tables.
    </p>
    <textarea id="html_content" name="html_content" rows="14"><?= h($communication['html_content'] ?? '') ?></textarea>

    <div class="form-actions">
        <button type="submit" class="button">Save changes</button>
    </div>
</form>
<?php require __DIR__ . '/../partials/footer.php'; ?>
