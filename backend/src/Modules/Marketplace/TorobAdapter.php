<?php
declare(strict_types=1);

namespace ShopNiliya\Modules\Marketplace;

use ShopNiliya\Core\Database;
use ShopNiliya\Services\SettingRepository;

/**
 * FIX-044 — آداپتور ترب.
 * فید XML با همان نگاشت افزونه رسمی ترب (product_identifier/product_name/price/city/...).
 * فعال‌سازی: تنظیم torob_enabled=1 در پنل یا متغیر محیطی TOROB_ENABLED=1.
 * اعتبارنامه‌ای لازم ندارد (فید عمومی)؛ URL فید پس از انتشار، در پنل فروشندگان ترب ثبت می‌شود.
 */
final class TorobAdapter implements MarketplaceAdapterInterface
{
    public function slug(): string { return 'torob'; }
    public function label(): string { return 'ترب'; }

    public function isEnabled(): bool
    {
        $s = SettingRepository::get('torob_enabled', '');
        if ($s !== '') return $s === '1' || $s === 'true';
        return \ShopNiliya\Config\Config::get('TOROB_ENABLED', '0') === '1';
    }

    /** ردیف‌های استاندارد + شمارش خطاها */
    public static function collectRows(): array
    {
        $siteUrl = rtrim((string) SettingRepository::get('site_url', ''), '/');
        if ($siteUrl === '') $siteUrl = rtrim((string) \ShopNiliya\Config\Config::get('SITE_URL', ''), '/');
        $city       = SettingRepository::get('torob_city', 'تهران');
        $mediaBase  = rtrim((string) SettingRepository::get('media_url_base', ''), '/');

        $rows = Database::all(
            "SELECT p.slug, p.sku, p.name, p.price, p.sale_price,
                    c.name AS category_name, b.name AS brand_name,
                    (SELECT path FROM product_images i WHERE i.product_id = p.id ORDER BY i.is_main DESC, i.sort_order ASC LIMIT 1) AS image
             FROM products p
             LEFT JOIN categories c ON c.id = p.category_id
             LEFT JOIN brands b ON b.id = p.brand_id
             WHERE p.status = 'published' AND p.deleted_at IS NULL AND p.stock_status = 'in_stock'
             ORDER BY p.id DESC LIMIT 5000"
        );

        $valid = [];
        $rejected = 0;
        foreach ($rows as $r) {
            $final = ($r['sale_price'] !== null && (int) $r['sale_price'] > 0) ? (int) $r['sale_price'] : (int) $r['price'];
            $std = [
                'identifier' => (string) $r['sku'],
                'name'       => (string) $r['name'],
                'price'      => $final,
                'city'       => $city,
                'stock'      => 'موجود',
                'link'       => $siteUrl . '/product/' . $r['slug'],
                'image'      => $r['image'] !== null ? $mediaBase . $r['image'] : '',
                'category'   => (string) ($r['category_name'] ?? ''),
                'brand'      => (string) ($r['brand_name'] ?? ''),
            ];
            $errors = FeedValidator::validate($std);
            if ($errors !== []) { $rejected++; FeedValidator::logRejected('torob', $errors); continue; }
            $valid[] = $std;
        }
        return [$valid, $rejected];
    }

    public function feed(): string
    {
        [$rows] = self::collectRows();
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n<products>\n";
        foreach ($rows as $r) {
            $xml .= "\t<product>\n";
            foreach (['identifier' => 'product_identifier', 'name' => 'product_name', 'price' => 'price',
                      'city' => 'city', 'stock' => 'stock_status', 'link' => 'product_link',
                      'image' => 'image_link', 'category' => 'category', 'brand' => 'brand'] as $k => $tag) {
                $xml .= "\t\t<$tag>" . self::esc((string) $r[$k]) . "</$tag>\n";
            }
            $xml .= "\t</product>\n";
        }
        return $xml . "</products>\n";
    }

    public function status(): array
    {
        $st = ['slug' => $this->slug(), 'label' => $this->label(), 'enabled' => $this->isEnabled()];
        try {
            [$rows, $rejected] = self::collectRows();
            $st['feed_ready'] = $rows !== [];
            $st['item_count'] = count($rows);
            $st['rejected'] = $rejected;
            $st['configured'] = true; // فید ترب به کلید API نیاز ندارد؛ فقط URL سایت
            $st['site_url_set'] = SettingRepository::get('site_url', '') !== '' || \ShopNiliya\Config\Config::get('SITE_URL', '') !== '';
            if (!$st['site_url_set']) $st['issues'] = ['site_url_missing'];
        } catch (\Throwable $e) {
            $st['feed_ready'] = false; $st['configured'] = false; $st['issues'] = ['db_error'];
        }
        return $st;
    }

    public function testConnection(): array
    {
        $st = $this->status();
        if (!$st['enabled']) return ['ok' => false, 'error' => 'سرویس ترب فعال نیست — ابتدا در تنظیمات فعال کنید.'];
        if ($st['feed_ready']) return ['ok' => true, 'items' => $st['item_count'], 'note' => 'فید با موفقیت از دیتابیس ساخته شد.'];
        return ['ok' => false, 'error' => 'فید خروجی ندارد (محصول منتشرشده‌ای موجود نیست یا site_url تنظیم نشده است).'];
    }

    private static function esc(?string $v): string
    {
        return htmlspecialchars((string) $v, ENT_XML1 | ENT_COMPAT, 'UTF-8');
    }
}
