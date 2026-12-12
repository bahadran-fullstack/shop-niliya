<?php
declare(strict_types=1);

namespace ShopNiliya\Controllers;

use ShopNiliya\Core\Request;
use ShopNiliya\Core\Response;
use ShopNiliya\Services\AuthService;
use ShopNiliya\Services\StatsService;

/** داشبورد مدیریت: آمار کلیدی، نمودار فروش، کم‌موجودی‌ها، آخرین فعالیت‌ها */
final class AdminStatsController
{
    public static function dashboard(Request $req, array $params): void
    {
        AuthService::authenticate($req);
        Response::ok(['data' => StatsService::dashboard()]);
    }
}
