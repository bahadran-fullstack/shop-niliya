<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';

function check(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/api/v1/probe/42';
$_SERVER['SCRIPT_NAME'] = '/index.php';
final class SmokeController {
    public static bool $called = false;
    public static function show(\ShopNiliya\Core\Request $req, array $params): void {
        check(($params['id'] ?? '') === '42', 'route parameter mismatch');
        self::$called = true;
    }
}
$router = new \ShopNiliya\Core\Router();
$router->get('/api/v1/probe/{id}', [SmokeController::class, 'show']);
$router->dispatch(new \ShopNiliya\Core\Request());
check(SmokeController::$called, 'incorrect route handler invoked');
$src = file_get_contents(dirname(__DIR__) . '/public/index.php');
preg_match_all('/\[([A-Za-z]+Controller)::class,\s*\x27([A-Za-z]+)\x27\]/', $src, $routes, PREG_SET_ORDER);
foreach ($routes as $r) {
    $class = 'ShopNiliya\\Controllers\\' . $r[1];
    check(method_exists($class, $r[2]), "missing handler $class::$r[2]");
}
check(count($routes) > 50, 'route extraction failed');
check(class_exists(\ShopNiliya\Core\Validator::class), 'validator cannot load');
putenv('APP_ENCRYPTION_KEY=' . base64_encode(str_repeat('k', 32)));
$cipher = \ShopNiliya\Services\SecretStore::encrypt('temporary-test-value');
check(!str_contains($cipher, 'temporary-test-value'), 'secret appears in ciphertext');
check(\ShopNiliya\Services\SecretStore::decrypt($cipher) === 'temporary-test-value', 'encryption roundtrip failed');
echo 'OK: router, ' . count($routes) . " route handlers, validator, encryption\n";
