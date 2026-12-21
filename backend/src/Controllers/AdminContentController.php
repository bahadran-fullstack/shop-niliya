<?php
declare(strict_types=1);

namespace ShopNiliya\Controllers;

use ShopNiliya\Core\Database;
use ShopNiliya\Core\Request;
use ShopNiliya\Core\Response;
use ShopNiliya\Core\Security;
use ShopNiliya\Services\AuthService;
use ShopNiliya\Services\ActivityLogger;
use ShopNiliya\Services\MediaService;

/** مدیریت محتوا: صفحات، بنرها، FAQ، وبلاگ، کد تخفیف و تنظیمات + آپلود رسانه */
final class AdminContentController
{
    // ---------- صفحات ----------
    public static function pages(Request $req, array $params): void
    {
        AuthService::authenticate($req);
        $rows = Database::all("SELECT id, slug, title, status, updated_at FROM pages ORDER BY id ASC");
        array_walk($rows, fn(&$r) => $r['id'] = (int) $r['id']);
        Response::ok(['data' => $rows]);
    }

    public static function page(Request $req, array $params): void
    {
        AuthService::authenticate($req);
        $p = Database::one("SELECT * FROM pages WHERE id = ? LIMIT 1", [(int) $params['id']]);
        if ($p === null) Response::error('صفحه یافت نشد.', 404);
        $p['id'] = (int) $p['id'];
        Response::ok(['data' => $p]);
    }

    public static function savePage(Request $req, array $params): void
    {
        $admin = AuthService::authenticate($req);
        $id = isset($params['id']) ? (int) $params['id'] : null;
        $d = $req->json;
        $v = \ShopNiliya\Core\Validator::make($d)
            ->required('title', 'عنوان')->string('title', 'عنوان', 190)
            ->required('slug', 'اسلاگ')->string('slug', 'اسلاگ', 150)
            ->in('status', 'وضعیت', ['published', 'draft']);
        if ($v->fails()) $v->fail();
        $slug = Security::slugify((string) $d['slug']);
        $exists = Database::one("SELECT id FROM pages WHERE slug = ? AND id <> ? LIMIT 1", [$slug, $id ?? 0]);
        if ($exists !== null) Response::error('اسلاگ صفحه تکراری است.', 422);

        $content = Security::sanitizeHtml((string) ($d['content'] ?? ''));
        if ($id === null) {
            $id = Database::insert(
                "INSERT INTO pages (slug, title, content, status, meta_title, meta_description) VALUES (?, ?, ?, ?, ?, ?)",
                [$slug, Security::sanitizeText((string) $d['title']), $content,
                 ($d['status'] ?? 'draft') === 'published' ? 'published' : 'draft',
                 Security::sanitizeText((string) ($d['meta_title'] ?? '')) ?: null,
                 Security::sanitizeText((string) ($d['meta_description'] ?? '')) ?: null]
            );
        } else {
            Database::run(
                "UPDATE pages SET slug=?, title=?, content=?, status=?, meta_title=?, meta_description=? WHERE id = ?",
                [$slug, Security::sanitizeText((string) $d['title']), $content,
                 ($d['status'] ?? 'draft') === 'published' ? 'published' : 'draft',
                 Security::sanitizeText((string) ($d['meta_title'] ?? '')) ?: null,
                 Security::sanitizeText((string) ($d['meta_description'] ?? '')) ?: null, $id]
            );
        }
        ActivityLogger::log((int) $admin['id'], 'page.saved', 'page', $id);
        Response::ok(['data' => ['id' => $id], 'message' => 'صفحه ذخیره شد.']);
    }

    // ---------- بنرها ----------
    public static function banners(Request $req, array $params): void
    {
        AuthService::authenticate($req);
        $rows = Database::all("SELECT id, title, image, link, position, sort_order, is_active FROM banners ORDER BY position ASC, sort_order ASC");
        array_walk($rows, function (&$r) { $r['id'] = (int) $r['id']; $r['is_active'] = (bool) $r['is_active']; });
        Response::ok(['data' => $rows]);
    }

