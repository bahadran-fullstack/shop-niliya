<?php
declare(strict_types=1);

namespace ShopNiliya\Services;

use ShopNiliya\Core\Response;
use ShopNiliya\Core\Security;

/**
 * مدیریت تصاویر: اعتبارسنجی، تبدیل به WebP در سمت سرور، بندانگشتی، نام یکتا.
 * با GD (روی هاست اشتراکی معمولاً فعال است). حداکثر ۵ مگابایت.
 */
final class MediaService
{
    public const MAX_BYTES = 5 * 1024 * 1024;
    public const ALLOWED_MIME = ['image/jpeg', 'image/png', 'image/webp'];
    public const ALLOWED_EXT  = ['jpg', 'jpeg', 'png', 'webp'];

    /** آپلود امن و تبدیل به WebP + بندانگشتی ۴۰۰px */
    public static function storeUpload(array $file, string $slug): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            Response::error('فایلی ارسال نشده یا آپلود ناقص بود.');
        }
        if ((int) $file['size'] > self::MAX_BYTES) {
            Response::error('حجم تصویر بیش از ۵ مگابایت است.');
        }

        // MIME واقعی از محتوا — نه از نام فایل کاربر
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!in_array($mime, self::ALLOWED_MIME, true)) {
            Response::error('فرمت تصویر مجاز نیست (JPG، PNG یا WebP).');
        }
        $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
        if (!in_array($ext, self::ALLOWED_EXT, true)) {
            Response::error('پسوند فایل مجاز نیست.');
        }

        switch ($mime) {
            case 'image/jpeg': $src = @imagecreatefromjpeg($file['tmp_name']); break;
            case 'image/png':  $src = @imagecreatefrompng($file['tmp_name']); break;
            case 'image/webp': $src = @imagecreatefromwebp($file['tmp_name']); break;
            default:           $src = false;
        }
        if ($src === false) {
            Response::error('تصویر قابل پردازش نیست (فایل خراب است).');
        }

        // حذف پروفایل EXIF و اندازه حداکثری ۱۶۰۰px
        $w = imagesx($src); $h = imagesy($src);
        if ($w > 1600) {
            $nh = (int) round($h * 1600 / $w);
            $dst = imagecreatetruecolor(1600, $nh);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, 1600, $nh, $w, $h);
            imagedestroy($src); $src = $dst;
            $w = 1600; $h = $nh;
        }

        $baseDir = self::uploadsDir() . '/' . date('Y') . '/' . date('m');
        if (!is_dir($baseDir) && !mkdir($baseDir, 0755, true)) {
            Response::error('ساخت پوشه آپلود ناموفق بود.');
        }

        // نام استاندارد و یکتا: <slug>-<random>.webp
        $name = Security::slugify($slug) . '-' . bin2hex(random_bytes(5)) . '.webp';
        $path = $baseDir . '/' . $name;
        imagewebp($src, $path, 82);
        imagedestroy($src);

        // بندانگشتی ۴۰۰px
        $thumbName = str_replace('.webp', '-thumb.webp', $name);
        $tw = 400;
        $th = (int) round($h * $tw / $w);
        $thumb = imagecreatetruecolor($tw, $th);
        $srcBig = imagecreatefromwebp($path);
        imagecopyresampled($thumb, $srcBig, 0, 0, 0, 0, $tw, $th, $w, $h);
        imagedestroy($srcBig);
        imagewebp($thumb, $baseDir . '/' . $thumbName, 76);
        imagedestroy($thumb);

        $webBase = rtrim((string) \ShopNiliya\Config\Config::get('MEDIA_URL_BASE', '/media'), '/');
        return [
            'path'       => $webBase . '/' . date('Y') . '/' . date('m') . '/' . $name,
            'thumb_path' => $webBase . '/' . date('Y') . '/' . date('m') . '/' . $thumbName,
            'width'      => $w,
            'height'     => $h,
            'bytes'      => filesize($path) ?: 0,
        ];
    }

    /** مسیر فیزیکی پوشه آپلود — خارج از پوشه عمومیِ کد نگه داشته می‌شود */
    public static function uploadsDir(): string
    {
        return dirname(__DIR__, 2) . '/uploads';
    }

    /** حذف امن فایل تصویر متعلق به رکورد محصول */
    public static function deleteStored(string $relativePath): void
    {
        $base = self::uploadsDir();
        $rel  = str_replace(['..', '\\'], '', $relativePath);
        $file = $base . str_replace('/media', '', $rel);
        if (is_file($file)) @unlink($file);
        $thumb = str_replace('.webp', '-thumb.webp', $file);
        if (is_file($thumb)) @unlink($thumb);
    }
}
