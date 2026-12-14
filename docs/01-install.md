# نصب و راه‌اندازی Shop Niliya

این سند نصب کامل پروژه را در دو محیط «توسعه محلی» و «هاست اشتراکی (نت‌افراز)» توضیح می‌دهد.

## ۱. پیش‌نیازها

| ابزار | نسخه | توضیح |
| --- | --- | --- |
| Node.js | 18 یا 20 LTS | برای build فروشگاه (Astro) |
| PHP | 8.2+ | بک‌اند API (روی نت‌افراز فعال است) |
| MySQL / MariaDB | 8 / 10.4+ | دیتابیس |
| افزونه‌های PHP | pdo_mysql، mbstring، gd، fileinfo، curl | GD برای تبدیل WebP، cURL برای درگاه پرداخت |

## ۲. نصب توسعه محلی

### ۲.۱ فرانت‌اند
```bash
cd frontend
npm install
npm run dev            # http://localhost:4321/shop-niliya
```
در محیط توسعه، مسیر پایه `/shop-niliya` است (مطابق Pages). اگر می‌خواهید روی `/` اجرا شود:
```bash
PUBLIC_BASE_PATH=/ npm run dev
```

### ۲.۲ دیتابیس
```bash
mysql -u root -p -e "CREATE DATABASE shopniliya CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u root -p shopniliya < backend/database/schema.sql
mysql -u root -p shopniliya < backend/database/seed.sql     # دیتای نمایشی (اختیاری)
```

### ۲.۳ بک‌اند
```bash
cp backend/.env.example backend/.env    # مقادیر را ویرایش کنید
php backend/bin/setup.php --username niliya-admin --email admin@local.test \
    --name "نگار راهب" --password "Test#12345"
# اجرای API برای توسعه:
php -S localhost:8090 -t backend/public
```
سپس فرانت‌اند را به API وصل کنید:
```bash
PUBLIC_API_BASE=http://localhost:8090 npm run dev
```
نکته CORS: مقدار `CORS_ORIGINS` در `.env` باید شامل آدرس فرانت‌اند باشد.

## ۳. مدیر اولیه و کدهای بازیابی

`bin/setup.php` سه کار انجام می‌دهد:

1. **بررسی سلامت دیتابیس** — اگر schema import نشده باشد با پیام واضح متوقف می‌شود.
2. **ساخت مدیر اولیه** با رمز مورد نظر شما (یا تولید رمز تصادفی اگر پاس ندهید).
3. **تولید ۳ کد بازیابی ۷رقمی** — فقط در همین اجرا چاپ می‌شوند و در هیچ لاگی ذخیره نمی‌شوند.

نمونه خروجی:
```
[OK] اتصال دیتابیس و جداول اصلی برقرار است.
[OK] مدیر اولیه ساخته شد: niliya-admin
     رمز عبور: Test#12345

  سه کد بازیابی اضطراری شما (فقط همین یک‌بار نمایش داده می‌شود):
  کد 1: 4829137
  کد 2: 5062941
  کد 3: 7391845
```

بعداً از داخل پنل (تنظیمات → کدهای بازیابی) می‌توانید کدهای جدید تولید کنید؛ بازتولید همه کدهای قبلی را باطل می‌کند.

**رمز نمایشی seed**: در مخزن ثبت نمی‌شود؛ از راه خصوصی به مدیر فروشگاه (نگار راهب) منتقل می‌شود و پس از اولین ورود فوراً تغییر داده شود.

## ۴. متغیرهای محیطی (backend/.env)

| کلید | توضیح |
| --- | --- |
| `APP_ENV` | production در نهایی، development برای دیباگ |
| `SITE_URL` / `FRONTEND_URL` | آدرس سایت / آدرس فرانت‌اند (برای ریدایرکت پرداخت) |
| `CORS_ORIGINS` | مبدهای مجاز API جدا با کاما |
| `DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS` | اتصال دیتابیس |
| `MEDIA_URL_BASE` | پیشوند URL رسانه (روی نت‌افراز `/media`) |
| `PAYMENT_DEFAULT_GATEWAY` | sandbox یا zarinpal |
| `ZARINPAL_MERCHANT_ID` | مرچنت‌کد (وقتی درگاه واقعی فعال شد) |
| `AI_API_BASE, AI_API_KEY, AI_MODEL` | کلید سرویس هوش مصنوعی (اختیاری) |

**فایل `.env` هرگز commit نمی‌شود** و خارج از docroot است.

## ۵. متغیرهای Build فرانت‌اند

| متغیر | پیش‌فرض | توضیح |
| --- | --- | --- |
| `PUBLIC_SITE_URL` | `https://bahadran-fullstack.github.io` | دامنه نهایی سایت (برای canonical و sitemap) |
| `PUBLIC_BASE_PATH` | `/shop-niliya` | مسیر پایه؛ روی دامنه اختصاصی `/` بگذارید |
| `PUBLIC_API_BASE` | خالی (حالت نمایشی) | آدرس API مانند `https://example.ir` |

مثال build برای دامنه اختصاصی متصل به API:
```bash
PUBLIC_SITE_URL=https://shopniliya.ir \
PUBLIC_BASE_PATH=/ \
PUBLIC_API_BASE=https://shopniliya.ir \
npm run build
```

## ۶. آپلود رسانه

- تصاویر آپلودی از پنل به `uploads/YYYY/MM/` ذخیره و **خودکار به WebP** تبدیل می‌شوند (کیفیت ۸۲) + بندانگشتی ۴۰۰px.
- حداکثر حجم: ۵ مگابایت؛ فقط JPG/PNG/WebP با بررسی MIME واقعی (finfo).
- روی نت‌افراز، پوشه `media` باید به `uploads` اشاره کند (Symbolic Link یا Alias — به سند نت‌افراز ببینید).

## ۷. تست سلامت پس از نصب

1. `GET /api/v1/health` → پاسخ JSON با اطلاعات تماس.
2. ورود پنل با مدیر اولیه → داشبورد با آمار.
3. تولید کدهای بازیابی از تنظیمات → ذخیره در محل امن.
4. ثبت یک محصول تست → نمایش در فروشگاه.
5. ثبت سفارش تست (درگاه sandbox) → تغییر وضعیت در پنل.
6. `GET /api/v1/feeds/torob.xml` → XML فید ترب.
