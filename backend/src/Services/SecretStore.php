<?php
declare(strict_types=1);
namespace ShopNiliya\Services;

use ShopNiliya\Config\Config;

/** AES-256-GCM, server-only key; ciphertext may be stored in the settings table. */
final class SecretStore
{
    private static function key(): string
    {
        $key = base64_decode((string) Config::get('APP_ENCRYPTION_KEY', ''), true);
        if ($key === false || strlen($key) !== 32) throw new \RuntimeException('کلید رمزگذاری سرور تنظیم نشده است.');
        return $key;
    }
    public static function encrypt(string $plaintext): string
    {
        $iv = random_bytes(12); $tag = '';
        $cipher = openssl_encrypt($plaintext, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false || strlen($tag) !== 16) throw new \RuntimeException('رمزگذاری ناموفق بود.');
        return 'enc:v1:' . base64_encode($iv . $tag . $cipher);
    }
    public static function decrypt(string $stored): string
    {
        if (!str_starts_with($stored, 'enc:v1:')) throw new \RuntimeException('اطلاعات حساس باید مجدداً و امن ذخیره شوند.');
        $data = base64_decode(substr($stored, 7), true);
        if ($data === false || strlen($data) < 29) throw new \RuntimeException('اطلاعات رمزگذاری‌شده نامعتبر است.');
        $plain = openssl_decrypt(substr($data, 28), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr($data, 0, 12), substr($data, 12, 16));
        if ($plain === false) throw new \RuntimeException('رمزگشایی ناموفق بود.');
        return $plain;
    }
}
