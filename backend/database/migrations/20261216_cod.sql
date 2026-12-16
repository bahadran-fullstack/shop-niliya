-- FIX-067 — روش پرداخت سفارش: آنلاین یا پرداخت در محل (هنگام تحویل)
-- One-time migration for existing installations. Back up first; do not run twice.
ALTER TABLE orders ADD COLUMN payment_method ENUM('online','cod') NOT NULL DEFAULT 'online' AFTER payment_status;
