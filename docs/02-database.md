# دیتابیس Shop Niliya

دیتابیس: **MySQL / MariaDB** — Charset: `utf8mb4_unicode_ci` — Engine: **InnoDB**
فایل‌ها: `backend/database/schema.sql` (ساختار) و `backend/database/seed.sql` (دیتای نمایشی)

## ۱. نقشه جداول (۳۰ جدول)

### احراز هویت و امنیت
| جدول | نقش |
| --- | --- |
| `admins` | مدیران فروشگاه (role: super_admin / admin) — رمز با bcrypt |
| `admin_sessions` | توکن‌های Bearer فعال — هش sha256 + انقضا + ابطال |
| `login_attempts` | تلاش‌های ورود (مبنای قفل ۱۵ دقیقه‌ای پس از ۳ خطا) |
| `recovery_codes` | کدهای بازیابی ۷رقمی — هش‌شده، تک‌مصرف، انقضای یک‌ساله |
| `password_resets` | توکن‌های ۱۰ دقیقه‌ای تعیین رمز جدید پس از تأیید کد |
| `rate_limit_hits` | شمارش درخواست‌های حساس (ورود، بازیابی، سفارش، AI) |
| `activity_logs` | ردپای فعالیت مدیران/کاربران (action + جزئیات JSON) |

### مشتریان
| جدول | نقش |
| --- | --- |
| `users` | حساب مشتریان (checkout مهمان با `user_id = NULL` پشتیبانی می‌شود) |
| `addresses` | نشانی‌های ذخیره‌شده مشتری (استان/شهر/کدپستی) |

### کاتالوگ
| جدول | نقش |
| --- | --- |
| `brands` | برندها (Flormar، Golden Rose و …) |
| `categories` | درخت دسته‌بندی (parent_id خودارجاعی) + SEO |
| `products` | محصولات — قیمت/قیمت تخفیف، وضعیت انتشار، موجودی وضعیت، `is_demo` برای برچسب نمایشی، FULLTEXT برای جست‌وجو |
| `product_images` | گالری تصاویر + بندانگشتی + تصویر اصلی و ترتیب |
| `product_variants` | رنگ‌بندی/سایز با SKU مستقل و قیمت اختصاصی |
| `inventory` | موجودی مرکزی سطح محصول/تنوع + آستانه کم‌موجودی |
| `product_attributes` | مشخصات فنی خطی (نام/مقدار) |

### فروش
| جدول | نقش |
| --- | --- |
| `shipping_methods` | روش‌های ارسال (تا تأیید مدیر `is_active = 0`) |
| `orders` | سفارش‌ها — کد یکتا `NIL-XXXXXX`، اسنپ‌شات نشانی، وضعیت پرداخت و سفارش، کد رهگیری |
| `order_items` | اقلام سفارش با اسنپ‌شات قیمت و نام محصول |
| `order_status_history` | تاریخچه کامل تغییر وضعیت با ادمین ثبت‌کننده |
| `payments` | پرداخت‌ها — چنددرگاهی، یکتایی `(gateway, ref_id)` برای جلوگیری از ثبت تکراری |
| `discounts` | کمپین‌های تخفیف (درصد/مبلغ) |
| `coupons` | کدهای تخفیف با سقف مصرف و حداقل خرید |

### محتوا
| جدول | نقش |
| --- | --- |
| `pages` | صفحات ایستا (درباره ما، قوانین و …) |
| `blog_categories` / `blog_posts` | وبلاگ |
| `banners` | بنرهای صفحه اصلی (اسلایدر/نوار/گرید) |
| `faqs` | سؤالات متداول |
| `reviews` | نظرات محصولات (تأیید مدیر + میانگین امتیاز خودکار) |
| `settings` | تنظیمات کلید-مقدار (تماس، ترب، پرداخت و …) |

## ۲. روابط مهم (کلیدهای خارجی)

```
categories.parent_id      → categories.id        (درخت دسته‌بندی)
products.brand_id         → brands.id            (SET NULL)
products.category_id      → categories.id        (SET NULL)
product_images.product_id → products.id          (CASCADE)
product_variants.product_id → products.id        (CASCADE)
inventory (product_id, variant_id) → یکتا        (CASCADE)
orders.user_id            → users.id             (SET NULL)
orders.shipping_method_id → shipping_methods.id  (SET NULL)
order_items.order_id      → orders.id            (CASCADE)
order_items.product_id    → products.id          (SET NULL — حفظ سابقه)
payments.order_id         → orders.id            (CASCADE)
order_status_history.order_id → orders.id        (CASCADE)
order_status_history.changed_by → admins.id      (SET NULL)
recovery_codes.admin_id   → admins.id            (CASCADE)
admin_sessions.admin_id   → admins.id            (CASCADE)
reviews.product_id        → products.id          (CASCADE)
```

## ۳. ایندکس‌های بهینه‌شده

- `products`: ایندکس ترکیبی listing `(status, deleted_at, stock_status)`، دسته/برند/قیمت/فلگ‌ها + FULLTEXT جست‌وجو
- `orders`: وضعیت، موبایل مشتری، تاریخ ایجاد، کاربر
- `login_attempts`: `(identifier, attempted_at)` و `(ip, attempted_at)` برای قفل ورود
- `payments`: یکتایی `(gateway, ref_id)` — هسته جلوگیری از پرداخت تکراری
- `inventory`: یکتایی `(product_id, variant_id)`

## ۴. مقادیر داده نمایشی (seed)

- ۲ برند، ۷ دسته، **۱۸ محصول نمایشی** (همه `is_demo = 1`)، تصاویر گرادیانی WebP
- ۲ تنوع رنگ برای رژ‌لب‌ها، موجودی واقع‌نما + یک محصول ناموجود برای تست وضعیت‌ها
- ۶ سفارش نمایشی با اقلام، پرداخت‌ها و تاریخچه وضعیت (داشبورد و پنل قابل تست است)
- ۱ کد تخفیف نمایشی `NILIYA10` (۱۰٪ تا سقف ۱۰۰,۰۰۰ تومان با حداقل خرید ۳۰۰,۰۰۰)
- ۶ صفحه ایستا، ۸ سؤال متداول، ۳ مقاله وبلاگ (همگی برچسب «نمایشی»)
- مدیر: `niliya-admin` / رمز موقت: **از طریق پیام خصوصی مدیر فروشگاه** (در مخزن ثبت نمی‌شود) — پس از اولین ورود تغییر دهید
- روش‌های ارسال با هزینه ۰ و `is_active = 0`: هزینه واقعی را مدیر در پنل ثبت و فعال می‌کند

## ۵. مهاجرت‌های آینده

ساختار schema.sql ایدئوتامپ (idempotent) است (`CREATE TABLE IF NOT EXISTS`). برای تغییرات آینده:
1. فایل مهاجرت جدید در `backend/database/migrations/` با شماره (`001_add_x.sql`).
2. اجرای دستی یا از طریق اسکریپت هنگام انتقال.
3. هر تغییر ساختار باید در schema.sql اصلی هم اعمال شود تا نصب تازه کامل باشد.
