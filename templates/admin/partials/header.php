<?php
/** @var string $activeNav */
$activeNav = $activeNav ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Admin &mdash; GHCA Systems</title>
    <link rel="stylesheet" href="<?= h(asset_url('/assets/css/admin.css')) ?>">
</head>
<body>
<div class="admin-shell">
    <nav class="admin-nav">
        <div class="admin-nav__brand">GHCA Admin</div>
        <a href="/admin" class="<?= $activeNav === 'dashboard' ? 'is-active' : '' ?>">Dashboard</a>
        <a href="/admin/apps" class="<?= $activeNav === 'apps' ? 'is-active' : '' ?>">Applications</a>
        <a href="/admin/communications" class="<?= $activeNav === 'communications' ? 'is-active' : '' ?>">Communications</a>
        <a href="/admin/audit-log" class="<?= $activeNav === 'audit' ? 'is-active' : '' ?>">Audit Log</a>
        <a href="/admin/account" class="<?= $activeNav === 'account' ? 'is-active' : '' ?>">My Account</a>
        <form method="post" action="/admin/logout" class="admin-nav__logout">
            <?= csrf_field() ?>
            <button type="submit">Log out</button>
        </form>
    </nav>
    <main class="admin-content">
