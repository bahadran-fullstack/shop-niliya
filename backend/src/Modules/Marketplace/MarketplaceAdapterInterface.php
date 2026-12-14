<?php
declare(strict_types=1);

namespace ShopNiliya\Modules\Marketplace;

/**
 * FIX-044 — قرارداد مشترک آداپتورهای پلتفرم‌های مقایسه قیمت (ترب / ایمالز).
 *
 * هر سرویس:
 *  - فعال/غیرفعال بودن خود را از تنظیمات (SettingRepository) یا متغیرهای محیطی می‌خواند.
 *  - وضعیت واقعی خود را گزارش می‌کند؛ هرگز موفقیت ساختگی برنمی‌گرداند.
 *  - خروجی فید را فقط از داده واقعی دیتابیس می‌سازد و ردیف‌های نامعتبر را با لاگ رد می‌کند.
 */
interface MarketplaceAdapterInterface
{
    /** شناسه یکتای سرویس: torob | emalls */
    public function slug(): string;

    /** نام نمایشی فارسی */
    public function label(): string;

    /** آیا سرویس از تنظیمات فعال شده است؟ */
    public function isEnabled(): bool;

    /** وضعیت واقعی: enabled/config, feed_ready, item_count, issues[] */
    public function status(): array;

    /** تست اتصال/پیکربندی — بدون داده معتبر، خطای صادقانه می‌دهد */
    public function testConnection(): array;

    /** متن کامل فید XML */
    public function feed(): string;
}
