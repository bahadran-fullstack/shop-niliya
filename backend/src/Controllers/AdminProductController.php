<?php
declare(strict_types=1);

namespace ShopNiliya\Controllers;

use ShopNiliya\Core\Database;
use ShopNiliya\Core\Request;
use ShopNiliya\Core\Response;
use ShopNiliya\Core\Security;
use ShopNiliya\Services\AuthService;
use ShopNiliya\Services\ProductService;
use ShopNiliya\Services\ActivityLogger;

/**
 * CRUD محصولات در پنل مدیریت — همه تغییرات بلافاصله در فروشگاه اعمال می‌شود.
 */
final class AdminProductController
{
    public static function index(Request $req, array $params): void
    {
        $admin = AuthService::authenticate($req);
        $q     = $req->query;
        $where = ["p.deleted_at IS NULL"];
        $bind  = [];
        if (!empty($q['q'])) {
            $where[] = "p.name LIKE ?";
            $bind[] = '%' . Security::sanitizeText((string) $q['q']) . '%';
        }
        if (!empty($q['status']) && in_array($q['status'], ['published', 'draft'], true)) {
            $where[] = "p.status = ?";
            $bind[] = $q['status'];
        }
        if (!empty($q['category'])) {
            $where[] = "p.category_id = ?";
            $bind[] = (int) $q['category'];
        }
        if (!empty($q['brand'])) {
            $where[] = "p.brand_id = ?";
            $bind[] = (int) $q['brand'];
        }
        if (!empty($q['stock']) && in_array($q['stock'], ['in_stock', 'out_of_stock', 'preorder'], true)) {
            $where[] = "p.stock_status = ?";
            $bind[] = $q['stock'];
        }
        $sortMap = ['newest' => 'p.id DESC', 'name' => 'p.name ASC', 'price' => 'p.price DESC', 'stock' => 'i.qty ASC'];
        $order = $sortMap[$q['sort'] ?? 'newest'] ?? $sortMap['newest'];
        $page = max(1, (int) ($q['page'] ?? 1));
        $perPage = 20;

        $whereSql = implode(' AND ', $where);
        $total = (int) Database::scalar("SELECT COUNT(*) FROM products p WHERE {$whereSql}", $bind);
        $rows = Database::all(
            "SELECT p.id, p.slug, p.sku, p.name, p.price, p.sale_price, p.stock_status, p.status, p.is_demo,
                    p.is_featured, p.is_bestseller, p.created_at,
                    b.name AS brand_name, c.name AS category_name,
                    COALESCE(i.qty, 0) AS qty,
                    (SELECT thumb_path FROM product_images pi2 WHERE pi2.product_id = p.id ORDER BY pi2.is_main DESC, pi2.sort_order ASC LIMIT 1) AS thumb
             FROM products p
             LEFT JOIN brands b ON b.id = p.brand_id
             LEFT JOIN categories c ON c.id = p.category_id
             LEFT JOIN inventory i ON i.product_id = p.id AND i.variant_id IS NULL
             WHERE {$whereSql}
             ORDER BY {$order}
             LIMIT {$perPage} OFFSET " . (($page - 1) * $perPage),
            $bind
        );
        array_walk($rows, function (&$r) {
            $r['id'] = (int) $r['id'];
            $r['qty'] = (int) $r['qty'];
            $r['price'] = (int) $r['price'];
            $r['sale_price'] = $r['sale_price'] !== null ? (int) $r['sale_price'] : null;
        });
        Response::ok(['data' => ['items' => $rows, 'total' => $total, 'page' => $page, 'pages' => (int) ceil(max(1, $total) / $perPage)]]);
    }

