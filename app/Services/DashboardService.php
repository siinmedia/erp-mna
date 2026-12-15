<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

class DashboardService
{
    public static function getMetrics(): array
    {
        $db = Database::getInstance();

        // 1. Pesanan aktif
        $activeOrders = (int) $db->fetchColumn(
            "SELECT COUNT(*) FROM orders 
             WHERE status NOT IN ('Complete', 'Completed', 'Cancelled') AND deleted_at IS NULL"
        );

        // 2. Kontainer tersedia
        $availableContainers = (int) $db->fetchColumn(
            "SELECT COUNT(*) FROM containers 
             WHERE status = 'Available' AND deleted_at IS NULL"
        );

        // 3. Pesanan siap kirim
        $readyToShipOrders = (int) $db->fetchColumn(
            "SELECT COUNT(*) FROM orders 
             WHERE status IN ('Barang Ready', 'Pick Up', 'Siap Kirim') AND deleted_at IS NULL"
        );

        $vendorOrders = (int) $db->fetchColumn(
            "SELECT COUNT(*) FROM orders WHERE vendor_id IS NOT NULL AND status NOT IN ('Complete', 'Completed', 'Cancelled') AND deleted_at IS NULL"
        );
        $pendingComplaints = (int) $db->fetchColumn(
            "SELECT COUNT(DISTINCT o.id) FROM orders o WHERE o.deleted_at IS NULL AND (
               (o.complaint IS NOT NULL AND TRIM(o.complaint) <> '' AND (o.complaint_solution IS NULL OR TRIM(o.complaint_solution) = ''))
               OR EXISTS (SELECT 1 FROM shippings sx JOIN shipping_feedback sf ON sf.shipping_id = sx.id WHERE sx.order_id = o.id AND sx.deleted_at IS NULL AND sf.condition_status = 'damaged')
             )"
        );

        // 4. Selisih ongkir estimasi dan aktual (total selisih)
        $shippingDiff = (float) $db->fetchColumn(
            "SELECT COALESCE(SUM(shipping_cost_diff), 0) FROM shippings 
             WHERE actual_shipping_cost IS NOT NULL AND deleted_at IS NULL"
        );

        // 5. Total unit PO dalam produksi
        $poInProduction = (int) $db->fetchColumn(
            "SELECT COALESCE(SUM(quantity), 0) FROM purchase_orders 
             WHERE status IN ('Disetujui', 'Dikirim ke Vendor', 'Dikonfirmasi', 'Dalam Produksi') AND deleted_at IS NULL"
        );

        return [
            'active_orders'        => $activeOrders,
            'available_containers' => $availableContainers,
            'ready_to_ship_orders' => $readyToShipOrders,
            'vendor_orders'        => $vendorOrders,
            'pending_complaints'   => $pendingComplaints,
            'shipping_diff'        => $shippingDiff,
            'po_in_production'     => $poInProduction,
        ];
    }

    /**
     * 10 Pesanan terbaru untuk tabel dashboard.
     */
    public static function getRecentOrders(int $limit = 8): array
    {
        $db = Database::getInstance();
        $sql = "SELECT o.id, o.order_number, o.status, o.created_at, o.fulfillment_type, o.delivery_date,
                       l.name AS lead_name, l.mitra_id,
                       b.name AS brand_name, v.name AS vendor_name,
                       c.container_code,
                       COALESCE(o.custom_size, cs.name) AS container_size
                FROM orders o
                LEFT JOIN leads l ON l.id = o.lead_id
                LEFT JOIN brands b ON b.id = o.brand_id
                LEFT JOIN vendors v ON v.id = o.vendor_id
                LEFT JOIN containers c ON c.id = o.container_id
                LEFT JOIN container_sizes cs ON cs.id = o.container_size_id
                WHERE o.deleted_at IS NULL
                ORDER BY o.id DESC
                LIMIT :lim";

        $stmt = $db->pdo()->prepare($sql);
        $stmt->bindValue('lim', $limit, \PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * 8 Aktivitas log user terbaru untuk widget audit dashboard.
     */
    public static function getRecentActivities(int $limit = 8): array
    {
        $db = Database::getInstance();
        $sql = "SELECT a.id, a.action, a.description, a.created_at,
                       u.name AS user_name, r.name AS role_name
                FROM activity_logs a
                LEFT JOIN users u ON u.id = a.user_id
                LEFT JOIN roles r ON r.id = u.role_id
                ORDER BY a.id DESC
                LIMIT :lim";

        $stmt = $db->pdo()->prepare($sql);
        $stmt->bindValue('lim', $limit, \PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * Breakdown status pesanan & kontainer untuk monitoring visual.
     */
    public static function getStatusBreakdown(): array
    {
        $db = Database::getInstance();

        $orderBreakdown = $db->fetchAll(
            "SELECT status, COUNT(*) AS total 
             FROM orders 
             WHERE deleted_at IS NULL 
             GROUP BY status"
        );

        $containerBreakdown = $db->fetchAll(
            "SELECT status, COUNT(*) AS total 
             FROM containers 
             WHERE deleted_at IS NULL 
             GROUP BY status"
        );

        return [
            'orders'     => array_column($orderBreakdown, 'total', 'status'),
            'containers' => array_column($containerBreakdown, 'total', 'status'),
        ];
    }
}
