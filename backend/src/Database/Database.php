<?php

declare(strict_types=1);

namespace App\Database;

use Dibi\Connection;
use Dotenv\Dotenv;
use RuntimeException;

final class Database
{
    private static ?Connection $connection = null;

    public static function getConnection(): Connection
    {
        if (self::$connection !== null) {
            return self::$connection;
        }

        Dotenv::createImmutable(dirname(__DIR__, 2))->safeLoad();

        self::$connection = new Connection([
            'driver' => 'postgre',
            'host' => self::requiredEnv('DB_HOST'),
            'port' => (int) self::optionalEnv('DB_PORT', '5432'),
            'database' => self::requiredEnv('DB_NAME'),
            'username' => self::requiredEnv('DB_USER'),
            'password' => self::requiredEnv('DB_PASSWORD'),
            'charset' => 'UTF-8',
        ]);

        return self::$connection;
    }

    private static function requiredEnv(string $name): string
    {
        $value = self::optionalEnv($name);
        if ($value === null) {
            throw new RuntimeException(sprintf('Missing required environment variable: %s', $name));
        }

        return $value;
    }

    private static function optionalEnv(string $name, ?string $default = null): ?string
    {
        if (array_key_exists($name, $_ENV)) {
            return (string) $_ENV[$name];
        }
        if (array_key_exists($name, $_SERVER)) {
            return (string) $_SERVER[$name];
        }

        $value = getenv($name);
        return $value === false ? $default : $value;
    }
}
