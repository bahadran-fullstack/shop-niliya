<?php
declare(strict_types=1);

namespace ShopNiliya\Services;

use ShopNiliya\Core\Database;
use ShopNiliya\Core\Response;
use ShopNiliya\Core\Security;

/**
 * کدهای بازیابی اضطراری مدیر — ۳ کد مستقل ۷رقمی.
 * الزامات:
 *  - هر کد دقیقاً ۷ رقم و تصادفی (random_int) است.
 *  - فقط هش امن و نمک‌دار در دیتابیس ذخیره می‌شود؛ کد خام هرگز لاگ یا پاسخ نمی‌شود.
 *  - هر کد فقط یک‌بار مصرف است (used_at).
 *  - بازتولید کدهای جدید، همه کدهای قبلی را باطل می‌کند.
 *  - اعتبارسنجی فقط سمت سرور + محدودیت تلاش (RateLimiter) و ثبت در login_attempts.
 */
final class RecoveryCodeService
{
    public const CODES_COUNT = 3;
    public const REGEN_RATE_PER_10MIN = 3;
    public const VERIFY_RATE_PER_10MIN = 5;

    /** تولید ۳ کد جدید — کدهای خام فقط یک‌بار در پاسخ این متد برمی‌گردند */
    public static function regenerate(int $adminId): array
    {
        Database::begin();
        try {
            // باطل کردن همه کدهای قبلی (حذف فیزیکی؛ هش‌های قبلی دیگر معتبر نیستند)
            Database::run("DELETE FROM recovery_codes WHERE admin_id = ? AND used_at IS NULL", [$adminId]);

            $codes = [];
            for ($i = 0; $i < self::CODES_COUNT; $i++) {
                do { $code = Security::sevenDigitCode(); } while (in_array($code, $codes, true));
                $codes[] = $code;
                Database::insert(
                    "INSERT INTO recovery_codes (admin_id, code_hash, expires_at)
                     VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 YEAR))",
                    [$adminId, password_hash($code, PASSWORD_DEFAULT)]
                );
            }
            Database::commit();
            return $codes;
        } catch (\Throwable $e) {
            Database::rollback();
            throw $e;
        }
    }

    /**
     * بررسی یک کد بازیابی برای مدیر. در صورت موفقیت یک توکن تعیین رمز جدید (۱۰ دقیقه) برمی‌گرداند.
     * کد مصرف‌شده فوراً باطل می‌شود (used_at = NOW()) — استفاده مجدد ممکن نیست.
     */
    public static function verify(string $identifier, string $code, string $ip): string
    {
        $identifier = mb_strtolower(trim($identifier));
        $code = trim($code);

        // ثبت تلاش برای قفل ورود (همان منطق محدودیت ۳ تلاش)
        AuthService::recordAttempt($identifier . ':recovery', $ip, false);

        $admin = Database::one(
            "SELECT id FROM admins WHERE is_active = 1 AND (LOWER(username) = ? OR LOWER(email) = ?) LIMIT 1",
            [$identifier, $identifier]
        );
        if ($admin === null) {
            Response::error('کد یا شناسه کاربری نادرست است.', 401);
        }

        Database::begin();
        try {
            $rows = Database::all(
                "SELECT id, code_hash FROM recovery_codes WHERE admin_id = ? AND used_at IS NULL AND expires_at > NOW() FOR UPDATE",
                [(int) $admin['id']]
            );
            $match = null;
            foreach ($rows as $row) {
                $hash = (string) $row['code_hash'];
                if ((strlen($hash) === 64 && hash_equals($hash, Security::hash($code))) || password_verify($code, $hash)) {
                    $match = $row; break;
                }
            }
            if ($match === null) { Database::rollback(); Response::error('کد بازیابی نادرست است یا قبلاً استفاده شده.', 401); }
            $changed = Database::run("UPDATE recovery_codes SET used_at = NOW() WHERE id = ? AND used_at IS NULL", [(int) $match['id']])->rowCount();
            if ($changed !== 1) { Database::rollback(); Response::error('کد قبلاً استفاده شده است.', 401); }
            $resetToken = Security::token(24);
            Database::insert(
                "INSERT INTO password_resets (admin_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 10 MINUTE))",
                [(int) $admin['id'], Security::hash($resetToken)]
            );
            Database::commit();
        } catch (\Throwable $e) { Database::rollback(); throw $e; }
        AuthService::recordAttempt($identifier . ':recovery', $ip, true);
        ActivityLogger::log((int) $admin['id'], 'auth.recovery_code_used', 'admin', (int) $admin['id']);

        return $resetToken;
    }

    /** تعیین رمز عبور جدید با توکن بازیابی معتبر */
    public static function resetPasswordWithToken(string $resetToken, string $newPassword): int
    {
        Database::begin();
        try {
            $row = Database::one(
                "SELECT * FROM password_resets WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW() LIMIT 1 FOR UPDATE",
                [Security::hash($resetToken)]
            );
            if ($row === null) { Database::rollback(); Response::error('توکن بازیابی نامعتبر یا منقضی است.', 401); }
            $adminId = (int) $row['admin_id'];
            Database::run("UPDATE password_resets SET used_at = NOW() WHERE id = ? AND used_at IS NULL", [(int) $row['id']]);
            Database::run("UPDATE admins SET password_hash = ?, must_change_password = 0 WHERE id = ?", [password_hash($newPassword, PASSWORD_DEFAULT), $adminId]);
            AuthService::revokeAllForAdmin($adminId);
            Database::commit();
        } catch (\Throwable $e) { Database::rollback(); throw $e; }
        ActivityLogger::log($adminId, 'auth.password_reset_via_recovery', 'admin', $adminId);
        return $adminId;
    }

    /** تعداد کدهای باقی‌مانده معتبر برای نمایش وضعیت در پنل */
    public static function remainingCount(int $adminId): int
    {
        return (int) Database::scalar(
            "SELECT COUNT(*) FROM recovery_codes WHERE admin_id = ? AND used_at IS NULL AND expires_at > NOW()",
            [$adminId]
        );
    }
}
