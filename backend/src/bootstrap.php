<?php
/**
 * Shop Niliya — Backend Bootstrap
 * PHP 8.2+ | سازگار با هاست اشتراکی نت‌افراز (بدون نیاز به Composer)
 */

declare(strict_types=1);

// --- محیط و خطاها ---
ini_set('display_errors', '0');
error_reporting(E_ALL);

require __DIR__ . '/Config/Config.php';
require __DIR__ . '/Core/Database.php';
require __DIR__ . '/Core/Request.php';
require __DIR__ . '/Core/Response.php';
require __DIR__ . '/Core/Router.php';
require __DIR__ . '/Core/Validator.php';
require __DIR__ . '/Core/RateLimiter.php';
require __DIR__ . '/Core/Security.php';
require __DIR__ . '/Services/SettingRepository.php';
require __DIR__ . '/Services/ActivityLogger.php';
require __DIR__ . '/Services/AuthService.php';
require __DIR__ . '/Services/RecoveryCodeService.php';
require __DIR__ . '/Services/ProductService.php';
require __DIR__ . '/Services/OrderService.php';
require __DIR__ . '/Services/MediaService.php';
require __DIR__ . '/Services/StatsService.php';
require __DIR__ . '/Modules/Torob/TorobFeed.php';
require __DIR__ . '/Modules/Payment/PaymentGatewayInterface.php';
require __DIR__ . '/Modules/Payment/PaymentResult.php';
require __DIR__ . '/Modules/Payment/Gateways/SandboxGateway.php';
require __DIR__ . '/Modules/Payment/Gateways/ZarinpalGateway.php';
require __DIR__ . '/Modules/Payment/PaymentManager.php';
require __DIR__ . '/Modules/AI/AIProviderInterface.php';
require __DIR__ . '/Modules/AI/Providers/OpenAICompatibleProvider.php';
require __DIR__ . '/Modules/AI/AIManager.php';
require __DIR__ . '/Controllers/HealthController.php';
require __DIR__ . '/Controllers/CatalogController.php';
require __DIR__ . '/Controllers/ContentController.php';
require __DIR__ . '/Controllers/OrderController.php';
require __DIR__ . '/Controllers/PaymentController.php';
require __DIR__ . '/Controllers/TorobController.php';
require __DIR__ . '/Controllers/AdminAuthController.php';
require __DIR__ . '/Controllers/AdminProductController.php';
require __DIR__ . '/Controllers/AdminTaxonomyController.php';
require __DIR__ . '/Controllers/AdminOrderController.php';
require __DIR__ . '/Controllers/AdminCustomerController.php';
require __DIR__ . '/Controllers/AdminContentController.php';
require __DIR__ . '/Controllers/AdminMediaController.php';
require __DIR__ . '/Controllers/AdminStatsController.php';
require __DIR__ . '/Controllers/AdminSettingsController.php';
require __DIR__ . '/Controllers/AIController.php';
