<?php
declare(strict_types=1);

namespace ShopNiliya\Controllers;

use ShopNiliya\Core\Request;
use ShopNiliya\Core\Response;
use ShopNiliya\Modules\Marketplace\TorobAdapter;
use ShopNiliya\Modules\Marketplace\EmallsAdapter;

/**
 * FIX-044 — مدیریت اتصال پلتفرم‌های مقایسه قیمت از پنل.
 * وضعیت‌ها واقعی هستند؛ تا زمانی که فروشگاه روی هاست واقعی با داده واقعی اجرا نشود،
 * testConnection خطای صادقانه برمی‌گرداند (هیچ موفقیت ساختگی وجود ندارد).
 */
final class IntegrationController
{
    public static function status(Request $req, array $params): void
    {
        \ShopNiliya\Services\AuthService::authenticate($req);
        $adapters = [new TorobAdapter(), new EmallsAdapter()];
        $out = [];
        foreach ($adapters as $a) {
            $st = $a->status();
            $st['feed_url'] = '/api/v1/feeds/' . $a->slug() . '.xml';
            $out[] = $st;
        }
        Response::ok(['data' => $out]);
    }

    /** فید ایمالز (عمومی) */
    public static function emallsFeed(Request $req, array $params): void
    {
        $a = new EmallsAdapter();
        if (!$a->isEnabled()) Response::error('فید ایمالز غیرفعال است.', 404);
        Response::xml($a->feed());
    }

    public static function test(Request $req, array $params): void
    {
        \ShopNiliya\Services\AuthService::authenticate($req);
        $slug = (string) ($params['slug'] ?? '');
        $a = match ($slug) {
            'torob' => new TorobAdapter(),
            'emalls' => new EmallsAdapter(),
            default => null,
        };
        if ($a === null) Response::error('سرویس ناشناخته است.', 404);
        Response::ok(['data' => $a->testConnection()]);
    }
}
