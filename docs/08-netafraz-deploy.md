# راهنمای انتقال به هاست نت‌افراز

این سند انتقال کامل پروژه (کد + دیتابیس + تنظیمات) را به هاست اشتراکی نت‌افراز توضیح می‌دهد.
در این مرحله هیچ تغییری روی هاست انجام نشده است؛ این سند برای اجرای مرحله بعد تهیه شده.

## ۱. ساختار انتقال — چه چیزی آپلود می‌شود؟

```
public_html/  (docroot نت‌افراز)
├── index.php        ← backend/public/index.php
├── .htaccess        ← backend/public/.htaccess
└── media/           ← backend/uploads/  (تصاویر آپلودی؛ فقط خواندنی از وب)

api-src/  (خارج از public_html — مثلاً /home/USER/api-src)
├── src/             ← backend/src/
├── database/        ← backend/database/ (فقط برای مرجع؛ اجرا یک‌بار)
├── bin/             ← backend/bin/
└── .env             ← پیکربندی واقعی (هرگز عمومی نیست)
```

**نکته کلیدی**: `src/bootstrap.php` مسیرها را با `dirname(__DIR__, 2)` می‌سازد؛ اگر پوشه کد جای دیگری است، فقط `uploadsDir()` و مسیر `.env` در `Config::load()` را با یک خط تنظیم کنید (یا پوشه backend را کامل و کدها را داخل public_html/.. نگه دارید که پیش‌فرض است).

## ۲. گام‌های انتقال

### گام ۱ — دیتابیس
1. از پنل نت‌افراز: MySQL Databases → ساخت دیتابیس + کاربر (utf8mb4).
2. Import فایل `backend/database/schema.sql` سپس در صورت نیاز `seed.sql`.
   - اگر فروشگاه واقعی است و نمی‌خواهید دیتای نمایشی بماند، seed را import نکنید و فقط از پنل محتوا بسازید.
   - اگر انتقال با داده‌های موجود است: Export از هاست قبلی با `--single-transaction` و Import در نت‌افراز.
3. مقادیر دیتابیس را در `api-src/.env` بنویسید.

### گام ۲ — فایل‌های PHP
1. `backend/public/*` را در `public_html` آپلود کنید.
2. `backend/src`, `backend/bin` را **خارج از public_html** قرار دهید (مثلاً `api-src/`).
3. اگر bootstrap خارج از مسیر پیش‌فرض است، مسیر `require` در `public_html/index.php` را ویرایش کنید (یک خط).
4. PHP version را روی **8.2+** تنظیم کنید (پنل نت‌افراز → PHP Settings).

### گام ۳ — فرانت‌اند
1. روی سیستم خودت build بگیرید:
   ```bash
   cd frontend
   PUBLIC_SITE_URL=https://<دامنه> PUBLIC_BASE_PATH=/ PUBLIC_API_BASE=https://<دامنه> npm run build
   ```
2. محتوای `dist/` را روی `public_html` (یا ساب‌دامنه یا در کنار API) آپلود کنید.
   - اگر فرانت‌اند و API روی یک دامنه‌اند: فرانت‌اند در `public_html/` و API در `public_html/api/` (فایل‌های backend/public داخل پوشه api).
3. در `.env` سرور: `FRONTEND_URL` و `CORS_ORIGINS` را روی دامنه تنظیم کنید.

### گام ۴ — پیکربندی محیطی
```env
APP_ENV=production
SITE_URL=https://<دامنه>
FRONTEND_URL=https://<دامنه>
CORS_ORIGINS=https://<دامنه>
DB_HOST=localhost
DB_NAME=<نام دیتابیس نت‌افراز>
DB_USER=<کاربر>
DB_PASS=<رمز>
MEDIA_URL_BASE=/media
```

### گام ۵ — راه‌اندازی مدیر و تست
```bash
php /home/USER/api-src/bin/setup.php --force-recovery   # کدهای بازیابی جدید
```
(روی نت‌افراز اگر SSH ندارید، همین اسکریپت را موقتاً از مرورگر اجرا کنید و بلافاصله حذف کنید.)

چک‌لیست تست نهایی:
- [ ] `https://<دامنه>/api/v1/health` پاسخ می‌دهد
- [ ] ورود پنل + تغییر رمز مدیر seed
- [ ] کدهای بازیابی جدید تولید و ذخیره شد
- [ ] ثبت محصول/تصویر (WebP خودکار) کار می‌کند
- [ ] سفارش تست با درگاه sandbox
- [ ] فید ترب: `/api/v1/feeds/torob.xml`
- [ ] SSL فعال و صفحات بدون خطای Mixed Content

## ۳. نکات هاست اشتراکی نت‌افراز

| موضوع | راهکار |
| --- | --- |
| PHP version | از پنل، PHP 8.2+ انتخاب شود؛ افزونه‌های gd، pdo_mysql، curl، fileinfo فعال‌اند |
| mod_rewrite | فعال است؛ `.htaccess` موجود برای API کافی است |
| اجرای Node روی سرور لازم نیست | فرانت‌اند از قبل build شده (static) — آپلود فایل خالص |
| Cron (اختیاری) | در صورت نیاز به کش فید ترب، از بخش Cron پنل استفاده کنید |
| بک‌آپ | از بخش Backup پنل، برنامه هفتگی تعریف کنید |
| ایمیل | اگر خواستید اطلاع‌رسانی سفارش ایمیلی شود، SMTP پنل در فاز بعد اضافه می‌شود |

## ۴. نگهداری و توسعه پس از انتقال

- تغییرات فرانت‌اند: build محلی → آپلود `dist` → (بدون downtime).
- تغییرات بک‌اند: آپلود `src` → تست `/api/v1/health`.
- مهاجرت دیتابیس: فایل SQL جدید → اجرا → بروزرسانی schema.sql در مخزن.
- هر تغییر مهم در activity_logs پنل قابل ردیابی است.