    public static function show(Request $req, array $params): void
    {
        AuthService::authenticate($req);
        $p = Database::one(
            "SELECT p.*, b.name AS brand_name, c.name AS category_name,
                    (SELECT qty FROM inventory i WHERE i.product_id = p.id AND i.variant_id IS NULL) AS qty
             FROM products p LEFT JOIN brands b ON b.id = p.brand_id LEFT JOIN categories c ON c.id = p.category_id
             WHERE p.id = ? AND p.deleted_at IS NULL LIMIT 1",
            [(int) $params['id']]
        );
        if ($p === null) Response::error('محصول یافت نشد.', 404);
        $p['id'] = (int) $p['id'];
        $p['images']    = Database::all("SELECT id, path, thumb_path, alt, is_main, sort_order FROM product_images WHERE product_id = ? ORDER BY is_main DESC, sort_order ASC", [$p['id']]);
        $p['variants']  = Database::all("SELECT id, sku, color_name, color_hex, size, price_override, sale_price_override, is_active, sort_order FROM product_variants WHERE product_id = ? ORDER BY sort_order ASC", [$p['id']]);
        $p['attributes']= Database::all("SELECT attribute_key, attribute_val, sort_order FROM product_attributes WHERE product_id = ? ORDER BY sort_order ASC", [$p['id']]);
        array_walk($p['images'],    fn(&$r) => $r['id'] = (int) $r['id']);
        array_walk($p['variants'],  fn(&$r) => $r['id'] = (int) $r['id']);
        array_walk($p['attributes'],fn(&$r) => $r['sort_order'] = (int) $r['sort_order']);
        Response::ok(['data' => $p]);
    }

    public static function store(Request $req, array $params): void
    {
        $admin = AuthService::authenticate($req);
        $id = self::save($req, null);
        ActivityLogger::log((int) $admin['id'], 'product.created', 'product', $id, ['name' => $req->input('name')]);
        Response::ok(['data' => ['id' => $id], 'message' => 'محصول افزوده شد.'], 201);
    }

    public static function update(Request $req, array $params): void
    {
        $admin = AuthService::authenticate($req);
        $id = (int) $params['id'];
        self::save($req, $id);
        ActivityLogger::log((int) $admin['id'], 'product.updated', 'product', $id);
        Response::ok(['data' => ['id' => $id], 'message' => 'محصول به‌روزرسانی شد.']);
    }

    /** حذف با تأیید سمت سرور (delete=1 اجباری) */
    public static function destroy(Request $req, array $params): void
    {
        $admin = AuthService::authenticate($req);
        $id = (int) $params['id'];
        if ($req->input('confirm') !== 'delete') {
            Response::error('حذف محصول نیازمند تأیید صریح است (confirm=delete).', 400);
        }
        Database::run("UPDATE products SET deleted_at = NOW(), status = 'draft' WHERE id = ?", [$id]);
        ActivityLogger::log((int) $admin['id'], 'product.deleted', 'product', $id);
        Response::ok(['message' => 'محصول حذف شد.']);
    }

    /** فعال/غیرفعال و انتشار/پیش‌نویس سریع */
    public static function toggle(Request $req, array $params): void
    {
        $admin = AuthService::authenticate($req);
        $id = (int) $params['id'];
        $field = (string) $req->input('field', '');
        $value = $req->input('value');
        $allowed = [
            'status'   => ['published', 'draft'],
            'stock_status' => ['in_stock', 'out_of_stock', 'preorder'],
            'is_featured'   => [0, 1],
            'is_bestseller' => [0, 1],
        ];
        if (!isset($allowed[$field]) || !in_array($value, $allowed[$field], true)) {
            Response::error('فیلد یا مقدار مجاز نیست.');
        }
        Database::run("UPDATE products SET {$field} = ? WHERE id = ?", [$value, $id]);
        ActivityLogger::log((int) $admin['id'], "product.{$field}_changed", 'product', $id, ['value' => $value]);
        Response::ok(['message' => 'وضعیت محصول تغییر کرد.']);
    }

