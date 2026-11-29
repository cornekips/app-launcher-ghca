#!/usr/bin/env php
<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Ghca\Platforms\Core\Database;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script may only be run from the command line.\n");
    exit(1);
}

$config = require __DIR__ . '/../config/config.php';
$pdo = Database::connection($config['db']);

$pdo->exec(
    'CREATE TABLE IF NOT EXISTS migrations (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        filename VARCHAR(255) NOT NULL UNIQUE,
        applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
);

$stmt = $pdo->query('SELECT filename FROM migrations');
$applied = $stmt->fetchAll(PDO::FETCH_COLUMN);

$dir = __DIR__ . '/../database/migrations';
$files = glob($dir . '/*.sql') ?: [];
sort($files);

$ranAny = false;

foreach ($files as $file) {
    $name = basename($file);
    if (in_array($name, $applied, true)) {
        continue;
    }

    $ranAny = true;
    fwrite(STDOUT, "Applying {$name}...\n");
    $sql = file_get_contents($file);
    if ($sql === false) {
        fwrite(STDERR, "Could not read {$name}\n");
        exit(1);
    }

    try {
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
            $pdo->exec($statement);
        }
        $insert = $pdo->prepare('INSERT INTO migrations (filename) VALUES (:filename)');
        $insert->execute(['filename' => $name]);
    } catch (\Throwable $e) {
        fwrite(STDERR, "Migration {$name} failed: " . $e->getMessage() . "\n");
        exit(1);
    }
}

fwrite(STDOUT, $ranAny ? "Migrations complete.\n" : "Nothing to migrate — database is up to date.\n");
