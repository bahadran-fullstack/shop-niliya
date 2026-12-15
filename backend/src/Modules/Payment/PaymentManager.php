<?php
declare(strict_types=1);

namespace ShopNiliya\Modules\Payment;

use ShopNiliya\Core\Database;
use ShopNiliya\Core\Request;
use ShopNiliya\Core\Response;
use ShopNiliya\Services\ActivityLogger;

/**
 * مدیریت درگاه‌های پرداخت — ایجاد، تأیید سمت سرور، جلوگیری از پرداخت تکراری.
 */
final class PaymentManager
{
    /** رجیستری درگاه‌ها — درگاه جدید فقط با افزودن به این نگاشت فعال می‌شود */
    private static array $gateways = [
        'sandbox'  => Gateways\SandboxGateway::class,
        'zarinpal' => Gateways\ZarinpalGateway::class,
    ];

    public static function gateway(string $name): PaymentGatewayInterface
    {
        $class = self::$gateways[$name] ?? null;
        if ($class === null) {
            Response::error('درگاه پرداخت پشتیبانی نمی‌شود.', 400);
        }
        return new $class();
    }

    /** ایجاد پرداخت برای سفارش — سفارش تکراری/قبلاً پرداخت‌شده رد می‌شود */
    public static function initiate(Request $req, string $orderCode): array
    {
        $order = Database::one("SELECT * FROM orders WHERE order_code = ? LIMIT 1", [$orderCode]);
        if ($order === null) {
            Response::error('سفارش یافت نشد.', 404);
        }
        if ($order['payment_status'] === 'paid') {
            Response::error('این سفارش قبلاً پرداخت شده است.', 409);
        }
        if ($order['status'] === 'cancelled') {
            Response::error('سفارش لغو شده و قابل پرداخت نیست.', 409);
        }
        // جلوگیری از پرداخت تکراری: پرداخت موفق قبلی
        $paid = Database::one(
            "SELECT id FROM payments WHERE order_id = ? AND status = 'success' LIMIT 1",
            [$order['id']]
        );
        if ($paid !== null) {
            Response::error('این سفارش قبلاً پرداخت شده است.', 409);
        }

        // Gateway selection belongs to server configuration, never to an unauthenticated client.
        $gatewayName = (string) \ShopNiliya\Services\SettingRepository::get('payment_default_gateway', '');
        if ($gatewayName === '' || ($gatewayName === 'sandbox' && !\ShopNiliya\Config\Config::isDebug())) {
            Response::error('در حال حاضر پرداخت آنلاین در دسترس نیست.', 503);
        }
        $gateway = self::gateway($gatewayName);

        $paymentId = Database::insert(
            "INSERT INTO payments (order_id, gateway, amount, status) VALUES (?, ?, ?, 'initiated')",
            [$order['id'], $gateway->name(), (int) $order['total']]
        );
        $payment = Database::one("SELECT * FROM payments WHERE id = ?", [$paymentId]);
        $redirect = $gateway->initiate($order, $payment);
        return ['redirect_url' => $redirect, 'payment_id' => $paymentId, 'gateway' => $gateway->name()];
    }

    /**
     * پردازش بازگشت از درگاه — تأیید از سمت سرور با درگاه، ثبت وضعیت، جلوگیری از ثبت تکراری.
     */
    public static function handleCallback(Request $req, string $gatewayName, array $params): array
    {
        if ($gatewayName === 'sandbox' && !\ShopNiliya\Config\Config::isDebug()) {
            Response::error('درگاه غیرفعال است.', 403);
        }
        $gateway = self::gateway($gatewayName);
        $orderCode = (string) ($params['order'] ?? '');
        $order = Database::one("SELECT * FROM orders WHERE order_code = ? LIMIT 1", [$orderCode]);
        if ($order === null) {
            Response::error('سفارش مربوط به پرداخت یافت نشد.', 404);
        }
        $payment = Database::one(
            "SELECT * FROM payments WHERE order_id = ? AND gateway = ? ORDER BY id DESC LIMIT 1",
            [$order['id'], $gatewayName]
        );
        if ($payment === null) {
            Response::error('رکورد پرداخت یافت نشد.', 404);
        }

        $result = $gateway->verify($payment, $params);
        if ($result->ok) {
            // یکتایی (gateway, ref_id) در دیتابیس از ثبت تکراری جلوگیری می‌کند
            Database::run(
                "UPDATE payments SET status = 'success', ref_id = ?, paid_at = NOW() WHERE id = ? AND status <> 'success'",
                [$result->refId, $payment['id']]
            );
            $oldStatus = $order['status'];
            Database::run(
                "UPDATE orders SET status = 'paid', payment_status = 'paid', paid_at = NOW() WHERE id = ? AND payment_status <> 'paid'",
                [$order['id']]
            );
            if ($oldStatus === 'pending_payment') {
                Database::run(
                    "INSERT INTO order_status_history (order_id, old_status, new_status, note) VALUES (?, 'pending_payment', 'paid', 'پرداخت موفق')",
                    [$order['id']]
                );
            }
            ActivityLogger::log(null, 'payment.success', 'order', (int) $order['id'], ['ref' => $result->refId]);
            return ['order' => $order, 'success' => true, 'duplicate' => false, 'ref_id' => $result->refId];
        }

        Database::run(
            "UPDATE payments SET status = 'failed', error_message = ? WHERE id = ? AND status = 'initiated'",
            [$result->error, $payment['id']]
        );
        Database::run(
            "UPDATE orders SET payment_status = 'failed' WHERE id = ? AND payment_status = 'unpaid'",
            [$order['id']]
        );
        ActivityLogger::log(null, 'payment.failed', 'order', (int) $order['id'], ['error' => $result->error]);
        return ['order' => $order, 'success' => false, 'duplicate' => false, 'error' => $result->error];
    }
}
