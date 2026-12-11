<?php
declare(strict_types=1);

namespace ShopNiliya\Modules\Torob;

use ShopNiliya\Core\Database;
use ShopNiliya\Services\SettingRepository;

/**
 * تولید خروجی XML مطابق فرمت فید ترب برای فروشندگان.
 *
 * مستندسازی مهم: فرمت فیلدها بر اساس الگوی افزونه رسمی ترب برای ووکامرس
 * (Products Extractor for WooCommerce) پیاده شده است: products > product با
 * فیلدهای product_name / price / city / stock_status / product_link /
 * image_link / category / product_identifier.
 * پیش از ثبت فید در پنل فروشندگان ترب، مقادیر نهایی باید با مستندات همان پنل
 * تطبیق داده شود؛ نگاشت فیلدها از طریق تنظیمات قابل تغییر است.
 */
final class TorobFeed
{
    public static function build(): string
    {
        $siteUrl  = rtrim((string) SettingRepository::get('site_url', ''), '/');
        if ($siteUrl === '') {
            $siteUrl = rtrim((string) \ShopNiliya\Config\Config::get('SITE_URL', ''), '/');
        }
        $city       = SettingRepository::get('torob_city', 'تهران');
        $inStockLbl = SettingRepository::get('torob_stock_status_instock', 'موجود');
        $outLbl     = SettingRepository::get('torob_stock_status_outstock', 'ناموجود');
        $mediaBase  = rtrim((string) SettingRepository::get('media_url_base', '/media'), '/');

        $rows = Database::all(
            "SELECT p.slug, p.sku, p.name, p.price, p.sale_price, p.stock_status,
                    c.name AS category_name, b.name AS brand_name,
                    (SELECT path FROM product_images i WHERE i.product_id = p.id ORDER BY i.is_main DESC, i.sort_order ASC LIMIT 1) AS image
             FROM products p
             LEFT JOIN categories c ON c.id = p.category_id
             LEFT JOIN brands b ON b.id = p.brand_id
             WHERE p.status = 'published' AND p.deleted_at IS NULL AND p.stock_status = 'in_stock'
             ORDER BY p.id DESC
             LIMIT 5000"
        );

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= "<products>\n";
        foreach ($rows as $r) {
            $final = ($r['sale_price'] !== null && (int) $r['sale_price'] > 0) ? (int) $r['sale_price'] : (int) $r['price'];
            $link  = $siteUrl . '/product/' . $r['slug']; // مسیر فرانت‌اند: /product/[slug]
            $image = $r['image'] !== null ? ($mediaBase !== '' ? $mediaBase : '') . $r['image'] : '';
            $stock = $inStockLbl; // فقط محصولات موجود در فید می‌روند (الزام ترب: جلوگیری از خطای موجودی)

            $xml .= "\t<product>\n";
            $xml .= "\t\t<product_identifier>" . self::esc($r['sku']) . "</product_identifier>\n";
            $xml .= "\t\t<product_name>" . self::esc($r['name']) . "</product_name>\n";
            $xml .= "\t\t<price>" . $final . "</price>\n";
            $xml .= "\t\t<city>" . self::esc($city) . "</city>\n";
            $xml .= "\t\t<stock_status>" . self::esc($stock) . "</stock_status>\n";
            $xml .= "\t\t<product_link>" . self::esc($link) . "</product_link>\n";
            $xml .= "\t\t<image_link>" . self::esc($image) . "</image_link>\n";
            $xml .= "\t\t<category>" . self::esc($r['category_name'] ?? '') . "</category>\n";
            $xml .= "\t\t<brand>" . self::esc($r['brand_name'] ?? '') . "</brand>\n";
            $xml .= "\t</product>\n";
        }
        $xml .= "</products>\n";
        return $xml;
    }

    private static function esc(?string $v): string
    {
        return htmlspecialchars((string) $v, XML_ENTITIES | ENT_XML1, 'UTF-8');
    }
}
