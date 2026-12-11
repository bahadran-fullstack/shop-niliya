<?php
declare(strict_types=1);

namespace ShopNiliya\Services;

use ShopNiliya\Core\Database;
use ShopNiliya\Core\Response;
use ShopNiliya\Core\Security;

/**
 * منطق کاتالوگ محصولات: لیست با فیلتر/مرتب‌سازی/صفحه‌بندی + خواندن تک محصول
 */
final class ProductService
{
    public const PER_PAGE_MAX = 48;

    /** لیست عمومی محصولات — فقط منتشرشده‌ها */
    public static function list(array $q): array
    {
        $where  = ["p.status = 'published'", "p.deleted_at IS NULL"];
        $params = [];

        if (!empty($q['category'])) {
            $where[] = "c.slug = ?";
            $params[] = (string) $q['category'];
        }
        if (!empty($q['brand'])) {
            $where[] = "b.slug = ?";
            $params[] = (string) $q['brand'];
        }
        if (!empty($q['q'])) {
            $like = '%' . Security::sanitizeText((string) $q['q']) . '%';
            $where[] = "(p.name LIKE ? OR p.short_description LIKE ?)";
            $params[] = $like; $params[] = $like;
        }
        if (isset($q['price_min']) && $q['price_min'] !== '') {
            $where[] = "COALESCE(p.sale_price, p.price) >= ?";
            $params[] = (int) $q['price_min'];
        }
        if (isset($q['price_max']) && $q['price_max'] !== '') {
            $where[] = "COALESCE(p.sale_price, p.price) <= ?";
            $params[] = (int) $q['price_max'];
        }
        if (!empty($q['in_stock'])) {
            $where[] = "p.stock_status = 'in_stock'";
        }
        if (!empty($q['featured'])) {
            $where[] = "p.is_featured = 1";
        }

        $sortMap = [
            'newest'   => 'p.created_at DESC',
            'cheap'    => 'COALESCE(p.sale_price, p.price) ASC',
            'expensive'=> 'COALESCE(p.sale_price, p.price) DESC',
            'popular'  => 'p.rating_count DESC, p.views DESC',
            'bestsell' => 'p.is_bestseller DESC, p.created_at DESC',
        ];
        $order = $sortMap[$q['sort'] ?? 'newest'] ?? $sortMap['newest'];

        $perPage = min(self::PER_PAGE_MAX, max(1, (int) ($q['per_page'] ?? 12)));
        $page    = max(1, (int) ($q['page'] ?? 1));
        $offset  = ($page - 1) * $perPage;

        $whereSql = implode(' AND ', $where);
        $total = (int) Database::scalar(
            "SELECT COUNT(*)
             FROM products p
             LEFT JOIN categories c ON c.id = p.category_id
             LEFT JOIN brands b ON b.id = p.brand_id
             WHERE {$whereSql}",
            $params
        );
        $rows = Database::all(
            "SELECT p.id, p.slug, p.sku, p.name, p.short_description, p.price, p.sale_price, p.stock_status,
                    p.is_demo, p.is_featured, p.is_bestseller, p.rating_avg, p.rating_count, p.created_at,
                    c.name AS category_name, c.slug AS category_slug,
                    b.name AS brand_name, b.slug AS brand_slug,
                    (SELECT path FROM product_images i WHERE i.product_id = p.id ORDER BY i.is_main DESC, i.sort_order ASC LIMIT 1) AS image,
                    (SELECT thumb_path FROM product_images i WHERE i.product_id = p.id ORDER BY i.is_main DESC, i.sort_order ASC LIMIT 1) AS thumb
             FROM products p
             LEFT JOIN categories c ON c.id = p.category_id
             LEFT JOIN brands b ON b.id = p.brand_id
             WHERE {$whereSql}
             ORDER BY {$order}
             LIMIT {$perPage} OFFSET {$offset}",
            $params
        );
        return [
            'items' => array_map([self::class, 'mapRow'], $rows),
            'total' => $total,
            'page'  => $page,
            'per_page' => $perPage,
            'pages' => (int) ceil($total / max(1, $perPage)),
        ];
    }

