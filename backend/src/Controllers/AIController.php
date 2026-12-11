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

        if (!in_array($action, ['product-description', 'seo-suggest', 'category-suggest', 'blog-draft', 'customer-reply'], true)) {
            Response::error('اقدام نامعتبر است.');
        }
        if (!AIManager::isReady()) {
            Response::error(
                'سرویس هوش مصنوعی فعال نیست؛ پس از تنظیم AI_API_KEY در پیکربندی سرور در دسترس می‌شود.',
                503,
                ['ai_ready' => false]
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
        Response::ok(['data' => ['ai_ready' => AIManager::isReady(), 'provider' => AIManager::provider()->name()]]);
    }
}
