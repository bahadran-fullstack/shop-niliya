<?php
declare(strict_types=1);

namespace ShopNiliya\Services;

use ShopNiliya\Core\Database;

/** آمار داشبورد مدیریت */
final class StatsService
{
    public static function dashboard(): array
    {
        // FIX-069: مرزهای زمانی در PHP محاسبه می‌شود (پرتابل و ایندکس‌پسند)
        $todayStart = date('Y-m-d 00:00:00');
        $monthStart = date('Y-m-01 00:00:00');
        $today = Database::one(
            "SELECT COUNT(*) c, COALESCE(SUM(total),0) s FROM orders
             WHERE payment_status = 'paid' AND created_at >= ?",
            [$todayStart]
        );
        $month = Database::one(
            "SELECT COUNT(*) c, COALESCE(SUM(total),0) s FROM orders
             WHERE payment_status = 'paid' AND created_at >= ?",
            [$monthStart]
        );
        $statusCounts = [];
        foreach (Database::all("SELECT status, COUNT(*) c FROM orders GROUP BY status") as $r) {
            $statusCounts[$r['status']] = (int) $r['c'];
        }
        $productCount = (int) Database::scalar("SELECT COUNT(*) FROM products WHERE deleted_at IS NULL AND status = 'published'");
        $lowStock = Database::all(
            "SELECT p.id, p.name, p.slug, i.qty, i.low_stock_threshold
             FROM inventory i JOIN products p ON p.id = i.product_id
             WHERE i.variant_id IS NULL AND p.deleted_at IS NULL AND i.qty > 0 AND i.qty <= i.low_stock_threshold
             ORDER BY i.qty ASC LIMIT 10"
        );
        $outOfStock = Database::all(
            "SELECT p.id, p.name, p.slug FROM products p
             WHERE p.deleted_at IS NULL AND p.stock_status = 'out_of_stock' LIMIT 10"
        );
        $recentOrders = Database::all(
            "SELECT id, order_code, customer_name, total, status, payment_status, created_at
             FROM orders ORDER BY created_at DESC LIMIT 8"
        );

        // نمودار فروش ۱۴ روز اخیر (فقط پرداخت موفق)
        $chart = [];
        for ($i = 13; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-{$i} day"));
            $chart[] = ['date' => $d, 'total' => 0, 'orders' => 0];
        }
        foreach (Database::all(
            "SELECT substr(created_at, 1, 10) d, COUNT(*) c, COALESCE(SUM(total),0) s
             FROM orders WHERE payment_status = 'paid' AND created_at >= ?
             GROUP BY substr(created_at, 1, 10)",
            [date('Y-m-d 00:00:00', strtotime('-13 day'))]
        ) as $r) {
            foreach ($chart as &$ch) {
                if ($ch['date'] === $r['d']) { $ch['total'] = (int) $r['s']; $ch['orders'] = (int) $r['c']; }
            }
        }
        unset($ch);

        $activities = Database::all(
            "SELECT l.action, l.entity_type, l.entity_id, l.details, l.created_at, a.full_name
             FROM activity_logs l LEFT JOIN admins a ON a.id = l.admin_id
             ORDER BY l.created_at DESC LIMIT 15"
        );

        return [
            'products_count'   => $productCount,
            'orders_total'     => array_sum($statusCounts),
            'orders_by_status' => $statusCounts,
            'sales_today'      => ['orders' => (int) $today['c'], 'amount' => (int) $today['s']],
            'sales_month'      => ['orders' => (int) $month['c'], 'amount' => (int) $month['s']],
            'low_stock'        => $lowStock,
            'out_of_stock'     => $outOfStock,
            'sales_chart'      => $chart,
            'recent_orders'    => array_map(function ($o) {
                $o['id'] = (int) $o['id']; $o['total'] = (int) $o['total']; return $o;
            }, $recentOrders),
            'activities'       => $activities,
        ];
    }
}
