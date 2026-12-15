<?php
declare(strict_types=1);

namespace ShopNiliya\Controllers;

use ShopNiliya\Core\Request;
use ShopNiliya\Core\Response;
use ShopNiliya\Core\RateLimiter;
use ShopNiliya\Services\OrderService;

/** API عمومی سفارش: ثبت از تسویه حساب + پیگیری با کد سفارش */
final class OrderController
{
    public static function create(Request $req, array $params): void
    {
        RateLimiter::throttle('order-create', $req->ip, 10, 600);
        $order = OrderService::create($req);
        Response::ok(['data' => $order], 201);
    }

    public static function track(Request $req, array $params): void
    {
        RateLimiter::throttle('order-track', $req->ip, 20, 300);
        $mobile = trim((string) ($req->q('mobile') ?? ''));
        if (!preg_match('/^09[0-9]{9}$/', $mobile)) Response::error('شماره همراه معتبر وارد کنید.', 422);
        $order = OrderService::findByCode((string) $params['code'], $mobile);
        Response::ok(['data' => $order]);
    }
}
