<?php
declare(strict_types=1);

namespace ShopNiliya\Services;

use ShopNiliya\Core\Database;
use ShopNiliya\Core\Request;
use ShopNiliya\Core\Response;
use ShopNiliya\Core\Security;

/**
 * منطق سفارش‌ها: محاسبه سمت سرور، ثبت سفارش، پیگیری، تغییر وضعیت با تاریخچه
 */
final class OrderService
{
    public const STATUS_LABELS = [
        'pending_payment' => 'در انتظار پرداخت',
        'paid'            => 'پرداخت شده',
        'processing'      => 'در حال پردازش',
        'shipped'         => 'ارسال شده',
        'delivered'       => 'تحویل شده',
        'cancelled'       => 'لغو شده',
        'returned'        => 'مرجوع شده',
    ];

    /**
     * ثبت سفارش از تسویه حساب — قیمت‌ها همیشه سمت سرور از دیتابیس محاسبه می‌شوند.
     */
    public static function create(Request $req): array
    {
        $data = $req->json;
        $items = $data['items'] ?? null;
        if (!is_array($items) || $items === []) {
            Response::error('سبد سفارش خالی است.');
        }
        if (count($items) > 50) {
            Response::error('تعداد اقلام سفارش بیش از حد مجاز است.');
        }

        $v = \ShopNiliya\Core\Validator::make($data)
            ->required('customer_name', 'نام و نام خانوادگی')->string('customer_name', 'نام', 120)
            ->required('customer_mobile', 'شماره موبایل')->mobile('customer_mobile', 'شماره موبایل')
            ->required('province', 'استان')->string('province', 'استان', 60)
            ->required('city', 'شهر')->string('city', 'شهر', 60)
            ->required('address_line', 'نشانی')->string('address_line', 'نشانی', 500)
            ->postalCode('postal_code', 'کد پستی')
            ->int('shipping_method_id', 'روش ارسال');
        if ($v->fails()) $v->fail();

        // --- محاسبه اقلام از دیتابیس (نه از ورودی کاربر) ---
        $subtotal = 0;
        $lineItems = [];
        Database::begin();
        try {
            foreach ($items as $item) {
                $pid = (int) ($item['product_id'] ?? 0);
                $vid = isset($item['variant_id']) ? (int) $item['variant_id'] : null;
                $qty = max(1, min(20, (int) ($item['qty'] ?? 1)));
                if ($pid <= 0) throw new \RuntimeException('قلم سفارش نامعتبر است.');

                $p = Database::one(
                    "SELECT id, slug, sku, name, price, sale_price, stock_status, status, deleted_at
                     FROM products WHERE id = ? AND status = 'published' AND deleted_at IS NULL LIMIT 1",
                    [$pid]
                );
                if ($p === null) throw new \RuntimeException('یکی از محصولات سفارش در دسترس نیست.');
                if ($p['stock_status'] === 'out_of_stock') throw new \RuntimeException("محصول «{$p['name']}» موجود نیست.");

                $unit = ($p['sale_price'] !== null && (int) $p['sale_price'] > 0) ? (int) $p['sale_price'] : (int) $p['price'];
                $variantName = null;
                $img = Database::scalar("SELECT thumb_path FROM product_images WHERE product_id = ? ORDER BY is_main DESC, sort_order ASC LIMIT 1", [$pid]);

                if ($vid !== null) {
                    $var = Database::one(
                        "SELECT id, sku, color_name, size, price_override, sale_price_override, product_id, is_active
                         FROM product_variants WHERE id = ? AND product_id = ? AND is_active = 1 LIMIT 1",
                        [$vid, $pid]
                    );
                    if ($var === null) throw new \RuntimeException('تنوع انتخابی محصول در دسترس نیست.');
                    if ($var['sale_price_override'] !== null)      $unit = (int) $var['sale_price_override'];
                    elseif ($var['price_override'] !== null)       $unit = (int) $var['price_override'];
                    $variantName = trim(($var['color_name'] ?? '') . ' ' . ($var['size'] ?? ''));
                    $sku = $var['sku'];
                } else {
                    $sku = $p['sku'];
                }

                $lineTotal = $unit * $qty;
                $subtotal += $lineTotal;
                $lineItems[] = [
                    'product_id' => $pid, 'variant_id' => $vid, 'product_name' => $p['name'],
                    'variant_name' => $variantName, 'sku' => $sku, 'image' => $img,
                    'unit_price' => $unit, 'qty' => $qty, 'line_total' => $lineTotal,
                ];
            }

            // --- روش ارسال (فقط روش‌های فعال) ---
            $shipId = isset($data['shipping_method_id']) ? (int) $data['shipping_method_id'] : null;
            if ($shipId !== null) {
                $sm = Database::one("SELECT id, cost, is_active FROM shipping_methods WHERE id = ? AND is_active = 1 LIMIT 1", [$shipId]);
                if ($sm === null) throw new \RuntimeException('روش ارسال انتخابی در دسترس نیست.');
            }

            // FIX-067 — هزینه ارسال واقعی: هزینه ثابت روش ارسال (اگر مدیر ثبت کرده) وگرنه تعرفه پنل (استان/شهر)
            $provinceInput = trim((string) ($data['province'] ?? ''));
            $cityInput     = trim((string) ($data['city'] ?? ''));
            $shipCost = self::shippingCostFor($provinceInput, $cityInput, $subtotal);
            if ($shipCost === 0 && $shipId !== null && isset($sm) && (int) $sm['cost'] > 0) {
                $shipCost = (int) $sm['cost'];
            }

            // FIX-067 — روش پرداخت: آنلاین یا پرداخت در محل (فقط وقتی از پنل فعال باشد)
            $paymentMethod = (($data['payment_method'] ?? 'online') === 'cod') ? 'cod' : 'online';
            if ($paymentMethod === 'cod' && \ShopNiliya\Services\SettingRepository::get('payment_cod_enabled', '0') !== '1') {
                throw new \RuntimeException('پرداخت در محل در حال حاضر فعال نیست.');
            }

            // --- کد تخفیف ---
            $discount = 0;
            $couponCode = null;
            $couponInput = trim((string) ($data['coupon_code'] ?? ''));
            if ($couponInput !== '') {
                $c = Database::one(
                    "SELECT * FROM coupons WHERE code = ? AND is_active = 1 AND (starts_at IS NULL OR starts_at <= NOW()) AND (ends_at IS NULL OR ends_at >= NOW()) LIMIT 1",
                    [mb_strtoupper($couponInput)]
                );
                if ($c === null) throw new \RuntimeException('کد تخفیف معتبر نیست یا منقضی شده است.');
                if ($c['usage_limit'] !== null && (int) $c['used_count'] >= (int) $c['usage_limit']) {
                    throw new \RuntimeException('ظرفیت استفاده از این کد تخفیف تکمیل شده است.');
                }
                if ($c['min_order_amount'] !== null && $subtotal < (int) $c['min_order_amount']) {
                    throw new \RuntimeException('مبلغ سفارش برای استفاده از این کد کافی نیست.');
                }
                $discount = ($c['type'] === 'percent')
                    ? (int) round($subtotal * min(100, (int) $c['value']) / 100)
                    : (int) $c['value'];
                if ($c['max_discount'] !== null) $discount = min($discount, (int) $c['max_discount']);
                $discount = min($discount, $subtotal);
                $couponCode = $c['code'];
            }

            $total = $subtotal - $discount + $shipCost;
            $orderCode = ProductService::uniqueOrderCode();

            $orderId = Database::insert(
                "INSERT INTO orders (order_code, user_id, customer_name, customer_mobile, customer_email, province, city, postal_code,
                                     address_line, recipient_name, recipient_mobile, shipping_method_id, shipping_cost, discount_amount,
                                     coupon_code, subtotal, total, status, payment_status, payment_method, note, ip, placed_at)
                 VALUES (?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending_payment', 'unpaid', ?, ?, ?, NOW())
                [
                    $orderCode,
                    Security::sanitizeText((string) $data['customer_name']),
                    Security::sanitizeText((string) $data['customer_mobile']),
                    Security::sanitizeText((string) ($data['customer_email'] ?? '')) ?: null,
                    Security::sanitizeText((string) $data['province']),
                    Security::sanitizeText((string) $data['city']),
                    Security::sanitizeText((string) ($data['postal_code'] ?? '')),
                    Security::sanitizeText((string) $data['address_line']),
                    Security::sanitizeText((string) ($data['recipient_name'] ?? '')) ?: null,
                    Security::sanitizeText((string) ($data['recipient_mobile'] ?? '')) ?: null,
                    $shipId, $shipCost, $discount, $couponCode, $subtotal, $total,
                    $paymentMethod,
                    mb_substr(Security::sanitizeText((string) ($data['note'] ?? '')), 0, 500) ?: null,
                    $req->ip,
                ]
            );
            foreach ($lineItems as $li) {
                Database::insert(
                    "INSERT INTO order_items (order_id, product_id, variant_id, product_name, variant_name, sku, image, unit_price, qty, line_total)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    [$orderId, $li['product_id'], $li['variant_id'], $li['product_name'], $li['variant_name'], $li['sku'], $li['image'], $li['unit_price'], $li['qty'], $li['line_total']]
                );
            }
            $createdNote = $paymentMethod === 'cod' ? 'ثبت سفارش — در انتظار پرداخت هنگام تحویل' : 'ثبت سفارش';
            Database::run("INSERT INTO order_status_history (order_id, old_status, new_status, note) VALUES (?, NULL, 'pending_payment', ?)", [$orderId, $createdNote]);
            Database::commit();
        } catch (\RuntimeException $e) {
            Database::rollback();
            Response::error($e->getMessage());
        }

        ActivityLogger::log(null, 'order.created', 'order', $orderId, ['code' => $orderCode, 'total' => $total]);
        return self::find($orderId);
    }

