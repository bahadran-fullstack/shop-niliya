<?php
declare(strict_types=1);

namespace ShopNiliya\Services;

use ShopNiliya\Core\Database;
use ShopNiliya\Core\Request;
use ShopNiliya\Core\Response;
use ShopNiliya\Core\Security;

/**
 * احراز هویت مدیر — توکن Bearer + قفل ورود پس از ۳ خطا (۱۵ دقیقه، سمت سرور)
 */
final class AuthService
{
    public const MAX_FAILED_ATTEMPTS = 3;
    public const LOCK_MINUTES        = 15;
    public const SESSION_HOURS       = 24;

    /**
     * بررسی قفل ورود برای شناسه (username یا email) + IP.
     * شمارش سمت سرور انجام می‌شود و با Refresh یا مرورگر جدید دور زده نمی‌شود.
     */
    public static function isLocked(string $identifier, string $ip): ?int
    {
        $since = date('Y-m-d H:i:s', time() - self::LOCK_MINUTES * 60);

        $failed = (int) Database::scalar(
            "SELECT COUNT(*) FROM login_attempts
             WHERE is_success = 0 AND attempted_at > ?
               AND (identifier = ? OR ip = ?)",
            [$since, $identifier, $ip]
        );
        if ($failed < self::MAX_FAILED_ATTEMPTS) {
            return null;
        }
        $last = (string) Database::scalar(
            "SELECT MAX(attempted_at) FROM login_attempts
             WHERE is_success = 0 AND attempted_at > ? AND (identifier = ? OR ip = ?)",
            [$since, $identifier, $ip]
        );
        $remainSec = max(0, strtotime($last) + self::LOCK_MINUTES * 60 - time());
        return $remainSec > 0 ? $remainSec : null;
    }

    /** تعداد تلاش‌های ناموفق در پنجره قفل برای نمایش پیام به کاربر */
    public static function failedCount(string $identifier, string $ip): int
    {
        $since = date('Y-m-d H:i:s', time() - self::LOCK_MINUTES * 60);
        return (int) Database::scalar(
            "SELECT COUNT(*) FROM login_attempts
             WHERE is_success = 0 AND attempted_at > ? AND (identifier = ? OR ip = ?)",
            [$since, $identifier, $ip]
        );
    }

    /** ثبت یک تلاش ورود */
    public static function recordAttempt(string $identifier, string $ip, bool $success): void
    {
        Database::insert(
            "INSERT INTO login_attempts (identifier, ip, is_success) VALUES (?, ?, ?)",
            [mb_substr($identifier, 0, 190), $ip, $success ? 1 : 0]
        );
        // ورود موفق، تلاش‌های قبلی را پاک می‌کند
        if ($success) {
            Database::run(
                "DELETE FROM login_attempts WHERE (identifier = ? OR ip = ?) AND is_success = 0",
                [$identifier, $ip]
            );
        }
        Database::run("DELETE FROM login_attempts WHERE attempted_at < (NOW() - INTERVAL 30 DAY)");
    }

    /**
     * [فقط توسعه/نمایشی] ورود بدون رمز — فعال فقط وقتی ADMIN_AUTH_BYPASS=1 و APP_ENV != production.
     * ساختار امنیتی معمولی دست‌نخورده می‌ماند؛ این مسیر در محیط واقعی غیرفعال است.
     */
    public static function loginDevBypass(string $identifier, Request $req): array
    {
        if (\ShopNiliya\Core\Config::get('ADMIN_AUTH_BYPASS', '0') !== '1' || \ShopNiliya\Core\Config::isProduction()) {
            Response::error('بای‌پس ورود فقط در محیط توسعه مجاز است.', 403);
        }
        $identifier = mb_strtolower(trim($identifier));
        $admin = Database::one(
            "SELECT * FROM admins WHERE is_active = 1 " .
            ($identifier !== '' ? "AND (LOWER(username) = ? OR LOWER(email) = ?) " : "") .
            "ORDER BY id LIMIT 1",
            $identifier !== '' ? [$identifier, $identifier] : []
        );
        if ($admin === null) {
            Response::error('مدیری برای ورود نمایشی یافت نشد.', 404);
        }
        ActivityLogger::log((int) $admin['id'], 'auth.login_dev_bypass', 'admin', (int) $admin['id']);
        unset($admin['password_hash']);
        $admin['_dev_bypass'] = true;
        return [
            'token' => 'dev-bypass-' . Security::token(24),
            'expires_in' => self::SESSION_HOURS * 3600,
            'admin' => $admin,
        ];
    }

