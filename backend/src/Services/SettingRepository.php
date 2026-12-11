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
        Database::run(
            "INSERT INTO settings (skey, svalue, sgroup) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)",
            [$key, $value, $group]
        );
        self::load();
        self::$settings[$key] = $value;
    }

    public static function all(): array
    {
        self::load();
        return self::$settings;
    }
}
