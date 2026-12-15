-- One-time migration for existing installations. Back up first; do not run twice.
ALTER TABLE brands ADD COLUMN is_featured TINYINT(1) NOT NULL DEFAULT 0 AFTER logo;
ALTER TABLE faqs ADD COLUMN category VARCHAR(100) NOT NULL DEFAULT 'سایر پرسش‌ها' AFTER answer;
ALTER TABLE admins ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0 AFTER is_active;
ALTER TABLE recovery_codes MODIFY code_hash VARCHAR(255) NOT NULL;
