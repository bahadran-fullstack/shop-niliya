<?php
declare(strict_types=1);

namespace ShopNiliya\Controllers;

use ShopNiliya\Core\Database;
use ShopNiliya\Core\Request;
use ShopNiliya\Core\Response;
use ShopNiliya\Services\AuthService;
use ShopNiliya\Services\MediaService;
use ShopNiliya\Services\ActivityLogger;

/** آپلود و مدیریت تصاویر — تبدیل خودکار به WebP در سمت سرور */
final class AdminMediaController
{
    /** POST multipart/form-data — فیلد file + slug اختیاری */
    public static function upload(Request $req, array $params): void
    {
        $admin = AuthService::authenticate($req);
        $file = $_FILES['file'] ?? null;
        if ($file === null || !is_array($file)) {
            Response::error('فایلی ارسال نشد.');
        }
        $slug = (string) ($req->input('slug') ?? ($req->query['slug'] ?? 'image'));
        $result = MediaService::storeUpload($file, $slug !== '' ? $slug : 'image');
        ActivityLogger::log((int) $admin['id'], 'media.uploaded', 'media', null, ['path' => $result['path']]);
        Response::ok(['data' => $result, 'message' => 'تصویر با فرمت WebP ذخیره شد.'], 201);
    }

    /** DELETE تصویر محصول (با تأیید) */
    public static function deleteImage(Request $req, array $params): void
    {
        $admin = AuthService::authenticate($req);
        $imageId = (int) $params['id'];
        if ($req->input('confirm') !== 'delete') Response::error('تأیید حذف الزامی است (confirm=delete).', 400);
        $img = Database::one("SELECT * FROM product_images WHERE id = ? LIMIT 1", [$imageId]);
        if ($img === null) Response::error('تصویر یافت نشد.', 404);
        MediaService::deleteStored((string) $img['path']);
        Database::run("DELETE FROM product_images WHERE id = ?", [$imageId]);
        ActivityLogger::log((int) $admin['id'], 'media.deleted', 'product_image', $imageId);
        Response::ok(['message' => 'تصویر حذف شد.']);
    }

    /** تعیین تصویر اصلی محصول */
    public static function setMain(Request $req, array $params): void
    {
        AuthService::authenticate($req);
        $imageId = (int) $params['id'];
        $img = Database::one("SELECT product_id FROM product_images WHERE id = ? LIMIT 1", [$imageId]);
        if ($img === null) Response::error('تصویر یافت نشد.', 404);
        Database::run("UPDATE product_images SET is_main = 0 WHERE product_id = ?", [$img['product_id']]);
        Database::run("UPDATE product_images SET is_main = 1 WHERE id = ?", [$imageId]);
        Response::ok(['message' => 'تصویر اصلی تغییر کرد.']);
    }

    /** تغییر ترتیب تصاویر */
    public static function reorder(Request $req, array $params): void
    {
        AuthService::authenticate($req);
        $order = $req->input('order');
        if (!is_array($order)) Response::error('ترتیب تصاویر نامعتبر است.');
        foreach (array_slice($order, 0, 30) as $i => $imageId) {
            Database::run("UPDATE product_images SET sort_order = ? WHERE id = ?", [$i, (int) $imageId]);
        }
        Response::ok(['message' => 'ترتیب تصاویر به‌روزرسانی شد.']);
    }
}
