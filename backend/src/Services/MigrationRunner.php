<?php
declare(strict_types=1);

namespace ShopNiliya\Services;

use ShopNiliya\Core\Database;
use ShopNiliya\Config\Config;
use RuntimeException;

/**
 * FIX-069/071 — اجراکنندهٔ Migrationهای نسخه‌بندی‌شده (database/migrations/*.sql)
 * نسخه‌های اعمال‌شده در جدول migrations ثبت می‌شوند تا به‌روزرسانی‌ها فقط
 * تغییرات جدید را اجرا کنند و اطلاعات واقعی فروشگاه حفظ شود.
 */
final class MigrationRunner
{
    public static function dir(): string
    {
        return dirname(__DIR__, 1) . '/database/migrations';
    }

    public static function ensureTable(): void
    {
        // FIX-069: ساخت جدول نسخه‌ها (پرتابل MySQL/SQLite-تست)
        if (\ShopNiliya\Config\Config::get('DB_DRIVER', 'mysql') === 'sqlite') {
            Database::run("CREATE TABLE IF NOT EXISTS migrations (version TEXT NOT NULL PRIMARY KEY, applied_at TEXT NULL)");
        } else {
            Database::run(
                "CREATE TABLE IF NOT EXISTS migrations (
                    version VARCHAR(80) NOT NULL PRIMARY KEY,
                    applied_at DATETIME NULL
                 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );
        }
    }

    /** @return string[] نسخه‌های هنوز اجرا نشده (به ترتیب نام فایل) */
    public static function pending(): array
    {
        self::ensureTable();
        $done = array_column(Database::all('SELECT version FROM migrations'), 'version');
        $files = glob(self::dir() . '/*.sql') ?: [];
        sort($files);
        $out = [];
        foreach ($files as $f) {
            $v = basename($f, '.sql');
            if (!in_array($v, $done, true)) $out[] = $v;
        }
        return $out;
    }

    /** @return string[] نسخه‌های تازه اعمال‌شده */
    public static function runPending(): array
    {
        $applied = [];
        foreach (self::pending() as $version) {
            self::apply($version);
            $applied[] = $version;
        }
        return $applied;
    }

    public static function apply(string $version): void
    {
        self::ensureTable();
        $file = self::dir() . '/' . basename($version) . '.sql';
        if (!is_readable($file)) throw new RuntimeException('فایل مایگریشن یافت نشد: ' . $version);
        $sql = (string) file_get_contents($file);
        Database::begin();
        try {
            foreach (self::split($sql) as $st) {
                $st = trim($st);
                if ($st === '') continue;
                Database::pdo()->exec($st);
            }
            Database::run('INSERT INTO migrations (version, applied_at) VALUES (?, NOW())', [$version]);
            Database::commit();
        } catch (\Throwable $e) {
            Database::rollback();
            throw new RuntimeException('اجرای مایگریشن ' . $version . ' ناموفق: ' . $e->getMessage(), 0, $e);
        }
    }

    /** import کامل یک فایل SQL (برای schema.sql / seed.sql در نصب اولیه) */
    public static function importFile(string $path): int
    {
        if (!is_readable($path)) throw new RuntimeException('فایل SQL یافت نشد: ' . basename($path));
        // FIX-069: در حالت تست محلی (sqlite) فایل‌های معادل sqlite-test خوانده می‌شوند
        if (Config::get('DB_DRIVER', 'mysql') === 'sqlite') {
            $base = basename($path);
            $alt = dirname($path) . '/sqlite-test/' . str_replace('.sql', '.sqlite.sql', $base);
            if (is_readable($alt)) $path = $alt;
        }
        $sql = (string) file_get_contents($path);
        $n = 0;
        $statements = preg_split('/;[ \t]*[\r\n]+/', $sql) ?: [];
        foreach ($statements as $st) {
            $st = trim($st);
            if ($st === '') continue;
            if (preg_match('/^(SET\s+NAMES|LOCK\s+TABLES|UNLOCK\s+TABLES|--)/i', $st)) continue;
            if (Config::get('DB_DRIVER', 'mysql') === 'sqlite') {
                $st = self::toSqlite($st);
                if ($st === '') continue;
            }
            Database::pdo()->exec($st);
            $n++;
        }
        return $n;
    }