    /** ورود با username یا email + password → توکن Bearer */
    public static function login(string $identifier, string $password, Request $req): array
    {
        $identifier = mb_strtolower(trim($identifier));
        $admin = Database::one(
            "SELECT * FROM admins WHERE is_active = 1 AND (LOWER(username) = ? OR LOWER(email) = ?) LIMIT 1",
            [$identifier, $identifier]
        );
        if ($admin === null || !password_verify($password, $admin['password_hash'])) {
            Response::error('نام کاربری یا رمز عبور نادرست است.', 401);
        }

        // تولید توکن — مقدار خام فقط یک‌بار پاسخ داده می‌شود؛ در دیتابیس هش ذخیره می‌شود
        $token = Security::token(32);
        Database::insert(
            "INSERT INTO admin_sessions (admin_id, token_hash, ip, user_agent, expires_at)
             VALUES (?, ?, ?, ?, ?)",
            [
                (int) $admin['id'],
                Security::hash($token),
                mb_substr($req->ip, 0, 45),
                mb_substr($req->headers['user-agent'] ?? '', 0, 255),
                date('Y-m-d H:i:s', time() + self::SESSION_HOURS * 3600),
            ]
        );
        Database::run("UPDATE admins SET last_login_at = NOW() WHERE id = ?", [(int) $admin['id']]);
        ActivityLogger::log((int) $admin['id'], 'auth.login', 'admin', (int) $admin['id']);

        unset($admin['password_hash']);
        return [
            'token' => $token,
            'expires_in' => self::SESSION_HOURS * 3600,
            'admin' => $admin,
        ];
    }

    /** اعتبارسنجی توکن و نشست معتبر */
    public static function authenticate(Request $req): array
    {
        $token = $req->bearerToken();
        if ($token === null || !preg_match('/^[a-f0-9]{64}$/', $token)) {
            Response::error('برای این عملیات باید وارد پنل مدیریت شوید.', 401);
        }
        $row = Database::one(
            "SELECT s.id AS session_id, a.*
             FROM admin_sessions s JOIN admins a ON a.id = s.admin_id
             WHERE s.token_hash = ? AND s.revoked_at IS NULL AND s.expires_at > NOW() AND a.is_active = 1
             LIMIT 1",
            [Security::hash($token)]
        );
        if ($row === null) {
            Response::error('نشست شما منقضی شده است؛ دوباره وارد شوید.', 401);
        }
        // تمدید نشست (اسلایدینگ)
        Database::run(
            "UPDATE admin_sessions SET expires_at = ? WHERE id = ?",
            [date('Y-m-d H:i:s', time() + self::SESSION_HOURS * 3600), (int) $row['session_id']]
        );
        unset($row['password_hash'], $row['session_id']);
        return $row;
    }

    /** خروج امن — ابطال توکن جاری */
    public static function logout(Request $req): void
    {
        $token = $req->bearerToken();
        if ($token !== null) {
            Database::run(
                "UPDATE admin_sessions SET revoked_at = NOW() WHERE token_hash = ? AND revoked_at IS NULL",
                [Security::hash($token)]
            );
        }
    }

    /** ابطال همه نشست‌های مدیر (پس از تغییر رمز) */
    public static function revokeAllForAdmin(int $adminId): void
    {
        Database::run(
            "UPDATE admin_sessions SET revoked_at = NOW() WHERE admin_id = ? AND revoked_at IS NULL",
            [$adminId]
        );
    }
}
