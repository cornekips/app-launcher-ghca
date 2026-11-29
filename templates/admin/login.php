<?php
/** @var ?string $error */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Admin sign in &mdash; GHCA Systems</title>
    <link rel="stylesheet" href="<?= h(asset_url('/assets/css/admin.css')) ?>">
</head>
<body class="auth-body">
<div class="auth-card">
    <h1>GHCA Systems Admin</h1>
    <?php if (!empty($error)): ?><p class="alert alert--error"><?= h($error) ?></p><?php endif; ?>
    <form method="post" action="/admin/login" class="stacked-form">
        <?= csrf_field() ?>
        <label for="username">Username</label>
        <input type="text" id="username" name="username" autocomplete="username" required autofocus>

        <label for="password">Password</label>
        <input type="password" id="password" name="password" autocomplete="current-password" required>

        <div class="form-actions">
            <button type="submit" class="button button--full">Sign in</button>
        </div>
    </form>
    <p class="auth-back"><a href="/">&larr; Back to launcher</a></p>
</div>
</body>
</html>
