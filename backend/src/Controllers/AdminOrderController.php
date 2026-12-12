<?php
declare(strict_types=1);

namespace ShopNiliya\Controllers;

use ShopNiliya\Core\Database;
use ShopNiliya\Core\Request;
use ShopNiliya\Core\Response;
use ShopNiliya\Services\AuthService;
use ShopNiliya\Services\OrderService;
use ShopNiliya\Services\ActivityLogger;

/** مدیریت سفارش‌ها: فهرست/جست‌وجو، جزئیات، تغییر وضعیت، کد رهگیری، مشتریان */
final class AdminOrderController
{
    public static function index(Request $req, array $params): void
    {
        AuthService::authenticate($req);
        $q = $req->query;
        $where = ["1=1"];
        $bind = [];
        if (!empty($q['q'])) {
            $where[] = "(order_code LIKE ? OR customer_name LIKE ? OR customer_mobile LIKE ? OR tracking_code LIKE ?)";
            $kw = '%' . \ShopNiliya\Core\Security::sanitizeText((string) $q['q']) . '%';
            $bind = [$kw, $kw, $kw, $kw];
        }
        if (!empty($q['status']) && isset(OrderService::STATUS_LABELS[$q['status']])) {
            $where[] = "status = ?";
            $bind[] = $q['status'];
        }
        if (!empty($q['payment_status']) && in_array($q['payment_status'], ['unpaid', 'paid', 'failed', 'refunded'], true)) {
            $where[] = "payment_status = ?";
            $bind[] = $q['payment_status'];
        }
        $page = max(1, (int) ($q['page'] ?? 1));
        $perPage = 20;
        $whereSql = implode(' AND ', $where);
        $total = (int) Database::scalar("SELECT COUNT(*) FROM orders WHERE {$whereSql}", $bind);
        $rows = Database::all(
            "SELECT id, order_code, customer_name, customer_mobile, province, city, total, status, payment_status,
                    tracking_code, created_at
             FROM orders WHERE {$whereSql}
             ORDER BY created_at DESC
             LIMIT {$perPage} OFFSET " . (($page - 1) * $perPage),
            $bind
        );
        array_walk($rows, function (&$r) {
            $r['id'] = (int) $r['id'];
            $r['total'] = (int) $r['total'];
            $r['status_label'] = OrderService::STATUS_LABELS[$r['status']] ?? $r['status'];
        });
        Response::ok(['data' => ['items' => $rows, 'total' => $total, 'page' => $page, 'pages' => (int) ceil(max(1, $total) / $perPage)]]);
    }

    public static function show(Request $req, array $params): void
    {
        $admin = AuthService::authenticate($req);
        $order = OrderService::find((int) $params['id']);
        // اطلاعات کامل برای ادمین
        $full = Database::one("SELECT * FROM orders WHERE id = ? LIMIT 1", [$order['id']]);
        $order['customer_email'] = $full['customer_email'];
        $order['recipient_name'] = $full['recipient_name'];
        $order['recipient_mobile'] = $full['recipient_mobile'];
        $order['postal_code'] = $full['postal_code'];
        $order['admin_note'] = $full['admin_note'];
        $order['payment'] = Database::one(
            "SELECT gateway, amount, status, ref_id, transaction_id, paid_at FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1",
            [$order['id']]
        );
        Response::ok(['data' => $order]);
    }

    /** تغییر وضعیت + ثبت کد رهگیری + یادداشت مدیر */
    public static function updateStatus(Request $req, array $params): void
    {
        $admin = AuthService::authenticate($req);
        $id = (int) $params['id'];
        $newStatus = (string) $req->input('status', '');
        $tracking  = $req->input('tracking_code');
        $note      = $req->input('note');
        if ($req->input('admin_note') !== null) {
            Database::run(
                "UPDATE orders SET admin_note = ? WHERE id = ?",
                [\ShopNiliya\Core\Security::sanitizeText((string) $req->input('admin_note')), $id]
            );
        }
        $order = OrderService::changeStatus($id, $newStatus, $note !== null ? \ShopNiliya\Core\Security::sanitizeText((string) $note) : null, (int) $admin['id'], $tracking !== null ? (string) $tracking : null);
        Response::ok(['data' => $order, 'message' => 'وضعیت سفارش به‌روزرسانی شد.']);
    }

