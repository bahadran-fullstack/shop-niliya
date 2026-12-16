-- ============================================================================
-- Shop Niliya — فروشگاه اینترنتی شاپ نیلیا
-- MySQL / MariaDB Schema (utf8mb4 / InnoDB)
-- PHP 8.2+ — سازگار با هاست اشتراکی نت‌افراز
-- اجرا: mysql -u USER -p DBNAME < schema.sql   (پس از ساخت دیتابیس)
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------------
-- 1) مدیران سیستم
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS admins (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  username      VARCHAR(64)  NOT NULL,
  email         VARCHAR(190) NOT NULL,
  full_name     VARCHAR(120) NOT NULL DEFAULT '',
  password_hash VARCHAR(255) NOT NULL,
  role          ENUM('super_admin','admin') NOT NULL DEFAULT 'admin',
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  must_change_password TINYINT(1) NOT NULL DEFAULT 1,
  last_login_at DATETIME NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_admins_username (username),
  UNIQUE KEY uq_admins_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- نشست‌های فعال پنل مدیریت (توکن‌های Bearer — هش‌شده ذخیره می‌شوند)
CREATE TABLE IF NOT EXISTS admin_sessions (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  admin_id   INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,               -- hash('sha256', token)
  ip         VARCHAR(45) NOT NULL DEFAULT '',
  user_agent VARCHAR(255) NOT NULL DEFAULT '',
  expires_at DATETIME NOT NULL,
  revoked_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_sessions_token (token_hash),
  KEY idx_sessions_admin (admin_id, expires_at),
  CONSTRAINT fk_sessions_admin FOREIGN KEY (admin_id) REFERENCES admins (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- تلاش‌های ورود (قفل ۱۵ دقیقه‌ای پس از ۳ خطا — منطق سمت سرور)
CREATE TABLE IF NOT EXISTS login_attempts (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  identifier   VARCHAR(190) NOT NULL,          -- username یا email
  ip           VARCHAR(45) NOT NULL DEFAULT '',
  is_success   TINYINT(1) NOT NULL DEFAULT 0,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_attempts_ident_time (identifier, attempted_at),
  KEY idx_attempts_ip_time (ip, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- کدهای بازیابی اضطراری مدیر — ۳ کد ۷رقمی، هش‌شده، تک‌مصرف
CREATE TABLE IF NOT EXISTS recovery_codes (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  admin_id   INT UNSIGNED NOT NULL,
  code_hash  VARCHAR(255) NOT NULL,           -- password_hash; migrate old codes
  used_at    DATETIME NULL,
  expires_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_recovery_hash (code_hash),
  KEY idx_recovery_admin (admin_id, used_at),
  CONSTRAINT fk_recovery_admin FOREIGN KEY (admin_id) REFERENCES admins (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- توکن‌های موقت تعیین رمز عبور جدید پس از تأیید کد بازیابی
CREATE TABLE IF NOT EXISTS password_resets (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  admin_id   INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at    DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_preset_token (token_hash),
  KEY idx_preset_admin (admin_id, expires_at),
  CONSTRAINT fk_preset_admin FOREIGN KEY (admin_id) REFERENCES admins (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 2) مشتریان و نشانی‌ها
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  mobile        VARCHAR(15)  NOT NULL,
  full_name     VARCHAR(120) NOT NULL DEFAULT '',
  email         VARCHAR(190) NULL,
  password_hash VARCHAR(255) NULL,            -- برای حساب مهمان NULL است
  status        ENUM('active','blocked') NOT NULL DEFAULT 'active',
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_mobile (mobile)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS addresses (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id        INT UNSIGNED NOT NULL,
  recipient_name VARCHAR(120) NOT NULL,
  mobile         VARCHAR(15)  NOT NULL,
  province       VARCHAR(60)  NOT NULL,
  city           VARCHAR(60)  NOT NULL,
  postal_code    VARCHAR(10)  NOT NULL DEFAULT '',
  address_line   VARCHAR(500) NOT NULL,
  is_default     TINYINT(1) NOT NULL DEFAULT 0,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_addresses_user (user_id),
  CONSTRAINT fk_addresses_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 3) کاتالوگ: برندها، دسته‌بندی‌ها، محصولات
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS brands (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  slug        VARCHAR(120) NOT NULL,
  name        VARCHAR(120) NOT NULL,
  logo        VARCHAR(255) NULL,
  is_featured TINYINT(1) NOT NULL DEFAULT 0,
  description TEXT NULL,
  is_active   TINYINT(1) NOT NULL DEFAULT 1,
  sort_order  INT NOT NULL DEFAULT 0,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_brands_slug (slug),
  KEY idx_brands_active (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS categories (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  parent_id        INT UNSIGNED NULL,
  slug             VARCHAR(150) NOT NULL,
  name             VARCHAR(120) NOT NULL,
  description      TEXT NULL,
  image            VARCHAR(255) NULL,
  is_active        TINYINT(1) NOT NULL DEFAULT 1,
  sort_order       INT NOT NULL DEFAULT 0,
  meta_title       VARCHAR(190) NULL,
  meta_description VARCHAR(300) NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_categories_slug (slug),
  KEY idx_categories_parent (parent_id, is_active, sort_order),
  CONSTRAINT fk_categories_parent FOREIGN KEY (parent_id) REFERENCES categories (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS products (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  slug              VARCHAR(190) NOT NULL,
  sku               VARCHAR(64)  NOT NULL,
  name              VARCHAR(220) NOT NULL,
  brand_id          INT UNSIGNED NULL,
  category_id       INT UNSIGNED NULL,
  short_description VARCHAR(500) NULL,
  description       MEDIUMTEXT NULL,          -- HTML تمیزشده
  usage_guide       TEXT NULL,                 -- نحوه استفاده
  warnings          TEXT NULL,                 -- هشدارها و نکات مصرف
  attributes        JSON NULL,                 -- مشخصات فنی {نام: مقدار}
  price             DECIMAL(14,0) NOT NULL DEFAULT 0,   -- تومان (بدون اعشار)
  sale_price        DECIMAL(14,0) NULL,        -- قیمت پس از تخفیف
  sale_starts_at    DATETIME NULL,
  sale_ends_at      DATETIME NULL,
  stock_status      ENUM('in_stock','out_of_stock','preorder') NOT NULL DEFAULT 'in_stock',
  status            ENUM('published','draft') NOT NULL DEFAULT 'draft',
  is_featured       TINYINT(1) NOT NULL DEFAULT 0,   -- محصولات ویژه
  is_bestseller     TINYINT(1) NOT NULL DEFAULT 0,   -- پرفروش
  is_demo           TINYINT(1) NOT NULL DEFAULT 0,   -- محصول نمایشی (دیتای اولیه)
  rating_avg        DECIMAL(3,2) NOT NULL DEFAULT 0,
  rating_count      INT UNSIGNED NOT NULL DEFAULT 0,
  views             INT UNSIGNED NOT NULL DEFAULT 0,
  meta_title        VARCHAR(190) NULL,
  meta_description  VARCHAR(300) NULL,
  deleted_at        DATETIME NULL,             -- حذف نرم
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_products_slug (slug),
  UNIQUE KEY uq_products_sku (sku),
  KEY idx_products_listing (status, deleted_at, stock_status),
  KEY idx_products_category (category_id, status),
  KEY idx_products_brand (brand_id, status),
  KEY idx_products_price (price),
  KEY idx_products_flags (is_featured, is_bestseller),
  KEY idx_products_created (created_at),
  FULLTEXT KEY ft_products_search (name, short_description),
  CONSTRAINT fk_products_brand FOREIGN KEY (brand_id) REFERENCES brands (id) ON DELETE SET NULL,
  CONSTRAINT fk_products_category FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS product_images (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id  INT UNSIGNED NOT NULL,
  path        VARCHAR(255) NOT NULL,           -- نسخه اصلی (WebP)
  thumb_path  VARCHAR(255) NULL,               -- بندانگشتی
  alt         VARCHAR(220) NULL,
  sort_order  INT NOT NULL DEFAULT 0,
  is_main     TINYINT(1) NOT NULL DEFAULT 0,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pimages_product (product_id, sort_order),
  CONSTRAINT fk_pimages_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- تنوع محصول (رنگ‌بندی / سایز) — ویژه محصولات آرایشی
CREATE TABLE IF NOT EXISTS product_variants (
  id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id           INT UNSIGNED NOT NULL,
  sku                  VARCHAR(64) NOT NULL,
  color_name           VARCHAR(80) NULL,       -- مثال: «صورتی گلی»
  color_hex            CHAR(7) NULL,           -- مثال: #E879A8
  size                 VARCHAR(60) NULL,       -- مثال: «۳۰ میل»
  price_override       DECIMAL(14,0) NULL,     -- اگر NULL، قیمت والد
  sale_price_override  DECIMAL(14,0) NULL,
  image                VARCHAR(255) NULL,
  is_active            TINYINT(1) NOT NULL DEFAULT 1,
  sort_order           INT NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_variants_sku (sku),
  KEY idx_variants_product (product_id, is_active, sort_order),
  CONSTRAINT fk_variants_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- موجودی مرکزی (سطح محصول و در صورت وجود، سطح تنوع)
CREATE TABLE IF NOT EXISTS inventory (
  id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id          INT UNSIGNED NOT NULL,
  variant_id          INT UNSIGNED NULL,
  qty                 INT NOT NULL DEFAULT 0,
  reserved_qty        INT NOT NULL DEFAULT 0,  -- رزرو سبد در حال پرداخت
  low_stock_threshold INT NOT NULL DEFAULT 3,
  updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_inventory_row (product_id, variant_id),
  KEY idx_inventory_low (qty),
  CONSTRAINT fk_inv_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE,
  CONSTRAINT fk_inv_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ویژگی‌های خطی محصول (مشخصات فنی قابل فیلتر در آینده)
CREATE TABLE IF NOT EXISTS product_attributes (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id    INT UNSIGNED NOT NULL,
  attribute_key VARCHAR(120) NOT NULL,        -- مثال: «حجم»
  attribute_val VARCHAR(190) NOT NULL,        -- مثال: «۳۰ میل»
  sort_order    INT NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY idx_pattrs_product (product_id, sort_order),
  CONSTRAINT fk_pattrs_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 4) سفارش‌ها، اقلام، پرداخت‌ها، ارسال
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS shipping_methods (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name        VARCHAR(120) NOT NULL,          -- مثال: «پست پیشتاز»
  description VARCHAR(300) NULL,
  type        ENUM('flat','per_weight','free') NOT NULL DEFAULT 'flat',
  cost        DECIMAL(14,0) NOT NULL DEFAULT 0,
  free_above  DECIMAL(14,0) NULL,             -- ارسال رایگان بالای مبلغ
  is_active   TINYINT(1) NOT NULL DEFAULT 0,  -- تا تأیید مدیر فعال نیست
  sort_order  INT NOT NULL DEFAULT 0,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS orders (
  id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_code        VARCHAR(24) NOT NULL,          -- مثال: NIL-8F3K2Q
  user_id           INT UNSIGNED NULL,
  customer_name     VARCHAR(120) NOT NULL,
  customer_mobile   VARCHAR(15)  NOT NULL,
  customer_email    VARCHAR(190) NULL,
  province          VARCHAR(60)  NOT NULL,
  city              VARCHAR(60)  NOT NULL,
  postal_code       VARCHAR(10)  NOT NULL DEFAULT '',
  address_line      VARCHAR(500) NOT NULL,
  recipient_name    VARCHAR(120) NULL,
  recipient_mobile  VARCHAR(15)  NULL,
  shipping_method_id INT UNSIGNED NULL,
  shipping_cost     DECIMAL(14,0) NOT NULL DEFAULT 0,
  discount_amount   DECIMAL(14,0) NOT NULL DEFAULT 0,
  coupon_code       VARCHAR(64) NULL,
  subtotal          DECIMAL(14,0) NOT NULL DEFAULT 0,
  total             DECIMAL(14,0) NOT NULL DEFAULT 0,
  status            ENUM('pending_payment','paid','processing','shipped','delivered','cancelled','returned') NOT NULL DEFAULT 'pending_payment',
  payment_status    ENUM('unpaid','paid','failed','refunded') NOT NULL DEFAULT 'unpaid',
  payment_method    ENUM('online','cod') NOT NULL DEFAULT 'online',
  payment_method    ENUM('online','cod') NOT NULL DEFAULT 'online',
  payment_method    ENUM('online','cod') NOT NULL DEFAULT 'online',
  note              VARCHAR(500) NULL,
  admin_note        VARCHAR(500) NULL,
  tracking_code     VARCHAR(64) NULL,
  ip                VARCHAR(45) NOT NULL DEFAULT '',
  placed_at         DATETIME NULL,
  paid_at           DATETIME NULL,
  shipped_at        DATETIME NULL,
  delivered_at      DATETIME NULL,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_orders_code (order_code),
  KEY idx_orders_status (status, payment_status),
  KEY idx_orders_mobile (customer_mobile),
  KEY idx_orders_created (created_at),
  KEY idx_orders_user (user_id),
  CONSTRAINT fk_orders_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_orders_shipmethod FOREIGN KEY (shipping_method_id) REFERENCES shipping_methods (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_items (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id     BIGINT UNSIGNED NOT NULL,
  product_id   INT UNSIGNED NULL,
  variant_id   INT UNSIGNED NULL,
  product_name VARCHAR(220) NOT NULL,         -- اسنپ‌شات هنگام خرید
  variant_name VARCHAR(120) NULL,
  sku          VARCHAR(64)  NOT NULL DEFAULT '',
  image        VARCHAR(255) NULL,
  unit_price   DECIMAL(14,0) NOT NULL,
  qty          INT UNSIGNED NOT NULL DEFAULT 1,
  line_total   DECIMAL(14,0) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_oitems_order (order_id),
  KEY idx_oitems_product (product_id),
  CONSTRAINT fk_oitems_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE,
  CONSTRAINT fk_oitems_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE SET NULL,
  CONSTRAINT fk_oitems_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_status_history (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id    BIGINT UNSIGNED NOT NULL,
  old_status  VARCHAR(30) NULL,
  new_status  VARCHAR(30) NOT NULL,
  changed_by  INT UNSIGNED NULL,              -- admin_id
  note        VARCHAR(300) NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_osh_order (order_id, created_at),
  CONSTRAINT fk_osh_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE,
  CONSTRAINT fk_osh_admin FOREIGN KEY (changed_by) REFERENCES admins (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- پرداخت‌ها — ماژول چنددرگاهی؛ ref_id یکتا برای جلوگیری از پرداخت تکراری
CREATE TABLE IF NOT EXISTS payments (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id       BIGINT UNSIGNED NOT NULL,
  gateway        VARCHAR(40) NOT NULL DEFAULT 'sandbox',
  amount         DECIMAL(14,0) NOT NULL,
  status         ENUM('initiated','success','failed','refunded') NOT NULL DEFAULT 'initiated',
  authority      VARCHAR(120) NULL,           -- شناسه ارسالی به درگاه
  ref_id         VARCHAR(120) NULL,           -- شناسه مرجع درگاه
  transaction_id VARCHAR(120) NULL,
  error_message  VARCHAR(300) NULL,
  paid_at        DATETIME NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_payments_order (order_id, status),
  UNIQUE KEY uq_payments_ref (gateway, ref_id),
  CONSTRAINT fk_payments_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 5) تخفیف‌ها و کدهای تخفیف
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS discounts (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  title       VARCHAR(150) NOT NULL,
  type        ENUM('percent','fixed') NOT NULL DEFAULT 'percent',
  value       DECIMAL(10,0) NOT NULL DEFAULT 0,
  applies_to  ENUM('all','category','brand') NOT NULL DEFAULT 'all',
  target_id   INT UNSIGNED NULL,
  starts_at   DATETIME NULL,
  ends_at     DATETIME NULL,
  is_active   TINYINT(1) NOT NULL DEFAULT 1,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_discounts_active (is_active, starts_at, ends_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS coupons (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code             VARCHAR(64) NOT NULL,
  type             ENUM('percent','fixed') NOT NULL DEFAULT 'percent',
  value            DECIMAL(10,0) NOT NULL DEFAULT 0,
  min_order_amount DECIMAL(14,0) NULL,
  max_discount     DECIMAL(14,0) NULL,
  usage_limit      INT UNSIGNED NULL,
  used_count       INT UNSIGNED NOT NULL DEFAULT 0,
  starts_at        DATETIME NULL,
  ends_at          DATETIME NULL,
  is_active        TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_coupons_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 6) محتوا: صفحات، وبلاگ، بنرها، سؤالات متداول
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS pages (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  slug             VARCHAR(150) NOT NULL,
  title            VARCHAR(190) NOT NULL,
  content          MEDIUMTEXT NOT NULL,
  status           ENUM('published','draft') NOT NULL DEFAULT 'draft',
  meta_title       VARCHAR(190) NULL,
  meta_description VARCHAR(300) NULL,
  updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pages_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS blog_categories (
  id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  slug VARCHAR(150) NOT NULL,
  name VARCHAR(120) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_blogcats_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS blog_posts (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  slug              VARCHAR(190) NOT NULL,
  title             VARCHAR(220) NOT NULL,
  excerpt           VARCHAR(400) NULL,
  content           MEDIUMTEXT NULL,
  cover_image       VARCHAR(255) NULL,
  blog_category_id  INT UNSIGNED NULL,
  author            VARCHAR(120) NULL DEFAULT 'تیم نیلیا',
  status            ENUM('published','draft') NOT NULL DEFAULT 'draft',
  published_at      DATETIME NULL,
  views             INT UNSIGNED NOT NULL DEFAULT 0,
  meta_title        VARCHAR(190) NULL,
  meta_description  VARCHAR(300) NULL,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_bposts_slug (slug),
  KEY idx_bposts_status (status, published_at),
  CONSTRAINT fk_bposts_cat FOREIGN KEY (blog_category_id) REFERENCES blog_categories (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS banners (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  title      VARCHAR(190) NOT NULL,
  image      VARCHAR(255) NOT NULL,
  link       VARCHAR(300) NULL,
  position   ENUM('home_slider','home_strip','home_grid') NOT NULL DEFAULT 'home_slider',
  sort_order INT NOT NULL DEFAULT 0,
  is_active  TINYINT(1) NOT NULL DEFAULT 1,
  starts_at  DATETIME NULL,
  ends_at    DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_banners_pos (position, is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS faqs (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  question   VARCHAR(300) NOT NULL,
  answer     TEXT NOT NULL,
  category   VARCHAR(100) NOT NULL DEFAULT 'سایر پرسش‌ها',
  sort_order INT NOT NULL DEFAULT 0,
  is_active  TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 7) نظرات مشتریان، تنظیمات، لاگ فعالیت
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS reviews (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id INT UNSIGNED NOT NULL,
  user_id    INT UNSIGNED NULL,
  name       VARCHAR(120) NOT NULL,
  rating     TINYINT UNSIGNED NOT NULL DEFAULT 5,   -- 1..5
  comment    TEXT NULL,
  status     ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_reviews_product (product_id, status),
  CONSTRAINT fk_reviews_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE,
  CONSTRAINT fk_reviews_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
  id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  skey  VARCHAR(120) NOT NULL,
  svalue TEXT NULL,
  sgroup VARCHAR(60) NOT NULL DEFAULT 'general',
  PRIMARY KEY (id),
  UNIQUE KEY uq_settings_key (skey)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS activity_logs (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  admin_id    INT UNSIGNED NULL,
  user_id     INT UNSIGNED NULL,
  action      VARCHAR(80) NOT NULL,          -- مثال: product.updated
  entity_type VARCHAR(60) NULL,
  entity_id   BIGINT UNSIGNED NULL,
  details     JSON NULL,
  ip          VARCHAR(45) NOT NULL DEFAULT '',
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_activity_admin (admin_id, created_at),
  KEY idx_activity_entity (entity_type, entity_id),
  CONSTRAINT fk_activity_admin FOREIGN KEY (admin_id) REFERENCES admins (id) ON DELETE SET NULL,
  CONSTRAINT fk_activity_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- درخواست‌سنجی حساس (rate limit) — بدون کلید خارجی، پاکسازی دوره‌ای
CREATE TABLE IF NOT EXISTS rate_limit_hits (
  id       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  bucket_key VARCHAR(190) NOT NULL,
  hit_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_rl_key_time (bucket_key, hit_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
-- پایان اسکیما
