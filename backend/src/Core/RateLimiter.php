<?php
declare(strict_types=1);

namespace ShopNiliya\Core;

use ShopNiliya\Core\Database;

/**
 * محدودیت تعداد درخواست‌های حساس (سمت سرور، مبتنی بر دیتابیس)
 */
final class RateLimiter
{
    /**
     * بررسی و ثبت یک تلاش. اگر از حد مجاز گذشته باشد ۴۲۹ برمی‌گرداند.
     * @param string $bucket نام کانال (مثال: login, recovery)
     * @param int $max حداکثر تلاش
     * @param int $windowSec پنجره زمانی به ثانیه
     */
    public static function throttle(string $bucket, string $key, int $max, int $windowSec): void
    {
        $key = mb_substr($bucket . '|' . $key, 0, 190);
        $since = date('Y-m-d H:i:s', time() - $windowSec);

        $count = (int) Database::scalar(
            "SELECT COUNT(*) FROM rate_limit_hits WHERE bucket_key = ? AND hit_at > ?",
            [$key, $since]
        );
        if ($count >= $max) {
            Response::error('درخواست‌های شما بیش از حد مجاز است؛ کمی بعد دوباره تلاش کنید.', 429);
        }
        Database::insert("INSERT INTO rate_limit_hits (bucket_key, hit_at) VALUES (?, NOW())", [$key]);
        // پاکسازی دوره‌ای
        Database::run("DELETE FROM rate_limit_hits WHERE hit_at < ?", [date('Y-m-d H:i:s', time() - 86400)]);
    }
}