    public static function saveBanner(Request $req, array $params): void
    {
        $admin = AuthService::authenticate($req);
        $id = isset($params['id']) ? (int) $params['id'] : null;
        $d = $req->json;
        $v = \ShopNiliya\Core\Validator::make($d)
            ->required('title', 'عنوان بنر')->string('title', 'عنوان بنر', 190)
            ->required('image', 'تصویر بنر')->string('image', 'تصویر بنر', 255)
            ->in('position', 'موقعیت', ['home_slider', 'home_strip', 'home_grid']);
        if ($v->fails()) $v->fail();

        if ($id === null) {
            $id = Database::insert(
                "INSERT INTO banners (title, image, link, position, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?)",
                [Security::sanitizeText((string) $d['title']), (string) $d['image'],
                 Security::sanitizeText((string) ($d['link'] ?? '')) ?: null,
                 $d['position'] ?? 'home_slider', (int) ($d['sort_order'] ?? 0), !empty($d['is_active']) ? 1 : 0]
            );
        } else {
            Database::run(
                "UPDATE banners SET title=?, image=?, link=?, position=?, sort_order=?, is_active=? WHERE id = ?",
                [Security::sanitizeText((string) $d['title']), (string) $d['image'],
                 Security::sanitizeText((string) ($d['link'] ?? '')) ?: null,
                 $d['position'] ?? 'home_slider', (int) ($d['sort_order'] ?? 0), !empty($d['is_active']) ? 1 : 0, $id]
            );
        }
        ActivityLogger::log((int) $admin['id'], 'banner.saved', 'banner', $id);
        Response::ok(['data' => ['id' => $id], 'message' => 'بنر ذخیره شد.']);
    }

    public static function deleteBanner(Request $req, array $params): void
    {
        $admin = AuthService::authenticate($req);
        $id = (int) $params['id'];
        if ($req->input('confirm') !== 'delete') Response::error('تأیید حذف الزامی است (confirm=delete).', 400);
        Database::run("DELETE FROM banners WHERE id = ?", [$id]);
        ActivityLogger::log((int) $admin['id'], 'banner.deleted', 'banner', $id);
        Response::ok(['message' => 'بنر حذف شد.']);
    }

    // ---------- سؤالات متداول ----------
    public static function faqs(Request $req, array $params): void
    {
        AuthService::authenticate($req);
        $rows = Database::all("SELECT id, question, answer, category, sort_order, is_active FROM faqs ORDER BY sort_order ASC");
        array_walk($rows, function (&$r) { $r['id'] = (int) $r['id']; $r['is_active'] = (bool) $r['is_active']; });
        Response::ok(['data' => $rows]);
    }

    public static function saveFaq(Request $req, array $params): void
    {
        $admin = AuthService::authenticate($req);
        $id = isset($params['id']) ? (int) $params['id'] : null;
        $d = $req->json;
        $v = \ShopNiliya\Core\Validator::make($d)
            ->required('question', 'سؤال')->string('question', 'سؤال', 300)
            ->required('answer', 'پاسخ')->string('answer', 'پاسخ', 2000);
        if ($v->fails()) $v->fail();

        if ($id === null) {
            $id = Database::insert(
                "INSERT INTO faqs (question, answer, sort_order, is_active, category) VALUES (?, ?, ?, ?, ?)",
                [Security::sanitizeText((string) $d['question']), Security::sanitizeText((string) $d['answer']),
                 (int) ($d['sort_order'] ?? 0), !empty($d['is_active']) ? 1 : 0,
                 mb_substr(Security::sanitizeText((string) ($d['category'] ?? 'سایر پرسش‌ها')), 0, 100)]
            );
        } else {
            Database::run(
                "UPDATE faqs SET question=?, answer=?, sort_order=?, is_active=?, category=? WHERE id = ?",
                [Security::sanitizeText((string) $d['question']), Security::sanitizeText((string) $d['answer']),
                 (int) ($d['sort_order'] ?? 0), !empty($d['is_active']) ? 1 : 0,
                 mb_substr(Security::sanitizeText((string) ($d['category'] ?? 'سایر پرسش‌ها')), 0, 100), $id]
            );
        }
        Response::ok(['data' => ['id' => $id], 'message' => 'سؤال ذخیره شد.']);
    }

