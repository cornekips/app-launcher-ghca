<?php

declare(strict_types=1);

namespace Ghca\Platforms\Core;

use PDO;
use PDOException;
use RuntimeException;

final class Database
{
    private static ?PDO $connection = null;

    /**
     * @param array{host:string,port:string|int,database:string,username:string,password:string,charset:string} $config
     */
    public static function connection(array $config): PDO
    {
        if (self::$connection instanceof PDO) {
            return self::$connection;
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            $config['host'],
            $config['port'],
            $config['database'],
            $config['charset']
        );

        try {
            self::$connection = new PDO($dsn, $config['username'], $config['password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (PDOException $e) {
            // Never leak DSN/credentials or driver detail to the client.
            error_log('[GHCA] Database connection failed: ' . $e->getMessage());
            throw new RuntimeException('Unable to connect to the database.');
        }

        return self::$connection;
    }
}
