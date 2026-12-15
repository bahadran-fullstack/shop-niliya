<?php
declare(strict_types=1);

namespace ShopNiliya\Modules\Payment\Gateways;

use ShopNiliya\Config\Config;
use ShopNiliya\Modules\Payment\PaymentGatewayInterface;
use ShopNiliya\Modules\Payment\PaymentResult;

/**
 * درگاه زرین‌پال — پیاده‌سازی آماده؛ فعال‌سازی پس از ثبت مرچنت‌کد در پنل.
 * کلیدها فقط از .env / تنظیمات سمت سرور خوانده می‌شوند (هرگز در مخزن نیستند).
 * مستندات: https://docs.zarinpal.com/ (v4 REST)
 */
final class ZarinpalGateway implements PaymentGatewayInterface
{
    public function name(): string
    {
        return 'zarinpal';
    }

    private function merchantId(): string
    {
        $env = (string) Config::get('ZARINPAL_MERCHANT_ID', '');
        if ($env !== '') return $env;
        $stored = \ShopNiliya\Services\SettingRepository::get('payment_zarinpal_merchant', '');
        return $stored === '' ? '' : \ShopNiliya\Services\SecretStore::decrypt($stored);
    }

    private function apiUrl(): string
    {
        $sandbox = Config::get('ZARINPAL_SANDBOX', '0') === '1';
        return $sandbox ? 'https://sandbox.zarinpal.com/pg/v4' : 'https://payment.zarinpal.com/pg/v4';
    }

    private function payUrl(): string
    {
        $sandbox = Config::get('ZARINPAL_SANDBOX', '0') === '1';
        return $sandbox ? 'https://sandbox.zarinpal.com/pg/StartPay/' : 'https://payment.zarinpal.com/pg/StartPay/';
    }

    public function initiate(array $order, array $payment): string
    {
        $merchant = $this->merchantId();
        if ($merchant === '') {
            throw new \RuntimeException('درگاه پرداخت تنظیم نشده است (ZARINPAL_MERCHANT_ID).');
        }
        $callback = rtrim(Config::require('API_BASE_URL'), '/')
            . '/api/v1/payments/callback/zarinpal?order=' . rawurlencode($order['order_code']);

        $payload = json_encode([
            'merchant_id'  => $merchant,
            'amount'       => (int) $order['total'] * 10, // ریال (تومان × ۱۰)
            'description'  => 'پرداخت سفارش ' . $order['order_code'],
            'callback_url' => $callback,
            'metadata'     => ['mobile' => $order['customer_mobile'], 'order_id' => $order['order_code']],
        ], JSON_UNESCAPED_UNICODE);

        [$body, $code] = $this->postJson($this->apiUrl() . '/payment/request.json', $payload);
        $data = $body['data'] ?? null;
        if ($code !== 100 || !is_array($data) || empty($data['authority'])) {
            $msg = $body['errors']['message'] ?? 'خطا در ایجاد درخواست پرداخت';
            throw new \RuntimeException((string) $msg);
        }
        $authority = (string) $data['authority'];
        \ShopNiliya\Core\Database::run("UPDATE payments SET authority = ? WHERE id = ?", [$authority, $payment['id']]);
        return $this->payUrl() . $authority;
    }

    public function verify(array $payment, array $callbackParams): PaymentResult
    {
        $authority = (string) ($callbackParams['Authority'] ?? $callbackParams['authority'] ?? '');
        if ($authority === '' || empty($payment['authority']) || !hash_equals((string) $payment['authority'], $authority)) {
            return PaymentResult::failure('شناسه تراکنش نامعتبر است.');
        }
        $order = \ShopNiliya\Core\Database::one("SELECT * FROM orders WHERE id = ? LIMIT 1", [$payment['order_id']]);
        $payload = json_encode([
            'merchant_id' => $this->merchantId(),
            'amount'      => (int) $order['total'] * 10,
            'authority'   => $authority,
        ], JSON_UNESCAPED_UNICODE);

        [$body, $code] = $this->postJson($this->apiUrl() . '/payment/verify.json', $payload);
        $data = $body['data'] ?? null;
        if ($code !== 100 && $code !== 101 || !is_array($data)) {
            $msg = $body['errors']['message'] ?? 'پرداخت تأیید نشد';
            return PaymentResult::failure((string) $msg);
        }
        // کد ۱۰۰ = تأیید موفق، ۱۰۱ = قبلاً تأییدشده (idempotent)
        $refId = (string) ($data['ref_id'] ?? '');
        return PaymentResult::success($refId);
    }

    /** POST JSON با cURL (روی هاست اشتراکی فعال است) */
    private function postJson(string $url, string $payload): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
            CURLOPT_TIMEOUT => 30,
        ]);
        $res = curl_exec($ch);
        $errno = curl_errno($ch);
        curl_close($ch);
        if ($res === false || $errno !== 0) {
            throw new \RuntimeException('ارتباط با درگاه پرداخت برقرار نشد.');
        }
        $json = json_decode((string) $res, true) ?? [];
        return [$json, (int) ($json['data']['code'] ?? 0)];
    }
}
