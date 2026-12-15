<?php
declare(strict_types=1);

namespace ShopNiliya\Controllers;

use ShopNiliya\Core\Database;
use ShopNiliya\Core\Request;
use ShopNiliya\Core\Response;
use ShopNiliya\Core\Security;
use ShopNiliya\Services\AuthService;
use ShopNiliya\Services\ActivityLogger;

/** مدیریت دسته‌بندی‌ها و برندها در پنل */
final class AdminTaxonomyController
{
    // ---------- دسته‌بندی‌ها ----------
    public static function categories(Request $req, array $params): void
    {
        AuthService::authenticate($req);
        $rows = Database::all(
            "SELECT c.id, c.parent_id, c.slug, c.name, c.description, c.is_active, c.sort_order,
                    (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id AND p.deleted_at IS NULL) AS products_count
             FROM categories c ORDER BY c.sort_order ASC, c.id ASC"
        );
        array_walk($rows, function (&$r) {
            $r['id'] = (int) $r['id'];
            $r['parent_id'] = $r['parent_id'] !== null ? (int) $r['parent_id'] : null;
            $r['products_count'] = (int) $r['products_count'];
            $r['is_active'] = (bool) $r['is_active'];
        });
        Response::ok(['data' => $rows]);
    }

    public static function saveCategory(Request $req, array $params): void
    {
        $admin = AuthService::authenticate($req);
        $id = isset($params['id']) ? (int) $params['id'] : null;
        $d = $req->json;
        $v = \ShopNiliya\Core\Validator::make($d)
            ->required('name', 'نام دسته')->string('name', 'نام دسته', 120)
            ->required('slug', 'اسلاگ')->string('slug', 'اسلاگ', 150);
        if ($v->fails()) $v->fail();
        $slug = Security::slugify((string) $d['slug']);
        $exists = Database::one("SELECT id FROM categories WHERE slug = ? AND id <> ? LIMIT 1", [$slug, $id ?? 0]);
        if ($exists !== null) Response::error('اسلاگ دسته تکراری است.', 422);

        if ($id === null) {
            $id = Database::insert(
                "INSERT INTO categories (parent_id, slug, name, description, is_active, sort_order) VALUES (?, ?, ?, ?, ?, ?)",
                [
                    isset($d['parent_id']) && $d['parent_id'] !== null && $d['parent_id'] !== '' ? (int) $d['parent_id'] : null,
                    $slug, Security::sanitizeText((string) $d['name']),
                    Security::sanitizeText((string) ($d['description'] ?? '')) ?: null,
                    !empty($d['is_active']) ? 1 : 0, (int) ($d['sort_order'] ?? 0),
                ]
            );
            ActivityLogger::log((int) $admin['id'], 'category.created', 'category', $id);
        } else {
            Database::run(
                "UPDATE categories SET parent_id=?, slug=?, name=?, description=?, is_active=?, sort_order=? WHERE id = ?",
                [
                    isset($d['parent_id']) && $d['parent_id'] !== null && $d['parent_id'] !== '' ? (int) $d['parent_id'] : null,
                    $slug, Security::sanitizeText((string) $d['name']),
                    Security::sanitizeText((string) ($d['description'] ?? '')) ?: null,
                    !empty($d['is_active']) ? 1 : 0, (int) ($d['sort_order'] ?? 0), $id,
                ]
            );
            ActivityLogger::log((int) $admin['id'], 'category.updated', 'category', $id);
        }
        Response::ok(['data' => ['id' => $id], 'message' => 'دسته‌بندی ذخیره شد.']);
    }

    public static function deleteCategory(Request $req, array $params): void
    {
        $admin = AuthService::authenticate($req);
        $id = (int) $params['id'];
        if ($req->input('confirm') !== 'delete') {
            Response::error('حذف نیازمند تأیید صریح است (confirm=delete).', 400);
        }
        $count = (int) Database::scalar("SELECT COUNT(*) FROM products WHERE category_id = ? AND deleted_at IS NULL", [$id]);
        if ($count > 0) Response::error("این دسته {$count} محصول دارد؛ ابتدا محصولات را منتقل کنید.", 409);
        Database::run("DELETE FROM categories WHERE id = ?", [$id]);
        ActivityLogger::log((int) $admin['id'], 'category.deleted', 'category', $id);
        Response::ok(['message' => 'دسته‌بندی حذف شد.']);
    }

