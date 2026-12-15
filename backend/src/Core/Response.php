<?php
declare(strict_types=1);

namespace ShopNiliya\Core;

/**
 * پاسخ JSON استاندارد + هدرهای امنیتی + CORS قابل تنظیم
 */
final class Response
{
    private static ?Request $request = null;
    public static function setRequest(Request $request): void { self::$request = $request; }
    public static function json(array $data, int $status = 200, ?Request $req = null): never
    {
        http_response_code($status);
        self::securityHeaders($req ?? self::$request);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function error(string $message, int $status = 400, array $extra = []): never
    {
        self::json(['ok' => false, 'error' => $message] + $extra, $status);
    }

    public static function ok(array $data = [], int $status = 200): never
    {
        self::json(['ok' => true] + $data, $status);
    }

    public static function xml(string $content): never
    {
        header('Content-Type: application/xml; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        echo $content;
        exit;
    }

    /** هدرهای امنیتی و CORS — مبدا مجاز از پیکربندی خوانده می‌شود */
    public static function securityHeaders(?Request $req): void
    {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('X-XSS-Protection: 0'); // CSP جایگزین بهتری است

        $allowed = trim((string) \ShopNiliya\Config\Config::get('CORS_ORIGINS', ''));
        if ($allowed !== '') {
            $list = array_map('trim', explode(',', $allowed));
            $origin = $req?->headers['origin'] ?? '';
            if ($origin !== '' && in_array($origin, $list, true)) {
                header("Access-Control-Allow-Origin: {$origin}");
                header('Vary: Origin');
                header('Access-Control-Allow-Headers: Content-Type, Authorization');
                header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
                header('Access-Control-Max-Age: 86400');
            }
        }
    }
}
