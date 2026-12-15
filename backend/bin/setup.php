<?php
/**
 * Shop Niliya — اسکریپت راه‌اندازی امن (CLI)
 *
 * کارها:
 *  ۱) بررسی اتصال دیتابیس و وجود جداول
 *  ۲) ساخت مدیر اولیه (اگر وجود نداشته باشد) — رمز از آرگومان یا تولید تصادفی
 *  ۳) تولید سه کد بازیابی ۷رقمی و نمایش «یک‌بار» به مدیر
 *
 * اجرا روی هاست نت‌افراز (SSH) یا لوکال:
 *   php bin/setup.php --username niliya-admin --email admin@example.com --name "نگار راهب" --password "رمزقوی#1234"
 *
 * هشدار: کدهای بازیابی فقط در همین اجرا نمایش داده می‌شوند؛ جایی لاگ نمی‌شوند.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('این اسکریپت فقط از خط فرمان قابل اجراست.');
}

require dirname(__DIR__) . '/src/bootstrap.php';

use ShopNiliya\Core\Database;
use ShopNiliya\Services\RecoveryCodeService;
use ShopNiliya\Services\SettingRepository;

// --- آرگومان‌ها ---
$opts = getopt('', ['username:', 'email:', 'name:', 'password::', 'force-recovery']);
$username = trim((string) ($opts['username'] ?? ''));
$email    = trim((string) ($opts['email'] ?? ''));
$name     = trim((string) ($opts['name'] ?? 'مدیر فروشگاه'));
$password = isset($opts['password']) ? (string) $opts['password'] : null;

echo "================ Shop Niliya — راه‌اندازی ================\n";

// --- ۱) بررسی دیتابیس ---
try {
    Database::pdo();
    $tables = ['admins', 'products', 'orders', 'settings', 'recovery_codes'];
    foreach ($tables as $t) {
        Database::scalar("SELECT 1 FROM {$t} LIMIT 1");
    }
    echo "[OK] اتصال دیتابیس و جداول اصلی برقرار است.\n";
} catch (\Throwable $e) {
    echo "[خطا] دیتابیس آماده نیست: {$e->getMessage()}\n";
    echo "      ابتدا schema.sql و سپس seed.sql را در دیتابیس import کنید.\n";
    exit(1);
}

// --- ۲) مدیر اولیه ---
$admin = null;
if ($username !== '') {
    $admin = Database::one("SELECT * FROM admins WHERE username = ? OR email = ? LIMIT 1", [$username, $email]);
}
if ($admin === null) {
    if ($username === '' || $email === '') {
        echo "[راهنما] مدیر موجود یافت نشد؛ برای ساخت مدیر با پارامترهای --username --email اجرا کنید.\n";
    } else {
        $password ??= 'Niliya-' . bin2hex(random_bytes(4));
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $id = Database::insert(
            "INSERT INTO admins (username, email, full_name, password_hash, role, is_active, must_change_password) VALUES (?, ?, ?, ?, 'super_admin', 1, 1)",
            [$username, $email, $name, $hash]
        );
        $admin = Database::one("SELECT * FROM admins WHERE id = ?", [$id]);
        echo "[OK] مدیر اولیه ساخته شد: {$username}\n";
        echo "     رمز عبور: {$password}\n";
        echo "     ⚠ این رمز فقط یک‌بار چاپ می‌شود — فوراً ذخیره و پس از اولین ورود تغییر دهید.\n";
        SettingRepository::set('admin_first_run', '0', 'system');
    }
} else {
    echo "[OK] مدیر موجود یافت شد: {$admin['username']}\n";
}

if ($admin === null) {
    echo "\nپایان.\n";
    exit(0);
}

// --- ۳) کدهای بازیابی (بازتولید اجباری یا در صورت خالی بودن) ---
$remaining = RecoveryCodeService::remainingCount((int) $admin['id']);
if ($remaining === 0 || isset($opts['force-recovery'])) {
    if ($remaining > 0) {
        echo "[هشدار] بازتولید، همه کدهای قبلی را باطل می‌کند.\n";
    }
    $codes = RecoveryCodeService::regenerate((int) $admin['id']);
    echo "\n==========================================================\n";
    echo "  سه کد بازیابی اضطراری شما (فقط همین یک‌بار نمایش داده می‌شود):\n";
    echo "==========================================================\n";
    foreach ($codes as $i => $code) {
        echo "  کد " . ($i + 1) . ": {$code}\n";
    }
    echo "==========================================================\n";
    echo "• هر کد ۷ رقم است، فقط یک‌بار قابل استفاده است و به‌صورت هش ذخیره شده است.\n";
    echo "• کدها را در محل امن (خارج از این سرور و مخزن) نگه دارید.\n";
    echo "• در پنل مدیریت > تنظیمات امنیتی می‌توانید کدهای جدید تولید کنید.\n";
} else {
    echo "[OK] {$remaining} کد بازیابی معتبر موجود است؛ کدهای جدید تولید نشد.\n";
    echo "     برای تولید مجدد: php bin/setup.php --force-recovery\n";
}

echo "\nپایان.\n";