    /**
     * فقط برای تست محلی (DB_DRIVER=sqlite): ترجمهٔ محدود DDL/DML مای‌اس‌کیو‌ال.
     * روی هاست (mysql) هیچ تغییری اعمال نمی‌شود — DDL مرجع همان schema.sql است.
     */
    public static function toSqlite(string $st): string
    {
        if (preg_match('/^CREATE\s+TABLE/i', $st)) {
            $lines = preg_split('/\r?\n/', $st);
            $out = [];
            foreach ($lines as $ln) {
                $t = trim($ln);
                // خط id اصلی → INTEGER PRIMARY KEY AUTOINCREMENT
                if (preg_match('/^id\s+(INT|BIGINT)(\s+UNSIGNED)?\s+NOT\s+NULL\s+AUTO_INCREMENT/i', $t)) {
                    $out[] = '  id INTEGER PRIMARY KEY AUTOINCREMENT';
                    continue;
                }
                // حذف PRIMARY KEY / UNIQUE KEY / KEY / FULLTEXT KEY درون جدول (ایندکس‌ها برای تست لازم نیستند)
                if (preg_match('/^(PRIMARY\s+KEY|(UNIQUE\s+)?KEY|FULLTEXT\s+KEY)\b/i', $t)) {
                    $t = rtrim($t, ',');
                    // اگر خط قبلی با کاما تمام شده، کامای آن را بردار
                    if ($out) {
                        $last = count($out) - 1;
                        if (str_ends_with(rtrim($out[$last]), ',')) $out[$last] = rtrim($out[$last], ',');
                    }
                    continue;
                }
                // ENUM → TEXT با همان DEFAULT
                $t = preg_replace("/ENUM\s*\(([^)]*)\)/i", 'TEXT', $t);
                // ON UPDATE CURRENT_TIMESTAMP → حذف
                $t = preg_replace('/\s+ON\s+UPDATE\s+CURRENT_TIMESTAMP/i', '', $t);
                // انواع
                $t = preg_replace('/\b(INT|BIGINT)(\s+UNSIGNED)?\s+NOT\s+NULL\s+AUTO_INCREMENT/i', 'INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL', $t);
                $t = preg_replace('/\b(INT|BIGINT)(\s+UNSIGNED)?\b/i', 'INTEGER', $t);
                $t = preg_replace('/\bTINYINT(\(\d+\))?\s+(UNSIGNED\s+)?/i', 'INTEGER ', $t);
                $t = preg_replace('/\bTINYINT(\(\d+\))?\b/i', 'INTEGER', $t);
                $t = preg_replace('/\bDECIMAL\(\d+,(\d+)\)\b/i', 'INTEGER', $t);
                $t = preg_replace('/\b(MEDIUM|LONG)TEXT\b/i', 'TEXT', $t);
                $t = preg_replace('/\b(VARCHAR|CHAR)\(\d+\)\b/i', 'TEXT', $t);
                $t = preg_replace('/\bJSON\b/i', 'TEXT', $t);
                $t = preg_replace('/\bDOUBLE\b/i', 'REAL', $t);
                $out[] = '  ' . trim($t);
            }
            return implode("\n", $out);
        }
        if (preg_match('/^(SET|LOCK|UNLOCK|--)/i', $st)) return '';
        return $st;
    }

    // ---------- بکاپ (FIX-071) ----------
    public static function backupsDir(): string
    {
        $dir = dirname(__DIR__, 1) . '/storage/backups';
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        return $dir;
    }

    /** @return array<int,array{file:string,bytes:int,created_at:string}> */
    public static function listBackups(): array
    {
        $files = array_merge(
            glob(self::backupsDir() . '/db-*.sql') ?: [],
            glob(self::backupsDir() . '/files-*.zip') ?: []
        );
        rsort($files);
        $out = [];
        foreach (array_slice($files, 0, 30) as $f) {
            $out[] = ['file' => basename($f), 'bytes' => (int) filesize($f), 'created_at' => date('Y-m-d H:i:s', (int) filemtime($f))];
        }
        return $out;
    }

