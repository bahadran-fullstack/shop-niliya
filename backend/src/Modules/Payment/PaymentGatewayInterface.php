<?php
declare(strict_types=1);

namespace ShopNiliya\Modules\Payment;

/**
 * قرارداد مشترک درگاه‌های پرداخت — درگاه جدید بدون تغییر سیستم اضافه می‌شود.
 */
interface PaymentGatewayInterface
{
    /** نام درگاه (مثلاً sandbox, zarinpal) */
    public function name(): string;

    /**
     * ایجاد درخواست پرداخت و دریافت آدرس انتقال به درگاه.
     * @param array $order رکورد سفارش
     * @param array $payment رکورد پرداخت ثبت‌شده (authority اینجا پر می‌شود)
     */
    public function initiate(array $order, array $payment): string;

    /**
     * اعتبارسنجی نتیجه بازگشت از درگاه — همیشه سمت سرور با درگاه چک می‌شود.
     * خروجی: ['ok' => bool, 'ref_id' => string|null, 'error' => string|null]
     */
    public function verify(array $payment, array $callbackParams): PaymentResult;
}
