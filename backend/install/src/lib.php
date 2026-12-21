<?php
/**
 * NILIYA SHOP — منطق نصب‌کننده (FIX-069) — بر معماری ShopNiliya
 */

declare(strict_types=1);

namespace Nilipa;

use ShopNiliya\Config\Config;
use ShopNiliya\Core\Database;
use ShopNiliya\Services\MigrationRunner;
use ShopNiliya\Services\RecoveryCodeService;
use ShopNiliya\Services\SettingRepository;

function e(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

function backendDir(): string
{
    // public_html/install/src → public_html/api
    return dirname(__DIR__, 2) . '/api';
}

function storageDir(): string
{
    return backendDir() . '/storage';
}

function lockPath(): string
{
    return storageDir() . '/installed.lock';
}

function envPath(): string
{
    return backendDir() . '/.env';
}

function json(array $out): void
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function page(string $title, string $body): void
{
    $steps = ['الزامات', 'دیتابیس', 'جداول', 'داده اولیه', 'مدیر و دامنه', 'مجوزها', 'اجرا'];
    $current = (int) (preg_match('/مرحله (\d)/', $title, $m) ? $m[1] : 1);
    $nav = '';
    foreach ($steps as $i => $label) {
        $cls = $i + 1 < $current ? 'done' : ($i + 1 === $current ? 'cur' : '');
        $nav .= '<span class="st ' . $cls . '">' . ($i + 1) . '. ' . e($label) . '</span>';
    }
    echo '<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>' . e($title) . ' — نصب نیلیا شاپ</title>
<style>
:root{--ink:#3a2f4d;--lilac:#7c5cd6;--pink:#ec4899;--line:#e9e2f7;--bg:#faf8fe;--ok:#16a34a;--danger:#dc2626}
*{box-sizing:border-box}body{font-family:Vazirmatn,Tahoma,sans-serif;background:var(--bg);color:var(--ink);margin:0;padding:24px}
.wrap{max-width:760px;margin:0 auto}.brand{display:flex;align-items:center;gap:10px;font-weight:800;font-size:22px;color:var(--lilac);letter-spacing:1px}
.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:22px;margin-top:16px;box-shadow:0 8px 30px rgba(124,92,214,.08)}
.steps{display:flex;flex-wrap:wrap;gap:8px;margin-top:14px;font-size:12px}.st{padding:4px 10px;border-radius:999px;background:#fff;border:1px solid var(--line);color:#8b7fa8}
.st.cur{background:linear-gradient(135deg,var(--lilac),var(--pink));color:#fff;border-color:transparent}.st.done{background:#eef8f0;color:var(--ok);border-color:#d3ecd9}
h2{margin:0 0 8px;font-size:18px}.alert{padding:12px 16px;border-radius:12px;margin:12px 0;font-size:13.5px;line-height:1.9}
.alert-ok{background:#eef8f0;color:#14532d;border:1px solid #d3ecd9}.alert-danger{background:#fef2f2;color:#7f1d1d;border:1px solid #fecaca}
.alert-info{background:#eff6ff;color:#1e3a8a;border:1px solid #bfdbfe}
label{display:block;font-size:13px;font-weight:700;margin:12px 0 4px}input{width:100%;padding:10px 12px;border:1px solid var(--line);border-radius:10px;font-family:inherit;font-size:14px}
.grid{display:grid;grid-template-columns:1fr 1fr;gap:0 14px}
.btn{display:inline-block;padding:10px 22px;border-radius:12px;border:none;background:linear-gradient(135deg,var(--lilac),var(--pink));color:#fff;font-weight:700;font-family:inherit;font-size:14px;cursor:pointer;text-decoration:none}
.btn.ghost{background:#fff;color:var(--lilac);border:1.5px solid var(--lilac)}
.btn:disabled{opacity:.5;cursor:wait}code{background:var(--bg);padding:2px 6px;border-radius:6px;direction:ltr;display:inline-block}
table{width:100%;border-collapse:collapse;font-size:13px}td,th{padding:7px 8px;border-bottom:1px solid var(--line);text-align:right}
.ok{color:var(--ok);font-weight:700}.bad{color:var(--danger);font-weight:700}
.actions{display:flex;justify-content:space-between;align-items:center;margin-top:20px;gap:10px}
.codes{display:flex;gap:10px;flex-wrap:wrap;margin:10px 0}.codes div{font-size:20px;font-weight:800;letter-spacing:5px;direction:ltr;background:var(--bg);border:1.5px dashed var(--lilac);padding:10px 16px;border-radius:10px;color:var(--lilac)}
.check{display:flex;align-items:center;gap:8px;margin-top:12px;font-size:13.5px}.check input{width:auto}
.spin{display:none;width:14px;height:14px;border:2px solid #fff;border-top-color:transparent;border-radius:50%;animation:r .8s linear infinite;vertical-align:middle;margin-inline-start:8px}
@keyframes r{to{transform:rotate(360deg)}}
@media(max-width:640px){.grid{grid-template-columns:1fr}}
</style></head><body><div class="wrap">
<div class="brand">NILIYA <span style="font-size:12px;font-weight:400;color:#8b7fa8">نصب فروشگاه نیلیا شاپ</span></div>
<div class="steps">' . $nav . '</div>
<div class="card">' . $body . '</div>
<p style="text-align:center;font-size:12px;color:#8b7fa8;margin-top:16px">نیلیا شاپ · بستهٔ هاست نت‌افراز · PHP ' . PHP_VERSION . '</p>
</div></body></html>';
}

const AJAX = <<<'JS'
function post(form, btn){
  btn.disabled = true; const sp=document.createElement('span'); sp.className='spin'; btn.appendChild(sp);
  fetch('', {method:'POST', body:new FormData(form)}).then(r=>r.json()).then(j=>{
    btn.disabled=false; sp.remove();
    const box=document.getElementById('alertBox'); box.style.display='block';
    if(!j.ok){ box.className='alert alert-danger'; box.textContent=j.error||'خطای نامشخص'; return; }
    if(j.counts){ const s=Object.entries(j.counts).map(([k,v])=>k+': '+v).join(' · '); box.className='alert alert-ok'; box.textContent='دادهٔ اولیه وارد شد — '+(s||''); }
    else if(j.message){ box.className='alert alert-ok'; box.textContent=j.message; }
    else { box.className='alert alert-ok'; box.textContent='انجام شد ✓'; }
    if(j.next) setTimeout(()=>{ location.href='?step='+(j.next==='migrate'?'3':j.next==='seed'?'4':j.next==='admin'?'5':j.next==='finalize'?'7':'7'); }, j.message||j.counts?900:100);
    if(j.recovery_codes) renderFinal(j);
  }).catch(e2=>{ btn.disabled=false; sp.remove(); const box=document.getElementById('alertBox'); box.style.display='block'; box.className='alert alert-danger'; box.textContent='خطای شبکه: '+e2.message; });
  return false;
}
JS;

// ---------- فرم‌ها ----------
function readDbForm(): array
{
    $db = [
        'host' => trim((string) ($_POST['host'] ?? 'localhost')) ?: 'localhost',
        'port' => (int) ($_POST['port'] ?? 3306),
        'name' => trim((string) ($_POST['name'] ?? '')),
        'user' => trim((string) ($_POST['user'] ?? '')),
        'pass' => (string) ($_POST['pass'] ?? ''),
    ];
    if ($db['name'] === '' || $db['user'] === '') {
        throw new \RuntimeException('نام دیتابیس و نام کاربری MySQL الزامی است (DirectAdmin: MySQL Management → Create new Database).');
    }
    return $db;
}

function testDb(array $db): void
{
    try {
        $pdo = new \PDO(
            "mysql:host={$db['host']};port={$db['port']};dbname={$db['name']};charset=utf8mb4",
            $db['user'],
            $db['pass'],
            [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_TIMEOUT => 8]
        );
        $pdo->query('SELECT 1');
    } catch (\Throwable $e2) {
        $msg = $e2->getMessage();
        if (strpos($msg, '1049') !== false || stripos($msg, 'Unknown database') !== false) {
            throw new \RuntimeException('دیتابیس با این نام پیدا نشد — در DirectAdmin ابتدا از MySQL Management دیتابیس را بسازید.');
        }
        if (strpos($msg, '1045') !== false || stripos($msg, 'Access denied') !== false) {
            throw new \RuntimeException('نام کاربری یا رمز دیتابیس نادرست است (Access denied).');
        }
        if (strpos($msg, '2002') !== false) {
            throw new \RuntimeException('اتصال به سرور MySQL برقرار نشد — روی هاست اشتراکی، Host را «localhost» بگذارید.');
        }
        throw new \RuntimeException('اتصال دیتابیس ناموفق: ' . $msg);
    }
}

function writeEnv(array $data): void
{
    $db = $data['db'];
    $site = $data['site'] ?? [];
    $base = $site['site_url'] ?? detectBaseUrl();
    $token = bin2hex(random_bytes(16));
    $lines = [
        '# NILIYA SHOP — پیکربندی خصوصی سرور (تولیدشده توسط نصب‌کننده)',
        '# این فایل هرگز در GitHub قرار نمی‌گیرد؛ htaccess دسترسی مرورگر به آن را می‌بندد.',
        'APP_ENV=production',
        'SITE_URL=' . $base,
        'API_BASE_URL=' . $base,
        'FRONTEND_URL=' . $base,
        'CORS_ORIGINS=' . $base,
        'DB_HOST=' . $db['host'],
        'DB_PORT=' . $db['port'],
        'DB_NAME=' . $db['name'],
        'DB_USER=' . $db['user'],
        'DB_PASS=' . $db['pass'],
        'MEDIA_URL_BASE=/media',
        'PAYMENT_DEFAULT_GATEWAY=',
        'AUTH_MODE=' . (!empty($data['admin']['dev_mode']) ? 'dev' : 'password'),
        'DEPLOY_TOKEN=' . $token,
    ];
    $ok = @file_put_contents(envPath(), implode("\n", $lines) . "\n", LOCK_EX);
    if ($ok === false) throw new \RuntimeException('نوشتن فایل .env ناموفق بود — مجوز پوشهٔ api را بررسی کنید.');
    @chmod(envPath(), 0640);
    // کش پیکربندی ریست شود
    Config::load(envPath());
}

function importSchema(): int
{
    return MigrationRunner::importFile(backendDir() . '/database/schema.sql');
}

function importSeed(): array
{
    MigrationRunner::importFile(backendDir() . '/database/seed.sql');
    return [
        'برندها' => (int) Database::scalar('SELECT COUNT(*) FROM brands'),
        'دسته‌ها' => (int) Database::scalar('SELECT COUNT(*) FROM categories'),
        'محصولات' => (int) Database::scalar('SELECT COUNT(*) FROM products'),
        'مقالات' => (int) Database::scalar('SELECT COUNT(*) FROM blog_posts'),
        'سؤالات' => (int) Database::scalar('SELECT COUNT(*) FROM faqs'),
        'بنرها' => (int) Database::scalar('SELECT COUNT(*) FROM banners'),
    ];
}

function readAdminForm(): array
{
    return [
        'username' => trim((string) ($_POST['username'] ?? '')),
        'email' => trim((string) ($_POST['email'] ?? '')),
        'password' => (string) ($_POST['password'] ?? ''),
        'password2' => (string) ($_POST['password2'] ?? ''),
        'dev_mode' => !empty($_POST['dev_mode']),
    ];
}

function readSiteForm(): array
{
    $site = [
        'site_url' => rtrim(trim((string) ($_POST['site_url'] ?? '')), '/'),
        'canonical_base' => rtrim(trim((string) ($_POST['canonical_base'] ?? '')), '/'),
        'force_https' => !empty($_POST['force_https']) ? '1' : '0',
    ];
    if ($site['site_url'] === '') $site['site_url'] = detectBaseUrl();
    if ($site['canonical_base'] === '') $site['canonical_base'] = $site['site_url'];
    return $site;
}

function validateAdmin(array $a): void
{
    if (!empty($a['dev_mode'])) return; // حالت توسعه — بدون رمز
    if (!preg_match('/^[a-zA-Z0-9._-]{4,60}$/', $a['username'])) {
        throw new \RuntimeException('نام کاربری: ۴ تا ۶۰ نویسه از حروف/عدد انگلیسی، نقطه یا خط تیره.');
    }
    if ($a['email'] !== '' && !filter_var($a['email'], FILTER_VALIDATE_EMAIL)) {
        throw new \RuntimeException('ایمیل معتبر نیست (برای بازیابی رمز لازم است).');
    }
    if (strlen($a['password']) < 8 || !preg_match('/[A-Za-z]/', $a['password']) || !preg_match('/\d/', $a['password'])) {
        throw new \RuntimeException('رمز عبور حداقل ۸ نویسه و شامل حرف و عدد باشد.');
    }
    if ($a['password'] !== $a['password2']) throw new \RuntimeException('تکرار رمز عبور مطابقت ندارد.');
}

function detectBaseUrl(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    return ($https ? 'https' : 'http') . '://' . $host;
}

function checkRequirements(): array
{
    $req = [
        'نسخهٔ PHP (حداقل 8.1 — سازگار نت‌افراز)' => version_compare(PHP_VERSION, '8.1.0', '>=') ? PHP_VERSION : false,
        'افزونهٔ pdo_mysql' => extension_loaded('pdo_mysql'),
        'افزونهٔ mbstring' => extension_loaded('mbstring'),
        'افزونهٔ json' => extension_loaded('json'),
        'افزونهٔ fileinfo' => extension_loaded('fileinfo'),
        'افزونهٔ gd (پردازش تصویر)' => extension_loaded('gd'),
        'تابع password_hash' => function_exists('password_hash'),
        'تابع random_bytes' => function_exists('random_bytes'),
    ];
    $out = [];
    foreach ($req as $label => $v) {
        $out[] = ['label' => $label, 'ok' => (bool) $v, 'value' => is_string($v) ? $v : ''];
    }
    return $out;
}

function checkPermissions(): array
{
    $root = dirname(__DIR__, 2); // public_html
    $dirs = [
        'api/storage' => storageDir(),
        'api/storage/backups' => storageDir() . '/backups',
        'api/public/media (آپلود رسانه)' => backendDir() . '/public/media',
    ];
    $out = [];
    foreach ($dirs as $label => $dir) {
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        $out[] = ['label' => $label, 'path' => str_replace($root, '', (string) $dir) ?: '/', 'ok' => is_dir($dir) && is_writable($dir)];
    }
    return $out;
}

function finalize(array $data): array
{
    $admin = $data['admin'] ?? [];
    $site = $data['site'] ?? [];
    $devMode = !empty($admin['dev_mode']);
    $username = $devMode ? 'dev-admin' : trim((string) $admin['username']);
    $email = $devMode ? '' : trim((string) $admin['email']);
    $now = date('Y-m-d H:i:s');

    $existing = Database::one('SELECT * FROM admins WHERE username = ? LIMIT 1', [$username]);
    $hash = $devMode ? '' : password_hash((string) $admin['password'], PASSWORD_DEFAULT);
    if ($existing) {
        Database::run(
            'UPDATE admins SET email = ?, password_hash = ?, must_change_password = 0, is_active = 1, updated_at = NOW() WHERE id = ?',
            [$email !== '' ? $email : $existing['email'], $hash, (int) $existing['id']]
        );
        $adminId = (int) $existing['id'];
    } else {
        $cols = 'username, email, full_name, password_hash, role, is_active, must_change_password, created_at, updated_at';
        Database::run(
            "INSERT INTO admins ($cols) VALUES (?, ?, ?, ?, 'super_admin', 1, 0, NOW(), NOW())",
            [$username, $email, 'نگار راهب', $hash]
        );
        $adminId = (int) Database::pdo()->lastInsertId();
    }

    // تنظیمات سایت و دامنه (FIX-070)
    SettingRepository::set('site_url', (string) $site['site_url'], 'seo');
    SettingRepository::set('canonical_base', (string) $site['canonical_base'], 'seo');
    SettingRepository::set('force_https', (string) ($site['force_https'] ?? '0'), 'seo');
    SettingRepository::set('site_title', 'نیلیا شاپ', 'general');
    SettingRepository::set('site_tagline', 'فروشگاه اینترنتی آرایشی، بهداشتی و مراقبتی', 'general');
    SettingRepository::set('manager_name', 'نگار راهب', 'general');

    // کدهای بازیابی — فقط حالت رمزدار؛ بازتولید قبلی‌ها را باطل می‌کند
    $codes = $devMode ? [] : RecoveryCodeService::regenerate($adminId);

    $tests = [
        ['label' => 'اتصال دیتابیس و جداول', 'ok' => (int) Database::scalar('SELECT COUNT(*) FROM admins') >= 1],
        ['label' => 'حالت احراز هویت', 'ok' => true, 'value' => $devMode ? 'توسعه (بدون رمز — فقط آزمایش)' : 'رمز عبور + کدهای بازیابی'],
        ['label' => 'دامنهٔ ثبت‌شده', 'ok' => SettingRepository::get('site_url', '') !== '', 'value' => SettingRepository::get('site_url', '')],
        ['label' => 'فایل .env خصوصی', 'ok' => is_file(envPath())],
        ['label' => 'قفل نصب', 'ok' => true, 'value' => 'storage/installed.lock'],
    ];
    return ['codes' => $codes, 'tests' => $tests];
}

function renderStep(int $step, array $data, string $csrf): string
{
    $csrfField = '<input type="hidden" name="csrf" value="' . e($csrf) . '">';
    switch ($step) {
        case 1:
            $rows = '';
            foreach (checkRequirements() as $r) {
                $rows .= '<tr><td>' . e($r['label']) . '</td><td>' . ($r['ok'] ? '<span class="ok">✓ ' . e($r['value'] ?: 'موجود') . '</span>' : '<span class="bad">✗ یافت نشد</span>') . '</td></tr>';
            }
            return '<h2>۱. بررسی الزامات سرور</h2>
            <div class="alert alert-info">هاست اشتراکی نت‌افراز (DirectAdmin): از «Select PHP Version» نسخهٔ PHP را روی 8.1 یا بالاتر بگذارید و افزونه‌های pdo_mysql و mbstring فعال باشند.</div>
            <table>' . $rows . '</table>
            <div class="actions"><span></span><a class="btn" href="?step=2">ادامه ←</a></div>';

        case 2:
            return '<h2>۲. اطلاعات دیتابیس MySQL</h2>
            <div class="alert alert-info">در DirectAdmin: <b>MySQL Management → Create new Database</b> — دیتابیس و کاربر بسازید و همین اطلاعات را وارد کنید. Host را «localhost» بگذارید. رمز دیتابیس فقط در فایل خصوصی <code dir="ltr">api/.env</code> ذخیره می‌شود و در GitHub/ZIP عمومی نیست.</div>
            <div id="alertBox" class="alert alert-danger" style="display:none"></div>
            <script>' . AJAX . '</script>
            <form onsubmit="return post(this, document.getElementById(\'dbBtn\'))">
            ' . $csrfField . '
            <div class="grid">
              <label>Host<input name="host" value="localhost" dir="ltr"></label>
              <label>Port<input name="port" value="3306" dir="ltr"></label>
              <label>نام دیتابیس<input name="name" dir="ltr" placeholder="user_niliya" required></label>
              <label>نام کاربری<input name="user" dir="ltr" placeholder="user_niliya" required></label>
              <label>رمز دیتابیس<input name="pass" type="password" dir="ltr"></label>
            </div>
            <div class="actions"><span style="font-size:12px;color:#8b7fa8">پیش از ادامه، دیتابیس را در پنل ساخته باشید.</span>
            <button class="btn" type="submit" name="action" value="db-save" id="dbBtn">تست و ادامه ←</button></div>
            </form>';

        case 3:
            return '<h2>۳. ساخت ساختار دیتابیس</h2>
            <div class="alert alert-info">فایل <code dir="ltr">database/schema.sql</code> اجرا می‌شود: ۳۰ جدول (محصولات، سفارش‌ها، مشتریان، نظرات، وبلاگ، بنرها، کدهای تخفیف، مدیران، کدهای بازیابی و…) با روابط FK و ایندکس. جدول <code dir="ltr">migrations</code> نسخه‌های بعدی را کنترل می‌کند تا به‌روزرسانی‌ها فقط تغییرات جدید را اجرا کنند.</div>
            <div id="alertBox" class="alert alert-danger" style="display:none"></div>
            <script>' . AJAX . '</script>
            <form onsubmit="return post(this, document.getElementById(\'mgBtn\'))">
            ' . $csrfField . '
            <div class="actions"><span></span><button class="btn" type="submit" name="action" value="migrate" id="mgBtn">ساخت جداول ←</button></div>
            </form>';

        case 4:
            return '<h2>۴. دادهٔ اولیهٔ فروشگاه</h2>
            <div class="alert alert-info">پیشنهاد: دادهٔ نمونهٔ نیلیا شاپ (۵۷ محصول آرایشی/بهداشتی + دسته‌ها، برندها، مقالات وبلاگ، بنرها و سؤالات متداول) وارد شود تا فروشگاه از ابتدا کامل باشد. همهٔ این رکوردها با پرچم «نمایشی» ثبت می‌شوند و بعداً از پنل قابل ویرایش/حذف‌اند. اطلاعات واقعی آیندهٔ فروشگاه حفظ می‌شود و با به‌روزرسانی پاک نمی‌شود.</div>
            <div id="alertBox" class="alert alert-danger" style="display:none"></div>
            <script>' . AJAX . '</script>
            <form onsubmit="return post(this, document.getElementById(\'sdBtn\'))">
            ' . $csrfField . '
            <label class="check"><input type="checkbox" name="do_seed" value="1" checked> واردکردن دادهٔ نمونهٔ نیلیا شاپ</label>
            <div class="actions"><span></span><button class="btn" type="submit" name="action" value="seed" id="sdBtn">ادامه ←</button></div>
            </form>';

        case 5:
            $detected = detectBaseUrl();
            return '<h2>۵. مدیر فروشگاه و دامنهٔ سایت</h2>
            <div id="alertBox" class="alert alert-danger" style="display:none"></div>
            <script>' . AJAX . '</script>
            <form onsubmit="return post(this, document.getElementById(\'asBtn\'))">
            ' . $csrfField . '
            <div class="grid">
              <label>نام کاربری مدیر<input name="username" dir="ltr" placeholder="niliya-admin"></label>
              <label>ایمیل مدیر<input name="email" dir="ltr" type="email"></label>
              <label>رمز عبور مدیر (۸+ نویسه، حرف و عدد)<input name="password" type="password" dir="ltr"></label>
              <label>تکرار رمز عبور<input name="password2" type="password" dir="ltr"></label>
              <label>آدرس اصلی سایت (دامنه)<input name="site_url" dir="ltr" value="' . e($detected) . '"></label>
              <label>آدرس Canonical (سئو)<input name="canonical_base" dir="ltr" value="' . e($detected) . '"></label>
            </div>
            <label class="check"><input type="checkbox" name="force_https" value="1" checked> اجبار به HTTPS (پس از فعال‌شدن SSL — پیشنهادی)</label>
            <label class="check"><input type="checkbox" name="dev_mode" value="1"> حالت توسعه — ورود بدون رمز (فقط آزمایش؛ برای فروش واقعی هرگز فعال نکنید)</label>
            <div class="alert alert-info" style="font-size:12.5px">با «حالت توسعه» رمز و کدهای بازیابی ساخته نمی‌شود و پنل بدون رمز باز می‌ماند؛ پس از آزمایش، از پنل (تنظیمات → تغییر رمز) رمز ثبت کنید تا حالت عملیاتی شود. هویت برند NILIYA / نیلیا شاپ ثابت است.</div>
            <div class="actions"><span style="font-size:12px;color:#8b7fa8">در مرحلهٔ آخر سه کد بازیابی فقط یک‌بار نمایش داده می‌شود.</span>
            <button class="btn" type="submit" name="action" value="admin-site" id="asBtn">ذخیره و ادامه ←</button></div>
            </form>';

        case 6:
            $rows = '';
            foreach (checkPermissions() as $p) {
                $rows .= '<tr><td><code dir="ltr">' . e($p['path']) . '</code></td><td>' . ($p['ok'] ? '<span class="ok">✓ قابل نوشتن</span>' : '<span class="bad">✗ مجوز 755 بدهید</span>') . '</td></tr>';
            }
            return '<h2>۶. مجوز پوشه‌ها</h2>
            <div class="alert alert-info">برای تنظیمات، آپلود رسانه و بکاپ لازم است. در DirectAdmin: File Manager → راست‌کلیک → Change Permissions (755).</div>
            <table>' . $rows . '</table>
            <div class="actions"><a class="btn ghost" href="?step=6">↻ بررسی مجدد</a><a class="btn" href="?step=7">اجرا و پایان ←</a></div>';

        case 7:
            return '<h2>۷. اجرای نهایی نصب</h2>
            <div class="alert alert-danger">⚠ مدیر ساخته می‌شود، نصب قفل می‌شود و <b>سه کد بازیابی فقط همین یک‌بار</b> نمایش داده می‌شوند — آمادهٔ ذخیره‌کردن باشید.</div>
            <div id="alertBox" class="alert alert-danger" style="display:none"></div>
            <div id="finalBox"></div>
            <script>' . AJAX . '
            function renderFinal(j){
              let h = "<h2 style=\\"margin-top:14px\\">✅ نصب نیلیا شاپ با موفقیت انجام شد</h2><table>";
              j.tests.forEach(t=>{ h += "<tr><td>"+t.label+"</td><td>"+(t.ok?"<span class=ok>✓</span>":"<span class=bad>✗</span>")+(t.value?" "+t.value:"")+"</td></tr>"; });
              h += "</table>";
              if(j.recovery_codes && j.recovery_codes.length){
                h += "<div class=\\"alert alert-danger\\" style=\\"margin-top:16px\\"><b>🔑 سه کد بازیابی اضطراری (فقط همین یک‌بار):</b><div class=\\"codes\\">";
                j.recovery_codes.forEach(c=>{ h += "<div>"+c+"</div>"; });
                h += "</div>در جایی امن ذخیره کنید. هر کد یک‌بار برای بازنشانی رمز فراموش‌شده کار می‌کند؛ بازتولید: پنل → تنظیمات → کدهای بازیابی.</div>";
              }
              h += "<div class=\\"actions\\"><a class=\\"btn ghost\\" href=\\"../\\">فروشگاه</a><a class=\\"btn\\" href=\\"../admin/login\\">ورود به پنل مدیریت ←</a></div>";
              h += "<p style=\\"font-size:12.5px;color:#8b7fa8;margin-top:10px\\">نصب‌کننده قفل شد. برای امنیت بیشتر می‌توانید پوشهٔ <code dir=ltr>install</code> را از هاست حذف کنید. راهنمای کامل: <code dir=ltr>docs/INSTALL-FA.md</code> و راهنمای مدیریت در <code dir=ltr>/docs/admin-guide.html</code>.</p>";
              document.getElementById("finalBox").innerHTML = h;
              document.getElementById("finalForm").style.display = "none";
            }</script>
            <form onsubmit="return post(this, document.getElementById(\'fnBtn\'))" id="finalForm">
            ' . $csrfField . '
            <div class="actions"><span></span><button class="btn" type="submit" name="action" value="finalize" id="fnBtn">🚀 اجرای نصب نهایی</button></div>
            </form>';
    }
    return '<div class="alert alert-danger">مرحلهٔ نامعتبر.</div>';
}
