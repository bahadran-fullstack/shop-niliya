<?php
declare(strict_types=1);

namespace ShopNiliya\Modules\Marketplace;

use ShopNiliya\Core\ActivityLogger;

/**
 * FIX-044 — اعتبارسنجی ردیف‌های فید قبل از انتشار.
 * ردیف نامعتبر: بدون لاگِ حاوی داده مشتری، فقط در ActivityLogger با شمارنده ثبت می‌شود.
 */
final class FeedValidator
{
    /** @param array<string,mixed> $row نگاشت استاندارد: identifier,name,price,link,image,category,brand,stock */
    public static function validate(array $row): array
    {
        $errors = [];
        if (trim((string) ($row['identifier'] ?? '')) === '') $errors[] = 'identifier_empty';
        if (trim((string) ($row['name'] ?? '')) === '') $errors[] = 'name_empty';
        if (!isset($row['price']) || (int) $row['price'] <= 0) $errors[] = 'price_invalid';
        foreach (['link', 'image'] as $k) {
            $v = trim((string) ($row[$k] ?? ''));
            if ($v !== '' && !preg_match('#^https?://#i', $v)) $errors[] = $k . '_not_absolute_url';
        }
        if (mb_strlen((string) ($row['name'] ?? '')) > 255) $errors[] = 'name_too_long';
        return $errors;
    }

    /** ثبت خلاصه خطاها (بدون افشای جزئیات حساس) */
    public static function logRejected(string $adapter, array $errors): void
    {
        if ($errors === []) return;
        ActivityLogger::log(0, 'marketplace.feed_rejected', 'adapter', 0, ['issues' => implode(',', array_slice($errors, 0, 4))]);
    }
}