    public static function find(int $id): array
    {
        $o = Database::one("SELECT * FROM orders WHERE id = ? LIMIT 1", [$id]);
        if ($o === null) Response::error('سفارش یافت نشد.', 404);
        return self::hydrate($o);
    }

    public static function findByCode(string $code, ?string $mobile = null): array
    {
        $o = Database::one("SELECT * FROM orders WHERE order_code = ? LIMIT 1", [$code]);
        if ($o === null || ($mobile !== null && $o['customer_mobile'] !== $mobile)) {
            Response::error('سفارشی با این کد یافت نشد.', 404);
        }
        return self::hydrate($o);
    }

    /**
     * FIX-067 — هزینه ارسال از تعرفه پنل: شهر دقیق → استان → سایر شهرها (__other__)
     * بر اساس همان shipping_config که ContentController::shippingQuote استفاده می‌کند.
     */
    public static function shippingCostFor(string $province, string $city, float $subtotal): int
    {
        $raw = Database::one("SELECT svalue FROM settings WHERE skey = 'shipping_config' LIMIT 1");
        $cfg = $raw !== null ? json_decode((string) $raw['svalue'], true) : null;
        if (!is_array($cfg) || ($cfg['mode'] ?? 'auto') === 'manual') return 0;

        $rate = null;
        foreach ($cfg['rates'] ?? [] as $r) {
            if (($r['city'] ?? '') === $city && ($r['active'] ?? true)) { $rate = $r; break; }
        }
        if ($rate === null && $province !== '') {
            foreach ($cfg['province_rates'] ?? [] as $r) {
                if (($r['province'] ?? '') === $province && ($r['active'] ?? true)) { $rate = $r; break; }
            }
        }
        if ($rate === null) {
            foreach ($cfg['rates'] ?? [] as $r) { if (($r['city'] ?? '') === '__other__') { $rate = $r; break; } }
        }
        if ($rate === null) return 0;
        if ($subtotal >= (float) ($cfg['free_above'] ?? PHP_FLOAT_MAX)) return 0;

        $km   = max(0.0, (float) ($rate['km'] ?? 0));
        $cost = (float) ($rate['base'] ?? 0) + $km * (float) ($rate['per_km'] ?? 0);
        $cost = min(max($cost, (float) ($cfg['min_cost'] ?? 0)), (float) ($cfg['max_cost'] ?? $cost));
        return (int) round($cost);
    }

