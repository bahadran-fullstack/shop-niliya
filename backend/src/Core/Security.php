<?php
declare(strict_types=1);

namespace ShopNiliya\Core;

/**
 * ابزارهای امنیتی مشترک: پاکسازی ورودی/خروجی، توکن تصادفی، هش
 */
final class Security
{
    /** پاکسازی متن ساده (تک‌خطی) */
    public static function sanitizeText(string $v): string
    {
        $v = str_replace(["\0", "\r"], '', $v);
        $v = trim($v);
        return mb_substr($v, 0, 2000);
    }

    /**
     * پاکسازی HTML محتوا با فهرست سفید تگ‌ها (برای توضیحات و صفحات).
     * اسکریپت/استایل/رویدادها حذف می‌شوند.
     */
    public static function sanitizeHtml(?string $html): string
    {
        if ($html === null || $html === '') return '';
        $allowed = '<p><br><strong><b><em><i><u><ul><ol><li><h2><h3><h4><blockquote><table><thead><tbody><tr><th><td><a><img><figure><figcaption><hr><span><div>';
        $html = strip_tags($html, $allowed);
        // حذف هرگونه شناسه on* و href/src با طرح خطرناک
        $html = preg_replace('/\son\w+="[^"]*"/i', '', $html) ?? '';
        $html = preg_replace('/\son\w+=\'[^\']*\'/i', '', $html) ?? '';
        $html = preg_replace('/javascript\s*:/i', '', $html) ?? '';
        $html = preg_replace('/data:text\/html/i', '', $html) ?? '';
        return $html;
    }

    /** اسلاگ لاتین-فارسی امن برای URL */
    public static function slugify(string $v): string
    {
        $v = mb_strtolower(trim($v));
        $v = preg_replace('/[^a-z0-9\x{0600}-\x{06FF}\-]+/u', '-', $v) ?? '-';
        $v = trim(preg_replace('/-+/', '-', $v) ?? '-', '-');
        return mb_substr($v, 0, 180);
    }

    /** توکن تصادفی امن (hex) */
    public static function token(int $bytes = 32): string
    {
        return bin2hex(random_bytes($bytes));
    }

    /** هش سریع برای توکن/کد در دیتابیس (کد بازیابی و توکن‌ها با sha256 هش می‌شوند) */
    public static function hash(string $v): string
    {
        return hash('sha256', $v);
    }

    /** مقایسه زمان‌ثابت */
    public static function hashEquals(string $a, string $b): bool
    {
        return hash_equals($a, $b);
    }

    /** کد بازیابی ۷ رقمی غیرقابل حدس */
    public static function sevenDigitCode(): string
    {
        return (string) random_int(1_000_000, 9_999_999); // دقیقاً ۷ رقم
    }

    /** هدرهای HTML خروجی (برای صفحات غیر API) */
    public static function noCacheHeaders(): void
    {
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');
    }
}
