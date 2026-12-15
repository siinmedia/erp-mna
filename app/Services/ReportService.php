<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

class ReportService
{
    /**
     * Ringkasan analitik pesanan operasional berdasarkan filter yang dipilih.
     */
    public static function getOrderAnalytics(array $filters = []): array
    {
        $db = Database::getInstance();
        $where = ['o.deleted_at IS NULL'];
        $params = [];

        foreach (['date_from' => ['o.created_at >= :date_from', ' 00:00:00'], 'date_to' => ['o.created_at <= :date_to', ' 23:59:59']] as $key => [$condition, $suffix]) {
            if (!empty($filters[$key])) {
                $where[] = $condition;
                $params[$key] = $filters[$key] . $suffix;
            }
        }
        if (!empty($filters['status'])) {
            $where[] = 'o.status = :status';
            $params['status'] = $filters['status'];
        }
        if (!empty($filters['brand_id'])) {
            $where[] = 'o.brand_id = :brand_id';
            $params['brand_id'] = (int) $filters['brand_id'];
        }
        if (!empty($filters['fulfillment_type'])) {
            $where[] = 'o.fulfillment_type = :fulfillment_type';
            $params['fulfillment_type'] = $filters['fulfillment_type'];
        }
        if (!empty($filters['vendor_id'])) {
            $where[] = 'o.vendor_id = :vendor_id';
            $params['vendor_id'] = (int) $filters['vendor_id'];
        }

        $from = ' FROM orders o LEFT JOIN brands b ON b.id = o.brand_id LEFT JOIN vendors v ON v.id = o.vendor_id ';
        $whereSql = implode(' AND ', $where);
        $summary = $db->fetch(
            "SELECT COUNT(*) AS total_orders,
                    SUM(CASE WHEN o.status IN ('Complete', 'Completed') THEN 1 ELSE 0 END) AS completed_orders,
                    SUM(CASE WHEN o.status NOT IN ('Complete', 'Completed', 'Cancelled') THEN 1 ELSE 0 END) AS active_orders,
                    SUM(CASE WHEN o.package_material_status = 'Siap' THEN 1 ELSE 0 END) AS materials_ready,
                    SUM(CASE WHEN o.package_material_status IS NULL OR o.package_material_status <> 'Siap' THEN 1 ELSE 0 END) AS materials_pending,
                    SUM(CASE WHEN o.complaint IS NOT NULL AND TRIM(o.complaint) <> '' AND (o.complaint_solution IS NULL OR TRIM(o.complaint_solution) = '') THEN 1 ELSE 0 END) AS open_complaints
             {$from} WHERE {$whereSql}",
            $params
        ) ?? [];

        $queryRows = fn (string $select, string $group, string $order, int $limit = 0): array => $db->fetchAll(
            "SELECT {$select} {$from} WHERE {$whereSql} GROUP BY {$group} ORDER BY {$order}" . ($limit > 0 ? ' LIMIT ' . $limit : ''),
            $params
        );

        $statuses = $queryRows('o.status AS label, COUNT(*) AS total', 'o.status', 'total DESC, label ASC');
        $brands = $queryRows("COALESCE(b.name, 'Tanpa Brand') AS label, COUNT(*) AS total", 'b.id, b.name', 'total DESC, label ASC', 10);
        $fulfillment = $queryRows("COALESCE(NULLIF(o.fulfillment_type, ''), 'Belum ditentukan') AS label, COUNT(*) AS total", 'o.fulfillment_type', 'total DESC, label ASC');
        $vendors = $queryRows("COALESCE(v.name, 'Belum ditentukan') AS label, COUNT(*) AS total", 'v.id, v.name', 'total DESC, label ASC', 10);
        $monthly = $queryRows("DATE_FORMAT(o.created_at, '%Y-%m') AS label, COUNT(*) AS total", "DATE_FORMAT(o.created_at, '%Y-%m')", 'label ASC');
        $latestOrders = $db->fetchAll(
            "SELECT o.order_number, o.status, o.fulfillment_type, o.created_at,
                    COALESCE(b.name, '-') AS brand_name, COALESCE(v.name, '-') AS vendor_name,
                    COALESCE(NULLIF(pod.package_name_override, ''), NULLIF(l.package_name, ''), p.variant_name, '-') AS package_name,
                    COALESCE(l.name, '-') AS mitra_name
             FROM orders o
             LEFT JOIN brands b ON b.id = o.brand_id
             LEFT JOIN vendors v ON v.id = o.vendor_id
             LEFT JOIN package_order_details pod ON pod.order_id = o.id
             LEFT JOIN leads l ON l.id = o.lead_id
             LEFT JOIN packages p ON p.id = o.package_id
             WHERE {$whereSql}
             ORDER BY o.created_at DESC, o.id DESC LIMIT 15",
            $params
        );

        return [
            'summary' => $summary,
            'statuses' => $statuses,
            'brands' => $brands,
            'fulfillment' => $fulfillment,
            'vendors' => $vendors,
            'monthly' => $monthly,
            'latest_orders' => $latestOrders,
        ];
    }

