# اتصال ترب و ایمالز (FIX-044)

## معماری
- `backend/src/Modules/Marketplace/MarketplaceAdapterInterface.php` — قرارداد مشترک آداپتورها.
- `TorobAdapter` — فید XML ترب (نگاشت افزونه رسمی ترب: product_identifier/product_name/price/city/stock_status/product_link/image_link/category/brand).
- `EmallsAdapter` — فید XML ایمالز (id/title/price/link/image/category/availability/brand).
- `FeedValidator` — اعتبارسنجی هر ردیف (شناسه/نام/قیمت/URL) و ثبت ردیف‌های نامعتبر در لاگ فعالیت (بدون داده حساس).
- `IntegrationController` — GET /api/v1/admin/integrations (وضعیت واقعی) و POST /api/v1/admin/integrations/{slug}/test (تست صادقانه).

## فعال‌سازی (پس از دریافت اطلاعات رسمی هر سرویس)
| متغیر/تنظیم | مقدار | توضیح |
|---|---|---|
| تنظیم پنل `torob_enabled` یا env `TOROB_ENABLED` | `1` | فعال‌سازی فید ترب |
| تنظیم `site_url` یا env `SITE_URL` | `https://…` | ساخت لینک محصول/تصویر |
| تنظیم `torob_city` | `تهران` | شهر نمایش در فید ترب |
| تنظیم پنل `emalls_enabled` یا env `EMALLS_ENABLED` | `1` | فعال‌سازی فید ایمالز |
| تنظیم `emalls_store_id` یا env `EMALLS_STORE_ID` | شناسه فروشگاه ایمالز | پس از ثبت‌نام در ایمالز |

## مراحل اتصال نهایی
1. URL فید را در پنل فروشنده هر سرویس ثبت کنید:
   - ترب: `https://<domain>/api/v1/feeds/torob.xml`
   - ایمالز: `https://<domain>/api/v1/feeds/emalls.xml`
2. در پنل مدیریت → تنظیمات → «پلتفرم‌های مقایسه قیمت» دکمه «تست اتصال» را بزنید (وضعیت واقعی دیتابیس).
3. نگاشت فیلدها در صورت تغییر مستندات سرویس، در دو Adapter قابل ویرایش است.

## ممنوعیت‌ها (رعایت شد)
- هیچ پاسخ موفقیت ساختگی وجود ندارد؛ تا نبود داده واقعی، تست اتصال خطای صادقانه می‌دهد.
- هیچ کلید API/توکن در کد یا مخزن ثبت نشده است؛ همه از env/تنظیمات خوانده می‌شود.
- ردیف‌های نامعتبر فید (قیمت صفر، لینک نسبی، شناسه خالی) منتشر نمی‌شوند و در لاگ شمرده می‌شوند.
