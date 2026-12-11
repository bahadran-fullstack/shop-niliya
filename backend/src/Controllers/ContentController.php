<?php
declare(strict_types=1);

namespace ShopNiliya\Controllers;

use ShopNiliya\Core\Database;
use ShopNiliya\Core\Request;
use ShopNiliya\Core\Response;

/** API محتوا: صفحات ایستا، سؤالات متداول، بنرها، وبلاگ */
final class ContentController
{
    public static function page(Request $req, array $params): void
    {
        $p = Database::one(
            "SELECT slug, title, content, meta_title, meta_description, updated_at
             FROM pages WHERE slug = ? AND status = 'published' LIMIT 1",
            [(string) $params['slug']]
        );
        if ($p === null) Response::error('صفحه یافت نشد.', 404);
        Response::ok(['data' => $p]);
    }

    public static function pages(Request $req, array $params): void
    {
        $rows = Database::all("SELECT slug, title, updated_at FROM pages WHERE status = 'published' ORDER BY id ASC");
        Response::ok(['data' => $rows]);
    }

    public static function faqs(Request $req, array $params): void
    {
        $rows = Database::all("SELECT question, answer FROM faqs WHERE is_active = 1 ORDER BY sort_order ASC");
        Response::ok(['data' => $rows]);
    }

    public static function banners(Request $req, array $params): void
    {
        $rows = Database::all(
            "SELECT title, image, link, position FROM banners
             WHERE is_active = 1 AND (starts_at IS NULL OR starts_at <= NOW()) AND (ends_at IS NULL OR ends_at >= NOW())
             ORDER BY position ASC, sort_order ASC"
        );
        Response::ok(['data' => $rows]);
    }

    public static function blog(Request $req, array $params): void
    {
        $page = max(1, (int) ($req->q('page', 1)));
        $perPage = 9;
        $total = (int) Database::scalar("SELECT COUNT(*) FROM blog_posts WHERE status = 'published'");
        $rows = Database::all(
            "SELECT b.slug, b.title, b.excerpt, b.cover_image, b.published_at, b.views, bc.name AS category_name, bc.slug AS category_slug
             FROM blog_posts b LEFT JOIN blog_categories bc ON bc.id = b.blog_category_id
             WHERE b.status = 'published'
             ORDER BY b.published_at DESC
             LIMIT {$perPage} OFFSET " . (($page - 1) * $perPage)
        );
        Response::ok(['data' => ['items' => $rows, 'total' => $total, 'page' => $page, 'pages' => (int) ceil(max(1, $total) / $perPage)]]);
    }

    public static function blogPost(Request $req, array $params): void
    {
        $b = Database::one(
            "SELECT b.slug, b.title, b.excerpt, b.content, b.cover_image, b.published_at, b.views, b.meta_title, b.meta_description,
                    bc.name AS category_name, bc.slug AS category_slug
             FROM blog_posts b LEFT JOIN blog_categories bc ON bc.id = b.blog_category_id
             WHERE b.slug = ? AND b.status = 'published' LIMIT 1",
            [(string) $params['slug']]
        );
        if ($b === null) Response::error('مقاله یافت نشد.', 404);
        Database::run("UPDATE blog_posts SET views = views + 1 WHERE slug = ?", [(string) $params['slug']]);
        Response::ok(['data' => $b]);
    }

    /** نظرات محصول — ثبت نظر جدید در انتظار تأیید مدیر */
    public static function addReview(Request $req, array $params): void
    {
        $slug = (string) $params['slug'];
        $p = Database::one("SELECT id FROM products WHERE slug = ? AND status = 'published' AND deleted_at IS NULL LIMIT 1", [$slug]);
        if ($p === null) Response::error('محصول یافت نشد.', 404);

        $v = \ShopNiliya\Core\Validator::make($req->json)
            ->required('name', 'نام')->string('name', 'نام', 120)
            ->required('comment', 'متن نظر')->string('comment', 'متن نظر', 1500)
            ->int('rating', 'امتیاز', 1, 5);
        if ($v->fails()) $v->fail();

        \ShopNiliya\Core\RateLimiter::throttle('review', $req->ip, 5, 600);
        Database::insert(
            "INSERT INTO reviews (product_id, name, rating, comment, status) VALUES (?, ?, ?, ?, 'pending')",
            [(int) $p['id'], \ShopNiliya\Core\Security::sanitizeText((string) $req->input('name')),
             (int) $req->input('rating', 5), \ShopNiliya\Core\Security::sanitizeHtml((string) $req->input('comment'))]
        );
        Response::ok(['message' => 'نظر شما ثبت شد و پس از تأیید مدیر نمایش داده می‌شود.']);
    }
}
