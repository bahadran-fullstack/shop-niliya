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
        $mobile = (string) ($req->q('mobile') ?? '');
        $order = OrderService::findByCode((string) $params['code'], $mobile !== '' ? $mobile : null);
        Response::ok(['data' => $order]);
    }
}
