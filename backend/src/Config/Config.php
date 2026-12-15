<?php
declare(strict_types=1);

namespace ShopNiliya\Config;

/**
 * مدیریت پیکربندی — مقادیر از فایل .env (خارج از مخزن) یا متغیرهای محیطی خوانده می‌شوند.
 * هیچ مقدار محرمانه‌ای در کد یا مخزن ذخیره نمی‌شود.
 */
final class Config
{
    private static ?array $cache = null;

    public static function load(?string $envFile = null): void
    {
        if (self::$cache !== null) {
            return;
        }
        $envFile ??= dirname(__DIR__, 2) . '/.env';
        $vars = [];
        if (is_readable($envFile)) {
            foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#')) continue;
                $pos = strpos($line, '=');
                if ($pos === false) continue;
                $key = trim(substr($line, 0, $pos));
                $val = trim(substr($line, $pos + 1));
                if ($val !== '' && $val[0] !== '"' && $val[0] !== "'") {
                    $val = preg_replace('/\s+#.*$/', '', $val);
                }
                $val = trim($val, "\"'");
                $vars[$key] = $val;
            }
        }
        // متغیرهای محیطی واقعی اولویت دارند
        foreach ($_ENV + $vars as $k => $v) {
            $vars[$k] = $v;
        }
        self::$cache = $vars;
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        self::load();
        $environment = getenv($key);
        return $environment !== false ? $environment : (self::$cache[$key] ?? $default);
    }

    public static function require(string $key): string
    {
        $v = self::get($key);
        if ($v === null || $v === '') {
            throw new \RuntimeException("پیکربندی لازم تنظیم نشده است: {$key}");
        }
        return $v;
    }

    public static function envName(): string
    {
        return self::get('APP_ENV', 'production');
    }

    public static function isDebug(): bool
    {
        return self::envName() !== 'production';
    }
}
