<?php
/** @var ?string $error */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Verify code &mdash; GHCA Systems</title>
    <link rel="stylesheet" href="<?= h(asset_url('/assets/css/admin.css')) ?>">
</head>
<body class="auth-body">
<div class="auth-card">
    <h1>Enter your authentication code</h1>
    <?php if (!empty($error)): ?><p class="alert alert--error"><?= h($error) ?></p><?php endif; ?>
    <form method="post" action="/admin/verify-2fa" class="stacked-form">
        <?= csrf_field() ?>
        <label for="code">6-digit code</label>
        <input type="text" id="code" name="code" inputmode="numeric" pattern="[0-9]*" maxlength="6" required autofocus>
        <div class="form-actions">
            <button type="submit" class="button button--full">Verify</button>
        </div>
    </form>
</div>
</body>
</html>
