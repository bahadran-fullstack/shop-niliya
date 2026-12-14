<?php
declare(strict_types=1);

namespace ShopNiliya\Modules\Marketplace;

use ShopNiliya\Core\Database;
use ShopNiliya\Services\SettingRepository;

/**
 * FIX-044 — آداپتور ایمالز.
 * فید XML ایمالز (الگوی رایج فید فروشگاه‌ها برای ایمالز):
 *   <products><item><id><title><price><link><image><category><availability><brand></item></products>
 * فعال‌سازی: emalls_enabled=1 در پنل یا متغیر محیطی EMALLS_ENABLED=1.
 * شناسه فروشگاه (emalls_store_id) پس از ثبت‌نام در ایمالز وارد می‌شود — تا آن زمان سرویس غیرفعال است.
 */
final class EmallsAdapter implements MarketplaceAdapterInterface
{
    public function slug(): string { return 'emalls'; }
    public function label(): string { return 'ایمالز'; }

    public function isEnabled(): bool
    {
        $s = SettingRepository::get('emalls_enabled', '');
        if ($s !== '') return $s === '1' || $s === 'true';
        return \ShopNiliya\Config\Config::get('EMALLS_ENABLED', '0') === '1';
    }

    private function storeId(): string
    {
        $v = SettingRepository::get('emalls_store_id', '');
        return $v !== '' ? $v : (string) \ShopNiliya\Config\Config::get('EMALLS_STORE_ID', '');
    }

    /** ردیف‌های استاندارد نگاشت‌شده از دیتابیس واقعی */
    public static function collectRows(): array
    {
        $siteUrl = rtrim((string) SettingRepository::get('site_url', ''), '/');
        if ($siteUrl === '') $siteUrl = rtrim((string) \ShopNiliya\Config\Config::get('SITE_URL', ''), '/');
        $mediaBase = rtrim((string) SettingRepository::get('media_url_base', ''), '/');

        $rows = Database::all(
            "SELECT p.id, p.slug, p.name, p.price, p.sale_price, p.stock_status,
                    c.name AS category_name, b.name AS brand_name,
                    (SELECT path FROM product_images i WHERE i.product_id = p.id ORDER BY i.is_main DESC, i.sort_order ASC LIMIT 1) AS image
             FROM products p
             LEFT JOIN categories c ON c.id = p.category_id
             LEFT JOIN brands b ON b.id = p.brand_id
             WHERE p.status = 'published' AND p.deleted_at IS NULL
             ORDER BY p.id DESC LIMIT 5000"
        );

        $valid = [];
        $rejected = 0;
        foreach ($rows as $r) {
            $final = ($r['sale_price'] !== null && (int) $r['sale_price'] > 0) ? (int) $r['sale_price'] : (int) $r['price'];
            $std = [
                'id'     => (string) $r['id'],
                'name'   => (string) $r['name'],
                'price'  => $final,
                'link'   => $siteUrl . '/product/' . $r['slug'],
                'image'  => $r['image'] !== null ? $mediaBase . $r['image'] : '',
                'category' => (string) ($r['category_name'] ?? ''),
                'brand'  => (string) ($r['brand_name'] ?? ''),
                'stock'  => ($r['stock_status'] ?? '') === 'in_stock' ? 'موجود' : 'ناموجود',
            ];
            $errors = FeedValidator::validate(['identifier' => $std['id']] + $std);
            if ($errors !== []) { $rejected++; FeedValidator::logRejected('emalls', $errors); continue; }
            $valid[] = $std;
        }
        return [$valid, $rejected];
    }

    public function feed(): string
    {
        [$rows] = self::collectRows();
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n<products>\n";
        foreach ($rows as $r) {
            $xml .= "\t<item>\n";
            foreach (['id' => 'id', 'name' => 'title', 'price' => 'price', 'link' => 'link',
                      'image' => 'image', 'category' => 'category', 'stock' => 'availability', 'brand' => 'brand'] as $k => $tag) {
                $xml .= "\t\t<$tag>" . self::esc((string) $r[$k]) . "</$tag>\n";
            }
            $xml .= "\t</item>\n";
        }
        return $xml . "</products>\n";
    }

    public function status(): array
    {
        $st = ['slug' => $this->slug(), 'label' => $this->label(), 'enabled' => $this->isEnabled(), 'store_id_set' => $this->storeId() !== ''];
        try {
            [$rows, $rejected] = self::collectRows();
            $st['feed_ready'] = $rows !== [];
            $st['item_count'] = count($rows);
            $st['rejected'] = $rejected;
            $st['configured'] = $st['store_id_set'];
            if (!$st['store_id_set']) $st['issues'] = ['emalls_store_id_missing'];
        } catch (\Throwable $e) {
            $st['feed_ready'] = false; $st['configured'] = false; $st['issues'] = ['db_error'];
        }
        return $st;
    }

    public function testConnection(): array
    {
        $st = $this->status();
        if (!$st['enabled']) return ['ok' => false, 'error' => 'سرویس ایمالز فعال نیست — ابتدا در تنظیمات فعال کنید.'];
        if (!$st['store_id_set']) return ['ok' => false, 'error' => 'شناسه فروشگاه ایمالز (emalls_store_id) تنظیم نشده است.'];
        if ($st['feed_ready']) return ['ok' => true, 'items' => $st['item_count'], 'note' => 'فید ایمالز با موفقیت ساخته شد.'];
        return ['ok' => false, 'error' => 'فید خروجی ندارد (محصول منتشرشده‌ای موجود نیست).'];
    }

    private static function esc(?string $v): string
    {
        return htmlspecialchars((string) $v, ENT_XML1 | ENT_COMPAT, 'UTF-8');
    }
}
