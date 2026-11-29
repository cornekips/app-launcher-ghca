<?php
/** @var ?string $success */
/** @var ?string $error */
$activeNav = 'account';
require __DIR__ . '/partials/header.php';
?>
<h1>My account</h1>

<?php if (!empty($success)): ?><p class="alert alert--success"><?= h($success) ?></p><?php endif; ?>
<?php if (!empty($error)): ?><p class="alert alert--error"><?= h($error) ?></p><?php endif; ?>

<h2>Change password</h2>
<form method="post" action="/admin/account/password" class="stacked-form">
    <?= csrf_field() ?>
    <label for="current_password">Current password</label>
    <input type="password" id="current_password" name="current_password" autocomplete="current-password" required>

    <label for="new_password">New password (min 12 characters)</label>
    <input type="password" id="new_password" name="new_password" autocomplete="new-password" minlength="12" required>

    <label for="confirm_password">Confirm new password</label>
    <input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password" minlength="12" required>

    <div class="form-actions">
        <button type="submit" class="button">Update password</button>
    </div>
</form>

<h2>Two-factor authentication</h2>
<p class="hint">
    If you have lost access to your authenticator app, reset two-factor authentication below.
    You will be signed out immediately and asked to set it up again on next login.
</p>
<form method="post" action="/admin/account/reset-2fa" class="stacked-form"
      data-confirm="Reset two-factor authentication? You will be signed out immediately.">
    <?= csrf_field() ?>
    <label for="current_password_2fa">Current password</label>
    <input type="password" id="current_password_2fa" name="current_password" autocomplete="current-password" required>
    <div class="form-actions">
        <button type="submit" class="button button--danger">Reset two-factor authentication</button>
    </div>
</form>
<?php require __DIR__ . '/partials/footer.php'; ?>