    /** ذخیره محصول + تصاویر/تنوع‌ها/ویژگی‌ها/موجودی در یک تراکنش */
    private static function save(Request $req, ?int $id): int
    {
        $d = $req->json;
        $v = \ShopNiliya\Core\Validator::make($d)
            ->required('name', 'نام محصول')->string('name', 'نام محصول', 220)
            ->required('slug', 'اسلاگ')->string('slug', 'اسلاگ', 190)
            ->string('sku', 'کد محصول', 64)
            ->int('price', 'قیمت', 0, 9999999999)
            ->in('status', 'وضعیت انتشار', ['published', 'draft'])
            ->in('stock_status', 'وضعیت موجودی', ['in_stock', 'out_of_stock', 'preorder'])
            ->string('short_description', 'توضیح کوتاه', 500)
            ->string('meta_title', 'عنوان SEO', 190)
            ->string('meta_description', 'توضیح SEO', 300);
        if ($v->fails()) $v->fail();
        if (isset($d['sale_price']) && $d['sale_price'] !== '') {
            $sale = filter_var($d['sale_price'], FILTER_VALIDATE_INT);
            if ($sale === false || $sale <= 0 || $sale >= (int) ($d['price'] ?? 0)) {
                Response::error('قیمت پس از تخفیف باید بیشتر از صفر و کمتر از قیمت اصلی باشد.', 422);
            }
        }

        $slug = Security::slugify((string) $d['slug']);
        $exists = Database::one(
            "SELECT id FROM products WHERE slug = ? AND deleted_at IS NULL AND id <> ? LIMIT 1",
            [$slug, $id ?? 0]
        );
        if ($exists !== null) Response::error('اسلاگ تکراری است؛ مقدار دیگری انتخاب کنید.', 422);

        $fields = [
            'slug' => $slug,
            'name' => Security::sanitizeText((string) $d['name']),
            'sku'  => Security::sanitizeText((string) ($d['sku'] ?? '')) ?: ProductService::uniqueSku(),
            'brand_id'    => isset($d['brand_id']) && $d['brand_id'] !== null && $d['brand_id'] !== '' ? (int) $d['brand_id'] : null,
            'category_id' => isset($d['category_id']) && $d['category_id'] !== null && $d['category_id'] !== '' ? (int) $d['category_id'] : null,
            'short_description' => Security::sanitizeText((string) ($d['short_description'] ?? '')) ?: null,
            'description' => Security::sanitizeHtml((string) ($d['description'] ?? '')) ?: null,
            'usage_guide' => Security::sanitizeHtml((string) ($d['usage_guide'] ?? '')) ?: null,
            'warnings'    => Security::sanitizeHtml((string) ($d['warnings'] ?? '')) ?: null,
            'price'       => (int) $d['price'],
            'sale_price'  => isset($d['sale_price']) && $d['sale_price'] !== null && $d['sale_price'] !== '' ? (int) $d['sale_price'] : null,
            'stock_status' => in_array(($d['stock_status'] ?? 'in_stock'), ['in_stock', 'out_of_stock', 'preorder'], true) ? ($d['stock_status'] ?? 'in_stock') : 'in_stock',
            'status'       => $d['status'] ?? 'draft',
            'is_featured'   => !empty($d['is_featured']) ? 1 : 0,
            'is_bestseller' => !empty($d['is_bestseller']) ? 1 : 0,
            'meta_title'       => Security::sanitizeText((string) ($d['meta_title'] ?? '')) ?: null,
            'meta_description' => Security::sanitizeText((string) ($d['meta_description'] ?? '')) ?: null,
        ];

        Database::begin();
        try {
            if ($id === null) {
                $id = Database::insert(
                    "INSERT INTO products (slug, name, sku, brand_id, category_id, short_description, description, usage_guide, warnings,
                                           price, sale_price, stock_status, status, is_featured, is_bestseller, meta_title, meta_description)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    [$fields['slug'], $fields['name'], $fields['sku'], $fields['brand_id'], $fields['category_id'],
                     $fields['short_description'], $fields['description'], $fields['usage_guide'], $fields['warnings'],
                     $fields['price'], $fields['sale_price'], $fields['stock_status'], $fields['status'],
                     $fields['is_featured'], $fields['is_bestseller'], $fields['meta_title'], $fields['meta_description']]
                );
            } else {
                Database::run(
                    "UPDATE products SET slug=?, name=?, sku=?, brand_id=?, category_id=?, short_description=?, description=?, usage_guide=?, warnings=?,
                                          price=?, sale_price=?, stock_status=?, status=?, is_featured=?, is_bestseller=?, meta_title=?, meta_description=?
                     WHERE id = ?",
                    [$fields['slug'], $fields['name'], $fields['sku'], $fields['brand_id'], $fields['category_id'],
                     $fields['short_description'], $fields['description'], $fields['usage_guide'], $fields['warnings'],
                     $fields['price'], $fields['sale_price'], $fields['stock_status'], $fields['status'],
                     $fields['is_featured'], $fields['is_bestseller'], $fields['meta_title'], $fields['meta_description'], $id]
                );
            }

            // موجودی
            $qty = max(0, (int) ($d['qty'] ?? 0));
            // FIX-069: upsert پرتابل (بدون ON DUPLICATE — سازگار MySQL و حالت تست)
            $inv = Database::one('SELECT id FROM inventory WHERE product_id = ? AND variant_id IS NULL LIMIT 1', [$id]);
            if ($inv === null) {
                Database::run(
                    'INSERT INTO inventory (product_id, variant_id, qty, low_stock_threshold) VALUES (?, NULL, ?, ?)',
                    [$id, $qty, (int) ($d['low_stock_threshold'] ?? 3)]
                );
            } else {
                Database::run(
                    'UPDATE inventory SET qty = ?, low_stock_threshold = ?, updated_at = NOW() WHERE id = ?',
                    [$qty, (int) ($d['low_stock_threshold'] ?? 3), (int) $inv['id']]
                );
            }
            if ($qty === 0) {
                Database::run("UPDATE products SET stock_status = 'out_of_stock' WHERE id = ? AND stock_status = 'in_stock'", [$id]);
            }

            // ویژگی‌های خطی
            Database::run("DELETE FROM product_attributes WHERE product_id = ?", [$id]);
            if (is_array($d['attributes'] ?? null)) {
                foreach (array_slice($d['attributes'], 0, 30) as $i => $attr) {
                    $k = Security::sanitizeText((string) ($attr['attribute_key'] ?? $attr['key'] ?? ''));
                    $val = Security::sanitizeText((string) ($attr['attribute_val'] ?? $attr['value'] ?? ''));
                    if ($k === '' || $val === '') continue;
                    Database::insert(
                        "INSERT INTO product_attributes (product_id, attribute_key, attribute_val, sort_order) VALUES (?, ?, ?, ?)",
                        [$id, $k, $val, $i]
                    );
                }
            }

            // تنوع‌ها (رنگ/سایز)
            Database::run("DELETE FROM product_images WHERE product_id = ?", [$id]);
            if (is_array($d['images'] ?? null)) {
                foreach (array_slice($d['images'], 0, 12) as $i => $img) {
                    $path = trim((string) ($img['path'] ?? ''));
                    if ($path === '' || !preg_match('#^[\w/.\-]+$#', $path)) continue;
                    Database::insert(
                        "INSERT INTO product_images (product_id, path, thumb_path, alt, is_main, sort_order) VALUES (?, ?, ?, ?, ?, ?)",
                        [$id, $path,
                         trim((string) ($img['thumb_path'] ?? '')) ?: null,
                         Security::sanitizeText((string) ($img['alt'] ?? '')) ?: null,
                         !empty($img['is_main']) ? 1 : 0, (int) ($img['sort_order'] ?? $i)]
                    );
                }
            }

            Database::run("DELETE FROM product_variants WHERE product_id = ?", [$id]);
            if (is_array($d['variants'] ?? null)) {
                foreach (array_slice($d['variants'], 0, 20) as $i => $var) {
                    $sku = Security::sanitizeText((string) ($var['sku'] ?? '')) ?: ProductService::uniqueSku();
                    Database::insert(
                        "INSERT INTO product_variants (product_id, sku, color_name, color_hex, size, price_override, sale_price_override, is_active, sort_order)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
                        [$id, $sku,
                         Security::sanitizeText((string) ($var['color_name'] ?? '')) ?: null,
                         preg_match('/^#[0-9A-Fa-f]{6}$/', (string) ($var['color_hex'] ?? '')) ? $var['color_hex'] : null,
                         Security::sanitizeText((string) ($var['size'] ?? '')) ?: null,
                         isset($var['price_override']) && $var['price_override'] !== '' && $var['price_override'] !== null ? (int) $var['price_override'] : null,
                         isset($var['sale_price_override']) && $var['sale_price_override'] !== '' && $var['sale_price_override'] !== null ? (int) $var['sale_price_override'] : null,
                         !empty($var['is_active']) ? 1 : 0, $i]
                    );
                }
            }
            Database::commit();
        } catch (\Throwable $e) {
            Database::rollback();
            error_log('[product-save] ' . $e->getMessage());
            Response::error(\ShopNiliya\Config\Config::isDebug() ? ('ذخیره محصول ناموفق بود: ' . $e->getMessage()) : 'ذخیره محصول ناموفق بود. مقادیر را بررسی کنید.', 500);
        }
        return $id;
    }
}
