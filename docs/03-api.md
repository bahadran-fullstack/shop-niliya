# مرجع API — Shop Niliya v1

پیشوند همه مسیرها: `/api/v1` — پاسخ‌ها JSON با فیلد `ok` (موفقیت) و `data` یا `error`.
اندپوینت‌های ادمین نیاز به هدر `Authorization: Bearer <token>` دارند (توکن از ورود پنل).

## عمومی

| متد | مسیر | توضیح |
| --- | --- | --- |
| GET | `/health` | سلامت سرویس + اطلاعات تماس سایت |
| GET | `/products` | لیست محصولات — فیلترها: `category`، `brand`، `q`، `price_min`، `price_max`، `in_stock`، `featured`، `sort` (newest/cheap/expensive/popular/bestsell)، `page`، `per_page` |
| GET | `/products/{slug}` | جزئیات کامل محصول + تصاویر + تنوع‌ها + نظرات + مرتبط‌ها |
| GET | `/categories` | درخت دسته‌بندی‌ها |
| GET | `/brands` | برندها |
| GET | `/shipping-methods` | روش‌های ارسال فعال |
| POST | `/cart/validate` | اعتبارسنجی سبد سمت سرور — بدنه `{items:[{product_id, variant_id?, qty}]}` → قیمت واقعی هر قلم |
| GET | `/pages/{slug}` | صفحه ایستا (about, terms, …) |
| GET | `/faqs` | سؤالات متداول |
| GET | `/banners` | بنرهای فعال |
| GET | `/blog` | لیست مقالات (صفحه‌بندی) |
| GET | `/blog/{slug}` | متن مقاله |
| POST | `/blog/{slug}/reviews` | ثبت نظر محصول (در انتظار تأیید مدیر) — محدودیت ۵ نظر/۱۰ دقیقه |

## سفارش و پرداخت (عمومی)

| متد | مسیر | توضیح |
| --- | --- | --- |
| POST | `/orders` | ثبت سفارش از تسویه حساب. قیمت‌ها **همیشه از دیتابیس** محاسبه می‌شوند؛ کوپن سمت سرور اعتبارسنجی می‌شود. بدنه: `customer_name, customer_mobile, province, city, postal_code?, address_line, recipient_name?, recipient_mobile?, shipping_method_id?, coupon_code?, note?, items[]` |
| GET | `/orders/track/{code}` | پیگیری سفارش (اختیاری: `?mobile=` برای تطبیق) |
| POST | `/payments/initiate` | بدنه `{order_code, gateway?}` → `{redirect_url}` انتقال به درگاه. سفارش پرداخت‌شده/لغوشده با 409 رد می‌شود |
| GET | `/payments/callback/{gateway}` | بازگشت از درگاه — تأیید **سمت سرور**، ثبت یک‌بارمصرف، ریدایرکت به فرانت‌اند |
| GET | `/payments/status?order=` | استعلام وضعیت پرداخت سفارش |
| GET | `/feeds/torob.xml` | فید XML محصولات موجود برای ترب |

## احراز هویت پنل

| متد | مسیر | توضیح |
| --- | --- | --- |
| POST | `/admin/auth/login` | `{identifier, password}` → `{token, expires_in, admin}`. پس از ۳ خطا: قفل ۱۵ دقیقه با کد 423 و `locked_seconds` |
| POST | `/admin/auth/logout` | ابطال توکن جاری |
| GET | `/admin/auth/me` | اطلاعات مدیر جاری |
| POST | `/admin/auth/verify-recovery` | گام ۱ بازیابی: `{identifier, code}` (کد دقیقاً ۷رقم) → `{reset_token}` ۱۰ دقیقه‌ای. کد مصرف‌شده فوراً باطل می‌شود |
| POST | `/admin/auth/reset-password` | گام ۲: `{reset_token, new_password}` → رمز جدید + ابطال همه نشست‌ها |
| POST | `/admin/auth/recovery-codes` | بازتولید ۳ کد جدید (کدهای قبلی باطل) — کدها فقط در همین پاسخ |
| GET | `/admin/auth/recovery-codes/status` | تعداد کدهای معتبر باقی‌مانده |

## پنل مدیریت (نیازمند Bearer)