    /** فهرست مشتریان با مجموع خرید و سوابق */
    public static function customers(Request $req, array $params): void
    {
        AuthService::authenticate($req);
        $q = $req->query;
        $where = ["1=1"];
        $bind = [];
        if (!empty($q['q'])) {
            $where[] = "(customer_name LIKE ? OR customer_mobile LIKE ?)";
            $kw = '%' . \ShopNiliya\Core\Security::sanitizeText((string) $q['q']) . '%';
            $bind = [$kw, $kw];
        }
        $page = max(1, (int) ($q['page'] ?? 1));
        $perPage = 20;
        $whereSql = implode(' AND ', $where);
        $total = (int) Database::scalar(
            "SELECT COUNT(DISTINCT customer_mobile) FROM orders WHERE {$whereSql}", $bind
        );
        $rows = Database::all(
            "SELECT customer_name, customer_mobile, province, city,
                    COUNT(*) AS orders_count, COALESCE(SUM(CASE WHEN payment_status='paid' THEN total ELSE 0 END),0) AS total_paid,
                    MAX(created_at) AS last_order_at
             FROM orders WHERE {$whereSql}
             GROUP BY customer_mobile, customer_name, province, city
             ORDER BY last_order_at DESC
             LIMIT {$perPage} OFFSET " . (($page - 1) * $perPage),
            $bind
        );
        array_walk($rows, function (&$r) {
            $r['orders_count'] = (int) $r['orders_count'];
            $r['total_paid'] = (int) $r['total_paid'];
        });
        Response::ok(['data' => ['items' => $rows, 'total' => $total, 'page' => $page]]);
    }

    /** سوابق سفارش یک مشتری */
    public static function customerOrders(Request $req, array $params): void
    {
        AuthService::authenticate($req);
        $mobile = (string) $params['mobile'];
        $rows = Database::all(
            "SELECT id, order_code, total, status, payment_status, created_at FROM orders
             WHERE customer_mobile = ? ORDER BY created_at DESC LIMIT 50",
            [$mobile]
        );
        array_walk($rows, function (&$r) {
            $r['id'] = (int) $r['id'];
            $r['total'] = (int) $r['total'];
            $r['status_label'] = OrderService::STATUS_LABELS[$r['status']] ?? $r['status'];
        });
        Response::ok(['data' => $rows]);
    }

    /** تأیید/رد نظرات */
    public static function moderateReviews(Request $req, array $params): void
    {
        $admin = AuthService::authenticate($req);
        $id = (int) $params['id'];
        $status = (string) $req->input('status', '');
        if (!in_array($status, ['approved', 'rejected', 'pending'], true)) {
            Response::error('وضعیت نظر نامعتبر است.');
        }
        Database::run("UPDATE reviews SET status = ? WHERE id = ?", [$status, $id]);
        // میانگین امتیاز را به‌روزرسانی کن
        $pid = Database::scalar("SELECT product_id FROM reviews WHERE id = ?", [$id]);
        if ($pid) {
            Database::run(
                "UPDATE products p SET
                   rating_avg = COALESCE((SELECT ROUND(AVG(r.rating),2) FROM reviews r WHERE r.product_id = p.id AND r.status='approved'),0),
                   rating_count = (SELECT COUNT(*) FROM reviews r WHERE r.product_id = p.id AND r.status='approved')
                 WHERE p.id = ?",
                [(int) $pid]
            );
        }
        ActivityLogger::log((int) $admin['id'], "review.{$status}", 'review', $id);
        Response::ok(['message' => 'وضعیت نظر تغییر کرد.']);
    }

    public static function reviews(Request $req, array $params): void
    {
        AuthService::authenticate($req);
        $status = (string) ($req->q('status') ?? 'pending');
        $rows = Database::all(
            "SELECT r.id, r.name, r.rating, r.comment, r.status, r.created_at, p.name AS product_name
             FROM reviews r JOIN products p ON p.id = r.product_id
             WHERE r.status = ?
             ORDER BY r.created_at DESC LIMIT 100",
            [in_array($status, ['pending', 'approved', 'rejected'], true) ? $status : 'pending']
        );
        array_walk($rows, fn(&$r) => $r['id'] = (int) $r['id']);
        Response::ok(['data' => $rows]);
    }
}
