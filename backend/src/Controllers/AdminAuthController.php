<?php
declare(strict_types=1);

namespace ShopNiliya\Controllers;

use ShopNiliya\Core\Request;
use ShopNiliya\Core\Response;
use ShopNiliya\Core\RateLimiter;
use ShopNiliya\Core\Validator;
use ShopNiliya\Services\AuthService;
use ShopNiliya\Services\RecoveryCodeService;

/**
 * احراز هویت پنل مدیریت:
 *  - ورود با نام کاربری یا ایمیل + رمز (قفل ۱۵ دقیقه‌ای پس از ۳ خطا — سمت سرور)
 *  - بازیابی اضطراری با کدهای ۷رقمی (تک‌مصرف، هش‌شده) و تعیین رمز جدید
 *  - بازتولید کدهای بازیابی (باطل‌کردن کدهای قبلی)
 */
final class AdminAuthController
{
    private const LOCK_WINDOW_SEC = 600; // پنجره محدودیت نرخ درخواست‌های ورود

    public static function login(Request $req, array $params): void
    {
        $identifier = mb_strtolower(trim((string) $req->input('identifier', $req->input('username', ''))));
        $password   = (string) $req->input('password', '');

        // [موقت - حالت توسعه/نمایشی] ورود بدون رمز با ADMIN_AUTH_BYPASS=1 و خارج از production
        if (\ShopNiliya\Core\Config::get('ADMIN_AUTH_BYPASS', '0') === '1' && !\ShopNiliya\Core\Config::isProduction()) {
            Response::ok(['data' => AuthService::loginDevBypass($identifier, $req)]);
        }

        $v = Validator::make(['identifier' => $identifier, 'password' => $password])
            ->required('identifier', 'نام کاربری یا ایمیل')
            ->required('password', 'رمز عبور');
        if ($v->fails()) $v->fail();

        // قفل ورود — شمارش کامل سمت سرور و در دیتابیس
        $remainSec = AuthService::isLocked($identifier, $req->ip);
        if ($remainSec !== null) {
            $min = (int) ceil($remainSec / 60);
            Response::error(
                "به دلیل ۳ ورود ناموفق، این حساب برای {$min} دقیقه قفل شده است. پس از پایان زمان، دوباره تلاش کنید.",
                423,
                ['locked_seconds' => $remainSec]
            );
        }

        RateLimiter::throttle('admin-login', $identifier . '|' . $req->ip, 8, self::LOCK_WINDOW_SEC);

        $ok = false;
        // اگر مدیر موجود بود و رمز درست بود، ورود موفق
        $admin = \ShopNiliya\Core\Database::one(
            "SELECT id FROM admins WHERE is_active = 1 AND (LOWER(username) = ? OR LOWER(email) = ?) LIMIT 1",
            [$identifier, $identifier]
        );
        if ($admin !== null) {
            $row = \ShopNiliya\Core\Database::one("SELECT password_hash FROM admins WHERE id = ?", [$admin['id']]);
            $ok = password_verify($password, $row['password_hash']);
        }
        AuthService::recordAttempt($identifier, $req->ip, $ok);

        if (!$ok) {
            $remainSec = AuthService::isLocked($identifier, $req->ip);
            if ($remainSec !== null) {
                $min = (int) ceil($remainSec / 60);
                Response::error("رمز عبور ۳ بار اشتباه وارد شد؛ حساب برای {$min} دقیقه قفل است.", 423, ['locked_seconds' => $remainSec]);
            }
            $left = AuthService::MAX_FAILED_ATTEMPTS - AuthService::failedCount($identifier, $req->ip);
            Response::error(
                'نام کاربری یا رمز عبور نادرست است.' . ($left > 0 && $left <= 3 ? " {$left} تلاش باقی مانده است." : ''),
                401
            );
        }

        Response::ok(['data' => AuthService::login($identifier, $password, $req)]);
    }

    public static function logout(Request $req, array $params): void
    {
        AuthService::logout($req);
        Response::ok(['message' => 'خروج انجام شد.']);
    }

    public static function me(Request $req, array $params): void
    {
        $admin = AuthService::authenticate($req);
        Response::ok(['data' => [
            'id' => (int) $admin['id'],
            'username' => $admin['username'],
            'email' => $admin['email'],
            'full_name' => $admin['full_name'],
            'role' => $admin['role'],
        ]]);
    }

    /**
     * گام ۱ بازیابی: بررسی کد ۷رقمی → توکن تعیین رمز جدید (۱۰ دقیقه)
     * POST {identifier, code}
     */
    public static function verifyRecovery(Request $req, array $params): void
    {
        $identifier = mb_strtolower(trim((string) $req->input('identifier', '')));
        $code = trim((string) $req->input('code', ''));

        $v = Validator::make(['identifier' => $identifier, 'code' => $code])
            ->required('identifier', 'نام کاربری یا ایمیل')
            ->required('code', 'کد بازیابی');
        if ($v->fails()) $v->fail();
        if (!preg_match('/^\d{7}$/', $code)) {
            Response::error('کد بازیابی باید دقیقاً ۷ رقم باشد.');
        }

        RateLimiter::throttle('recovery-verify', $identifier . '|' . $req->ip, RecoveryCodeService::VERIFY_RATE_PER_10MIN, self::LOCK_WINDOW_SEC);

        $resetToken = RecoveryCodeService::verify($identifier, $code, $req->ip);
        Response::ok(['data' => ['reset_token' => $resetToken, 'expires_in' => 600]]);
    }

    /** گام ۲ بازیابی: تعیین رمز جدید با توکن — POST {reset_token, new_password} */
    public static function resetPassword(Request $req, array $params): void
    {
        $token = (string) $req->input('reset_token', '');
        $new   = (string) $req->input('new_password', '');

        $v = Validator::make(['reset_token' => $token, 'new_password' => $new])
            ->required('reset_token', 'توکن بازیابی')
            ->required('new_password', 'رمز عبور جدید')->passwordStrength('new_password', 'رمز عبور جدید');
        if ($v->fails()) $v->fail();

        RateLimiter::throttle('recovery-reset', $req->ip, 10, self::LOCK_WINDOW_SEC);
        RecoveryCodeService::resetPasswordWithToken($token, $new);
        Response::ok(['message' => 'رمز عبور با موفقیت تغییر کرد. اکنون می‌توانید وارد شوید.']);
    }

    /** بازتولید کدهای بازیابی (نیازمند نشست معتبر) — کدهای قبلی باطل می‌شوند */
    public static function regenerateCodes(Request $req, array $params): void
    {
        $admin = AuthService::authenticate($req);
        RateLimiter::throttle('recovery-regen', (string) $admin['id'], RecoveryCodeService::REGEN_RATE_PER_10MIN, self::LOCK_WINDOW_SEC);

        $codes = RecoveryCodeService::regenerate((int) $admin['id']);
        \ShopNiliya\Services\ActivityLogger::log((int) $admin['id'], 'auth.recovery_codes_regenerated');
        // کدها فقط یک‌بار در این پاسخ برمی‌گردند و هرگز لاگ نمی‌شوند
        Response::ok(['data' => ['codes' => $codes, 'remaining' => count($codes)]]);
    }

    public static function remainingCodes(Request $req, array $params): void
    {
        $admin = AuthService::authenticate($req);
        Response::ok(['data' => ['remaining' => RecoveryCodeService::remainingCount((int) $admin['id'])]]);
    }
}
