# NILIYA SHOP — پیکربندی نمونه (FIX-069)
# این فایل را به config/config.php کپی کنید و مقادیر واقعی بدهید.
# روی هاست: بهتر است نصب‌کننده (/install) این فایل را بسازد — دستی هم می‌شود.
# توصیهٔ امنیتی: فایل .env را در ریشهٔ public_html با مقادیر ENV هم می‌توانید بسازید؛
# اولویت: متغیر محیطی > .env > این فایل.
return [
    'db' => [
        'driver' => 'mysql',          // فقط mysql (روی هاست) — sqlite فقط برای تست محلی
        'host'   => 'localhost',
        'port'   => 3306,
        'name'   => 'USERNAME_niliya', // نام دیتابیس در DirectAdmin
        'user'   => 'USERNAME_niliya', // کاربر MySQL
        'pass'   => 'CHANGE-ME',       // رمز دیتابیس — هرگز commit/public نکنید
        'prefix' => '',                // مثلاً 'niliya_' اگر چند نصب در یک دیتابیس دارید
    ],
    'app' => [
        'url'  => '',                  // خالی = تشخیص خودکار؛ پس از تعیین دامنه: https://DOMAIN.com
        'env'  => 'production',
        'key'  => 'RANDOM-32-HEX-CHARS', // کلید pepper امنیتی — توسط نصب‌کننده ساخته می‌شود
        'installed' => true,
    ],
    'auth' => [
        // 'password' = عملیاتی (پیش‌فرض) | 'dev' = ورود بدون رمز (فقط توسعه!)
        // روی نسخهٔ عمومی/عملیاتی مشتری هرگز 'dev' قرار ندهید.
        'mode' => 'password',
    ],
    'ai' => ['base' => '', 'key' => '', 'model' => 'gpt-4o-mini'],
    'deploy' => [
        // توکن endpointهای انتشار (update.py) — توسط نصب‌کننده ساخته می‌شود
        'token' => '',
    ],
];
