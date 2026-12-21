<?php
/**
 * Shop Niliya — Front Controller (docroot هاست: backend/public)
 * همه درخواست‌ها از این فایل می‌گذرند؛ فایل‌های src و دیتابیس خارج از docroot هستند.
 */

declare(strict_types=1);

use ShopNiliya\Core\Request;
use ShopNiliya\Core\Response;
use ShopNiliya\Core\Router;
use ShopNiliya\Controllers\AIController;
use ShopNiliya\Controllers\AdminAuthController;
use ShopNiliya\Controllers\AdminContentController;
use ShopNiliya\Controllers\AdminMediaController;
use ShopNiliya\Controllers\AdminOrderController;
use ShopNiliya\Controllers\AdminProductController;
use ShopNiliya\Controllers\AdminStatsController;
use ShopNiliya\Controllers\AdminTaxonomyController;
use ShopNiliya\Controllers\CatalogController;
use ShopNiliya\Controllers\ContentController;
use ShopNiliya\Controllers\HealthController;
use ShopNiliya\Controllers\IntegrationController;
use ShopNiliya\Controllers\OrderController;
use ShopNiliya\Controllers\PaymentController;
use ShopNiliya\Controllers\TorobController;
use ShopNiliya\Controllers\DeployController;

require dirname(__DIR__) . '/src/bootstrap.php';

// اعتبارسنجی محیط — اگر دیتابیس تنظیم نشده باشد پیام واضح می‌دهیم
try {
    \ShopNiliya\Config\Config::load();
} catch (\Throwable $e) {
    Response::error('پیکربندی سرور ناقص است (.env).', 500);
}

