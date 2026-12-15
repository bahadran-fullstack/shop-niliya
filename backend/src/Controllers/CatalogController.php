<?php
declare(strict_types=1);

namespace ShopNiliya\Controllers;

use ShopNiliya\Core\Database;
use ShopNiliya\Core\Request;
use ShopNiliya\Core\Response;
use ShopNiliya\Services\ProductService;

/** API عمومی کاتالوگ: محصولات، دسته‌بندی‌ها، برندها، روش‌های ارسال */
final class CatalogController
{
    public static function products(Request $req, array $params): void
    {
        Response::ok(['data' => ProductService::list($req->query)]);
    }

    public static function product(Request $req, array $params): void
    {
        Response::ok(['data' => ProductService::detail((string) $params['slug'])]);
    }

    public static function categories(Request $req, array $params): void
    {
        $rows = Database::all(
            "SELECT id, parent_id, slug, name, description, image FROM categories WHERE is_active = 1 ORDER BY sort_order ASC, id ASC"
        );
        $tree = [];
        foreach ($rows as $r) {
            $r['id'] = (int) $r['id'];
            $r['parent_id'] = $r['parent_id'] !== null ? (int) $r['parent_id'] : null;
            $tree[] = $r;
        }
        Response::ok(['data' => $tree]);
    }

    public static function brands(Request $req, array $params): void
    {
        $rows = Database::all(
            "SELECT b.id, b.slug, b.name, b.logo, b.description, b.is_featured, b.sort_order FROM brands b WHERE b.is_active = 1 AND EXISTS (SELECT 1 FROM products p WHERE p.brand_id = b.id AND p.status = 'published' AND p.deleted_at IS NULL) ORDER BY b.sort_order ASC, b.id ASC"
        );
        array_walk($rows, function (&$r) { $r['id'] = (int) $r['id']; });
        Response::ok(['data' => $rows]);
    }

    public static function shippingMethods(Request $req, array $params): void
    {
        $rows = Database::all(
            "SELECT id, name, description, type, cost, free_above FROM shipping_methods WHERE is_active = 1 ORDER BY sort_order ASC"
        );
        array_walk($rows, function (&$r) { $r['id'] = (int) $r['id']; $r['cost'] = (int) $r['cost']; });
        Response::ok(['data' => $rows]);
    }

    /** اعتبارسنجی سبد سمت سرور — قیمت نهایی و موجودی برای نمایش در سبد خرید */
    public static function cartValidate(Request $req, array $params): void
    {
        $items = $req->input('items');
        if (!is_array($items) || $items === []) {
            Response::error('سبد خالی است.');
        }
        $out = [];
        $subtotal = 0;
        foreach (array_slice($items, 0, 50) as $it) {
            $pid = (int) ($it['product_id'] ?? 0);
            $vid = isset($it['variant_id']) && $it['variant_id'] !== null ? (int) $it['variant_id'] : null;
            $qty = max(1, min(20, (int) ($it['qty'] ?? 1)));
            $p = Database::one(
                "SELECT id, name, price, sale_price, stock_status FROM products WHERE id = ? AND status='published' AND deleted_at IS NULL LIMIT 1",
                [$pid]
            );
            if ($p === null) continue;
            $unit = ($p['sale_price'] !== null && (int) $p['sale_price'] > 0) ? (int) $p['sale_price'] : (int) $p['price'];
            $available = $p['stock_status'] !== 'out_of_stock';
            if ($vid !== null) {
                $var = Database::one("SELECT sku, color_name, size, price_override, sale_price_override FROM product_variants WHERE id = ? AND product_id = ? AND is_active = 1 LIMIT 1", [$vid, $pid]);
                if ($var !== null) {
                    $unit = ($var['sale_price_override'] !== null) ? (int) $var['sale_price_override']
                        : (($var['price_override'] !== null) ? (int) $var['price_override'] : $unit);
                }
            }
            $line = $unit * $qty;
            $subtotal += $line;
            $out[] = ['product_id' => $pid, 'variant_id' => $vid, 'name' => $p['name'], 'unit_price' => $unit, 'qty' => $qty, 'line_total' => $line, 'available' => $available];
        }
        Response::ok(['data' => ['items' => $out, 'subtotal' => $subtotal]]);
    }
}