    public static function deleteFaq(Request $req, array $params): void
    {
        $admin = AuthService::authenticate($req);
        $id = (int) $params['id'];
        if ($req->input('confirm') !== 'delete') Response::error('تأیید حذف الزامی است (confirm=delete).', 400);
        Database::run("DELETE FROM faqs WHERE id = ?", [$id]);
        Response::ok(['message' => 'سؤال حذف شد.']);
    }

    // ---------- وبلاگ ----------
    public static function posts(Request $req, array $params): void
    {
        AuthService::authenticate($req);
        $rows = Database::all(
            "SELECT b.id, b.slug, b.title, b.status, b.published_at, b.views, bc.name AS category_name
             FROM blog_posts b LEFT JOIN blog_categories bc ON bc.id = b.blog_category_id
             ORDER BY b.id DESC LIMIT 200"
        );
        array_walk($rows, fn(&$r) => $r['id'] = (int) $r['id']);
        Response::ok(['data' => $rows]);
    }

    public static function post(Request $req, array $params): void
    {
        AuthService::authenticate($req);
        $p = Database::one("SELECT * FROM blog_posts WHERE id = ? LIMIT 1", [(int) $params['id']]);
        if ($p === null) Response::error('مقاله یافت نشد.', 404);
        $p['id'] = (int) $p['id'];
        Response::ok(['data' => $p]);
    }

