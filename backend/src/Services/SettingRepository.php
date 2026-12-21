<?php
declare(strict_types=1);

namespace ShopNiliya\Services;

use ShopNiliya\Core\Database;

/** خواندن/نوشتن تنظیمات (جدول settings) با کش درخواست */
final class SettingRepository
{
    private static ?array $settings = null;

    private static function load(): void
    {
        if (self::$settings !== null) return;
        self::$settings = [];
        foreach (Database::all("SELECT skey, svalue FROM settings") as $row) {
            self::$settings[$row['skey']] = (string) $row['svalue'];
        }
    }

    public static function get(string $key, string $default = ''): string
    {
        self::load();
        return self::$settings[$key] ?? $default;
    }

    public static function set(string $key, string $value, string $group = 'general'): void
    {
        // INSERT-then-UPDATE پرتابل (سازگار MySQL/MariaDB بدون ON DUPLICATE)
        $exists = Database::one('SELECT skey FROM settings WHERE skey = ? LIMIT 1', [$key]);
        if ($exists === null) {
            Database::run('INSERT INTO settings (skey, svalue, sgroup) VALUES (?, ?, ?)', [$key, $value, $group]);
        } else {
            Database::run('UPDATE settings SET svalue = ? WHERE skey = ?', [$value, $key]);
        }
        self::load();
        self::$settings[$key] = $value;
    }

    public static function all(): array
    {
        self::load();
        return self::$settings;
    }
}