// ---------- FIX-069: گارد CSRF مبتنی بر Origin برای متدهای تغییردهنده ----------
$_method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($_method, ['GET', 'HEAD', 'OPTIONS'], true)) {
    $_host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    if ($_host !== '') {
        foreach (['HTTP_ORIGIN', 'HTTP_REFERER'] as $_key) {
            $_v = (string) ($_SERVER[$_key] ?? '');
            if ($_v === '') continue;
            $_p = parse_url($_v);
            if (!empty($_p['host']) && strcasecmp($_p['host'], $_host) !== 0) {
                http_response_code(403);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => 'درخواست بین‌دامنه‌ای مجاز نیست (CSRF).'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            break;
        }
    }
}

$req    = new Request();
Response::setRequest($req);
$router = new Router();

// ---------- عمومی ----------
$router->get('/api/v1/health',                        [HealthController::class, 'handle']);
$router->get('/api/v1/products',                      [CatalogController::class, 'products']);
$router->get('/api/v1/products/{slug}',               [CatalogController::class, 'product']);
$router->get('/api/v1/categories',                    [CatalogController::class, 'categories']);
$router->get('/api/v1/brands',                        [CatalogController::class, 'brands']);
$router->get('/api/v1/shipping-methods',              [CatalogController::class, 'shippingMethods']);
$router->post('/api/v1/cart/validate',                [CatalogController::class, 'cartValidate']);
$router->get('/api/v1/checkout-options',              [ContentController::class, 'checkoutOptions']);
$router->get('/api/v1/pages/{slug}',                  [ContentController::class, 'page']);
$router->get('/api/v1/pages',                         [ContentController::class, 'pages']);
$router->get('/api/v1/faqs',                          [ContentController::class, 'faqs']);
$router->get('/api/v1/banners',                       [ContentController::class, 'banners']);
$router->get('/api/v1/blog',                          [ContentController::class, 'blog']);
$router->get('/api/v1/blog/{slug}',                   [ContentController::class, 'blogPost']);
$router->post('/api/v1/blog/{slug}/reviews',          [ContentController::class, 'addReview']);
$router->get('/api/v1/shipping/config',              [ContentController::class, 'shippingConfig']);
$router->post('/api/v1/shipping/quote',              [ContentController::class, 'shippingQuote']);
$router->post('/api/v1/orders',                       [OrderController::class, 'create']);
$router->get('/api/v1/orders/track/{code}',           [OrderController::class, 'track']);
$router->post('/api/v1/payments/initiate',            [PaymentController::class, 'initiate']);
$router->get('/api/v1/payments/callback/{gateway}',   [PaymentController::class, 'callback']);
$router->get('/api/v1/payments/status',               [PaymentController::class, 'status']);
$router->get('/api/v1/feeds/torob.xml',               [TorobController::class, 'feed']);
$router->get('/api/v1/feeds/emalls.xml',              [IntegrationController::class, 'emallsFeed']);
$router->get('/api/v1/admin/integrations',            [IntegrationController::class, 'status']);
$router->post('/api/v1/admin/integrations/{slug}/test', [IntegrationController::class, 'test']);

// ---------- احراز هویت پنل ----------
$router->post('/api/v1/admin/auth/login',                 [AdminAuthController::class, 'login']);
$router->post('/api/v1/admin/auth/change-password',       [AdminAuthController::class, 'changePassword']);
$router->post('/api/v1/admin/auth/logout',                [AdminAuthController::class, 'logout']);
$router->get('/api/v1/admin/auth/me',                     [AdminAuthController::class, 'me']);
$router->post('/api/v1/admin/auth/verify-recovery',       [AdminAuthController::class, 'verifyRecovery']);
$router->post('/api/v1/admin/auth/reset-password',        [AdminAuthController::class, 'resetPassword']);
$router->post('/api/v1/admin/auth/recovery-codes',        [AdminAuthController::class, 'regenerateCodes']);
$router->get('/api/v1/admin/auth/recovery-codes/status',  [AdminAuthController::class, 'remainingCodes']);

// ---------- پنل مدیریت: داشبورد ----------
$router->get('/api/v1/admin/dashboard',               [AdminStatsController::class, 'dashboard']);

// ---------- پنل مدیریت: محصولات ----------
$router->get('/api/v1/admin/products',                [AdminProductController::class, 'index']);
$router->post('/api/v1/admin/products',               [AdminProductController::class, 'store']);
$router->get('/api/v1/admin/products/{id}',           [AdminProductController::class, 'show']);
$router->put('/api/v1/admin/products/{id}',           [AdminProductController::class, 'update']);
$router->delete('/api/v1/admin/products/{id}',        [AdminProductController::class, 'destroy']);
$router->post('/api/v1/admin/products/{id}/toggle',   [AdminProductController::class, 'toggle']);

// ---------- پنل مدیریت: دسته‌بندی و برند ----------
$router->get('/api/v1/admin/categories',              [AdminTaxonomyController::class, 'categories']);
$router->post('/api/v1/admin/categories',             [AdminTaxonomyController::class, 'saveCategory']);
$router->put('/api/v1/admin/categories/{id}',         [AdminTaxonomyController::class, 'saveCategory']);
$router->delete('/api/v1/admin/categories/{id}',      [AdminTaxonomyController::class, 'deleteCategory']);
$router->get('/api/v1/admin/brands',                  [AdminTaxonomyController::class, 'brands']);
$router->get('/api/v1/admin/shipping-methods',        [AdminContentController::class, 'shippingMethodsAdmin']);
$router->put('/api/v1/admin/shipping-methods/{id}',   [AdminContentController::class, 'saveShippingMethod']);
$router->post('/api/v1/admin/shipping-methods/{id}',  [AdminContentController::class, 'saveShippingMethod']);
$router->post('/api/v1/admin/brands',                 [AdminTaxonomyController::class, 'saveBrand']);
$router->put('/api/v1/admin/brands/{id}',             [AdminTaxonomyController::class, 'saveBrand']);
$router->delete('/api/v1/admin/brands/{id}',          [AdminTaxonomyController::class, 'deleteBrand']);

// ---------- پنل مدیریت: سفارش‌ها، مشتریان، نظرات ----------
$router->get('/api/v1/admin/orders',                  [AdminOrderController::class, 'index']);
$router->get('/api/v1/admin/orders/{id}',             [AdminOrderController::class, 'show']);
$router->post('/api/v1/admin/orders/{id}/status',     [AdminOrderController::class, 'updateStatus']);
$router->get('/api/v1/admin/customers',               [AdminOrderController::class, 'customers']);
$router->get('/api/v1/admin/customers/{mobile}/orders', [AdminOrderController::class, 'customerOrders']);
$router->get('/api/v1/admin/reviews',                 [AdminOrderController::class, 'reviews']);
$router->post('/api/v1/admin/reviews/{id}/moderate',  [AdminOrderController::class, 'moderateReviews']);

// ---------- پنل مدیریت: محتوا و تنظیمات ----------
$router->get('/api/v1/admin/pages',                   [AdminContentController::class, 'pages']);
$router->get('/api/v1/admin/pages/{id}',              [AdminContentController::class, 'page']);
$router->post('/api/v1/admin/pages',                  [AdminContentController::class, 'savePage']);
$router->put('/api/v1/admin/pages/{id}',              [AdminContentController::class, 'savePage']);
$router->get('/api/v1/admin/banners',                 [AdminContentController::class, 'banners']);
$router->post('/api/v1/admin/banners',                [AdminContentController::class, 'saveBanner']);
$router->put('/api/v1/admin/banners/{id}',            [AdminContentController::class, 'saveBanner']);
$router->delete('/api/v1/admin/banners/{id}',         [AdminContentController::class, 'deleteBanner']);
$router->get('/api/v1/admin/faqs',                    [AdminContentController::class, 'faqs']);
$router->post('/api/v1/admin/faqs',                   [AdminContentController::class, 'saveFaq']);
$router->put('/api/v1/admin/faqs/{id}',               [AdminContentController::class, 'saveFaq']);
$router->delete('/api/v1/admin/faqs/{id}',            [AdminContentController::class, 'deleteFaq']);
$router->get('/api/v1/admin/blog',                    [AdminContentController::class, 'posts']);
$router->get('/api/v1/admin/blog/{id}',               [AdminContentController::class, 'post']);
$router->post('/api/v1/admin/blog',                   [AdminContentController::class, 'savePost']);
$router->put('/api/v1/admin/blog/{id}',               [AdminContentController::class, 'savePost']);
$router->delete('/api/v1/admin/blog/{id}',            [AdminContentController::class, 'deletePost']);
$router->get('/api/v1/admin/coupons',                 [AdminContentController::class, 'coupons']);
$router->post('/api/v1/admin/coupons',                [AdminContentController::class, 'saveCoupon']);
$router->put('/api/v1/admin/coupons/{id}',            [AdminContentController::class, 'saveCoupon']);
$router->delete('/api/v1/admin/coupons/{id}',         [AdminContentController::class, 'deleteCoupon']);
$router->get('/api/v1/admin/settings',                [AdminContentController::class, 'settings']);
$router->post('/api/v1/admin/settings',               [AdminContentController::class, 'saveSettings']);
$router->post('/api/v1/admin/secrets',                [AdminContentController::class, 'saveSecrets']);

// ---------- پنل مدیریت: رسانه ----------
$router->post('/api/v1/admin/media/upload',           [AdminMediaController::class, 'upload']);
$router->delete('/api/v1/admin/media/images/{id}',    [AdminMediaController::class, 'deleteImage']);
$router->post('/api/v1/admin/media/images/{id}/main', [AdminMediaController::class, 'setMain']);
$router->post('/api/v1/admin/media/reorder',          [AdminMediaController::class, 'reorder']);

// ---------- هوش مصنوعی ----------
$router->get('/api/v1/admin/ai/status',               [AIController::class, 'status']);
$router->post('/api/v1/admin/ai/{action}',            [AIController::class, 'run']);

// ---------- FIX-070: وضعیت دامنه (سایت و دامنه) ----------
$router->get('/api/v1/admin/domain/status',          [AdminContentController::class, 'domainStatus']);

// ---------- FIX-071: انتشار (update.py) ----------
$router->get('/api/v1/deploy/status',                 [DeployController::class, 'status']);
$router->post('/api/v1/deploy/backup',                [DeployController::class, 'backup']);
$router->post('/api/v1/deploy/migrate',               [DeployController::class, 'migrate']);
$router->post('/api/v1/deploy/rollback',              [DeployController::class, 'rollback']);

$router->get('/api/v1/admin/content-bundle',         [AdminContentController::class, 'contentBundle']);
$router->put('/api/v1/admin/content-bundle',          [AdminContentController::class, 'saveContentBundle']);
$router->post('/api/v1/admin/content-bundle',         [AdminContentController::class, 'saveContentBundle']);

try {
    $router->dispatch($req);
} catch (\Throwable $e) {
    error_log('[api] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    Response::error(\ShopNiliya\Config\Config::isDebug() ? ('خطای غیرمنتظره: ' . $e->getMessage()) : 'خطای غیرمنتظره در سرور رخ داد.', 500);
}
