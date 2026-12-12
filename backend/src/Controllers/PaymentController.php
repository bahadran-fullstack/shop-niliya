<?php
declare(strict_types=1);

namespace ShopNiliya\Controllers;

use ShopNiliya\Core\Request;
use ShopNiliya\Core\Response;
use ShopNiliya\Modules\Payment\PaymentManager;

/**
 * پرداخت: ایجاد درخواست (انتقال به درگاه) و دریافت Callback با تأیید سمت سرور.
 */
final class PaymentController
{
    /** POST /api/v1/payments/initiate  {order_code, gateway?} */
    public static function initiate(Request $req, array $params): void
    {
        $orderCode = (string) ($req->input('order_code') ?? '');
        if ($orderCode === '') {
            Response::error('کد سفارش الزامی است.');
        }
        \ShopNiliya\Core\RateLimiter::throttle('pay-initiate', $req->ip, 12, 600);
        Response::ok(['data' => PaymentManager::initiate($req, $orderCode)]);
    }

    /** GET /api/v1/payments/callback/{gateway}?order=... — بازگشت از درگاه؛ ریدایرکت به فرانت‌اند */
    public static function callback(Request $req, array $params): void
    {
        $gateway = (string) ($params['gateway'] ?? 'sandbox');
        $result = PaymentManager::handleCallback($req, $gateway, $req->query);
        $front = rtrim((string) \ShopNiliya\Config\Config::get('FRONTEND_URL', ''), '/');
        $code = $result['order']['order_code'];
        $status = $result['success'] ? 'success' : 'failed';
        $ref = isset($result['ref_id']) ? '&ref=' . urlencode($result['ref_id']) : '';
        header("Location: {$front}/payment/callback?order=" . urlencode($code) . "&status={$status}{$ref}");
        exit;
    }

    /** GET /api/v1/payments/status?order=... — استعلام وضعیت پرداخت از فرانت‌اند */
    public static function status(Request $req, array $params): void
    {
        $code = (string) ($req->q('order') ?? '');
        $o = \ShopNiliya\Core\Database::one(
            "SELECT order_code, status, payment_status, total FROM orders WHERE order_code = ? LIMIT 1",
            [$code]
        );
        if ($o === null) Response::error('سفارش یافت نشد.', 404);
        $payRef = \ShopNiliya\Core\Database::one(
            "SELECT p.gateway, p.ref_id, p.status, p.paid_at FROM payments p JOIN orders o ON o.id = p.order_id WHERE o.order_code = ? ORDER BY p.id DESC LIMIT 1",
            [$code]
        );
        Response::ok([
            'data' => [
                'order' => $o,
                'payment' => $payRef,
            ]
        ]);
    }
}
