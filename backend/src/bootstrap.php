<?php
/**
 * Shop Niliya — Backend Bootstrap
 * PHP 8.2+ | سازگار با هاست اشتراکی نت‌افراز (بدون نیاز به Composer)
 */

declare(strict_types=1);

// --- محیط و خطاها ---
ini_set('display_errors', '0');
error_reporting(E_ALL);

// Load only classes belonging to this project; avoids stale hand-maintained require lists.
spl_autoload_register(static function (string $class): void {
    $prefix = 'ShopNiliya\\';
    if (!str_starts_with($class, $prefix)) return;
    $relative = substr($class, strlen($prefix));
    if (!preg_match('/^[A-Za-z0-9_\\\\]+$/', $relative)) return;
    $file = __DIR__ . '/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($file)) require $file;
});