    /**
     * FIX-067 — هزینه ارسال از تعرفه پنل: شهر دقیق → استان → سایر شهرها (__other__)
     * بر اساس همان shipping_config که ContentController::shippingQuote استفاده می‌کند.
     */
    public static function shippingCostFor(string $province, string $city, float $subtotal): int
    {
        $raw = Database::one("SELECT svalue FROM settings WHERE skey = 'shipping_config' LIMIT 1");
        $cfg = $raw !== null ? json_decode((string) $raw['svalue'], true) : null;
        if (!is_array($cfg) || ($cfg['mode'] ?? 'auto') === 'manual') return 0;

        $rate = null;
        foreach ($cfg['rates'] ?? [] as $r) {
            if (($r['city'] ?? '') === $city && ($r['active'] ?? true)) { $rate = $r; break; }
        }
        if ($rate === null && $province !== '') {
            foreach ($cfg['province_rates'] ?? [] as $r) {
                if (($r['province'] ?? '') === $province && ($r['active'] ?? true)) { $rate = $r; break; }
            }
        }
        if ($rate === null) {
            foreach ($cfg['rates'] ?? [] as $r) { if (($r['city'] ?? '') === '__other__') { $rate = $r; break; } }
        }
        if ($rate === null) return 0;
        if ($subtotal >= (float) ($cfg['free_above'] ?? PHP_FLOAT_MAX)) return 0;

        $km   = max(0.0, (float) ($rate['km'] ?? 0));
        $cost = (float) ($rate['base'] ?? 0) + $km * (float) ($rate['per_km'] ?? 0);
        $cost = min(max($cost, (float) ($cfg['min_cost'] ?? 0)), (float) ($cfg['max_cost'] ?? $cost));
        return (int) round($cost);
    }

