<?php
declare(strict_types=1);

namespace ShopNiliya\Modules\Payment\Gateways;

use ShopNiliya\Modules\Payment\PaymentGatewayInterface;
use ShopNiliya\Modules\Payment\PaymentResult;

/**
 * درگاه آزمایشی (Sandbox) — فقط برای تست بدون درگاه واقعی.
 * پرداخت را شبیه‌سازی می‌کند و هرگز روی عملیات واقعی فعال نمی‌ماند.
 */
final class SandboxGateway implements PaymentGatewayInterface
{
    public function name(): string
    {
        return 'sandbox';
    }

    public function initiate(array $order, array $payment): string
    {
        $authority = 'SBX-' . bin2hex(random_bytes(8));
        \ShopNiliya\Core\Database::run(
            "UPDATE payments SET authority = ? WHERE id = ?",
            [$authority, $payment['id']]
        );
        // آدرس صفحه وضعیت پرداخت در فرانت‌اند (شبیه‌سازی بازگشت از درگاه)
        $front = rtrim((string) \ShopNiliya\Config\Config::get('FRONTEND_URL', ''), '/');
        return $front . '/payment/callback?gateway=sandbox&order=' . $order['order_code'] . '&authority=' . $authority . '&status=success';
    }

    public function verify(array $payment, array $callbackParams): PaymentResult
    {
        $status = (string) ($callbackParams['status'] ?? 'failed');
        if ($status !== 'success') {
            return PaymentResult::failure('پرداخت در درگاه آزمایشی ناموفق بود.');
        }
        $refId = 'DEMO-REF-' . strtoupper(bin2hex(random_bytes(3)));
        return PaymentResult::success($refId);
    }
}
