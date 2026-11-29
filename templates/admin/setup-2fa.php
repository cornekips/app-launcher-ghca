<?php
/** @var string $qrSvg */
/** @var string $secret */
/** @var ?string $error */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Set up two-factor authentication &mdash; GHCA Systems</title>
    <link rel="stylesheet" href="<?= h(asset_url('/assets/css/admin.css')) ?>">
</head>
<body class="auth-body">
<div class="auth-card auth-card--wide">
    <h1>Set up two-factor authentication</h1>
    <p class="hint">
        Scan this code with an authenticator app (Google Authenticator, Microsoft Authenticator, 1Password, etc.),
        then enter the 6-digit code to finish setup. This is required before you can access the admin area.
    </p>

    <?php if (!empty($error)): ?><p class="alert alert--error"><?= h($error) ?></p><?php endif; ?>

    <?php /* $qrSvg is generated locally from our own provisioning URI (no third-party call) — safe to output raw. */ ?>
    <div class="qr-wrap"><?= $qrSvg ?></div>
    <p class="hint">Can't scan? Enter this key manually: <code><?= h($secret) ?></code></p>

    <form method="post" action="/admin/setup-2fa" class="stacked-form">
        <?= csrf_field() ?>
        <label for="code">6-digit code</label>
        <input type="text" id="code" name="code" inputmode="numeric" pattern="[0-9]*" maxlength="6" required autofocus>
        <div class="form-actions">
            <button type="submit" class="button button--full">Confirm and continue</button>
        </div>
    </form>
</div>
</body>
</html>
