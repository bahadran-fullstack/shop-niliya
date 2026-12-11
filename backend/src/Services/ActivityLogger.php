<?php
declare(strict_types=1);

namespace ShopNiliya\Services;

use ShopNiliya\Core\Database;

/** ثبت فعالیت‌های مدیر/کاربر برای ردیابی */
final class ActivityLogger
{
    public static function log(
        ?int $adminId,
        string $action,
        ?string $entityType = null,
        ?int $entityId = null,
        array $details = [],
        ?int $userId = null
    ): void {
        try {
            Database::insert(
                "INSERT INTO activity_logs (admin_id, user_id, action, entity_type, entity_id, details, ip)
                 VALUES (?, ?, ?, ?, ?, ?, ?)",
                [
                    $adminId,
                    $userId,
                    mb_substr($action, 0, 80),
                    $entityType,
                    $entityId,
                    json_encode($details, JSON_UNESCAPED_UNICODE) ?: '{}',
                    $_SERVER['REMOTE_ADDR'] ?? '',
                ]
            );
        } catch (\Throwable $e) {
            error_log('[activity] ' . $e->getMessage()); // لاگ نباید جریان اصلی را بشکند
        }
    }
}
