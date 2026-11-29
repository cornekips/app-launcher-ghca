#!/usr/bin/env php
<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Ghca\Platforms\Core\Database;
use Ghca\Platforms\Models\Admin;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script may only be run from the command line.\n");
    exit(1);
}

$config = require __DIR__ . '/../config/config.php';

function ghca_prompt(string $label): string
{
    fwrite(STDOUT, $label);
    $line = fgets(STDIN);
    return $line === false ? '' : trim($line);
}

function ghca_prompt_password(string $label): string
{
    fwrite(STDOUT, $label);
    if (stripos(PHP_OS, 'WIN') === 0) {
        $line = fgets(STDIN);
        return $line === false ? '' : trim($line);
    }
    system('stty -echo');
    $line = fgets(STDIN);
    system('stty echo');
    fwrite(STDOUT, "\n");
    return $line === false ? '' : trim($line);
}

$username = '';
while ($username === '') {
    $username = ghca_prompt('Admin username: ');
    if (!preg_match('/^[a-zA-Z0-9._-]{3,64}$/', $username)) {
        fwrite(STDOUT, "Username must be 3-64 characters (letters, numbers, dot, underscore, hyphen).\n");
        $username = '';
    }
}

$email = '';
while ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $email = ghca_prompt('Admin email: ');
}

$password = '';
while (true) {
    $password = ghca_prompt_password('Admin password (min 12 characters): ');
    if (mb_strlen($password) < 12) {
        fwrite(STDOUT, "Password must be at least 12 characters.\n");
        continue;
    }
    $confirm = ghca_prompt_password('Confirm password: ');
    if ($password !== $confirm) {
        fwrite(STDOUT, "Passwords did not match. Try again.\n");
        continue;
    }
    break;
}

$pdo = Database::connection($config['db']);
$adminModel = new Admin($pdo);

if ($adminModel->findByUsername($username) !== null) {
    fwrite(STDERR, "An admin with that username already exists.\n");
    exit(1);
}

$algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
$hash = password_hash($password, $algo);
$id = $adminModel->create($username, $email, $hash);

fwrite(STDOUT, "Admin account #{$id} ({$username}) created. They will be required to set up two-factor authentication on first login.\n");
