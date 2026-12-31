<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use RuntimeException;

final class Database
{
    private static ?PDO $connection = null;

    public static function connection(): PDO
    {
        if (self::$connection instanceof PDO) {
            try {
                self::$connection->query('SELECT 1');

                return self::$connection;
            } catch (PDOException) {
                self::$connection = null;
            }
        }

        $driver = (string) Config::get('database.connection', 'mysql');
        if ($driver !== 'mysql') {
            throw new RuntimeException('Hanya koneksi MySQL yang didukung pada fondasi ini.');
        }

        $host = (string) Config::get('database.host', '127.0.0.1');
        $port = (string) Config::get('database.port', '3306');
        $database = (string) Config::get('database.database', '');
        $charset = (string) Config::get('database.charset', 'utf8mb4');
        $username = (string) Config::get('database.username', '');
        $password = (string) Config::get('database.password', '');

        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', $host, $port, $database, $charset);

        try {
            self::$connection = new PDO($dsn, $username, $password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_STRINGIFY_FETCHES => false,
            ]);
        } catch (PDOException $exception) {
            Logger::error('Koneksi database gagal.', ['error' => $exception->getMessage()]);
            throw new RuntimeException('Tidak dapat terhubung ke database.', 0, $exception);
        }

        return self::$connection;
    }

    public static function serverConnection(): PDO
    {
        $host = (string) Config::get('database.host', '127.0.0.1');
        $port = (string) Config::get('database.port', '3306');
        $charset = (string) Config::get('database.charset', 'utf8mb4');
        $username = (string) Config::get('database.username', '');
        $password = (string) Config::get('database.password', '');
        $dsn = sprintf('mysql:host=%s;port=%s;charset=%s', $host, $port, $charset);

        return new PDO($dsn, $username, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    public static function disconnect(): void
    {
        self::$connection = null;
    }

    public static function reconnect(): PDO
    {
        self::disconnect();

        return self::connection();
    }

    public static function isAvailable(): bool
    {
        try {
            self::connection()->query('SELECT 1');
            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}
