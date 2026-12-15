<?php
declare(strict_types=1);

namespace ShopNiliya\Core;

/**
 * روتر ساده REST — الگوی مسیر با {param}
 * هندلر: ['ClassName', 'method'] — کلاس‌ها متد استاتیک با امضا (Request, array $params) دارند.
 */
final class Router
{
    private array $routes = [];

    public function add(string $method, string $pattern, array $handler): void
    {
        $this->routes[] = [$method, $pattern, $handler];
    }

    public function get(string $pattern, array $handler): void    { $this->add('GET', $pattern, $handler); }
    public function post(string $pattern, array $handler): void   { $this->add('POST', $pattern, $handler); }
    public function put(string $pattern, array $handler): void    { $this->add('PUT', $pattern, $handler); }
    public function delete(string $pattern, array $handler): void { $this->add('DELETE', $pattern, $handler); }

    public function dispatch(Request $req): void
    {
        // پاسخ به preflight
        if ($req->method === 'OPTIONS') {
            Response::securityHeaders($req);
            http_response_code(204);
            exit;
        }

        foreach ($this->routes as [$method, $pattern, $handler]) {
            if ($method !== $req->method) continue;
            $regex = '#^' . preg_replace('#\{([a-zA-Z_]+)\}#', '(?P<$1>[^/]+)', rtrim($pattern, '/')) . '$#u';
            $path  = rtrim($req->path, '/');
            if ($path === '') $path = '/';
            if (preg_match($regex, $path, $m)) {
                $params = [];
                foreach ($m as $k => $v) {
                    if (is_string($k)) $params[$k] = Security::sanitizeText((string) $v);
                }
                [$class, $method] = $handler;
                $class::$method($req, $params);
                return;
            }
        }
        Response::error('مسیر یافت نشد', 404);
    }
}
