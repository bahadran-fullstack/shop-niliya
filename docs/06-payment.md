# معماری درگاه پرداخت

## طراحی

پرداخت به‌صورت **ماژول مستقل چنددرگاهی** طراحی شده؛ درگاه جدید بدون تغییر هسته اضافه می‌شود:

```
backend/src/Modules/Payment/
├── PaymentGatewayInterface.php   قرارداد مشترک (initiate + verify)
├── PaymentResult.php             نتیجه استاندارد (success / failure + ref_id)
├── PaymentManager.php            ایجاد، تأیید سمت سرور، جلوگیری از تکرار
└── Gateways/
    ├── SandboxGateway.php        درگاه آزمایشی (پیش‌فرض — فقط تست)
    └── ZarinpalGateway.php       زرین‌پال v4 (آماده — فعال با مرچنت‌کد)
```

## جریان پرداخت

```
فرانت‌اند → POST /api/v1/payments/initiate {order_code}
   │  جلوگیری از تکرار: سفارش paid/cancelled یا پرداخت موفق قبلی → 409
   │  رکورد payments با status='initiated' ثبت می‌شود
   ▼
درگاه (انتقال کاربر با redirect_url)
   ▼
Callback → GET /api/v1/payments/callback/{gateway}
   │  verify() سمت سرور با API درگاه (نه با داده‌های مرورگر کاربر)
   │  یکتایی (gateway, ref_id) در دیتابیس → پرداخت تکراری ثبت نمی‌شود
   ▼
موفق:  payments.status='success' + orders.status='paid' + تاریخچه وضعیت
ناموفق: payments.status='failed' + orders.payment_status='failed'
   ▼
ریدایرکت به فرانت‌اند /payment/callback?order=…&status=… (استعلام مجدد با /payments/status)
```

## حفاظت‌ها

| تهدید | حفاظت |
| --- | --- |
| پرداخت تکراری | چک وضعیت سفارش + یکتایی `(gateway, ref_id)` + بروزرسانی مشروط `status <> 'success'` |
| دستکاری مبلغ در مرورگر | مبلغ همیشه از رکورد `orders.total` سمت سرور خوانده می‌شود |
| تأیید جعلی callback | تأیید دومرحله‌ای با API درگاه (verify) |
| تست‌های سنگین | Rate limit روی initiate |

## فعال‌سازی زرین‌پال

1. در `.env`: `ZARINPAL_MERCHANT_ID=…` (یا از پنل → کلیدهای محرمانه).
2. `PAYMENT_DEFAULT_GATEWAY=zarinpal` (از پنل تنظیمات).
3. تست اولیه با `ZARINPAL_SANDBOX=1` (محیط آزمایشی زرین‌پال).
4. مبالغ به **ریال** ارسال می‌شوند (تومان × ۱۰) — مطابق الزام درگاه.

## افزودن درگاه جدید (مثلاً آیدی‌پی، پارسیان)

1. کلاس جدید در `Gateways/` که `PaymentGatewayInterface` را پیاده کند.
2. ثبت در نگاشت `$gateways` داخل `PaymentManager`.
3. انتخاب از پنل تنظیمات — بدون تغییر هیچ‌جای دیگر سیستم.