    public static function savePost(Request $req, array $params): void
    {
        $admin = AuthService::authenticate($req);
        $id = isset($params['id']) ? (int) $params['id'] : null;
        $d = $req->json;
        $v = \ShopNiliya\Core\Validator::make($d)
            ->required('title', 'عنوان مقاله')->string('title', 'عنوان مقاله', 220)
            ->required('slug', 'اسلاگ')->string('slug', 'اسلاگ', 190)
            ->in('status', 'وضعیت', ['published', 'draft']);
        if ($v->fails()) $v->fail();
        $slug = Security::slugify((string) $d['slug']);
        $exists = Database::one("SELECT id FROM blog_posts WHERE slug = ? AND id <> ? LIMIT 1", [$slug, $id ?? 0]);
        if ($exists !== null) Response::error('اسلاگ مقاله تکراری است.', 422);

        $status = ($d['status'] ?? 'draft') === 'published' ? 'published' : 'draft';
        if ($id === null) {
            $id = Database::insert(
                "INSERT INTO blog_posts (slug, title, excerpt, content, cover_image, blog_category_id, author, status, published_at, meta_title, meta_description)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$slug, Security::sanitizeText((string) $d['title']),
                 Security::sanitizeText((string) ($d['excerpt'] ?? '')) ?: null,
                 Security::sanitizeHtml((string) ($d['content'] ?? '')),
                 Security::sanitizeText((string) ($d['cover_image'] ?? '')) ?: null,
                 isset($d['blog_category_id']) && $d['blog_category_id'] !== null && $d['blog_category_id'] !== '' ? (int) $d['blog_category_id'] : null,
                 Security::sanitizeText((string) ($d['author'] ?? 'تیم نیلیا')),
                 $status, $status === 'published' ? date('Y-m-d H:i:s') : null,
                 Security::sanitizeText((string) ($d['meta_title'] ?? '')) ?: null,
                 Security::sanitizeText((string) ($d['meta_description'] ?? '')) ?: null]
            );
        } else {
            Database::run(
                "UPDATE blog_posts SET slug=?, title=?, excerpt=?, content=?, cover_image=?, blog_category_id=?, author=?, status=?,
                                        published_at = COALESCE(published_at, ?), meta_title=?, meta_description=? WHERE id = ?",
                [$slug, Security::sanitizeText((string) $d['title']),
                 Security::sanitizeText((string) ($d['excerpt'] ?? '')) ?: null,
                 Security::sanitizeHtml((string) ($d['content'] ?? '')),
                 Security::sanitizeText((string) ($d['cover_image'] ?? '')) ?: null,
                 isset($d['blog_category_id']) && $d['blog_category_id'] !== null && $d['blog_category_id'] !== '' ? (int) $d['blog_category_id'] : null,
                 Security::sanitizeText((string) ($d['author'] ?? 'تیم نیلیا')),
                 $status, $status === 'published' ? date('Y-m-d H:i:s') : null,
                 Security::sanitizeText((string) ($d['meta_title'] ?? '')) ?: null,
                 Security::sanitizeText((string) ($d['meta_description'] ?? '')) ?: null, $id]
            );
        }
        ActivityLogger::log((int) $admin['id'], 'blog_post.saved', 'blog_post', $id);
        Response::ok(['data' => ['id' => $id], 'message' => 'مقاله ذخیره شد.']);
    }

    public static function deletePost(Request $req, array $params): void
    {
        $admin = AuthService::authenticate($req);
        $id = (int) $params['id'];
        if ($req->input('confirm') !== 'delete') Response::error('تأیید حذف الزامی است (confirm=delete).', 400);
        Database::run("DELETE FROM blog_posts WHERE id = ?", [$id]);
        ActivityLogger::log((int) $admin['id'], 'blog_post.deleted', 'blog_post', $id);
        Response::ok(['message' => 'مقاله حذف شد.']);
    }

    // ---------- کدهای تخفیف ----------
    public static function coupons(Request $req, array $params): void
    {
        AuthService::authenticate($req);
        $rows = Database::all("SELECT id, code, type, value, min_order_amount, max_discount, usage_limit, used_count, starts_at, ends_at, is_active FROM coupons ORDER BY id DESC");
        array_walk($rows, fn(&$r) => $r['id'] = (int) $r['id']);
        Response::ok(['data' => $rows]);
    }

    public static function saveCoupon(Request $req, array $params): void
    {
        $admin = AuthService::authenticate($req);
        $id = isset($params['id']) ? (int) $params['id'] : null;
        $d = $req->json;
        $v = \ShopNiliya\Core\Validator::make($d)
            ->required('code', 'کد تخفیف')->string('code', 'کد تخفیف', 64)
            ->in('type', 'نوع', ['percent', 'fixed'])
            ->int('value', 'مقدار', 0, 100000000);
        if ($v->fails()) $v->fail();
        $code = mb_strtoupper(Security::sanitizeText((string) $d['code']));
        $exists = Database::one("SELECT id FROM coupons WHERE code = ? AND id <> ? LIMIT 1", [$code, $id ?? 0]);
        if ($exists !== null) Response::error('این کد تخفیف قبلاً ثبت شده است.', 422);

        if ($id === null) {
            $id = Database::insert(
                "INSERT INTO coupons (code, type, value, min_order_amount, max_discount, usage_limit, starts_at, ends_at, is_active)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$code, $d['type'], (int) $d['value'],
                 isset($d['min_order_amount']) && $d['min_order_amount'] !== '' && $d['min_order_amount'] !== null ? (int) $d['min_order_amount'] : null,
                 isset($d['max_discount']) && $d['max_discount'] !== '' && $d['max_discount'] !== null ? (int) $d['max_discount'] : null,
                 isset($d['usage_limit']) && $d['usage_limit'] !== '' && $d['usage_limit'] !== null ? (int) $d['usage_limit'] : null,
                 !empty($d['starts_at']) ? $d['starts_at'] : null,
                 !empty($d['ends_at']) ? $d['ends_at'] : null,
                 !empty($d['is_active']) ? 1 : 0]
            );
        } else {
            Database::run(
                "UPDATE coupons SET code=?, type=?, value=?, min_order_amount=?, max_discount=?, usage_limit=?, starts_at=?, ends_at=?, is_active=? WHERE id = ?",
                [$code, $d['type'], (int) $d['value'],
                 isset($d['min_order_amount']) && $d['min_order_amount'] !== '' && $d['min_order_amount'] !== null ? (int) $d['min_order_amount'] : null,
                 isset($d['max_discount']) && $d['max_discount'] !== '' && $d['max_discount'] !== null ? (int) $d['max_discount'] : null,
                 isset($d['usage_limit']) && $d['usage_limit'] !== '' && $d['usage_limit'] !== null ? (int) $d['usage_limit'] : null,
                 !empty($d['starts_at']) ? $d['starts_at'] : null,
                 !empty($d['ends_at']) ? $d['ends_at'] : null,
                 !empty($d['is_active']) ? 1 : 0, $id]
            );
        }
        ActivityLogger::log((int) $admin['id'], 'coupon.saved', 'coupon', $id);
        Response::ok(['data' => ['id' => $id], 'message' => 'کد تخفیف ذخیره شد.']);
    }

    public static function deleteCoupon(Request $req, array $params): void
    {
        $admin = AuthService::authenticate($req);
        $id = (int) $params['id'];
        if ($req->input('confirm') !== 'delete') Response::error('تأیید حذف الزامی است (confirm=delete).', 400);
        Database::run("DELETE FROM coupons WHERE id = ?", [$id]);
        Response::ok(['message' => 'کد تخفیف حذف شد.']);
    }

    // ---------- تنظیمات ----------
    public static function settings(Request $req, array $params): void
    {
        AuthService::authenticate($req);
        $all = \ShopNiliya\Services\SettingRepository::all();
        // مقادیر حساس هرگز به بیرون ارسال نمی‌شوند
        unset($all['payment_zarinpal_merchant']);
        Response::ok(['data' => $all]);
    }

    public static function saveSettings(Request $req, array $params): void
    {
        $admin = AuthService::authenticate($req);
        $allowed = [
            'site_title', 'site_tagline', 'contact_phone', 'contact_whatsapp', 'contact_instagram',
            'contact_bale', 'contact_hours', 'manager_name', 'shipping_scope', 'currency',
            'torob_city', 'torob_stock_status_instock', 'torob_stock_status_outstock',
            'torob_feed_enabled', 'torob_enabled', 'emalls_enabled', 'site_url', 'emalls_store_id',
            'canonical_base', 'force_https',  // FIX-070 — سایت و دامنه
            'payment_default_gateway', 'payment_sandbox_enabled', 'payment_cod_enabled',
            'ai_enabled', 'ai_provider', 'ai_model', 'ai_api_base',
            'media_url_base', 'low_stock_threshold',
        ];
        $data = $req->input('settings');
        if (!is_array($data)) Response::error('بدنه تنظیمات نامعتبر است.');
        foreach ($data as $key => $value) {
            if (!in_array($key, $allowed, true)) continue; // کلیدهای ناشناس نادیده گرفته می‌شوند
            \ShopNiliya\Services\SettingRepository::set((string) $key, Security::sanitizeText((string) $value));
        }
        ActivityLogger::log((int) $admin['id'], 'settings.updated');
        Response::ok(['message' => 'تنظیمات ذخیره شد.']);
    }

    /**
     * FIX-070 — وضعیت دامنه: مقایسهٔ دامنهٔ تنظیم‌شده با درخواست عملی + تشخیص پروتکل
     */
    public static function domainStatus(Request $req, array $params): void
    {
        AuthService::authenticate($req);
        $configured = (string) \ShopNiliya\Services\SettingRepository::get('site_url', '');
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        $scheme = $https ? 'https' : 'http';
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        $detected = $host !== '' ? $scheme . '://' . preg_replace('/^www\./i', '', $host) : '';
        $confNorm = preg_replace('#^https?://#', '', rtrim($configured, '/'));
        $detNorm = preg_replace('#^https?://#', '', rtrim((string) $detected, '/'));
        Response::ok(['data' => [
            'configured_site_url' => $configured,
            'canonical_base' => \ShopNiliya\Services\SettingRepository::get('canonical_base', ''),
            'force_https' => \ShopNiliya\Services\SettingRepository::get('force_https', '0'),
            'actual_base' => $detected,
            'actual_scheme' => $scheme,
            'actual_host' => $host,
            'match' => $configured !== '' && $confNorm === $detNorm,
            'suggestion' => $configured === ''
                ? 'دامنهٔ اصلی هنوز ثبت نشده است؛ پس از مشخص‌شدن دامنه، آدرس کامل (https://DOMAIN.com) را در تنظیمات ذخیره کنید.'
                : ($confNorm === $detNorm ? 'دامنهٔ تنظیم‌شده با آدرس عملی سایت همخوان است ✓' : 'دامنهٔ تنظیم‌شده با آدرس فعلی متفاوت است؛ اگر دامنه را تغییر داده‌اید مقدار را به‌روز کنید.'),
            'brand' => 'NILIYA',
        ]]);
    }

    /**
     * FIX-067 — روش‌های ارسال از پنل: فهرست کامل + ذخیره (نام/توضیح/هزینه/رایگان‌از/فعال/ترتیب)
     */
    public static function shippingMethodsAdmin(Request $req, array $params): void
    {
        AuthService::authenticate($req);
        $rows = \ShopNiliya\Core\Database::all(
            "SELECT id, name, description, type, cost, free_above, is_active, sort_order FROM shipping_methods ORDER BY sort_order, id"
        );
        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['cost'] = (int) $r['cost'];
            $r['free_above'] = $r['free_above'] !== null ? (int) $r['free_above'] : null;
            $r['is_active'] = (int) $r['is_active'];
            $r['sort_order'] = (int) $r['sort_order'];
        }
        Response::ok(['data' => $rows]);
    }

    public static function saveShippingMethod(Request $req, array $params): void
    {
        AuthService::authenticate($req);
        $d = $req->json;
        $id = isset($params['id']) ? (int) $params['id'] : (int) ($d['id'] ?? 0);
        if ($id <= 0) Response::error('شناسه روش ارسال نامعتبر است.', 422);
        $name = \ShopNiliya\Core\Security::sanitizeText((string) ($d['name'] ?? ''));
        if ($name === '') Response::error('نام روش ارسال الزامی است.', 422);
        $cost = max(0, (int) ($d['cost'] ?? 0));
        $freeAbove = isset($d['free_above']) && $d['free_above'] !== null && $d['free_above'] !== '' ? max(0, (int) $d['free_above']) : null;
        $active = !empty($d['is_active']) ? 1 : 0;
        $sort = max(0, (int) ($d['sort_order'] ?? 0));
        $desc = \ShopNiliya\Core\Security::sanitizeText((string) ($d['description'] ?? ''));
        \ShopNiliya\Core\Database::run(
            "UPDATE shipping_methods SET name=?, description=?, cost=?, free_above=?, is_active=?, sort_order=? WHERE id = ?",
            [$name, $desc, $cost, $freeAbove, $active, $sort, $id]
        );
        ActivityLogger::log((int) $admin['id'], 'shipping_method.updated', 'shipping_method', $id, ['active' => $active]);
        Response::ok(['message' => 'روش ارسال ذخیره شد.']);
    }

    /** ذخیره اطلاعات حساس (کلیدها) — فقط نوشتن؛ خواندن هرگز ممکن نیست */
    public static function saveSecrets(Request $req, array $params): void
    {
        $admin = AuthService::authenticate($req);
        $data = $req->input('secrets');
        if (!is_array($data)) Response::error('بدنه نامعتبر است.');
        $allowed = ['payment_zarinpal_merchant', 'ai_api_key'];
        foreach ($data as $key => $value) {
            if (!in_array($key, $allowed, true)) continue;
            if (trim((string) $value) !== '') {
                \ShopNiliya\Services\SettingRepository::set((string) $key, \ShopNiliya\Services\SecretStore::encrypt(trim((string) $value)));
            }
        }
        ActivityLogger::log((int) $admin['id'], 'secrets.updated');
        Response::ok(['message' => 'کلیدها ذخیره شدند (مقدارها دیگر قابل خواندن نیستند).']);
    }

    /**
     * FIX-024 — خواندن بستهٔ محتوای صفحه اصلی (هیرو، بخش‌ها، شبکه‌های اجتماعی) و تعرفه ارسال
     */
    public static function contentBundle(Request $req, array $params): void
    {
        AuthService::authenticate($req);
        $out = [];
        foreach (['content_hero', 'content_sections', 'content_socials', 'shipping_config'] as $key) {
            $row = \ShopNiliya\Core\Database::one("SELECT svalue FROM settings WHERE skey = ? LIMIT 1", [$key]);
            $out[$key] = $row !== null ? json_decode((string) $row['svalue'], true) : null;
        }
        Response::ok(['data' => $out]);
    }

    /**
     * FIX-024 — ذخیره بستهٔ محتوا (JSON ساختاریافته + اعتبارسنجی)
     */
    public static function saveContentBundle(Request $req, array $params): void
    {
        AuthService::authenticate($req);
        $body = $req->json;
        $allowed = ['content_hero', 'content_sections', 'content_socials', 'shipping_config'];
        $saved = 0;
        foreach ($allowed as $key) {
            if (!array_key_exists($key, $body)) continue;
            $val = $body[$key];
            if (!is_array($val)) continue;
            if ($key === 'shipping_config') {
                if (!isset($val['rates']) || !is_array($val['rates'])) {
                    Response::error('تعرفه ارسال باید شامل فهرست rates باشد.', 422);
                }
                foreach ($val['rates'] as $r) {
                    if (!is_array($r) || !isset($r['city'], $r['base'])) Response::error('سطر تعرفه نامعتبر است.', 422);
                }
                if (isset($val['province_rates']) && is_array($val['province_rates'])) {
                    foreach ($val['province_rates'] as $r) {
                        if (!is_array($r) || !isset($r['province'], $r['base'])) Response::error('سطر تعرفه استان نامعتبر است.', 422);
                    }
                }
            }
            if ($key === 'content_hero' && !is_array($val)) Response::error('هیرو نامعتبر است.', 422);
            // FIX-069: upsert پرتابل بدون ON DUPLICATE
            $_ex = \ShopNiliya\Core\Database::one('SELECT skey FROM settings WHERE skey = ? LIMIT 1', [$key]);
            if ($_ex === null) {
                \ShopNiliya\Core\Database::run(
                    "INSERT INTO settings (skey, svalue, sgroup) VALUES (?, ?, 'content')",
                    [$key, json_encode($val, JSON_UNESCAPED_UNICODE)]
                );
            } else {
                \ShopNiliya\Core\Database::run(
                    'UPDATE settings SET svalue = ? WHERE skey = ?',
                    [json_encode($val, JSON_UNESCAPED_UNICODE), $key]
                );
            }
            $saved++;
        }
        Response::ok(['message' => 'محتوا ذخیره شد.', 'data' => ['saved' => $saved]]);
    }
}
