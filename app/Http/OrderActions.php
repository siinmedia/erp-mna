<?php

declare(strict_types=1);

use App\Core\Database;
use App\Core\Gate;
use App\Core\Response;
use App\Core\Session;
use App\Services\AuditService;
use App\Services\OrderService;
use App\Services\ShippingService;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['action'] ?? '') === 'soft_delete_order')) {
    Gate::authorize('orders.delete');
    App\Core\Csrf::verifyOrFail();
    $orderId = (int) ($_POST['order_id'] ?? 0);
    $backUrl = ordersSafeBackUrl($_POST['back'] ?? '');
    try {
        $orderNumber = Database::getInstance()->fetchColumn(
            'SELECT order_number FROM orders WHERE id = :id AND deleted_at IS NULL LIMIT 1',
            ['id' => $orderId]
        );
        if ($orderNumber === false || !AuditService::softDelete('orders', $orderId, 'Pesanan dipindahkan ke arsip: ' . (string) $orderNumber)) {
            throw new \RuntimeException('Pesanan tidak ditemukan atau sudah diarsipkan.');
        }
        Session::flash('success', 'Pesanan ' . $orderNumber . ' dipindahkan ke Riwayat Arsip.');
    } catch (\Throwable $e) {
        Session::flash('danger', 'Pesanan gagal diarsipkan: ' . $e->getMessage());
    }
    Response::redirect($backUrl);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['action'] ?? '') === 'create_from_lead')) {
    Gate::authorize('orders.manage');
    Gate::authorize('orders.create_from_lead');
    App\Core\Csrf::verifyOrFail();
    try {
        $orderId = OrderService::createFromLead($_POST);
        Session::flash('success', 'Pesanan baru berhasil dibuat. Purchasing dapat melengkapi vendor dan ukuran di detail order.');
    } catch (\Throwable $e) {
        Session::flash('danger', 'Gagal membuat pesanan: ' . $e->getMessage());
        Response::redirect('/leads.php');
    }
    Response::redirect(ordersDetailUrlById($orderId, true));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['action'] ?? '') === 'update_status')) {
    $actorRole = App\Core\Auth::roleSlug() ?? '';
    if (in_array($actorRole, ['admin', 'developer'], true)) {
        Gate::authorize('orders.manage');
    } elseif ($actorRole === 'purchasing') {
        Gate::authorizeAny(['orders.operations', 'orders.manage']);
    } elseif ($actorRole === 'logistics_leader') {
        Gate::authorize('logistics.ready');
    } else {
        App\Core\Response::abort(403, 'Akun ini tidak memiliki tugas untuk memperbarui status pesanan.');
    }
    App\Core\Csrf::verifyOrFail();
    $orderId = (int) ($_POST['order_id'] ?? 0);
    try {
        $requestedStatus = (string) ($_POST['status'] ?? '');
        if (!in_array($actorRole, ['admin', 'developer'], true)) {
            $currentOrder = Database::getInstance()->fetch(
                'SELECT o.status, o.fulfillment_type, o.package_material_status, COALESCE(NULLIF(pod.package_name_override, ""), NULLIF(l.package_name, ""), p.variant_name, "") AS package_name
                 FROM orders o LEFT JOIN package_order_details pod ON pod.order_id = o.id
                 LEFT JOIN leads l ON l.id = o.lead_id
                 LEFT JOIN packages p ON p.id = o.package_id
                 WHERE o.id = :id AND o.deleted_at IS NULL LIMIT 1',
                ['id' => $orderId]
            );
            if (
                $currentOrder === null
                || !in_array(
                    $requestedStatus,
                    ordersTransitionsForCurrentUser(
                        OrderService::allowedManualTransitions(
                            (string) $currentOrder['status'],
                            (string) ($currentOrder['fulfillment_type'] ?? 'Kontainer'),
                            (string) ($currentOrder['package_name'] ?? ''),
                            ($currentOrder['package_material_status'] ?? '') === 'Siap'
                        ),
                        (string) ($currentOrder['package_name'] ?? ''),
                        (string) ($currentOrder['package_material_status'] ?? '')
                    ),
                    true
                )
            ) {
                $message = $actorRole === 'logistics_leader'
                    ? 'Leader Logistik hanya dapat memperbarui status Barang Ready atau Pick Up sesuai tahapan order.'
                    : 'Status pesanan tidak tersedia untuk peran atau tahapan saat ini.';
                throw new \RuntimeException($message);
            }
        }
        OrderService::updateStatus($orderId, $requestedStatus, (string) ($_POST['notes'] ?? ''));
        Session::flash('success', 'Status pesanan berhasil diperbarui.');
    } catch (\Throwable $e) {
        Session::flash('danger', $e->getMessage());
    }
    $backUrl = ordersSafeBackUrl($_POST['back'] ?? '');
    if (($_POST['return_to_detail'] ?? '') === '1') {
        Response::redirect(ordersDetailUrlById($orderId, false, $backUrl));
    }
    Response::redirect($backUrl);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['action'] ?? '') === 'create_shipping')) {
    Gate::authorizeAny(['shipping.manage', 'logistics.manage']);
    App\Core\Csrf::verifyOrFail();
    $orderId = (int) ($_POST['order_id'] ?? 0);
    try {
        ShippingService::create($_POST);
        Session::flash('success', 'Pengiriman dibuat dan tercatat di detail order.');
    } catch (\Throwable $e) {
        Session::flash('danger', $e->getMessage());
    }
    Response::redirect(ordersDetailUrlById($orderId, false, ordersSafeBackUrl($_POST['back'] ?? '')));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['action'] ?? '') === 'update_shipping_status')) {
    $actorRole = App\Core\Auth::roleSlug() ?? '';
    if ($actorRole === 'purchasing') {
        Gate::authorize('shipping.manage');
    } elseif (in_array($actorRole, ['admin', 'developer'], true)) {
        Gate::authorizeAny(['shipping.manage', 'logistics.manage']);
    } else {
        App\Core\Response::abort(403, 'Status pengiriman diperbarui oleh Purchasing / Ari.');
    }
    App\Core\Csrf::verifyOrFail();
    $orderId = (int) ($_POST['order_id'] ?? 0);
    try {
        ShippingService::updateStatus((int) ($_POST['shipping_id'] ?? 0), (string) ($_POST['shipping_status'] ?? ''));
        Session::flash('success', 'Status pengiriman berhasil diperbarui.');
    } catch (\Throwable $e) {
        Session::flash('danger', $e->getMessage());
    }
    Response::redirect(ordersDetailUrlById($orderId, false, ordersSafeBackUrl($_POST['back'] ?? '')));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['action'] ?? '') === 'update_details')) {
    $actorRole = App\Core\Auth::roleSlug() ?? '';
    if ($actorRole === 'purchasing') {
        $submittedOrderId = (int) ($_POST['order_id'] ?? 0);
        $submittedPackageName = Database::getInstance()->fetchColumn(
            'SELECT COALESCE(NULLIF(pod.package_name_override, ""), NULLIF(l.package_name, ""), p.variant_name, "")
             FROM orders o LEFT JOIN package_order_details pod ON pod.order_id = o.id
             LEFT JOIN leads l ON l.id = o.lead_id LEFT JOIN packages p ON p.id = o.package_id
             WHERE o.id = :id AND o.deleted_at IS NULL LIMIT 1',
            ['id' => $submittedOrderId]
        );
        if (OrderService::isLeaderOnlyPackage((string) $submittedPackageName)) {
            App\Core\Response::abort(403, 'Paket Hemat dan Superhemat diproses oleh Leader Logistik tanpa Purchasing.');
        }
    }
    $adminFields = [
        'brand_id', 'product_name_override', 'package_name_override', 'fulfillment_type', 'customization_type',
        'custom_design_drive_url', 'custom_menu', 'custom_booth', 'custom_color', 'custom_color_detail',
        'design_version_date', 'package_source', 'package_date', 'delivery_date', 'towing_arrival_time',
        'logistics_note', 'notes', 'google_maps_url', 'complaint',
        'container_height_m', 'container_length_m', 'container_width_m',
    ];
    $purchasingFields = [
        'brand_id', 'product_name_override', 'package_name_override', 'custom_color', 'custom_color_detail',
        'container_condition', 'vendor_id', 'custom_size', 'vendor_pickup_location', 'vendor_notes',
        'estimated_shipping_cost', 'actual_shipping_cost', 'shipped_at', 'recipient_name', 'destination_address',
    ];
    $logisticsFields = [
        'goods_change_type', 'goods_change_note', 'finished_date', 'logistics_handler_id',
        'package_material_status', 'package_material_handler_id', 'package_material_note',
        'complaint_solution', 'complaint_resolved_date',
    ];
    $roleFields = match ($actorRole) {
        'admin' => $adminFields,
        'purchasing' => $purchasingFields,
        'logistics_leader' => $logisticsFields,
        'manager', 'developer' => array_merge($adminFields, $purchasingFields, $logisticsFields),
        default => [],
    };
    $allRoleFields = array_merge($adminFields, $purchasingFields, $logisticsFields);
    $submittedRoleFields = array_intersect(array_keys($_POST), $allRoleFields);
    if ($roleFields === [] || array_diff($submittedRoleFields, $roleFields) !== []) {
        App\Core\Response::abort(403, 'Akun ini hanya dapat mengubah data sesuai tanggung jawabnya.');
    }
    if (in_array($actorRole, ['admin', 'manager', 'developer'], true)) {
        Gate::authorize('orders.manage');
    } elseif ($actorRole === 'purchasing') {
        Gate::authorizeAny(['orders.operations', 'orders.manage']);
    } else {
        Gate::authorizeAny(['logistics.manage', 'logistics.assign', 'orders.complaints']);
    }
    if (array_intersect(['complaint', 'complaint_solution', 'complaint_resolved_date'], array_keys($_POST)) !== []) {
        Gate::authorize('orders.complaints');
    }
    if (array_intersect(['goods_change_type', 'goods_change_note', 'finished_date', 'logistics_handler_id', 'package_material_status', 'package_material_handler_id', 'package_material_note'], array_keys($_POST)) !== []) {
        Gate::authorizeAny(['logistics.manage', 'logistics.assign']);
    }
    if (array_intersect(['estimated_shipping_cost', 'actual_shipping_cost', 'recipient_name', 'destination_address', 'shipped_at'], array_keys($_POST)) !== []) {
        Gate::authorizeAny(['shipping.manage', 'logistics.manage']);
    }
    App\Core\Csrf::verifyOrFail();
    $orderId = (int) ($_POST['order_id'] ?? 0);
    $backUrl = ordersSafeBackUrl($_POST['back'] ?? '');
    try {
        OrderService::updateDetails($orderId, $_POST);
        Session::flash('success', 'Detail operasional pesanan berhasil diperbarui.');
    } catch (\Throwable $e) {
        Session::flash('danger', $e->getMessage());
        Response::redirect(ordersDetailUrlById($orderId, true, $backUrl));
    }
    Response::redirect(ordersDetailUrlById($orderId, false, $backUrl));
}

