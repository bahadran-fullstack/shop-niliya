<?php
declare(strict_types=1);

namespace ShopNiliya\Core;

/**
 * درخواست HTTP — متد، مسیر، بدنه JSON، هدرها، IP
 */
final class Request
{
    public readonly string $method;
    public readonly string $path;
    public readonly array $query;
    public readonly array $json;
    public readonly array $headers;
    public readonly string $ip;
    /** توکن ادمین اگر موجود باشد */
    public ?array $admin = null;

    public function __construct()
    {
        $this->method  = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $this->path    = $this->resolvePath();
        $this->query   = $_GET;
        $this->headers = $this->collectHeaders();
        $this->ip      = $this->resolveIp();
        $this->json    = $this->parseJsonBody();
    }

    private function resolvePath(): string
    {
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
        // زیرپوشه‌ها (مانند /backend/public/api) حذف می‌شوند
        $base = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/');
        if ($base !== '' && str_starts_with($uri, $base)) {
            $uri = substr($uri, strlen($base));
        }
        return '/' . trim($uri, '/');
    }

    private function collectHeaders(): array
    {
        $out = [];
        foreach ($_SERVER as $k => $v) {
            if (str_starts_with($k, 'HTTP_')) {
                $name = str_replace('_', '-', strtolower(substr($k, 5)));
                $out[$name] = $v;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $out['content-type'] = $_SERVER['CONTENT_TYPE'];
        }
        return $out;
    }

    private function resolveIp(): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
    }

    private function parseJsonBody(): array
    {
        if (($this->headers['content-type'] ?? '') === '' || !str_contains($this->headers['content-type'], 'application/json')) {
            return [];
        }
        $raw = file_get_contents('php://input') ?: '';
        if ($raw === '') return [];
        $data = json_decode($raw, true);
        return is_array($data) ? $data : [];
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->json[$key] ?? $default;
    }

    public function q(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    public function bearerToken(): ?string
    {
        $h = $this->headers['authorization'] ?? '';
        if (preg_match('/^Bearer\s+(\S+)$/i', $h, $m)) {
            return $m[1];
        }
        return null;
    }
}
