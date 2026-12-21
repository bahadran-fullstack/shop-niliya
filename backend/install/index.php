<?php
/**
 * NILIYA SHOP — نصب‌کنندهٔ وب (FIX-069)
 * آدرس اجرا: https://DOMAIN.com/install
 * ۱) الزامات ۲) دیتابیس ۳) schema.sql ۴) دادهٔ اولیه (seed) ۵) مدیر و دامنه
 * ۶) مجوزها ۷) اجرای نهایی + سه کد بازیابی (یک‌بار نمایش) + قفل نصب
 * پس از نصب، فایل storage/installed.lock ساخته می‌شود و نصب‌کننده قفل است.
 */

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '0');

require dirname(__DIR__) . '/api/src/bootstrap.php';
require __DIR__ . '/src/lib.php';

use ShopNiliya\Config\Config;

// قفل نصب
if (is_file(\Nilipa\lockPath())) {
    $reopen = getenv('NILIYA_ALLOW_REINSTALL');
    if ($reopen === false || $reopen !== '1') {
        \Nilipa\page('نصب قفل است', '<div class="alert alert-ok"><b>✅ نیلیا شاپ قبلاً نصب شده است.</b><br>
        برای امنیت، نصب‌کننده قفل است. برای نصب مجدد، از مدیریت فایل هاست فایل <code dir="ltr">api/storage/installed.lock</code> را حذف کنید.</div>
        <p style="text-align:center"><a class="btn" href="../">فروشگاه</a> · <a class="btn" href="../admin/login">پنل مدیریت</a></p>');
        exit;
    }
}

session_name('NILIYA_INSTALL');
@session_start();
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
$data = $_SESSION['install'] ?? [];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
        \Nilipa\json(['ok' => false, 'error' => 'توکن CSRF نامعتبر است؛ صفحه را رفرش کنید.']);
    }
    $action = (string) ($_POST['action'] ?? '');
    try {
        switch ($action) {
            case 'db-test':      // ۲: تست اتصال
                $db = \Nilipa\readDbForm();
                \Nilipa\testDb($db);
                \Nilipa\json(['ok' => true, 'message' => 'اتصال به دیتابیس موفق بود ✓']);
            case 'db-save':      // ۲: ذخیره و رفتن به ساخت جداول
                $db = \Nilipa\readDbForm();
                \Nilipa\testDb($db);
                $_SESSION['install']['db'] = $db;
                \Nilipa\json(['ok' => true, 'next' => 'migrate']);
            case 'migrate':      // ۳: نوشتن .env + ساخت جداول از schema.sql
                if (empty($_SESSION['install']['db'])) \Nilipa\json(['ok' => false, 'error' => 'ابتدا اطلاعات دیتابیس را ثبت کنید.']);
                \Nilipa\writeEnv($_SESSION['install']);
                $stmts = \Nilipa\importSchema();
                $_SESSION['install']['schema'] = true;
                \Nilipa\json(['ok' => true, 'message' => 'ساختار دیتابیس ساخته شد (' . $stmts . ' دستور SQL) — شامل ۳۰ جدول، روابط و ایندکس‌ها.', 'next' => 'seed']);
            case 'seed':         // ۴: دادهٔ اولیه
                $do = !empty($_POST['do_seed']);
                $counts = $do ? \Nilipa\importSeed() : [];
                $_SESSION['install']['seed'] = $do;
                \Nilipa\json(['ok' => true, 'counts' => $counts, 'next' => 'admin']);
            case 'admin-site':   // ۵: مدیر + دامنه
                $admin = \Nilipa\readAdminForm();
                $site = \Nilipa\readSiteForm();
                \Nilipa\validateAdmin($admin);
                $_SESSION['install']['admin'] = $admin;
                $_SESSION['install']['site'] = $site;
                \Nilipa\json(['ok' => true, 'next' => 'finalize']);
            case 'finalize':     // ۷: ساخت مدیر + تنظیمات سایت + تست + قفل
                $out = \Nilipa\finalize($_SESSION['install']);
                @mkdir(\Nilipa\storageDir(), 0755, true);
                @file_put_contents(\Nilipa\lockPath(), 'installed=' . date('c') . "\nbrand=NILIYA\n");
                @session_destroy();
                \Nilipa\json(['ok' => true, 'recovery_codes' => $out['codes'], 'tests' => $out['tests']]);
        }
        \Nilipa\json(['ok' => false, 'error' => 'عملیات نامعتبر.']);
    } catch (Throwable $e) {
        \Nilipa\json(['ok' => false, 'error' => $e->getMessage()]);
    }
}

$step = isset($_GET['step']) ? max(1, min(7, (int) $_GET['step'])) : 1;
$titles = [1 => 'الزامات سرور', 2 => 'اطلاعات دیتابیس', 3 => 'ساختار دیتابیس', 4 => 'دادهٔ اولیه', 5 => 'مدیر و دامنه', 6 => 'مجوز پوشه‌ها', 7 => 'اجرا و پایان'];
\Nilipa\page('مرحله ' . $step . ' — ' . $titles[$step], \Nilipa\renderStep($step, $data, $_SESSION['csrf']));