    /**
     * Laporan pesanan operasional lengkap dengan filter periode dan status.
     */
    public static function getOrderReport(array $filters = []): array
    {
        $db = Database::getInstance();
        $where = ['o.deleted_at IS NULL'];
        $params = [];

        if (!empty($filters['status'])) {
            $where[] = 'o.status = :st';
            $params['st'] = $filters['status'];
        }
        if (!empty($filters['brand_id'])) {
            $where[] = 'o.brand_id = :bid';
            $params['bid'] = (int) $filters['brand_id'];
        }
        if (!empty($filters['fulfillment_type'])) {
            $where[] = 'o.fulfillment_type = :fulfillment_type';
            $params['fulfillment_type'] = $filters['fulfillment_type'];
        }
        if (!empty($filters['vendor_id'])) {
            $where[] = 'o.vendor_id = :vendor_id';
            $params['vendor_id'] = (int) $filters['vendor_id'];
        }
        if (!empty($filters['date_from'])) {
            $where[] = 'o.created_at >= :dfrom';
            $params['dfrom'] = $filters['date_from'] . ' 00:00:00';
        }
        if (!empty($filters['date_to'])) {
            $where[] = 'o.created_at <= :dto';
            $params['dto'] = $filters['date_to'] . ' 23:59:59';
        }

        $whereSql = implode(' AND ', $where);
        $sql = "SELECT o.*, l.name AS lead_name, l.mitra_id, b.name AS brand_name, v.name AS vendor_name,
                       c.container_code, s.invoice_number, s.shipping_cost_diff
                FROM orders o
                LEFT JOIN leads l ON l.id = o.lead_id
                LEFT JOIN brands b ON b.id = o.brand_id
                LEFT JOIN vendors v ON v.id = o.vendor_id
                LEFT JOIN containers c ON c.id = o.container_id
                LEFT JOIN shippings s ON s.order_id = o.id
                WHERE {$whereSql}
                ORDER BY o.id DESC";

        return $db->fetchAll($sql, $params);
    }

    /**
     * Laporan audit selisih ongkir estimasi vs aktual.
     */
    public static function getShippingDiffReport(int $limit = 50): array
    {
        $db = Database::getInstance();
        $sql = "SELECT s.id AS shipping_id, s.invoice_number, o.order_number,
                       COALESCE(NULLIF(s.recipient_name, ''), l.name, '-') AS recipient_name,
                       COALESCE(s.estimated_shipping_cost, pod.estimated_shipping_cost) AS estimated_shipping_cost,
                       COALESCE(s.actual_shipping_cost, pod.actual_shipping_cost) AS actual_shipping_cost,
                       COALESCE(s.shipping_cost_diff,
                           COALESCE(s.actual_shipping_cost, pod.actual_shipping_cost)
                           - COALESCE(s.estimated_shipping_cost, pod.estimated_shipping_cost)) AS shipping_cost_diff,
                       COALESCE(s.status, o.status) AS status,
                       l.name AS lead_name
                FROM orders o
                LEFT JOIN shippings s ON s.order_id = o.id AND s.deleted_at IS NULL
                LEFT JOIN package_order_details pod ON pod.order_id = o.id
                LEFT JOIN leads l ON l.id = o.lead_id
                WHERE o.deleted_at IS NULL
                  AND COALESCE(s.actual_shipping_cost, pod.actual_shipping_cost) IS NOT NULL
                ORDER BY COALESCE(s.updated_at, s.created_at, o.updated_at, o.created_at) DESC, o.id DESC
                LIMIT :lim";

        $stmt = $db->pdo()->prepare($sql);
        $stmt->bindValue('lim', $limit, \PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * Riwayat arsip data (Soft Deleted records) untuk audit pemulihan.
     */
    public static function getArchivedRecords(string $table = 'orders', int $limit = 50): array
    {
        if (!in_array($table, ['orders', 'purchase_orders', 'containers', 'leads', 'shippings'], true)) {
            return [];
        }

        $db = Database::getInstance();
        $sql = "SELECT t.*, u.name AS deleted_by_name
                FROM `{$table}` t
                LEFT JOIN users u ON u.id = t.deleted_by
                WHERE t.deleted_at IS NOT NULL
                ORDER BY t.deleted_at DESC
                LIMIT :lim";

        $stmt = $db->pdo()->prepare($sql);
        $stmt->bindValue('lim', $limit, \PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }
}
