<?php
declare(strict_types=1);

namespace ShopNiliya\Core;

use PDO;
use PDOException;
use RuntimeException;
use ShopNiliya\Config\Config;

/**
 * اتصال PDO به MySQL/MariaDB با Prepared Statements.
 * یک اتصال سینگلتون در طول درخواست.
 */
final class Database
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }
        // FIX-069: DB_DRIVER=sqlite فقط برای تست محلی نصب (روی هاست همیشه mysql)
        if (Config::get('DB_DRIVER', 'mysql') === 'sqlite') {
            $path = Config::get('DB_SQLITE_PATH', sys_get_temp_dir() . '/niliya-test.sqlite');
            self::$pdo = new PDO('sqlite:' . $path, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            self::$pdo->exec('PRAGMA foreign_keys = ON');
            // NOW() برای سازگاری کوئری‌های مشترک در تست محلی
            self::$pdo->sqliteCreateFunction('NOW', static fn () => date('Y-m-d H:i:s'), 0);
            self::$pdo->sqliteCreateFunction('CURDATE', static fn () => date('Y-m-d'), 0);
            self::$pdo->sqliteCreateFunction('YEAR', static fn ($v) => $v !== null ? (int) substr((string) $v, 0, 4) : null, 1);
            self::$pdo->sqliteCreateFunction('MONTH', static fn ($v) => $v !== null ? (int) substr((string) $v, 5, 2) : null, 1);
            self::$pdo->sqliteCreateFunction('DAY', static fn ($v) => $v !== null ? (int) substr((string) $v, 8, 2) : null, 1);
            return self::$pdo;
        }
        $host   = Config::require('DB_HOST');
        $port   = Config::get('DB_PORT', '3306');
        $name   = Config::require('DB_NAME');
        $user   = Config::require('DB_USER');
        $pass   = Config::get('DB_PASS', '');
        $charset = 'utf8mb4';

        $dsn = "mysql:host={$host};port={$port};dbname={$name};charset={$charset}";
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false, // prepared واقعی
            PDO::ATTR_STRINGIFY_FETCHES  => false,
        ];
        try {
            self::$pdo = new PDO($dsn, $user, $pass, $options);
        } catch (PDOException $e) {
            // پیام خطای دیتابیس به بیرون نشت نمی‌کند
            error_log('[DB] Connection failed: ' . $e->getMessage());
            throw new RuntimeException('خطا در اتصال به پایگاه داده');
        }
        return self::$pdo;
    }

    /** اجرای کوئری با پارامترها */
    public static function run(string $sql, array $params = []): \PDOStatement
    {
        $stmt = self::pdo()->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue(
                is_int($k) ? $k + 1 : $k,
                $v,
                is_int($v) ? PDO::PARAM_INT : (is_null($v) ? PDO::PARAM_NULL : PDO::PARAM_STR)
            );
        }
        $stmt->execute();
        return $stmt;
    }

    public static function one(string $sql, array $params = []): ?array
    {
        $row = self::run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public static function all(string $sql, array $params = []): array
    {
        return self::run($sql, $params)->fetchAll();
    }

    public static function scalar(string $sql, array $params = []): mixed
    {
        return self::run($sql, $params)->fetchColumn();
    }

    public static function insert(string $sql, array $params = []): int
    {
        self::run($sql, $params);
        return (int) self::pdo()->lastInsertId();
    }

    public static function begin(): void { self::pdo()->beginTransaction(); }
    public static function commit(): void { if (self::pdo()->inTransaction()) self::pdo()->commit(); }
    public static function rollback(): void { if (self::pdo()->inTransaction()) self::pdo()->rollBack(); }

    /** جای‌گذاری امن با کوتیشن برای IN (...) */
    public static function placeholders(int $n): string
    {
        return implode(',', array_fill(0, $n, '?'));
    }
}