    /**
     * FIX-067 — هزینه ارسال از تعرفه پنل: شهر دقیق → استان → سایر شهرها (__other__)
     * بر اساس همان shipping_config که ContentController::shippingQuote استفاده می‌کند.
     */
    public static function shippingCostFor(string $province, string $city, float $subtotal): int
    {
        $raw = Database::one("SELECT svalue FROM settings WHERE skey = 'shipping_config' LIMIT 1");
        $cfg = $raw !== null ? json_decode((string) $raw['svalue'], true) : null;
        if (!is_array($cfg) || ($cfg['mode'] ?? 'auto') === 'manual') return 0;

        $rate = null;
        foreach ($cfg['rates'] ?? [] as $r) {
            if (($r['city'] ?? '') === $city && ($r['active'] ?? true)) { $rate = $r; break; }
        }
        if ($rate === null && $province !== '') {
            foreach ($cfg['province_rates'] ?? [] as $r) {
                if (($r['province'] ?? '') === $province && ($r['active'] ?? true)) { $rate = $r; break; }
            }
        }
        if ($rate === null) {
            foreach ($cfg['rates'] ?? [] as $r) { if (($r['city'] ?? '') === '__other__') { $rate = $r; break; } }
        }
        if ($rate === null) return 0;
        if ($subtotal >= (float) ($cfg['free_above'] ?? PHP_FLOAT_MAX)) return 0;

        $km   = max(0.0, (float) ($rate['km'] ?? 0));
        $cost = (float) ($rate['base'] ?? 0) + $km * (float) ($rate['per_km'] ?? 0);
        $cost = min(max($cost, (float) ($cfg['min_cost'] ?? 0)), (float) ($cfg['max_cost'] ?? $cost));
        return (int) round($cost);
    }

    private static function hydrate(array $o): array
    {
        $o['id'] = (int) $o['id'];
        $o['items'] = Database::all(
            "SELECT product_id, variant_id, product_name, variant_name, sku, image, unit_price, qty, line_total
             FROM order_items WHERE order_id = ?",
            [$o['id']]
        );
        $o['history'] = Database::all(
            "SELECT old_status, new_status, note, created_at FROM order_status_history WHERE order_id = ? ORDER BY created_at ASC",
            [$o['id']]
        );
        $o['status_label'] = self::STATUS_LABELS[$o['status']] ?? $o['status'];
        if ($o['status'] === 'pending_payment' && ($o['payment_method'] ?? 'online') === 'cod') {
            $o['status_label'] = 'در انتظار پرداخت هنگام تحویل';
        }
        $o['shipping_method'] = Database::scalar("SELECT name FROM shipping_methods WHERE id = ?", [$o['shipping_method_id']]) ?: null;
        unset($o['ip'], $o['admin_note']);
        return $o;
    }

    /** تغییر وضعیت سفارش توسط ادمین + ثبت تاریخچه */
    public static function changeStatus(int $orderId, string $newStatus, ?string $note, int $adminId, ?string $trackingCode = null): array
    {
        if (!isset(self::STATUS_LABELS[$newStatus])) {
            Response::error('وضعیت سفارش نامعتبر است.');
        }
        Database::begin();
        try {
            $o = Database::one("SELECT * FROM orders WHERE id = ? FOR UPDATE", [$orderId]);
            if ($o === null) throw new \RuntimeException('سفارش یافت نشد.');

            $sets = ["status = ?"];
            $params = [$newStatus];
            if ($trackingCode !== null && $trackingCode !== '') {
                $sets[] = "tracking_code = ?";
                $params[] = Security::sanitizeText($trackingCode);
            }
            if ($newStatus === 'paid')    { $sets[] = "paid_at = NOW()"; $sets[] = "payment_status = 'paid'"; }
            if ($newStatus === 'shipped') { $sets[] = "shipped_at = NOW()"; }
            if ($newStatus === 'delivered') { $sets[] = "delivered_at = NOW()"; }
            $params[] = $orderId;
            Database::run("UPDATE orders SET " . implode(', ', $sets) . " WHERE id = ?", $params);

            Database::insert(
                "INSERT INTO order_status_history (order_id, old_status, new_status, changed_by, note)
                 VALUES (?, ?, ?, ?, ?)",
                [$orderId, $o['status'], $newStatus, $adminId, $note]
            );
            Database::commit();
        } catch (\RuntimeException $e) {
            Database::rollback();
            Response::error($e->getMessage());
        }
        ActivityLogger::log($adminId, 'order.status_changed', 'order', $orderId, ['from' => $o['status'], 'to' => $newStatus]);
        return self::find($orderId);
    }
}
