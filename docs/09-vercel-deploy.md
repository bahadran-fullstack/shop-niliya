# راهنمای انتشار Vercel (همان پروژه shop-niliya.vercel.app)

## وضعیت فعلی
- مخزن: `bahadran-fullstack/shop-niliya` (شاخه `main`) — نسخه FIX-036.
- GitHub Pages فعال و تأییدشده: https://bahadran-fullstack.github.io/shop-niliya/
- Vercel: همان پروژه موجود `shop-niliya.vercel.app` — اتصال توکن در محیط اجرایی فعلی موجود نیست؛ انتشار توسط مدیر/ChatGPT با اطلاعات زیر انجام شود.

## مراحل انتشار (ChatGPT یا مدیر)
1. ورود به Vercel → پروژه موجود `shop-niliya` (بدون ساخت پروژه جدید).
2. Git Integration: مخزن `bahadran-fullstack/shop-niliya` شاخه `main` — Push خودکار.
3. Build Settings:
   - Framework Preset: **Astro**
   - Root Directory: `frontend`
   - Build Command: `npm run build`
   - Output Directory: `dist`
   - Install Command: `npm install`
4. Environment Variables:
   - `PUBLIC_API_BASE` = آدرس بک‌اند PHP روی هاست (مثلاً `https://niliya.ir/api`) — تا فعال‌شدن، خالی بماند (نسخه نمایشی کامل کار می‌کند).
5. Deploy → بررسی `https://shop-niliya.vercel.app` (هیچ آدرس/پروژه جدیدی ساخته نشود).
6. پس از اتصال هاست واقعی: `APP_ENV=production` و `ADMIN_AUTH_BYPASS=0` در بک‌اند؛ ورود بدون رمز خودکار غیرفعال می‌شود؛ کدهای بازیابی ۷رقمی فقط در همین مرحله از مسیر امن (پنل تنظیمات → کدهای بازیابی) به مدیر تحویل داده شود — هرگز در GitHub/Roadmap/لاگ ثبت نشود.