    // ---------- برندها ----------
    public static function brands(Request $req, array $params): void
    {
        AuthService::authenticate($req);
        $rows = Database::all(
            "SELECT b.id, b.slug, b.name, b.logo, b.is_featured, b.description, b.is_active, b.sort_order,
                    (SELECT COUNT(*) FROM products p WHERE p.brand_id = b.id AND p.deleted_at IS NULL) AS products_count
             FROM brands b ORDER BY b.sort_order ASC, b.id ASC"
        );
        array_walk($rows, function (&$r) {
            $r['id'] = (int) $r['id'];
            $r['is_active'] = (bool) $r['is_active'];
            $r['products_count'] = (int) $r['products_count'];
        });
        Response::ok(['data' => $rows]);
    }

    public static function saveBrand(Request $req, array $params): void
    {
        $admin = AuthService::authenticate($req);
        $id = isset($params['id']) ? (int) $params['id'] : null;
        $d = $req->json;
        $v = \ShopNiliya\Core\Validator::make($d)
            ->required('name', 'نام برند')->string('name', 'نام برند', 120)
            ->required('slug', 'اسلاگ')->string('slug', 'اسلاگ', 120);
        if ($v->fails()) $v->fail();
        $slug = Security::slugify((string) $d['slug']);
        $exists = Database::one("SELECT id FROM brands WHERE slug = ? AND id <> ? LIMIT 1", [$slug, $id ?? 0]);
        if ($exists !== null) Response::error('اسلاگ برند تکراری است.', 422);

        if ($id === null) {
            $id = Database::insert(
                "INSERT INTO brands (slug, name, description, is_active, sort_order, logo, is_featured) VALUES (?, ?, ?, ?, ?, ?, ?)",
                [$slug, Security::sanitizeText((string) $d['name']),
                 Security::sanitizeText((string) ($d['description'] ?? '')) ?: null,
                 !empty($d['is_active']) ? 1 : 0, (int) ($d['sort_order'] ?? 0),
                 Security::sanitizeText((string) ($d['logo'] ?? '')) ?: null, !empty($d['is_featured']) ? 1 : 0]
            );
            ActivityLogger::log((int) $admin['id'], 'brand.created', 'brand', $id);
        } else {
            Database::run(
                "UPDATE brands SET slug=?, name=?, description=?, is_active=?, sort_order=?, logo=?, is_featured=? WHERE id = ?",
                [$slug, Security::sanitizeText((string) $d['name']),
                 Security::sanitizeText((string) ($d['description'] ?? '')) ?: null,
                 !empty($d['is_active']) ? 1 : 0, (int) ($d['sort_order'] ?? 0),
                 Security::sanitizeText((string) ($d['logo'] ?? '')) ?: null, !empty($d['is_featured']) ? 1 : 0, $id]
            );
            ActivityLogger::log((int) $admin['id'], 'brand.updated', 'brand', $id);
        }
        Response::ok(['data' => ['id' => $id], 'message' => 'برند ذخیره شد.']);
    }

    public static function deleteBrand(Request $req, array $params): void
    {
        $admin = AuthService::authenticate($req);
        $id = (int) $params['id'];
        if ($req->input('confirm') !== 'delete') {
            Response::error('حذف نیازمند تأیید صریح است (confirm=delete).', 400);
        }
        $count = (int) Database::scalar("SELECT COUNT(*) FROM products WHERE brand_id = ? AND deleted_at IS NULL", [$id]);
        if ($count > 0) Response::error("این برند {$count} محصول دارد؛ ابتدا محصولات را منتقل کنید.", 409);
        Database::run("DELETE FROM brands WHERE id = ?", [$id]);
        ActivityLogger::log((int) $admin['id'], 'brand.deleted', 'brand', $id);
        Response::ok(['message' => 'برند حذف شد.']);
    }
}
