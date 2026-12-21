CREATE TABLE IF NOT EXISTS admins (
  id            INTEGER PRIMARY KEY AUTOINCREMENT,
  username      TEXT  NOT NULL,
  email         TEXT NOT NULL,
  full_name     TEXT NOT NULL DEFAULT '',
  password_hash TEXT NOT NULL,
  role          TEXT NOT NULL DEFAULT 'admin',
  is_active     INTEGER NOT NULL DEFAULT 1,
  must_change_password INTEGER NOT NULL DEFAULT 1,
  last_login_at TEXT NULL,
  created_at    TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS admin_sessions (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  admin_id   INTEGER NOT NULL,
  token_hash TEXT NOT NULL,
  ip         TEXT NOT NULL DEFAULT '',
  user_agent TEXT NOT NULL DEFAULT '',
  expires_at TEXT NOT NULL,
  revoked_at TEXT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_sessions_admin FOREIGN KEY (admin_id) REFERENCES admins (id) ON DELETE CASCADE
);
CREATE TABLE IF NOT EXISTS login_attempts (
  id           INTEGER PRIMARY KEY AUTOINCREMENT,
  identifier   TEXT NOT NULL,
  ip           TEXT NOT NULL DEFAULT '',
  is_success   INTEGER NOT NULL DEFAULT 0,
  attempted_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS recovery_codes (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  admin_id   INTEGER NOT NULL,
  code_hash  TEXT NOT NULL,
  used_at    TEXT NULL,
  expires_at TEXT NOT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_recovery_admin FOREIGN KEY (admin_id) REFERENCES admins (id) ON DELETE CASCADE
);
CREATE TABLE IF NOT EXISTS password_resets (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  admin_id   INTEGER NOT NULL,
  token_hash TEXT NOT NULL,
  expires_at TEXT NOT NULL,
  used_at    TEXT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_preset_admin FOREIGN KEY (admin_id) REFERENCES admins (id) ON DELETE CASCADE
);
CREATE TABLE IF NOT EXISTS users (
  id            INTEGER PRIMARY KEY AUTOINCREMENT,
  mobile        TEXT  NOT NULL,
  full_name     TEXT NOT NULL DEFAULT '',
  email         TEXT NULL,
  password_hash TEXT NULL,
  status        TEXT NOT NULL DEFAULT 'active',
  created_at    TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS addresses (
  id             INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id        INTEGER NOT NULL,
  recipient_name TEXT NOT NULL,
  mobile         TEXT  NOT NULL,
  province       TEXT  NOT NULL,
  city           TEXT  NOT NULL,
  postal_code    TEXT  NOT NULL DEFAULT '',
  address_line   TEXT NOT NULL,
  is_default     INTEGER NOT NULL DEFAULT 0,
  created_at     TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_addresses_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
);
CREATE TABLE IF NOT EXISTS brands (
  id          INTEGER PRIMARY KEY AUTOINCREMENT,
  slug        TEXT NOT NULL,
  name        TEXT NOT NULL,
  logo        TEXT NULL,
  is_featured INTEGER NOT NULL DEFAULT 0,
  description TEXT NULL,
  is_active   INTEGER NOT NULL DEFAULT 1,
  sort_order  INTEGER NOT NULL DEFAULT 0,
  created_at  TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS categories (
  id               INTEGER PRIMARY KEY AUTOINCREMENT,
  parent_id        INTEGER NULL,
  slug             TEXT NOT NULL,
  name             TEXT NOT NULL,
  description      TEXT NULL,
  image            TEXT NULL,
  is_active        INTEGER NOT NULL DEFAULT 1,
  sort_order       INTEGER NOT NULL DEFAULT 0,
  meta_title       TEXT NULL,
  meta_description TEXT NULL,
  created_at       TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_categories_parent FOREIGN KEY (parent_id) REFERENCES categories (id) ON DELETE SET NULL
);
CREATE TABLE IF NOT EXISTS products (
  id                INTEGER PRIMARY KEY AUTOINCREMENT,
  slug              TEXT NOT NULL,
  sku               TEXT  NOT NULL,
  name              TEXT NOT NULL,
  brand_id          INTEGER NULL,
  category_id       INTEGER NULL,
  short_description TEXT NULL,
  description       TEXT NULL,
  usage_guide       TEXT NULL,
  warnings          TEXT NULL,
  attributes        TEXT NULL,
  price             INTEGER NOT NULL DEFAULT 0,
  sale_price        INTEGER NULL,
  sale_starts_at    TEXT NULL,
  sale_ends_at      TEXT NULL,
  stock_status      TEXT NOT NULL DEFAULT 'in_stock',
  status            TEXT NOT NULL DEFAULT 'draft',
  is_featured       INTEGER NOT NULL DEFAULT 0,
  is_bestseller     INTEGER NOT NULL DEFAULT 0,
  is_demo           INTEGER NOT NULL DEFAULT 0,
  rating_avg        REAL NOT NULL DEFAULT 0,
  rating_count      INTEGER NOT NULL DEFAULT 0,
  views             INTEGER NOT NULL DEFAULT 0,
  meta_title        TEXT NULL,
  meta_description  TEXT NULL,
  deleted_at        TEXT NULL,
  created_at        TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_products_brand FOREIGN KEY (brand_id) REFERENCES brands (id) ON DELETE SET NULL,
  CONSTRAINT fk_products_category FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE SET NULL
);
CREATE TABLE IF NOT EXISTS product_images (
  id          INTEGER PRIMARY KEY AUTOINCREMENT,
  product_id  INTEGER NOT NULL,
  path        TEXT NOT NULL,
  thumb_path  TEXT NULL,
  alt         TEXT NULL,
  sort_order  INTEGER NOT NULL DEFAULT 0,
  is_main     INTEGER NOT NULL DEFAULT 0,
  created_at  TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_pimages_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE
);
CREATE TABLE IF NOT EXISTS product_variants (
  id                   INTEGER PRIMARY KEY AUTOINCREMENT,
  product_id           INTEGER NOT NULL,
  sku                  TEXT NOT NULL,
  color_name           TEXT NULL,
  color_hex            TEXT NULL,
  size                 TEXT NULL,
  price_override       INTEGER NULL,
  sale_price_override  INTEGER NULL,
  image                TEXT NULL,
  is_active            INTEGER NOT NULL DEFAULT 1,
  sort_order           INTEGER NOT NULL DEFAULT 0,
  CONSTRAINT fk_variants_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE
);
CREATE TABLE IF NOT EXISTS inventory (
  id                  INTEGER PRIMARY KEY AUTOINCREMENT,
  product_id          INTEGER NOT NULL,
  variant_id          INTEGER NULL,
  qty                 INTEGER NOT NULL DEFAULT 0,
  reserved_qty        INTEGER NOT NULL DEFAULT 0,
  low_stock_threshold INTEGER NOT NULL DEFAULT 3,
  updated_at          TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_inv_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE,
  CONSTRAINT fk_inv_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id) ON DELETE CASCADE
);
CREATE TABLE IF NOT EXISTS product_attributes (
  id            INTEGER PRIMARY KEY AUTOINCREMENT,
  product_id    INTEGER NOT NULL,
  attribute_key TEXT NOT NULL,
  attribute_val TEXT NOT NULL,
  sort_order    INTEGER NOT NULL DEFAULT 0,
  CONSTRAINT fk_pattrs_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE
);
CREATE TABLE IF NOT EXISTS shipping_methods (
  id          INTEGER PRIMARY KEY AUTOINCREMENT,
  name        TEXT NOT NULL,
  description TEXT NULL,
  type        TEXT NOT NULL DEFAULT 'flat',
  cost        INTEGER NOT NULL DEFAULT 0,
  free_above  INTEGER NULL,
  is_active   INTEGER NOT NULL DEFAULT 0,
  sort_order  INTEGER NOT NULL DEFAULT 0
);
CREATE TABLE IF NOT EXISTS orders (
  id                INTEGER PRIMARY KEY AUTOINCREMENT,
  order_code        TEXT NOT NULL,
  user_id           INTEGER NULL,
  customer_name     TEXT NOT NULL,
  customer_mobile   TEXT  NOT NULL,
  customer_email    TEXT NULL,
  province          TEXT  NOT NULL,
  city              TEXT  NOT NULL,
  postal_code       TEXT  NOT NULL DEFAULT '',
  address_line      TEXT NOT NULL,
  recipient_name    TEXT NULL,
  recipient_mobile  TEXT  NULL,
  shipping_method_id INTEGER NULL,
  shipping_cost     INTEGER NOT NULL DEFAULT 0,
  discount_amount   INTEGER NOT NULL DEFAULT 0,
  coupon_code       TEXT NULL,
  subtotal          INTEGER NOT NULL DEFAULT 0,
  total             INTEGER NOT NULL DEFAULT 0,
  status            TEXT NOT NULL DEFAULT 'pending_payment',
  payment_status    TEXT NOT NULL DEFAULT 'unpaid',
  payment_method    TEXT NOT NULL DEFAULT 'online',
  note              TEXT NULL,
  admin_note        TEXT NULL,
  tracking_code     TEXT NULL,
  ip                TEXT NOT NULL DEFAULT '',
  placed_at         TEXT NULL,
  paid_at           TEXT NULL,
  shipped_at        TEXT NULL,
  delivered_at      TEXT NULL,
  created_at        TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_orders_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_orders_shipmethod FOREIGN KEY (shipping_method_id) REFERENCES shipping_methods (id) ON DELETE SET NULL
);
CREATE TABLE IF NOT EXISTS order_items (
  id           INTEGER PRIMARY KEY AUTOINCREMENT,
  order_id     INTEGER NOT NULL,
  product_id   INTEGER NULL,
  variant_id   INTEGER NULL,
  product_name TEXT NOT NULL,
  variant_name TEXT NULL,
  sku          TEXT  NOT NULL DEFAULT '',
  image        TEXT NULL,
  unit_price   INTEGER NOT NULL,
  qty          INTEGER NOT NULL DEFAULT 1,
  line_total   INTEGER NOT NULL,
  CONSTRAINT fk_oitems_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE,
  CONSTRAINT fk_oitems_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE SET NULL,
  CONSTRAINT fk_oitems_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id) ON DELETE SET NULL
);
CREATE TABLE IF NOT EXISTS order_status_history (
  id          INTEGER PRIMARY KEY AUTOINCREMENT,
  order_id    INTEGER NOT NULL,
  old_status  TEXT NULL,
  new_status  TEXT NOT NULL,
  changed_by  INTEGER NULL,
  note        TEXT NULL,
  created_at  TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_osh_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE,
  CONSTRAINT fk_osh_admin FOREIGN KEY (changed_by) REFERENCES admins (id) ON DELETE SET NULL
);
CREATE TABLE IF NOT EXISTS payments (
  id             INTEGER PRIMARY KEY AUTOINCREMENT,
  order_id       INTEGER NOT NULL,
  gateway        TEXT NOT NULL DEFAULT 'sandbox',
  amount         INTEGER NOT NULL,
  status         TEXT NOT NULL DEFAULT 'initiated',
  authority      TEXT NULL,
  ref_id         TEXT NULL,
  transaction_id TEXT NULL,
  error_message  TEXT NULL,
  paid_at        TEXT NULL,
  created_at     TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_payments_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE
);
CREATE TABLE IF NOT EXISTS discounts (
  id          INTEGER PRIMARY KEY AUTOINCREMENT,
  title       TEXT NOT NULL,
  type        TEXT NOT NULL DEFAULT 'percent',
  value       INTEGER NOT NULL DEFAULT 0,
  applies_to  TEXT NOT NULL DEFAULT 'all',
  target_id   INTEGER NULL,
  starts_at   TEXT NULL,
  ends_at     TEXT NULL,
  is_active   INTEGER NOT NULL DEFAULT 1,
  created_at  TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS coupons (
  id               INTEGER PRIMARY KEY AUTOINCREMENT,
  code             TEXT NOT NULL,
  type             TEXT NOT NULL DEFAULT 'percent',
  value            INTEGER NOT NULL DEFAULT 0,
  min_order_amount INTEGER NULL,
  max_discount     INTEGER NULL,
  usage_limit      INTEGER NULL,
  used_count       INTEGER NOT NULL DEFAULT 0,
  starts_at        TEXT NULL,
  ends_at          TEXT NULL,
  is_active        INTEGER NOT NULL DEFAULT 1
);
CREATE TABLE IF NOT EXISTS pages (
  id               INTEGER PRIMARY KEY AUTOINCREMENT,
  slug             TEXT NOT NULL,
  title            TEXT NOT NULL,
  content          TEXT NOT NULL,
  status           TEXT NOT NULL DEFAULT 'draft',
  meta_title       TEXT NULL,
  meta_description TEXT NULL,
  updated_at       TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS blog_categories (
  id   INTEGER PRIMARY KEY AUTOINCREMENT,
  slug TEXT NOT NULL,
  name TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS blog_posts (
  id                INTEGER PRIMARY KEY AUTOINCREMENT,
  slug              TEXT NOT NULL,
  title             TEXT NOT NULL,
  excerpt           TEXT NULL,
  content           TEXT NULL,
  cover_image       TEXT NULL,
  blog_category_id  INTEGER NULL,
  author            TEXT NULL DEFAULT 'تیم نیلیا',
  status            TEXT NOT NULL DEFAULT 'draft',
  published_at      TEXT NULL,
  views             INTEGER NOT NULL DEFAULT 0,
  meta_title        TEXT NULL,
  meta_description  TEXT NULL,
  created_at        TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_bposts_cat FOREIGN KEY (blog_category_id) REFERENCES blog_categories (id) ON DELETE SET NULL
);
CREATE TABLE IF NOT EXISTS banners (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  title      TEXT NOT NULL,
  image      TEXT NOT NULL,
  link       TEXT NULL,
  position   TEXT NOT NULL DEFAULT 'home_slider',
  sort_order INTEGER NOT NULL DEFAULT 0,
  is_active  INTEGER NOT NULL DEFAULT 1,
  starts_at  TEXT NULL,
  ends_at    TEXT NULL
);
CREATE TABLE IF NOT EXISTS faqs (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  question   TEXT NOT NULL,
  answer     TEXT NOT NULL,
  category   TEXT NOT NULL DEFAULT 'سایر پرسش‌ها',
  sort_order INTEGER NOT NULL DEFAULT 0,
  is_active  INTEGER NOT NULL DEFAULT 1
);
CREATE TABLE IF NOT EXISTS reviews (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  product_id INTEGER NOT NULL,
  user_id    INTEGER NULL,
  name       TEXT NOT NULL,
  rating     INTEGER NOT NULL DEFAULT 5,
  comment    TEXT NULL,
  status     TEXT NOT NULL DEFAULT 'pending',
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_reviews_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE,
  CONSTRAINT fk_reviews_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
);
CREATE TABLE IF NOT EXISTS settings (
  id    INTEGER PRIMARY KEY AUTOINCREMENT,
  skey  TEXT NOT NULL,
  svalue TEXT NULL,
  sgroup TEXT NOT NULL DEFAULT 'general'
);
CREATE TABLE IF NOT EXISTS activity_logs (
  id          INTEGER PRIMARY KEY AUTOINCREMENT,
  admin_id    INTEGER NULL,
  user_id     INTEGER NULL,
  action      TEXT NOT NULL,
  entity_type TEXT NULL,
  entity_id   INTEGER NULL,
  details     TEXT NULL,
  ip          TEXT NOT NULL DEFAULT '',
  created_at  TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_activity_admin FOREIGN KEY (admin_id) REFERENCES admins (id) ON DELETE SET NULL,
  CONSTRAINT fk_activity_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
);
CREATE TABLE IF NOT EXISTS rate_limit_hits (
  id       INTEGER PRIMARY KEY AUTOINCREMENT,
  bucket_key TEXT NOT NULL,
  hit_at   TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