    /** دامپ منطقی کامل دیتابیس (INSERTهای پرتابل) — بدون نیاز به exec/SSH */
    public static function dbDump(): string
    {
        $pdo = Database::pdo();
        // FIX-069: در حالت تست (sqlite) دامپ سازگار sqlite؛ روی هاست مسیر MySQL اصلی
        if (\ShopNiliya\Config\Config::get('DB_DRIVER', 'mysql') === 'sqlite') {
            $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")->fetchAll(\PDO::FETCH_COLUMN);
            $sql = "-- NILIYA backup (sqlite/test) " . date('Y-m-d H:i:s') . "\n";
            foreach ($tables as $t) {
                $sql .= "DROP TABLE IF EXISTS `{$t}`;\n";
                $ddl = $pdo->query("SELECT sql FROM sqlite_master WHERE name = " . $pdo->quote($t))->fetch(\PDO::FETCH_COLUMN);
                $sql .= ($ddl ?: '') . ";\n";
                foreach ($pdo->query("SELECT * FROM `{$t}`")->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                    $sql .= self::insertSql($t, $row) . "\n";
                }
            }
            return $sql;
        }
        $tables = $pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN);
        $sql = '-- NILIYA backup ' . date('Y-m-d H:i:s') . "\nSET FOREIGN_KEY_CHECKS=0;\n";
        foreach ($tables as $t) {
            $tq = '`' . $t . '`';
            $sql .= "DROP TABLE IF EXISTS $tq;\n";
            $create = $pdo->query("SHOW CREATE TABLE $tq")->fetch(\PDO::FETCH_NUM);
            $sql .= ($create[1] ?? '') . ";\n";
            foreach ($pdo->query("SELECT * FROM $tq")->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                $sql .= self::insertSql($t, $row) . "\n";
            }
        }
        $sql .= "SET FOREIGN_KEY_CHECKS=1;\n";
        return $sql;
    }

    private static function insertSql(string $t, array $row): string
    {
        $tq = '`' . $t . '`';
        $cols = implode(',', array_map(static fn ($c) => '`' . $c . '`', array_keys($row)));
        $vals = implode(',', array_map(static fn ($v) => $v === null ? 'NULL' : Database::pdo()->quote((string) $v), array_values($row)));
        return "INSERT INTO $tq ($cols) VALUES ($vals);";
    }

    /** بکاپ فایل‌های آپلود کاربران (رسانه) + دامپ دیتابیس */
    public static function backup(bool $withDb = true): array
    {
        $stamp = date('Ymd-His');
        $out = [];
        if ($withDb) {
            $f = self::backupsDir() . '/db-' . $stamp . '.sql';
            @file_put_contents($f, self::dbDump(), LOCK_EX);
            $out[] = ['file' => basename($f), 'bytes' => (int) @filesize($f)];
        }
        $mediaDir = dirname(__DIR__, 1) . '/public/media';
        if (is_dir($mediaDir) && class_exists('ZipArchive')) {
            $zipFile = self::backupsDir() . '/files-' . $stamp . '.zip';
            $zip = new \ZipArchive();
            $zip->open($zipFile, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($mediaDir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if ($f->isFile()) $zip->addFile($f->getPathname(), 'media/' . $it->getSubPathname());
            }
            $zip->close();
            $out[] = ['file' => basename($zipFile), 'bytes' => (int) @filesize($zipFile)];
        }
        // نگه‌داری حداکثر ۳۰ بکاپ
        $all = glob(self::backupsDir() . '/*') ?: [];
        if (count($all) > 60) {
            usort($all, static fn ($a, $b) => filemtime($a) <=> filemtime($b));
            foreach (array_slice($all, 0, count($all) - 60) as $old) @unlink($old);
        }
        return $out;
    }

    /** بازیابی آخرین (یا فایل مشخص) بکاپ دیتابیس */
    public static function rollbackDb(?string $file = null): string
    {
        $dir = self::backupsDir();
        $candidates = $file ? [$dir . '/' . basename($file)] : array_reverse(glob($dir . '/db-*.sql') ?: []);
        foreach ($candidates as $f) {
            if (!is_readable($f)) continue;
            $sql = (string) file_get_contents($f);
            $pdo = Database::pdo();
            $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
            foreach (self::split($sql) as $st) {
                $st = trim($st);
                if ($st === '' || str_starts_with($st, 'SET FOREIGN_KEY_CHECKS')) continue;
                try { $pdo->exec($st); } catch (\Throwable $e) { /* رکورد تکراری نادیده */ }
            }
            $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
            return basename($f);
        }
        throw new RuntimeException('بکاپ دیتابیس برای بازیابی یافت نشد.');
    }
}
