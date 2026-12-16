<?php
declare(strict_types=1);

namespace ShopNiliya\Controllers;

use ShopNiliya\Core\Request;
use ShopNiliya\Core\Response;
use ShopNiliya\Services\AuthService;
use ShopNiliya\Services\ActivityLogger;
use ShopNiliya\Modules\AI\AIManager;

/**
 * نقاط اتصال هوش مصنوعی — تا زمانی که کلید سرویس تنظیم نشده باشد
 * پاسخ شفاف 503 برمی‌گردد و قابلیت به‌عنوان غیرفعال معرفی می‌شود.
 */
final class AIController
{
    public static function run(Request $req, array $params): void
    {
        $admin = AuthService::authenticate($req);
        $action = (string) ($params['action'] ?? '');
        $input = is_array($req->input('input')) ? $req->input('input') : [];

        if (!in_array($action, ['product-description', 'product-title', 'attribute-suggest', 'banner-copy', 'seo-suggest', 'category-suggest', 'blog-draft', 'customer-reply'], true)) {
            Response::error('اقدام نامعتبر است.');
        }
        if (!AIManager::isEnabled()) {
            Response::error(
                'قابلیت هوش مصنوعی غیرفعال است؛ از صفحه «تنظیمات هوش مصنوعی» پنل آن را فعال کنید.',
                503,
                ['ai_ready' => false, 'enabled' => false, 'status' => AIManager::statusInfo()]
            );
        }
        if (!AIManager::isReady()) {
            Response::error(
                'کلید API ذخیره نشده است؛ در صفحه «تنظیمات هوش مصنوعی» کلید را وارد و ذخیره کنید.',
                503,
                ['ai_ready' => false, 'enabled' => true, 'status' => AIManager::statusInfo()]
            );
        }
        \ShopNiliya\Core\RateLimiter::throttle('ai', (string) $admin['id'], 30, 600);
        try {
            $text = AIManager::run($action, $input);
        } catch (\Throwable $e) {
            error_log('[ai] ' . $e->getMessage());
            Response::error('اجرای هوش مصنوعی ناموفق بود: ' . $e->getMessage(), 502);
        }
        ActivityLogger::log((int) $admin['id'], "ai.{$action}", 'ai', null, ['action' => $action]);
        Response::ok(['data' => ['text' => $text]]);
    }

    public static function status(Request $req, array $params): void
    {
        AuthService::authenticate($req);
        Response::ok(['data' => AIManager::statusInfo()]);
    }
}
