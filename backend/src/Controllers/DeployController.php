<?php
declare(strict_types=1);

namespace ShopNiliya\Controllers;

use ShopNiliya\Core\Request;
use ShopNiliya\Core\Response;
use ShopNiliya\Config\Config;
use ShopNiliya\Services\MigrationRunner;
use ShopNiliya\Services\ActivityLogger;
use ShopNiliya\Services\SettingRepository;

/**
 * FIX-071 — endpointهای انتشار برای update.py (سیستم به‌روزرسانی GitHub → هاست)
 * محافظت: هدر X-Deploy-Token برابر DEPLOY_TOKEN در .env (hash_equals).
 * هر مایگریشن/بازیابی قبل از عملیات بکاپ امنیتی می‌گیرد.
 */
final class DeployController
{
    private static function guard(Request $req): void
    {
        $expected = (string) Config::get('DEPLOY_TOKEN', '');
        $given = (string) ($req->headers['x-deploy-token'] ?? (string) $req->input('token', ''));
        if ($expected === '' || !hash_equals($expected, $given)) {
            Response::error('دسترسی انتشار مجاز نیست (توکن انتشار نامعتبر است).', 403);
        }
    }

    public static function status(Request $req, array $params): void
    {
        self::guard($req);
        Response::ok(['data' => [
            'brand' => 'NILIYA',
            'php' => PHP_VERSION,
            'env' => Config::envName(),
            'installed' => is_file(dirname(__DIR__, 1) . '/storage/installed.lock'),
            'site_url' => \ShopNiliya\Services\SettingRepository::get('site_url', ''),
            'pending_migrations' => MigrationRunner::pending(),
            'backups' => MigrationRunner::listBackups(),
        ]]);
    }

    public static function backup(Request $req, array $params): void
    {
        self::guard($req);
        $out = MigrationRunner::backup(true);
        ActivityLogger::log(null, 'deploy.backup');
        Response::ok(['data' => ['backups' => $out], 'message' => 'بکاپ گرفته شد.']);
    }

    public static function migrate(Request $req, array $params): void
    {
        self::guard($req);
        $safety = MigrationRunner::backup(true);
        $applied = MigrationRunner::runPending();
        ActivityLogger::log(null, 'deploy.migrate', 'migrations', null, ['applied' => $applied]);
        Response::ok(['data' => ['applied' => $applied, 'safety_backup' => $safety], 'message' => count($applied) ? 'مایگریشن‌ها اجرا شد.' : 'مایگریشن جدیدی نبود.']);
    }

    public static function rollback(Request $req, array $params): void
    {
        self::guard($req);
        $file = (string) $req->input('file', '');
        $restored = MigrationRunner::rollbackDb($file !== '' ? $file : null);
        ActivityLogger::log(null, 'deploy.rollback', 'backup', null, ['restored_from' => $restored]);
        Response::ok(['data' => ['restored_from' => $restored], 'message' => 'بازیابی از بکاپ انجام شد.']);
    }
}