| متد | مسیر | توضیح |
| --- | --- | --- |
| GET | `/admin/dashboard` | آمار: فروش امروز/ماه، وضعیت سفارش‌ها، نمودار ۱۴روزه، کم‌موجودی، آخرین فعالیت‌ها |
| GET | `/admin/products` | لیست + فیلتر (`q`, `status`, `category`, `brand`, `stock`, `sort`, `page`) |
| POST | `/admin/products` | افزودن محصول (شامل `variants[]`، `attributes[]`، `qty`) |
| GET/PUT | `/admin/products/{id}` | خواندن/ویرایش کامل |
| DELETE | `/admin/products/{id}` | حذف نرم — نیازمند `{confirm: "delete"}` |
| POST | `/admin/products/{id}/toggle` | `{field, value}` — status/stock_status/is_featured/is_bestseller |
| GET/POST/PUT/DELETE | `/admin/categories[/{id}]` | CRUD دسته‌بندی (حذف نیازمند تأیید و خالی‌بودن) |
| GET/POST/PUT/DELETE | `/admin/brands[/{id}]` | CRUD برندها |
| GET | `/admin/orders` | لیست سفارش‌ها + فیلتر وضعیت/پرداخت/جست‌وجو |
| GET | `/admin/orders/{id}` | جزئیات کامل + پرداخت |
| POST | `/admin/orders/{id}/status` | `{status, tracking_code?, note?}` — با ثبت تاریخچه |
| GET | `/admin/customers` | مشتریان با مجموع خرید و تعداد سفارش |
| GET | `/admin/customers/{mobile}/orders` | سوابق سفارش مشتری |
| GET | `/admin/reviews` | نظرات بر اساس وضعیت |
| POST | `/admin/reviews/{id}/moderate` | `{status: approved/rejected}` + به‌روزرسانی امتیاز محصول |
| GET/POST/PUT | `/admin/pages[/{id}]` | مدیریت صفحات ایستا |
| GET/POST/PUT/DELETE | `/admin/banners[/{id}]` | مدیریت بنرها |
| GET/POST/PUT/DELETE | `/admin/faqs[/{id}]` | مدیریت سؤالات متداول |
| GET/POST/PUT/DELETE | `/admin/blog[/{id}]` | مدیریت مقالات |
| GET/POST/PUT/DELETE | `/admin/coupons[/{id}]` | مدیریت کدهای تخفیف |
| GET/POST | `/admin/settings` | خواندن/نوشتن تنظیمات (فهرست کلید مجاز — کلیدهای حساس خوانده نمی‌شوند) |
| POST | `/admin/secrets` | ذخیره اطلاعات حساس (مرچنت‌کد) — فقط نوشتن |
| POST | `/admin/media/upload` | multipart با فیلد `file` → تبدیل WebP + بندانگشتی، حداکثر ۵MB |
| DELETE | `/admin/media/images/{id}` | حذف تصویر (با تأیید) |
| POST | `/admin/media/images/{id}/main` | تعیین تصویر اصلی |
| POST | `/admin/media/reorder` | `{order: [imageId…]}` |
| GET | `/admin/ai/status` | آماده‌بودن سرویس هوش مصنوعی |
| POST | `/admin/ai/{action}` | اقدامات: `product-description`, `seo-suggest`, `category-suggest`, `blog-draft`, `customer-reply` — تا تنظیم کلید، 503 با پیام شفاف |

## کدهای خطا

| کد | معنا |
| --- | --- |
| 401 | احراز هویت لازم / توکن منقضی |
| 403 | مسیر غیرمجاز |
| 404 | منبع یافت نشد |
| 409 | عملیات تکراری (پرداخت تکراری، سفارش پرداخت‌شده) |
| 422 | اعتبارسنجی — با `fields: {نام فیلد: پیام}` |
| 423 | حساب قفل‌شده (پس از ۳ ورود ناموفق) |
| 429 | محدودیت تعداد درخواست |
| 500 / 502 / 503 | خطای سرور / خطای سرویس خارجی / سرویس پیکربندی‌نشده |

## مثال‌ها

```bash
# ورود
curl -X POST https://example.ir/api/v1/admin/auth/login \
  -H 'Content-Type: application/json' \
  -d '{"identifier":"niliya-admin","password":"..."}'

# لیست محصولات تخفیف‌دار فلورمار
curl 'https://example.ir/api/v1/products?brand=flormar&sort=cheap'

# ثبت سفارش
curl -X POST https://example.ir/api/v1/orders -H 'Content-Type: application/json' \
  -d '{"customer_name":"…","customer_mobile":"09…","province":"تهران","city":"تهران","address_line":"…","items":[{"product_id":1,"qty":1}]}'
```