    /** خواندن کامل یک محصول با تصاویر، تنوع‌ها، ویژگی‌ها و نظرات تأییدشده */
    public static function detail(string $slug): array
    {
        $p = Database::one(
            "SELECT p.*, c.name AS category_name, c.slug AS category_slug, b.name AS brand_name, b.slug AS brand_slug
             FROM products p
             LEFT JOIN categories c ON c.id = p.category_id
             LEFT JOIN brands b ON b.id = p.brand_id
             WHERE p.slug = ? AND p.status = 'published' AND p.deleted_at IS NULL
             LIMIT 1",
            [$slug]
        );
        if ($p === null) {
            Response::error('محصول یافت نشد.', 404);
        }
        Database::run("UPDATE products SET views = views + 1 WHERE id = ?", [(int) $p['id']]);

        $p['images']   = Database::all(
            "SELECT path, thumb_path, alt, is_main FROM product_images WHERE product_id = ? ORDER BY is_main DESC, sort_order ASC",
            [$p['id']]
        );
        $p['variants'] = Database::all(
            "SELECT id, sku, color_name, color_hex, size, price_override, sale_price_override, is_active FROM product_variants WHERE product_id = ? AND is_active = 1 ORDER BY sort_order ASC",
            [$p['id']]
        );
        $p['attributes'] = Database::all(
            "SELECT attribute_key, attribute_val FROM product_attributes WHERE product_id = ? ORDER BY sort_order ASC",
            [$p['id']]
        );
        $p['reviews']  = Database::all(
            "SELECT name, rating, comment, created_at FROM reviews WHERE product_id = ? AND status = 'approved' ORDER BY created_at DESC LIMIT 20",
            [$p['id']]
        );
        $inv = Database::one("SELECT qty FROM inventory WHERE product_id = ? AND variant_id IS NULL", [$p['id']]);
        $p['qty'] = $inv === null ? 0 : (int) $inv['qty'];

        // محصولات مرتبط (هم‌دسته، غیر خودش)
        $p['related'] = array_map(
            [self::class, 'mapRow'],
            Database::all(
                "SELECT p2.id, p2.slug, p2.sku, p2.name, p2.short_description, p2.price, p2.sale_price, p2.stock_status, p2.is_demo,
                        (SELECT thumb_path FROM product_images i WHERE i.product_id = p2.id ORDER BY i.is_main DESC, i.sort_order ASC LIMIT 1) AS thumb
                 FROM products p2
                 WHERE p2.status='published' AND p2.deleted_at IS NULL AND p2.id <> ? AND p2.category_id = ?
                 LIMIT 4",
                [$p['id'], $p['category_id'] ?? 0]
            )
        );
        unset($p['views']);
        return self::mapRow($p, true);
    }

    /** نگاشت یکنواخت فیلدها برای خروجی API */
    public static function mapRow(array $r, bool $full = false): array
    {
        $out = [
            'id'            => (int) $r['id'],
            'slug'          => $r['slug'],
            'sku'           => $r['sku'] ?? null,
            'name'          => $r['name'],
            'short_description' => $r['short_description'] ?? null,
            'price'         => (int) $r['price'],
            'sale_price'    => isset($r['sale_price']) && $r['sale_price'] !== null ? (int) $r['sale_price'] : null,
            'final_price'   => ($r['sale_price'] !== null && (int) $r['sale_price'] > 0) ? (int) $r['sale_price'] : (int) $r['price'],
            'has_discount'  => isset($r['sale_price']) && $r['sale_price'] !== null && (int) $r['sale_price'] < (int) $r['price'],
            'discount_percent' => 0,
            'stock_status'  => $r['stock_status'],
            'is_demo'       => (bool) ($r['is_demo'] ?? 0),
            'image'         => $r['thumb'] ?? ($r['image'] ?? null),
        ];
        if (!empty($r['brand_name']))  { $out['brand'] = ['name' => $r['brand_name'], 'slug' => $r['brand_slug'] ?? null]; }
        if (!empty($r['category_name'])) { $out['category'] = ['name' => $r['category_name'], 'slug' => $r['category_slug'] ?? null]; }
        if (array_key_exists('rating_avg', $r)) {
            $out['rating'] = ['avg' => (float) $r['rating_avg'], 'count' => (int) ($r['rating_count'] ?? 0)];
        }
        if ($out['has_discount'] && $out['price'] > 0) {
            $out['discount_percent'] = (int) round(100 - ($out['final_price'] / $out['price'] * 100));
        }
        if ($full) {
            foreach (['description', 'usage_guide', 'warnings', 'meta_title', 'meta_description', 'is_featured', 'is_bestseller', 'attributes', 'images', 'variants', 'reviews', 'related', 'qty', 'short_description'] as $k) {
                if (array_key_exists($k, $r)) $out[$k] = $r[$k];
            }
            $out['is_featured']   = (bool) ($r['is_featured'] ?? 0);
            $out['is_bestseller'] = (bool) ($r['is_bestseller'] ?? 0);
            if (isset($r['attributes']) && is_string($r['attributes'])) {
                $out['attributes'] = json_decode($r['attributes'], true);
            }
        }
        return $out;
    }

    /** کد یکتای محصول */
    public static function uniqueSku(): string
    {
        return 'NLY-' . strtoupper(bin2hex(random_bytes(3)));
    }

    /** کد یکتای سفارش */
    public static function uniqueOrderCode(): string
    {
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        do {
            $code = 'NIL-';
            for ($i = 0; $i < 6; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $exists = Database::one("SELECT id FROM orders WHERE order_code = ? LIMIT 1", [$code]);
        } while ($exists !== null);
        return $code;
    }
}
