<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/Support/OrderPageFunctions.php';

use App\Core\Auth;
use App\Core\Database;
use App\Core\Gate;
use App\Core\Response;
use App\Services\MasterService;
use App\Services\OrderService;
use App\Services\ShippingService;
use App\Services\StockService;

Auth::requireAuth();
Gate::authorize('orders.view');
require dirname(__DIR__) . '/app/Http/OrderActions.php';

$db = Database::getInstance();
$stockSchemaReady = StockService::supportsUnitInventory();
$detailParam = trim((string) ($_GET['order'] ?? $_GET['detail'] ?? ''));
$detailBackUrl = ordersSafeBackUrl($_GET['back'] ?? '');
$detailId = 0;
if ($detailParam !== '' && ctype_digit($detailParam)) {
    $detailId = (int) $detailParam;
} elseif ($detailParam !== '' && strlen($detailParam) <= 100) {
    $detailId = (int) $db->fetchColumn(
        'SELECT id FROM orders WHERE order_number = :number AND deleted_at IS NULL LIMIT 1',
        ['number' => $detailParam]
    );
}
if ($detailParam === '' || $detailId < 1) {
    Response::abort(404, 'Pesanan tidak ditemukan.');
}

$orderPackageOptionGroups = [];
if ($detailId > 0) {
    $containerDetailFields = $stockSchemaReady
        ? 'c.unit_category AS container_category, c.unit_model AS container_model'
        : 'NULL AS container_category, NULL AS container_model';
    $detailContainerVendorExpr = $stockSchemaReady ? 'COALESCE(c.vendor_id, source_po.vendor_id)' : 'source_po.vendor_id';
    $orderDetail = $db->fetch(
        "SELECT o.*, l.name AS lead_name, l.mitra_id, l.phone, l.email, l.address, l.domisili,
                l.external_lead_id, l.product_name, l.package_name, l.closing_date, l.raw_payload,
                pod.product_name_override, pod.package_name_override,
                pod.google_maps_url AS package_google_maps_url,
                pod.estimated_shipping_cost AS order_estimated_shipping_cost,
                pod.actual_shipping_cost AS order_actual_shipping_cost,
                pod.feedback AS order_feedback,
                b.name AS brand_name, COALESCE(v.name, source_vendor.name) AS vendor_name,
                lh.name AS logistics_handler_name,
                pmh.name AS package_material_handler_name,
                pt.name AS package_type_name, p.variant_name,
                c.container_code, " . $containerDetailFields . ",
                COALESCE(o.custom_size, cs.name, p.custom_size) AS container_size,
                s.invoice_number, s.recipient_name, s.destination_address,
                COALESCE(s.google_maps_url, pod.google_maps_url) AS google_maps_url,
                s.status AS shipping_status, s.estimated_shipping_cost, s.actual_shipping_cost,
                s.id AS shipping_id, s.shipped_at, s.delivered_at, s.courier_name,
                sf.condition_status AS shipping_feedback_status,
                sf.complaint AS shipping_feedback_complaint,
                sf.reporter_name AS shipping_feedback_reporter,
                sf.submitted_at AS shipping_feedback_submitted_at
         FROM orders o
         LEFT JOIN leads l ON l.id = o.lead_id
         LEFT JOIN brands b ON b.id = o.brand_id
         LEFT JOIN vendors v ON v.id = o.vendor_id
         LEFT JOIN package_order_details pod ON pod.order_id = o.id
         LEFT JOIN packages p ON p.id = o.package_id
         LEFT JOIN package_types pt ON pt.id = p.package_type_id
         LEFT JOIN containers c ON c.id = o.container_id
         LEFT JOIN purchase_orders source_po ON source_po.id = c.po_id
         LEFT JOIN vendors source_vendor ON source_vendor.id = " . $detailContainerVendorExpr . "
         LEFT JOIN logistics_handlers lh ON lh.id = o.logistics_handler_id
         LEFT JOIN logistics_handlers pmh ON pmh.id = o.package_material_handler_id
         LEFT JOIN container_sizes cs ON cs.id = o.container_size_id
         LEFT JOIN shippings s ON s.order_id = o.id AND s.deleted_at IS NULL
         LEFT JOIN shipping_feedback sf ON sf.shipping_id = s.id
         WHERE o.id = :id AND o.deleted_at IS NULL
         LIMIT 1",
        ['id' => $detailId]
    );
    if ($orderDetail === null) {
        Response::abort(404, 'Pesanan tidak ditemukan.');
    }

    $orderFeedbackText = trim((string) ($orderDetail['complaint'] ?? ''))
        ?: trim((string) ($orderDetail['shipping_feedback_complaint'] ?? ''))
        ?: trim((string) ($orderDetail['order_feedback'] ?? ''));

    $detailFeedbackImages = [];
    if (!empty($orderDetail['shipping_id']) && $orderDetail['shipping_feedback_status'] === 'damaged' && ShippingService::supportsFeedbackImages()) {
        $detailFeedbackImages = $db->fetchAll(
            'SELECT id FROM shipping_feedback_images WHERE feedback_id = (SELECT id FROM shipping_feedback WHERE shipping_id = :shipping_id LIMIT 1) ORDER BY id',
            ['shipping_id' => $orderDetail['shipping_id']]
        );
    }

    $detailBaseUrl = '/order-detail.php?' . http_build_query([
        'order' => (string) $orderDetail['order_number'],
        'back'  => $detailBackUrl,
    ]);
    $detailEditUrl = $detailBaseUrl . '&edit=1';

    $orderBrandOptions = MasterService::getAllBrands();
    $brandPackageSettingsReady = MasterService::supportsBrandPackageTypes();
    $brandPackageOptionsByBrand = MasterService::getBrandPackageNamesByBrand();
    $effectiveBrandId = (int) ($orderDetail['brand_id'] ?? 0);
    $knownBrandIds = array_map('intval', array_column($orderBrandOptions, 'id'));
    if (!in_array($effectiveBrandId, $knownBrandIds, true)) {
        $brandNamesToMatch = [
            $orderDetail['product_name_override'] ?? '',
            $orderDetail['product_name'] ?? '',
            $orderDetail['brand_name'] ?? '',
        ];
        foreach ($orderBrandOptions as $brandOption) {
            foreach ($brandNamesToMatch as $brandNameToMatch) {
                if (mb_strtolower(trim((string) $brandOption['name'])) === mb_strtolower(trim((string) $brandNameToMatch))) {
                    $effectiveBrandId = (int) $brandOption['id'];
                    break 2;
                }
            }
        }
    }

    $effectiveBrandName = '';
    foreach ($orderBrandOptions as $brandOption) {
        if ((int) $brandOption['id'] === $effectiveBrandId) {
            $effectiveBrandName = (string) $brandOption['name'];
            break;
        }
    }

    $currentPackageDisplayName = trim((string) (
        $orderDetail['package_name_override'] ?? $orderDetail['package_name'] ?? $orderDetail['variant_name'] ?? ''
    ));
    $orderPackageOptionGroups = $brandPackageOptionsByBrand;
    if ($effectiveBrandId > 0 && $currentPackageDisplayName !== '' && $effectiveBrandId === (int) ($orderDetail['brand_id'] ?? 0)) {
        $currentBrandPackages = $orderPackageOptionGroups[$effectiveBrandId] ?? [];
        if (!in_array($currentPackageDisplayName, $currentBrandPackages, true)) {
            $orderPackageOptionGroups[$effectiveBrandId][] = $currentPackageDisplayName;
        }
    } elseif ($effectiveBrandId === 0 && $currentPackageDisplayName !== '') {
        $orderPackageOptionGroups[0] = [$currentPackageDisplayName];
    }

    $closingPayload = json_decode((string) ($orderDetail['raw_payload'] ?? ''), true);
    $closingInvoiceNumber = is_array($closingPayload) ? ($closingPayload['nomor_faktur'] ?? null) : null;
    $closingAdminHandle = is_array($closingPayload) ? ($closingPayload['admin_handle'] ?? null) : null;

    $statusHistory = $db->fetchAll(
        'SELECT h.from_status, h.to_status, h.notes, h.created_at, u.name AS actor_name, r.slug AS actor_role
         FROM order_status_histories h
         LEFT JOIN users u ON u.id = h.actor_id
         LEFT JOIN roles r ON r.id = u.role_id
         WHERE h.order_id = :id
         ORDER BY h.id ASC',
        ['id' => $detailId]
    );

    $operationLogs = $db->fetchColumn("SHOW TABLES LIKE 'order_operation_logs'")
        ? $db->fetchAll(
            'SELECT l.action, l.note, l.created_at, u.name AS actor_name, r.slug AS actor_role
             FROM order_operation_logs l
             LEFT JOIN users u ON u.id = l.actor_id
             LEFT JOIN roles r ON r.id = u.role_id
             WHERE l.order_id = :id
               AND l.action <> \'status_updated\'
             ORDER BY l.id DESC
             LIMIT 50',
            ['id' => $detailId]
        )
        : [];

    $productionActor = static function (array $entry): string {
        if (($entry['actor_role'] ?? '') === 'developer') {
            return 'Administrator Sistem';
        }
        return trim((string) ($entry['actor_name'] ?? '')) ?: 'Sistem';
    };
    $productionStatus = static fn (?string $status): string => match ($status) {
        'Request' => 'Permintaan Diproses',
        'Barang Ready' => 'Barang Siap',
        'Pick Up' => 'Sudah Dijemput',
        'Complete' => 'Selesai',
        'Cancelled' => 'Dibatalkan',
        'Completed' => 'Selesai',
        'Canceled' => 'Dibatalkan',
        'Shipped' => 'Dalam Perjalanan',
        'Delivered' => 'Sampai',
        'Prepared' => 'Disiapkan',
        default => $status ?? 'Mulai',
    };
    foreach ($operationLogs as &$operationLog) {
        $operationLog['action_label'] = match ($operationLog['action']) {
            'details_updated' => 'Data Pesanan Diperbarui',
            'shipping_created' => 'Faktur Pengiriman Dibuat',
            default => ucwords(str_replace('_', ' ', (string) $operationLog['action'])),
        };
        if ($operationLog['action'] === 'details_updated' && ($operationLog['note'] ?? '') === 'Detail operasional pesanan diperbarui.') {
            $operationLog['note'] = 'Informasi pesanan diperbarui.';
        } elseif ($operationLog['action'] === 'shipping_created') {
            $operationLog['note'] = preg_replace('/^Catatan pengiriman dibuat:/', 'Faktur pengiriman diterbitkan:', (string) ($operationLog['note'] ?? ''));
        }
    }
    unset($operationLog);
    foreach ($statusHistory as &$historyEntry) {
        $historyEntry['display_notes'] = preg_replace(
            '/^Pesanan dibuat dari Lead #/',
            'Pesanan dibuat dari data CRM #',
            (string) ($historyEntry['notes'] ?? '')
        );
    }
    unset($historyEntry);

    $currentPackageName = trim((string) (($orderDetail['package_name_override'] ?? '') ?: (($orderDetail['package_name'] ?? '') ?: ($orderDetail['variant_name'] ?? ''))));
    $leaderOnlyPackage = OrderService::isLeaderOnlyPackage($currentPackageName);
    $manualOrderTransitions = ordersTransitionsForCurrentUser(
        OrderService::allowedManualTransitions(
            (string) $orderDetail['status'],
            (string) ($orderDetail['fulfillment_type'] ?? 'Kontainer'),
            $currentPackageName,
            ($orderDetail['package_material_status'] ?? '') === 'Siap'
        ),
        $currentPackageName,
        (string) ($orderDetail['package_material_status'] ?? '')
    );

    $shippingTransitionOptions = match ((string) ($orderDetail['shipping_status'] ?? '')) {
        'Prepared' => ['Shipped'],
        'Shipped'  => ['Delivered'],
        default    => [],
    };

    $orderFlow = [
        ['label' => 'Pesanan Tercatat', 'statuses' => ['Draft']],
        ['label' => $leaderOnlyPackage ? 'Persiapan Paket' : 'Vendor Booth & Unit', 'statuses' => ['Diproses', 'Request', 'Menunggu Dikirim', 'Menunggu Kontainer']],
        ['label' => 'Barang Ready / Pickup', 'statuses' => ['Barang Ready', 'Pick Up', 'Siap Kirim']],
        ['label' => 'Dalam Perjalanan', 'statuses' => ['Dalam Perjalanan', 'Shipped', 'Sampai']],
        ['label' => 'Selesai', 'statuses' => ['Complete', 'Completed']],
    ];
    $currentFlowStep = 0;
    foreach ($orderFlow as $index => $flowStep) {
        if (in_array((string) $orderDetail['status'], $flowStep['statuses'], true)) {
            $currentFlowStep = $index;
            break;
        }
        $currentFlowStep = min($index + 1, count($orderFlow) - 1);
    }
    $isOrderCancelled = $orderDetail['status'] === 'Cancelled';

    $productVendorReference = array_map(
        static fn (array $product): array => [
            $product['category_name'],
            $product['product_name'],
            $product['vendor_name'] ?? 'Belum ditentukan',
        ],
        StockService::getProductCatalog(true)
    );

    $detailProductNames = array_map(
        static fn (mixed $name): string => mb_strtolower(trim((string) $name)),
        [
            $orderDetail['product_name_override'] ?? '',
            $orderDetail['package_name_override'] ?? '',
            $orderDetail['product_name'] ?? '',
            $orderDetail['package_name'] ?? '',
            $orderDetail['variant_name'] ?? '',
        ]
    );

    $matchedProductVendor = null;
    foreach ($productVendorReference as $referenceRow) {
        if (in_array(mb_strtolower($referenceRow[1]), $detailProductNames, true)) {
            $matchedProductVendor = $referenceRow;
            break;
        }
    }

    $currentRole = Auth::roleSlug() ?? '';
    if ($currentRole === 'purchasing' && ($orderDetail['package_material_status'] ?? 'Belum Disiapkan') !== 'Siap') {
        $manualOrderTransitions = array_values(array_diff($manualOrderTransitions, ['Complete']));
    }
    $isManager = $currentRole === 'manager' && Gate::allows('orders.manage');
    $canEditAdminOrder = ($currentRole === 'admin' && Gate::allows('orders.manage')) || $isManager;
    if ($currentRole === 'purchasing' && $leaderOnlyPackage) {
        Response::abort(403, 'Paket Hemat dan Superhemat ditangani oleh Leader Logistik.');
    }
    $canEditPurchasingOrder = $currentRole === 'purchasing'
        && (Gate::allows('orders.operations') || Gate::allows('orders.manage'));
    $canEditPurchasingOrder = $canEditPurchasingOrder && !$leaderOnlyPackage;
    $canEditPurchasingOrder = $canEditPurchasingOrder || $isManager;
    $canEditLogisticsDetails = $currentRole === 'logistics_leader'
        && (Gate::allows('logistics.manage') || Gate::allows('logistics.assign') || Gate::allows('orders.complaints'));
    $canEditOrderDetails = $canEditAdminOrder || $canEditPurchasingOrder;
    $editMode = ($_GET['edit'] ?? '') === '1' && ($canEditOrderDetails || $canEditLogisticsDetails);
    $canEditShipping = Gate::allowsAny(['shipping.manage', 'logistics.manage']);
    $canUpdateShippingStatus = ($currentRole === 'purchasing' && Gate::allows('shipping.manage'))
        || (in_array($currentRole, ['admin', 'developer'], true) && Gate::allowsAny(['shipping.manage', 'logistics.manage']));
    $canManageLogistics = Gate::allows('logistics.manage');
    $canManageComplaints = Gate::allows('orders.complaints');
    $canAssignLogistics = Gate::allows('logistics.assign') || $canManageLogistics;
    $vendorOptions = [];
    $logisticsHandlers = [];

    if ($editMode && $canEditPurchasingOrder) {
        $vendorOptions = $db->fetchAll(
            'SELECT id, code, name FROM vendors WHERE deleted_at IS NULL AND (is_active = 1 OR id = :current_id) ORDER BY name ASC',
            ['current_id' => (int) ($orderDetail['vendor_id'] ?? 0)]
        );
    }
    if ($editMode && $canAssignLogistics && $db->fetchColumn("SHOW TABLES LIKE 'logistics_handlers'")) {
        $logisticsHandlers = $db->fetchAll('SELECT id, name FROM logistics_handlers WHERE is_active = 1 ORDER BY name');
    }

    $pageTitle = 'Detail Pemesanan ' . $orderDetail['order_number'];
    $activeMenu = 'orders';
    $pageClass = 'package-orders-page package-detail-page';
    ob_start();
    ?>

    <style>
      #editDesignFields[hidden],
      #editDesignVersionField[hidden],
      #editTowingField[hidden],
      #editCustomColorDetail[hidden],
      #editCustomOptionsRow[hidden],
      #editCustomColorField[hidden],
      #orderCustomSizeField[hidden],
      #orderScheduleSection[hidden],
      #editPackageDateField[hidden],
      #editDeliveryDateHint[hidden],
      #editContainerDimensions[hidden],
      #purchasingContainerSizeCheck[hidden],
      #orderContainerConditionField[hidden],
      #orderPurchasingColorDetail[hidden] {
        display: none !important;
      }

      /* Full-View Tanpa Card & Compact Padding */
      body.package-detail-page {
        width: 100%;
        color: #0f172a;
      }

      body.package-detail-page .app-main {
        background: #ffffff;
      }

      body.package-detail-page .app-content {
        padding: 18px 24px 30px !important;
        max-width: none;
      }

      .package-material-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 12px;
        margin: 0;
      }
      .package-material-grid div { min-width: 0; }
      .package-material-grid dt { color: #64748b; font-size: 11.5px; margin-bottom: 2px; }
      .package-material-grid dd { margin: 0; font-size: 13px; font-weight: 600; color: #0f172a; overflow-wrap: anywhere; }
      @media (max-width: 720px) { .package-material-grid { grid-template-columns: 1fr; gap: 10px; } }

      /* Compact Header */
      body.package-detail-page .page-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-end;
        gap: 12px;
        flex-wrap: wrap;
        padding: 0 0 12px !important;
        margin-bottom: 0 !important;
        border-bottom: 1px solid #e2e8f0;
      }

      body.package-detail-page .detail-breadcrumb {
        display: flex;
        align-items: center;
        gap: 7px;
        margin-bottom: 4px;
        font-size: 12px;
        color: #64748b;
      }

      body.package-detail-page .detail-breadcrumb a {
        color: #64748b;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 5px;
        font-weight: 500;
      }

      body.package-detail-page .detail-breadcrumb a:hover {
        color: #2563eb;
      }

      body.package-detail-page .detail-title-row {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
      }

      body.package-detail-page .detail-title-row h1 {
        margin: 0;
        font-size: 21px !important;
        font-weight: 700;
        letter-spacing: -0.02em;
        line-height: 1.2;
        color: #0f172a;
      }

      body.package-detail-page .detail-header-actions {
        display: flex;
        align-items: center;
        gap: 7px;
        flex-wrap: wrap;
      }

      body.package-detail-page .detail-header-actions .btn {
        min-height: 36px;
        padding: 0 12px;
        font-size: 12.5px;
      }

      /* Flat Sections (Tanpa Card) */
      body.package-detail-page .orders-clean-section {
        width: 100%;
        padding: 14px 0;
        border-bottom: 1px solid #e2e8f0;
        background: transparent;
      }

      body.package-detail-page .orders-clean-section:last-of-type {
        border-bottom: 0;
        padding-bottom: 8px;
      }

      body.package-detail-page .detail-section-head {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
        margin-bottom: 10px;
      }

      body.package-detail-page .detail-section-title {
        font-size: 14px;
        font-weight: 700;
        color: #0f172a;
        margin: 0 0 1px 0;
        display: flex;
        align-items: center;
        gap: 7px;
      }

      body.package-detail-page .detail-section-subtitle {
        font-size: 12px;
        color: #64748b;
        margin: 0;
      }

      body.package-detail-page .detail-status-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 4px 10px;
        border-radius: 999px;
        background: #eff6ff;
        border: 1px solid #bfdbfe;
        font-size: 11.5px;
        font-weight: 600;
        color: #1d4ed8;
      }

      /* Flat Column Block (Tanpa Border/Shadow Card) */
      body.package-detail-page .detail-card {
        background: transparent;
        border: 0;
        border-radius: 0;
        box-shadow: none;
        overflow: visible;
        display: flex;
        flex-direction: column;
      }

      body.package-detail-page .detail-card-head {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 0 0 8px;
        margin-bottom: 2px;
        background: transparent;
        border-bottom: 1px solid #e2e8f0;
      }

      body.package-detail-page .detail-card-icon {
        width: 24px;
        height: 24px;
        border-radius: 6px;
        background: #eff6ff;
        color: #2563eb;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 11.5px;
        flex-shrink: 0;
      }

      body.package-detail-page .detail-card-head h3 {
        margin: 0;
        font-size: 12px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.045em;
        color: #0f172a;
      }

      body.package-detail-page .detail-card-body {
        padding: 0;
        flex: 1 1 auto;
      }

      body.package-detail-page .detail-card-footer {
        margin-top: 8px;
        padding: 7px 10px;
        background: #eff6ff;
        border-left: 3px solid #2563eb;
        font-size: 11.5px;
        color: #1e3a8a;
      }

      /* Flat Progress Stepper */
      body.package-detail-page .detail-flow-card {
        background: transparent;
        border: 0;
        border-radius: 0;
        padding: 4px 0 2px;
        box-shadow: none;
      }

      body.package-detail-page .detail-flow-list {
        display: grid;
        grid-template-columns: repeat(5, minmax(0, 1fr));
        gap: 8px;
        list-style: none;
        padding: 0;
        margin: 0;
        position: relative;
      }

      body.package-detail-page .detail-flow-step {
        position: relative;
        display: flex;
        flex-direction: column;
        align-items: center;
        text-align: center;
        gap: 6px;
      }

      body.package-detail-page .detail-flow-step:not(:last-child)::after {
        content: "";
        position: absolute;
        top: 14px;
        left: calc(50% + 18px);
        right: calc(-50% + 18px);
        height: 2px;
        background: #e2e8f0;
        z-index: 0;
      }

      body.package-detail-page .detail-flow-step.complete:not(:last-child)::after {
        background: #10b981;
      }

      body.package-detail-page .detail-flow-circle {
        position: relative;
        z-index: 1;
        width: 28px;
        height: 28px;
        border-radius: 50%;
        background: #ffffff;
        border: 2px solid #cbd5e1;
        color: #64748b;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 11px;
        font-weight: 700;
      }

      body.package-detail-page .detail-flow-step.complete .detail-flow-circle {
        background: #059669;
        border-color: #059669;
        color: #ffffff;
      }

      body.package-detail-page .detail-flow-step.current .detail-flow-circle {
        background: #2563eb;
        border-color: #2563eb;
        color: #ffffff;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.16);
      }

      body.package-detail-page .detail-flow-label {
        font-size: 11.5px;
        font-weight: 600;
        color: #475569;
        line-height: 1.3;
      }

      body.package-detail-page .detail-flow-step.complete .detail-flow-label {
        color: #047857;
      }

      body.package-detail-page .detail-flow-step.current .detail-flow-label {
        color: #1d4ed8;
        font-weight: 700;
      }

      body.package-detail-page .detail-cancelled-alert {
        padding: 10px 14px;
        border-radius: 6px;
        background: #fef2f2;
        border: 1px solid #fecaca;
        border-left: 3px solid #dc2626;
        color: #b91c1c;
        font-size: 12.5px;
        font-weight: 600;
        display: flex;
        align-items: center;
        gap: 8px;
      }

      /* Grids for Information Columns */
      body.package-detail-page .detail-info-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 22px;
        align-items: start;
      }

      body.package-detail-page .detail-sub-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 22px;
        margin-top: 16px;
        padding-top: 14px;
        border-top: 1px solid #e2e8f0;
        align-items: start;
      }

      /* Key-Value Compact Tables */
      body.package-detail-page .table-responsive {
        width: 100%;
        background: transparent;
        border: 0;
        border-radius: 0;
        box-shadow: none;
        padding: 0;
        overflow-x: auto;
      }

      body.package-detail-page .detail-info-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 12.5px;
        line-height: 1.4;
        table-layout: fixed;
      }

      body.package-detail-page .detail-info-table th,
      body.package-detail-page .detail-info-table td {
        padding: 6px 4px;
        border-bottom: 1px solid #f1f5f9;
        vertical-align: top;
        text-align: left;
      }

      body.package-detail-page .detail-info-table tr:last-child th,
      body.package-detail-page .detail-info-table tr:last-child td {
        border-bottom: 0;
      }

      body.package-detail-page .detail-info-table th {
        width: 40%;
        color: #64748b;
        font-weight: 500;
        padding-left: 0;
        padding-right: 8px;
      }

      body.package-detail-page .detail-info-table td {
        width: 60%;
        color: #0f172a;
        font-weight: 600;
        overflow-wrap: anywhere;
        word-break: break-word;
        padding-right: 0;
      }

      body.package-detail-page .detail-sub-grid .detail-info-table th {
        width: 28%;
      }

      body.package-detail-page .detail-sub-grid .detail-info-table td {
        width: 72%;
      }

      body.package-detail-page .detail-info-table td.is-soft {
        font-weight: 500;
        color: #334155;
      }

      body.package-detail-page .detail-info-table tbody tr:hover {
        background: #f8fafc;
      }

      body.package-detail-page .detail-mitra-badge {
        display: inline-block;
        background: #eff6ff;
        color: #1d4ed8;
        padding: 1px 7px;
        border-radius: 4px;
        font-size: 11px;
        font-weight: 700;
      }

      /* Flat Data Tables (Shipping summary, Status History, Operation Logs) */
      body.package-detail-page .detail-table-card {
        background: transparent;
        border: 0;
        border-radius: 0;
        box-shadow: none;
        overflow: visible;
      }

      body.package-detail-page .detail-data-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 12.5px;
        line-height: 1.4;
      }

      body.package-detail-page .detail-data-table thead th {
        background: #f8fafc;
        border-top: 1px solid #e2e8f0;
        border-bottom: 1px solid #e2e8f0;
        padding: 8px 10px;
        font-size: 10.5px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #64748b;
        text-align: left;
        white-space: nowrap;
      }

      body.package-detail-page .detail-data-table tbody td {
        padding: 8px 10px;
        border-bottom: 1px solid #f1f5f9;
        vertical-align: middle;
        color: #0f172a;
      }

      body.package-detail-page .detail-data-table tbody tr:last-child td {
        border-bottom: 0;
      }

      body.package-detail-page .detail-data-table tbody tr:hover {
        background: #f8fafc;
      }

      body.package-detail-page .detail-data-table .col-time {
        width: 165px;
        white-space: nowrap;
        color: #475569;
        font-variant-numeric: tabular-nums;
      }

      body.package-detail-page .detail-data-table .col-actor {
        width: 175px;
        font-weight: 600;
      }

      body.package-detail-page .detail-data-table .col-status {
        width: 245px;
      }

      body.package-detail-page .detail-data-table .col-empty {
        text-align: center;
        padding: 18px 12px;
        color: #64748b;
      }

      body.package-detail-page .status-arrow-chip {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        flex-wrap: wrap;
      }

      body.package-detail-page .status-from-pill {
        color: #64748b;
        font-size: 11.5px;
        font-weight: 500;
      }

      body.package-detail-page .status-to-pill {
        display: inline-block;
        padding: 2px 7px;
        border-radius: 4px;
        background: #eff6ff;
        color: #1d4ed8;
        font-size: 11.5px;
        font-weight: 700;
      }

      /* Flat Compact Edit Form */
      body.package-detail-page .edit-notice-banner {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        margin-bottom: 14px;
        padding: 10px 12px;
        border-radius: 6px;
        border: 1px solid #bfdbfe;
        border-left: 3px solid #2563eb;
        background: #eff6ff;
        font-size: 12px;
        color: #1e293b;
      }

      body.package-detail-page .edit-notice-banner p {
        margin: 2px 0 0;
        color: #475569;
      }

      body.package-detail-page .edit-columns-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 22px;
        align-items: start;
        margin-bottom: 14px;
      }

      body.package-detail-page .edit-columns-grid.edit-columns-single {
        grid-template-columns: minmax(0, 1fr);
        max-width: 920px;
      }

      body.package-detail-page .edit-columns-grid.edit-columns-single > div:first-child {
        display: none;
      }

      body.package-detail-page .edit-panel-card {
        background: transparent;
        border: 0;
        border-radius: 0;
        padding: 0;
        box-shadow: none;
      }

      body.package-detail-page .edit-column-title {
        font-size: 12.5px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #0f172a;
        margin: 0 0 12px 0;
        padding-bottom: 8px;
        border-bottom: 1px solid #e2e8f0;
        display: flex;
        align-items: center;
        gap: 8px;
      }

      body.package-detail-page .lead-section-title {
        margin: 0 0 8px;
        font-size: 12px;
        font-weight: 700;
        color: #0f172a;
      }

      body.package-detail-page .form-grid-2 {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
        margin-bottom: 10px;
        align-items: start;
      }

      body.package-detail-page .form-grid-3 {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 10px;
        margin-bottom: 6px;
        align-items: start;
      }

      body.package-detail-page .form-group {
        margin-bottom: 10px;
      }

      body.package-detail-page .form-group label,
      body.package-detail-page .form-grid-2 label,
      body.package-detail-page .form-grid-3 label,
      body.package-detail-page .status-form-grid label,
      body.package-detail-page .shipping-create-grid label,
      body.package-detail-page .shipping-status-form label {
        display: block;
        font-size: 11.5px;
        font-weight: 600;
        margin-bottom: 4px;
        color: #334155;
      }

      body.package-detail-page .form-grid-2 > div,
      body.package-detail-page .form-grid-3 > div,
      body.package-detail-page .edit-columns-grid > div {
        min-width: 0;
      }

      body.package-detail-page .form-input-sm {
        width: 100%;
        box-sizing: border-box;
        min-height: 36px;
        padding: 6px 10px;
        border: 1px solid #cbd5e1;
        border-radius: 6px;
        font-size: 12.5px;
        color: #0f172a;
        background: #ffffff;
      }

      body.package-detail-page textarea.form-input-sm {
        min-height: 64px;
        resize: vertical;
      }

      body.package-detail-page .form-input-sm:focus {
        outline: none;
        border-color: #2563eb;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
      }

      body.package-detail-page .detail-readonly-box {
        display: flex;
        align-items: center;
        min-height: 36px;
        box-sizing: border-box;
        padding: 6px 10px;
        border: 1px solid #e2e8f0;
        border-radius: 6px;
        background: #f8fafc;
        color: #334155;
        font-size: 12.5px;
        font-weight: 600;
        margin: 0;
      }

      body.package-detail-page .edit-fieldset {
        margin: 10px 0;
        padding: 12px;
        border: 1px solid #e2e8f0;
        border-radius: 7px;
        background: #f8fafc;
      }

      body.package-detail-page .edit-fieldset legend {
        font-size: 11.5px;
        font-weight: 700;
        color: #0f172a;
        padding: 0 6px;
      }

      body.package-detail-page .edit-fieldset small,
      body.package-detail-page .form-hint {
        display: block;
        margin-top: 3px;
        font-size: 11px;
        color: #64748b;
        line-height: 1.35;
      }

      body.package-detail-page .edit-actions-bar {
        display: flex;
        justify-content: flex-end;
        align-items: center;
        gap: 8px;
        padding: 12px 0 0;
        background: transparent;
        border: 0;
        border-top: 1px solid #e2e8f0;
        border-radius: 0;
      }

      /* Flat Shipping Section */
      body.package-detail-page .shipping-panel {
        background: transparent;
        border: 0;
        border-radius: 0;
        padding: 0;
        box-shadow: none;
      }

      body.package-detail-page .shipping-create-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 10px;
        align-items: end;
      }

      body.package-detail-page .shipping-create-grid .span-full {
        grid-column: 1 / -1;
      }

      body.package-detail-page .shipping-status-form {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
        align-items: end;
        margin-top: 12px;
        padding-top: 12px;
        border-top: 1px dashed #cbd5e1;
      }

      /* Status Form Helpers (for included role views) */
      body.package-detail-page .status-form-grid {
        display: grid;
        grid-template-columns: minmax(160px, 0.65fr) minmax(240px, 1.35fr) auto;
        grid-template-areas:
          "current next save"
          "notes notes save";
        gap: 12px 14px;
        align-items: end;
      }

      body.package-detail-page .status-role-guide {
        display: grid;
        grid-template-columns: max-content minmax(0, 1fr);
        gap: 4px 10px;
        align-items: baseline;
        margin: 0 0 12px;
        padding: 10px 12px;
        background: #f8fafc;
        border-left: 3px solid #2563eb;
      }

      body.package-detail-page .status-role-guide strong {
        color: #0f172a;
        font-size: 12px;
      }

      body.package-detail-page .status-role-guide p {
        margin: 0;
        color: #334155;
        font-size: 12px;
        line-height: 1.45;
      }

      body.package-detail-page .status-form-current { grid-area: current; }
      body.package-detail-page .status-form-next { grid-area: next; }
      body.package-detail-page .status-form-notes { grid-area: notes; }
      body.package-detail-page .status-form-submit { grid-area: save; }

      body.package-detail-page .status-current-value {
        display: flex;
        align-items: center;
        min-height: 36px;
        box-sizing: border-box;
        padding: 6px 10px;
        border: 1px solid #cbd5e1;
        border-radius: 6px;
        background: #f8fafc;
        color: #0f172a;
        font-size: 12.5px;
        font-weight: 700;
      }

      body.package-detail-page .status-form-notes small {
        display: block;
        margin-top: 4px;
        color: #475569;
        font-size: 11px;
        line-height: 1.4;
      }

      body.package-detail-page .status-form-submit .btn {
        min-height: 38px;
        white-space: nowrap;
      }

      body.package-detail-page .feedback-alert-note {
        margin-top: 6px;
        padding: 6px 10px;
        border-radius: 6px;
        background: #fef2f2;
        color: #b91c1c;
        font-size: 11.5px;
      }

      body.package-detail-page .feedback-images-wrap {
        display: flex;
        gap: 8px;
        margin-top: 8px;
        flex-wrap: wrap;
      }

      body.package-detail-page .feedback-images-wrap img {
        width: 72px;
        height: 54px;
        object-fit: cover;
        border-radius: 6px;
        border: 1px solid #cbd5e1;
      }

      /* Role Detail Panel (Flat Full-View Compatible) */
      body.package-detail-page .role-detail-panel {
        position: relative;
        display: block;
        padding: 14px 16px;
        border: 0;
        border-left: 3px solid #64748b;
        border-radius: 0;
        background: #f8fafc;
        box-shadow: none;
      }
      body.package-detail-page .role-detail-panel--admin { border-left-color: #2563eb; }
      body.package-detail-page .role-detail-panel--purchasing { border-left-color: #d97706; }
      body.package-detail-page .role-detail-panel--logistics { border-left-color: #059669; }
      body.package-detail-page .role-detail-heading { display: flex; align-items: flex-start; gap: 10px; margin-bottom: 12px; }
      body.package-detail-page .role-detail-icon { display: grid; place-items: center; flex: 0 0 32px; height: 32px; border-radius: 7px; color: #334155; background: #e2e8f0; font-size: 13px; }
      body.package-detail-page .role-detail-panel--admin .role-detail-icon { color: #1d4ed8; background: #dbeafe; }
      body.package-detail-page .role-detail-panel--purchasing .role-detail-icon { color: #b45309; background: #fef3c7; }
      body.package-detail-page .role-detail-panel--logistics .role-detail-icon { color: #047857; background: #d1fae5; }
      body.package-detail-page .role-detail-eyebrow { margin: 0 0 2px; color: #64748b; font-size: 10px; font-weight: 700; letter-spacing: .07em; text-transform: uppercase; }
      body.package-detail-page .role-detail-heading h2 { margin: 0; color: #0f172a; font-size: 14px; line-height: 1.3; }
      body.package-detail-page .role-detail-description { margin: 4px 0 0; color: #475569; font-size: 12px; line-height: 1.45; }
      body.package-detail-page .role-detail-current { display: flex; align-items: center; justify-content: space-between; gap: 10px; min-height: 38px; box-sizing: border-box; padding: 7px 11px; border: 1px solid #cbd5e1; border-radius: 6px; background: #ffffff; }
      body.package-detail-page .role-detail-current span { color: #64748b; font-size: 11px; }
      body.package-detail-page .role-detail-current strong { color: #0f172a; font-size: 12px; }
      body.package-detail-page .role-status-form { display: grid; grid-template-columns: minmax(220px, .8fr) minmax(280px, 1.2fr); align-items: start; gap: 10px 14px; }
      body.package-detail-page .role-status-field { display: grid; gap: 5px; min-width: 0; }
      body.package-detail-page .role-status-field label { color: #334155; font-size: 11.5px; font-weight: 600; }
      body.package-detail-page .role-status-field label span { color: #64748b; font-weight: 400; }
      body.package-detail-page .role-status-field small { color: #64748b; font-size: 10.5px; line-height: 1.4; }
      body.package-detail-page .role-status-form :is(select, textarea) { width: 100%; box-sizing: border-box; }
      body.package-detail-page .role-status-note { grid-column: 1 / -1; }
      body.package-detail-page .role-status-note textarea { min-height: 64px; resize: vertical; }
      body.package-detail-page .role-status-submit { grid-column: 1 / -1; display: flex; justify-content: flex-end; padding-top: 2px; }
      body.package-detail-page .role-status-submit .btn { min-width: 190px; min-height: 38px; }
      body.package-detail-page .role-detail-readonly { padding: 8px 10px; border-radius: 6px; background: #ffffff; border: 1px solid #e2e8f0; color: #475569; }

      @media (max-width: 1180px) {
        body.package-detail-page .detail-info-grid {
          grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        body.package-detail-page .shipping-create-grid {
          grid-template-columns: repeat(2, minmax(0, 1fr));
        }
      }

      @media (max-width: 992px) {
        body.package-detail-page .detail-info-grid,
        body.package-detail-page .detail-sub-grid,
        body.package-detail-page .edit-columns-grid {
          grid-template-columns: 1fr;
          gap: 14px;
        }
      }

      @media (max-width: 800px) {
        body.package-detail-page .role-detail-panel { padding: 12px 14px; }
        body.package-detail-page .role-detail-heading { margin-bottom: 10px; }
        body.package-detail-page .role-status-form { grid-template-columns: minmax(0, 1fr); gap: 10px; }
        body.package-detail-page .role-status-note,
        body.package-detail-page .role-status-submit { grid-column: 1; }
        body.package-detail-page .role-status-submit .btn { width: 100%; }
      }

      @media (max-width: 768px) {
        body.package-detail-page .app-content {
          padding: 14px 14px 24px !important;
        }

        body.package-detail-page .detail-flow-list {
          grid-template-columns: 1fr;
          gap: 8px;
        }

        body.package-detail-page .detail-flow-step {
          flex-direction: row;
          text-align: left;
        }

        body.package-detail-page .detail-flow-step:not(:last-child)::after {
          display: none;
        }

        body.package-detail-page .form-grid-2,
        body.package-detail-page .form-grid-3,
        body.package-detail-page .shipping-create-grid {
          grid-template-columns: 1fr;
        }

        body.package-detail-page .status-form-grid {
          grid-template-columns: minmax(0, 1fr);
          grid-template-areas: "current" "next" "notes" "save";
          gap: 10px;
        }

        body.package-detail-page .status-role-guide {
          grid-template-columns: minmax(0, 1fr);
          gap: 4px;
        }

        body.package-detail-page .status-form-submit .btn {
          width: 100%;
          min-height: 40px;
        }

        body.package-detail-page .detail-data-table .col-time,
        body.package-detail-page .detail-data-table .col-actor,
        body.package-detail-page .detail-data-table .col-status {
          width: auto;
          white-space: normal;
        }
      }
    </style>

    <div class="page-header">
      <div class="page-title">
        <div class="detail-breadcrumb">
          <a href="<?= Response::e($detailBackUrl) ?>">
            <i class="fa-solid fa-arrow-left"></i> Kembali ke Pesanan
          </a>
          <span>/</span>
          <span>Detail</span>
        </div>
        <div class="detail-title-row">
          <h1><?= Response::e($orderDetail['order_number']) ?></h1>
          <?= App\Helpers\badge_status($orderDetail['status'] ?? 'Draft', 'order') ?>
        </div>
      </div>

      <div class="detail-header-actions">
        <button type="button" class="btn btn-white" onclick="copyOrderSummary()">
          <i class="fa-solid fa-copy"></i> Copy Detail
        </button>
        <button type="button" class="btn btn-white" onclick="shareOrderSummary()">
          <i class="fa-solid fa-share-nodes"></i> Kirim Detail
        </button>
        <?php if ($canEditOrderDetails || $canEditLogisticsDetails): ?>
          <?php if ($editMode): ?>
            <a href="<?= Response::e($detailBaseUrl) ?>" class="btn btn-white">
              <i class="fa-solid fa-xmark"></i> Batal Edit
            </a>
          <?php else: ?>
            <a href="<?= Response::e($detailEditUrl) ?>" class="btn btn-primary">
              <i class="fa-solid fa-pen-to-square"></i> <?= $isManager ? 'Edit Detail Pesanan' : ($canEditAdminOrder ? 'Edit Data Mitra & Paket' : ($canEditPurchasingOrder ? 'Edit Vendor & Unit' : 'Edit Operasional Logistik')) ?>
            </a>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </div>

    <section class="orders-clean-section">
      <div class="detail-section-head">
        <div>
          <h2 class="detail-section-title">Alur Progres Pesanan</h2>
          <p class="detail-section-subtitle">Tahap perkembangan kesiapan pengiriman paket</p>
        </div>
        <div class="detail-status-pill">
          <span>Status Terkini:</span>
          <strong><?= Response::e($orderDetail['status']) ?></strong>
        </div>
      </div>

      <?php if ($isOrderCancelled): ?>
        <div class="detail-cancelled-alert">
          <i class="fa-solid fa-ban"></i>
          <span>Pesanan ini telah dibatalkan (Cancelled).</span>
        </div>
      <?php else: ?>
        <div class="detail-flow-card">
          <ol class="detail-flow-list">
            <?php foreach ($orderFlow as $index => $flowStep): ?>
              <?php
                $isPast = $index < $currentFlowStep;
                $isCurr = $index === $currentFlowStep;
                $stepClass = $isPast ? 'complete' : ($isCurr ? 'current' : '');
              ?>
              <li class="detail-flow-step <?= $stepClass ?>">
                <span class="detail-flow-circle">
                  <?= $isPast ? '<i class="fa-solid fa-check"></i>' : (string) ($index + 1) ?>
                </span>
                <span class="detail-flow-label"><?= Response::e($flowStep['label']) ?></span>
              </li>
            <?php endforeach; ?>
          </ol>
        </div>
      <?php endif; ?>
    </section>

    <?php
      $roleDetailView = match ($currentRole) {
          'purchasing' => 'purchasing.php',
          'logistics_leader' => 'logistics.php',
          'admin', 'developer', 'manager' => 'admin.php',
          default => null,
      };
      if ($roleDetailView !== null) {
          require BASE_PATH . '/views/orders/detail/' . $roleDetailView;
      }
    ?>

    <?php if (in_array($currentRole, ['purchasing', 'manager', 'admin', 'developer'], true)): ?>
      <section class="orders-clean-section" aria-labelledby="package-material-progress-title">
        <div class="detail-section-head">
          <div>
            <h2 id="package-material-progress-title" class="detail-section-title">Persiapan Bahan Baku</h2>
            <p class="detail-section-subtitle">Dikelola Leader Logistik. Purchasing dapat melihat progres ini dan menyelesaikan order setelah statusnya Siap.</p>
          </div>
        </div>
        <dl class="package-material-grid">
          <div><dt>Status bahan baku</dt><dd><?= Response::e($orderDetail['package_material_status'] ?? 'Belum Disiapkan') ?></dd></div>
          <div><dt>Petugas</dt><dd><?= Response::e($orderDetail['package_material_handler_name'] ?? 'Belum ditugaskan') ?></dd></div>
          <div><dt>Catatan Leader</dt><dd><?= Response::e($orderDetail['package_material_note'] ?? 'Belum ada catatan') ?></dd></div>
        </dl>
      </section>
    <?php endif; ?>

    <?php if ($editMode): ?>
      <section class="orders-clean-section">
        <div class="detail-section-head">
          <div>
            <h2 class="detail-section-title">
              <i class="fa-solid fa-pen-to-square" style="color:var(--primary, #2563eb);"></i>
              <?= $canEditAdminOrder ? 'Data Pesanan dan Kebutuhan Mitra' : ($canEditPurchasingOrder ? 'Vendor, Ukuran, dan Pengiriman' : 'Operasional Logistik') ?>
            </h2>
            <p class="detail-section-subtitle">
              <?= $canEditAdminOrder ? 'Lengkapi informasi dari DM untuk diteruskan ke Purchasing dan Logistik.' : ($canEditPurchasingOrder ? 'Lengkapi vendor, ukuran unit, dan informasi biaya pengiriman.' : 'Perbarui kesiapan barang, penanggung jawab, perubahan, dan penyelesaian keluhan.') ?>
            </p>
          </div>
        </div>

        <form method="POST" action="<?= Response::e($detailEditUrl) ?>">
          <?= App\Core\Csrf::field() ?>
          <input type="hidden" name="action" value="update_details">
          <input type="hidden" name="order_id" value="<?= (int) $orderDetail['id'] ?>">
          <input type="hidden" name="back" value="<?= Response::e($detailBackUrl) ?>">

          <div class="edit-notice-banner">
            <i class="fa-solid fa-circle-info" style="color:var(--primary,#2563eb); margin-top:2px;"></i>
            <div>
              <strong>Bagian yang dapat Anda ubah</strong>
              <p>
                <?= $canEditAdminOrder ? 'Data mitra, brand, paket, desain, ukuran kontainer, jadwal, dan catatan untuk logistik.' : ($canEditPurchasingOrder ? 'Periksa brand, desain, ukuran, warna, kondisi unit, vendor, dan biaya pengiriman.' : 'Kesiapan barang, PIC logistik, perubahan barang, serta solusi keluhan.') ?>
              </p>
            </div>
          </div>

          <div class="edit-columns-grid <?= $currentRole === 'logistics_leader' ? 'edit-columns-single' : '' ?>">
            <div class="edit-panel-card">
              <?php if ($canEditAdminOrder || $canEditPurchasingOrder): ?>
                <h3 class="edit-column-title">
                  <i class="fa-solid <?= $canEditPurchasingOrder ? 'fa-truck' : 'fa-cube' ?>"></i>
                  <?= $isManager ? 'Data Pesanan & Unit' : ($canEditPurchasingOrder ? 'Booth & Vendor' : 'Informasi Pesanan & Desain') ?>
                </h3>

                <?php if ($canEditAdminOrder || $canEditPurchasingOrder): ?>
                  <div class="form-grid-2">
                    <div>
                      <label for="orderBrandId">Brand</label>
                      <select id="orderBrandId" name="brand_id" class="form-input-sm">
                        <option value="">Pilih brand</option>
                        <?php foreach ($orderBrandOptions as $brandOption): ?>
                          <option
                            value="<?= (int) $brandOption['id'] ?>"
                            <?= $effectiveBrandId === (int) $brandOption['id'] ? 'selected' : '' ?>
                            <?= (int) $brandOption['is_active'] !== 1 && (int) $orderDetail['brand_id'] !== (int) $brandOption['id'] ? 'disabled' : '' ?>
                          >
                            <?= Response::e($brandOption['name']) ?><?= (int) $brandOption['is_active'] === 1 ? '' : ' (Nonaktif)' ?>
                          </option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                    <div>
                      <label for="orderProductName">Nama Produk</label>
                      <input
                        id="orderProductName"
                        type="text"
                        name="product_name_override"
                        class="form-input-sm"
                        value="<?= Response::e($orderDetail['product_name_override'] ?? $orderDetail['brand_name'] ?? $orderDetail['product_name'] ?? '') ?>"
                      >
                    </div>
                  </div>

                  <div class="form-group">
                    <label for="orderPackageName">Jenis Paket</label>
                    <?php if ($brandPackageSettingsReady): ?>
                      <select id="orderPackageName" name="package_name_override" class="form-input-sm" required>
                        <option value="">Pilih jenis paket</option>
                        <?php foreach (($orderPackageOptionGroups[$effectiveBrandId] ?? []) as $packageName): ?>
                          <option value="<?= Response::e($packageName) ?>" <?= $currentPackageDisplayName === $packageName ? 'selected' : '' ?>>
                            <?= Response::e($packageName) ?>
                          </option>
                        <?php endforeach; ?>
                      </select>
                    <?php else: ?>
                      <input
                        id="orderPackageName"
                        type="text"
                        name="package_name_override"
                        class="form-input-sm"
                        value="<?= Response::e($currentPackageDisplayName) ?>"
                      >
                    <?php endif; ?>
                  </div>
                <?php endif; ?>

                <?php if ($canEditAdminOrder): ?>
                  <div class="form-grid-2">
                    <div>
                      <label for="orderFulfillmentType">Jenis Order</label>
                      <select id="orderFulfillmentType" name="fulfillment_type" class="form-input-sm">
                        <option value="Kontainer" <?= ($orderDetail['fulfillment_type'] ?? '') === 'Kontainer' ? 'selected' : '' ?>>Booth Kontainer</option>
                        <option value="Booth Kayu" <?= ($orderDetail['fulfillment_type'] ?? '') === 'Booth Kayu' ? 'selected' : '' ?>>Booth Kayu</option>
                      </select>
                    </div>
                    <div>
                      <label for="orderCustomizationType">Desain</label>
                      <select id="orderCustomizationType" name="customization_type" class="form-input-sm">
                        <option value="standard" <?= ($orderDetail['customization_type'] ?? 'standard') === 'standard' ? 'selected' : '' ?>>Standar</option>
                        <option value="custom" <?= ($orderDetail['customization_type'] ?? '') === 'custom' ? 'selected' : '' ?>>Custom</option>
                      </select>
                    </div>
                  </div>

                  <div id="editDesignFields" class="form-group" <?= ($orderDetail['customization_type'] ?? 'standard') !== 'custom' ? 'hidden' : '' ?>>
                    <label for="editDesignDriveUrl">Link Google Drive Desain *</label>
                    <input
                      id="editDesignDriveUrl"
                      type="url"
                      name="custom_design_drive_url"
                      class="form-input-sm"
                      value="<?= Response::e($orderDetail['custom_design_drive_url'] ?? '') ?>"
                      placeholder="https://drive.google.com/..."
                    >
                    <small class="form-hint">Pastikan tautan dapat dibuka oleh tim pemroses order.</small>
                  </div>

                  <div
                    id="editDesignVersionField"
                    class="form-group"
                    <?= !in_array(mb_strtolower((string) ($orderDetail['brand_name'] ?? '')), ['benice coffee', 'nicepresso'], true) || ($orderDetail['customization_type'] ?? '') !== 'custom' ? 'hidden' : '' ?>
                  >
                    <label for="editDesignVersionDate">Tanggal Versi Desain</label>
                    <input
                      id="editDesignVersionDate"
                      type="date"
                      name="design_version_date"
                      class="form-input-sm"
                      value="<?= Response::e($orderDetail['design_version_date'] ?? '') ?>"
                    >
                  </div>

                  <div id="editCustomOptionsRow" class="form-grid-2" <?= ($orderDetail['customization_type'] ?? 'standard') !== 'custom' ? 'hidden' : '' ?>>
                    <div>
                      <label for="orderCustomMenu">Custom Menu / Desain</label>
                      <select id="orderCustomMenu" name="custom_menu" class="form-input-sm">
                        <option value="">Tidak ada</option>
                        <option value="Menu" <?= ($orderDetail['custom_menu'] ?? '') === 'Menu' ? 'selected' : '' ?>>Custom Menu</option>
                        <option value="Desain" <?= ($orderDetail['custom_menu'] ?? '') === 'Desain' ? 'selected' : '' ?>>Custom Desain</option>
                      </select>
                    </div>
                    <div>
                      <label for="orderCustomBooth">Custom Booth</label>
                      <select id="orderCustomBooth" name="custom_booth" class="form-input-sm">
                        <option value="">Tidak ada</option>
                        <option value="Kontainer" <?= ($orderDetail['custom_booth'] ?? '') === 'Kontainer' ? 'selected' : '' ?>>Booth Kontainer</option>
                        <option value="Kayu" <?= ($orderDetail['custom_booth'] ?? '') === 'Kayu' ? 'selected' : '' ?>>Booth Kayu</option>
                      </select>
                    </div>
                  </div>

                  <div id="editCustomColorField" class="form-group">
                    <label for="orderCustomColor">Warna Custom</label>
                    <select id="orderCustomColor" name="custom_color" class="form-input-sm">
                      <option value="">Tidak ada</option>
                      <option value="Putih" <?= ($orderDetail['custom_color'] ?? '') === 'Putih' ? 'selected' : '' ?>>Putih</option>
                      <option value="Hitam" <?= ($orderDetail['custom_color'] ?? '') === 'Hitam' ? 'selected' : '' ?>>Hitam</option>
                      <option value="Merah" <?= ($orderDetail['custom_color'] ?? '') === 'Merah' ? 'selected' : '' ?>>Merah</option>
                      <option value="Biru" <?= ($orderDetail['custom_color'] ?? '') === 'Biru' ? 'selected' : '' ?>>Biru</option>
                      <option value="Hijau" <?= ($orderDetail['custom_color'] ?? '') === 'Hijau' ? 'selected' : '' ?>>Hijau</option>
                      <option value="Custom" <?= ($orderDetail['custom_color'] ?? '') === 'Custom' ? 'selected' : '' ?>>Warna lain</option>
                    </select>
                    <input
                      id="editCustomColorDetail"
                      type="text"
                      name="custom_color_detail"
                      class="form-input-sm"
                      style="margin-top:8px;"
                      value="<?= Response::e($orderDetail['custom_color_detail'] ?? '') ?>"
                      placeholder="Sebutkan warna"
                      <?= ($orderDetail['custom_color'] ?? '') !== 'Custom' ? 'hidden' : '' ?>
                    >
                  </div>
                <?php endif; ?>

                <?php if ($canEditPurchasingOrder && !$isManager): ?>
                  <div class="form-grid-2">
                    <div>
                      <label>Jenis Desain</label>
                      <p class="detail-readonly-box"><?= ($orderDetail['customization_type'] ?? 'standard') === 'custom' ? 'Custom' : 'Standar' ?></p>
                    </div>
                    <div>
                      <label for="orderCustomColor">Warna Unit</label>
                      <select id="orderCustomColor" name="custom_color" class="form-input-sm">
                        <option value="">Belum ditentukan</option>
                        <?php foreach (['Putih', 'Hitam', 'Merah', 'Biru', 'Hijau', 'Custom'] as $colorOption): ?>
                          <option value="<?= Response::e($colorOption) ?>" <?= ($orderDetail['custom_color'] ?? '') === $colorOption ? 'selected' : '' ?>><?= $colorOption === 'Custom' ? 'Warna lain' : Response::e($colorOption) ?></option>
                        <?php endforeach; ?>
                      </select>
                      <input id="orderPurchasingColorDetail" type="text" name="custom_color_detail" class="form-input-sm" style="margin-top:8px;" value="<?= Response::e($orderDetail['custom_color_detail'] ?? '') ?>" placeholder="Sebutkan warna" <?= ($orderDetail['custom_color'] ?? '') !== 'Custom' ? 'hidden' : '' ?>>
                    </div>
                  </div>
                <?php endif; ?>

                <?php if ($canEditPurchasingOrder): ?>
                  <fieldset class="edit-fieldset" id="purchasingContainerSizeCheck" <?= ($orderDetail['fulfillment_type'] ?? '') === 'Booth Kayu' ? 'hidden' : '' ?>>
                    <legend>Ukuran Kontainer dari DM</legend>
                    <table class="detail-data-table" style="background:#ffffff; border:1px solid #e2e8f0; border-radius:6px;">
                      <thead>
                        <tr>
                          <th>Tinggi</th>
                          <th>Panjang</th>
                          <th>Lebar</th>
                        </tr>
                      </thead>
                      <tbody>
                        <tr>
                          <td><?= !empty($orderDetail['container_height_m']) ? Response::e($orderDetail['container_height_m']) . ' m' : 'Belum diisi' ?></td>
                          <td><?= !empty($orderDetail['container_length_m']) ? Response::e($orderDetail['container_length_m']) . ' m' : 'Belum diisi' ?></td>
                          <td><?= !empty($orderDetail['container_width_m']) ? Response::e($orderDetail['container_width_m']) . ' m' : 'Belum diisi' ?></td>
                        </tr>
                      </tbody>
                    </table>
                  </fieldset>
                <?php endif; ?>

                <?php if ($canEditAdminOrder): ?>
                  <fieldset class="edit-fieldset" id="editContainerDimensions" <?= ($orderDetail['fulfillment_type'] ?? '') === 'Booth Kayu' ? 'hidden' : '' ?>>
                    <legend>Ukuran Kontainer dari DM</legend>
                    <div class="form-grid-3">
                      <div>
                        <label for="containerHeight">Tinggi (m)</label>
                        <input id="containerHeight" type="number" name="container_height_m" class="form-input-sm" min="0.01" max="50" step="0.01" inputmode="decimal" value="<?= Response::e($orderDetail['container_height_m'] ?? '') ?>" placeholder="2.40">
                      </div>
                      <div>
                        <label for="containerLength">Panjang (m)</label>
                        <input id="containerLength" type="number" name="container_length_m" class="form-input-sm" min="0.01" max="50" step="0.01" inputmode="decimal" value="<?= Response::e($orderDetail['container_length_m'] ?? '') ?>" placeholder="6.00">
                      </div>
                      <div>
                        <label for="containerWidth">Lebar (m)</label>
                        <input id="containerWidth" type="number" name="container_width_m" class="form-input-sm" min="0.01" max="50" step="0.01" inputmode="decimal" value="<?= Response::e($orderDetail['container_width_m'] ?? '') ?>" placeholder="2.40">
                      </div>
                    </div>
                    <small>DM mengisi ukuran unit. Purchasing dapat melihatnya untuk pengecekan pesanan.</small>
                  </fieldset>
                <?php endif; ?>

                <?php if ($canEditPurchasingOrder): ?>
                  <div class="form-group" id="orderContainerConditionField" <?= ($orderDetail['fulfillment_type'] ?? '') === 'Booth Kayu' ? 'hidden' : '' ?>>
                    <label for="orderContainerCondition">Kondisi Kontainer</label>
                    <select id="orderContainerCondition" name="container_condition" class="form-input-sm">
                      <option value="">Belum diperiksa</option>
                      <option value="Layak" <?= ($orderDetail['container_condition'] ?? '') === 'Layak' ? 'selected' : '' ?>>Layak</option>
                      <option value="Perlu Perbaikan" <?= ($orderDetail['container_condition'] ?? '') === 'Perlu Perbaikan' ? 'selected' : '' ?>>Perlu Perbaikan</option>
                    </select>
                  </div>
                <?php endif; ?>

                <?php if ($canEditPurchasingOrder): ?>
                  <div class="form-group">
                    <label for="orderVendor">Vendor Booth</label>
                    <select id="orderVendor" name="vendor_id" class="form-input-sm">
                      <option value="">Pilih vendor</option>
                      <?php foreach ($vendorOptions as $vo): ?>
                        <option value="<?= (int) $vo['id'] ?>" <?= (int) ($orderDetail['vendor_id'] ?? 0) === (int) $vo['id'] ? 'selected' : '' ?>>
                          <?= Response::e($vo['name']) ?>
                        </option>
                      <?php endforeach; ?>
                    </select>
                    <?php if ($vendorOptions === []): ?>
                      <small>Belum ada vendor aktif. Tambahkan vendor melalui Stock → Pengaturan.</small>
                    <?php endif; ?>
                  </div>
                  <div class="form-group" style="margin-bottom:0;">
                    <label for="orderVendorNotes">Instruksi untuk Vendor</label>
                    <textarea id="orderVendorNotes" name="vendor_notes" class="form-input-sm" rows="2"><?= Response::e($orderDetail['vendor_notes'] ?? '') ?></textarea>
                  </div>
                <?php endif; ?>

                <?php if ($canEditPurchasingOrder && ($orderDetail['fulfillment_type'] ?? '') === 'Booth Kayu'): ?>
                  <div class="form-grid-2">
                    <div id="orderCustomSizeField">
                      <label for="orderCustomSize">Ukuran Booth Kayu</label>
                      <input id="orderCustomSize" type="text" name="custom_size" class="form-input-sm" value="<?= Response::e($orderDetail['custom_size'] ?? '') ?>">
                    </div>
                  </div>
                <?php endif; ?>
              <?php else: ?>
                <h3 class="edit-column-title"><i class="fa-solid fa-clipboard-check"></i> Persiapan Bahan Baku</h3>
                <p class="detail-section-subtitle">Isi perkembangan kesiapan barang dan tindak lanjut operasional pada bagian di samping.</p>
              <?php endif; ?>
            </div>

            <div class="edit-panel-card">
              <h3 class="edit-column-title">
                <i class="fa-solid fa-truck"></i>
                <?= $isManager ? 'Pengiriman & Biaya' : ($canEditAdminOrder ? 'Jadwal & Catatan untuk Logistik' : ($canEditPurchasingOrder ? 'Biaya & Jadwal Pengiriman' : 'Kesiapan & Penyelesaian')) ?>
              </h3>

              <?php if ($canEditAdminOrder): ?>
                <div id="orderScheduleSection" <?= ($orderDetail['fulfillment_type'] ?? '') === 'Booth Kayu' ? 'hidden' : '' ?>>
                  <h4 class="lead-section-title">Jadwal & Pengiriman Bahan Baku</h4>
                  <div class="form-grid-2">
                    <div>
                      <label for="orderPackageSource">Pengiriman Bahan Baku *</label>
                      <?php $effectivePackageSource = ($orderDetail['package_source'] ?? '') === 'Ekspedisi' ? 'Mobil Towing' : ($orderDetail['package_source'] ?? ''); ?>
                      <select id="orderPackageSource" name="package_source" class="form-input-sm" required>
                        <option value="">Pilih sumber paket</option>
                        <option value="Jepara" <?= $effectivePackageSource === 'Jepara' ? 'selected' : '' ?>>Jepara</option>
                        <option value="Mobil Towing" <?= $effectivePackageSource === 'Mobil Towing' ? 'selected' : '' ?>>Mobil Towing</option>
                      </select>
                    </div>
                    <div id="editPackageDateField" <?= $effectivePackageSource !== 'Jepara' ? 'hidden' : '' ?>>
                      <label for="editPackageDate">Tanggal Paket dari Jepara *</label>
                      <input id="editPackageDate" type="date" name="package_date" class="form-input-sm" value="<?= Response::e($orderDetail['package_date'] ?? '') ?>" <?= $effectivePackageSource !== 'Jepara' ? 'disabled' : '' ?>>
                    </div>
                  </div>
                  <div class="form-grid-2">
                    <div>
                      <label id="editDeliveryDateLabel" for="editDeliveryDate">Tanggal Pengiriman *</label>
                      <input id="editDeliveryDate" type="date" name="delivery_date" class="form-input-sm" value="<?= Response::e($orderDetail['delivery_date'] ?? '') ?>">
                      <small id="editDeliveryDateHint" class="form-hint" <?= $effectivePackageSource !== 'Mobil Towing' ? 'hidden' : '' ?>>Jadwal mengikuti pengiriman kontainer. Tanggal paket terpisah tidak perlu diisi.</small>
                    </div>
                    <div id="editTowingField" <?= $effectivePackageSource !== 'Mobil Towing' ? 'hidden' : '' ?>>
                      <label for="editTowingTime">Jam Kedatangan Towing (batas maksimal)</label>
                      <input id="editTowingTime" type="time" name="towing_arrival_time" class="form-input-sm" value="<?= Response::e($orderDetail['towing_arrival_time'] ?? '') ?>">
                      <small class="form-hint">Batas waktu terakhir towing dapat diterima mitra.</small>
                    </div>
                  </div>
                </div>

                <div class="form-group">
                  <label for="shippingMap">Link Google Maps Mitra</label>
                  <input
                    id="shippingMap"
                    type="url"
                    name="google_maps_url"
                    class="form-input-sm"
                    placeholder="https://maps.app.goo.gl/..."
                    value="<?= Response::e($orderDetail['google_maps_url'] ?? $orderDetail['package_google_maps_url'] ?? '') ?>"
                  >
                </div>

                <div class="form-grid-2" style="margin-bottom:0;">
                  <div>
                    <label for="orderNotes">Catatan Order</label>
                    <textarea id="orderNotes" name="notes" class="form-input-sm" rows="3" placeholder="Instruksi tambahan..."><?= Response::e($orderDetail['notes'] ?? '') ?></textarea>
                  </div>
                  <div>
                    <label for="editLogisticsNote">Catatan DM untuk Leader Logistik</label>
                    <textarea id="editLogisticsNote" name="logistics_note" class="form-input-sm" rows="3" placeholder="Catatan persiapan paket, termasuk kebutuhan khusus mitra."><?= Response::e($orderDetail['logistics_note'] ?? '') ?></textarea>
                  </div>
                </div>
              <?php endif; ?>

              <?php if ($canEditPurchasingOrder): ?>
                <div class="form-group">
                  <label for="editVendorPickupLocation">Lokasi Pengambilan dari Vendor</label>
                  <input
                    id="editVendorPickupLocation"
                    type="text"
                    name="vendor_pickup_location"
                    class="form-input-sm"
                    value="<?= Response::e($orderDetail['vendor_pickup_location'] ?? '') ?>"
                    placeholder="Contoh: Pak Nur, Bangsri"
                  >
                </div>
                <div class="form-grid-2">
                  <div>
                    <label for="orderEstimatedCost">Estimasi Ongkir (Rp)</label>
                    <input
                      id="orderEstimatedCost"
                      type="text"
                      name="estimated_shipping_cost"
                      class="form-input-sm"
                      inputmode="numeric"
                      data-money-input
                      pattern="[0-9]+|[0-9]{1,3}(\.[0-9]{3})+"
                      placeholder="Contoh: 4.000.000"
                      value="<?= Response::e(\App\Helpers\Money::formatInput($orderDetail['estimated_shipping_cost'] ?? $orderDetail['order_estimated_shipping_cost'] ?? '')) ?>"
                    >
                  </div>
                  <div>
                    <label for="orderActualCost">Ongkir Aktual (Rp)</label>
                    <input
                      id="orderActualCost"
                      type="text"
                      name="actual_shipping_cost"
                      class="form-input-sm"
                      inputmode="numeric"
                      data-money-input
                      pattern="[0-9]+|[0-9]{1,3}(\.[0-9]{3})+"
                      placeholder="Contoh: 4.000.000"
                      value="<?= Response::e(\App\Helpers\Money::formatInput($orderDetail['actual_shipping_cost'] ?? $orderDetail['order_actual_shipping_cost'] ?? '')) ?>"
                    >
                  </div>
                </div>

                <?php if (!empty($orderDetail['invoice_number'])): ?>
                  <div class="form-grid-2">
                    <div>
                      <label for="shippingShippedAt">Waktu Berangkat (bisa disesuaikan Pak Ari)</label>
                      <input
                        id="shippingShippedAt"
                        type="datetime-local"
                        name="shipped_at"
                        class="form-input-sm"
                        value="<?= !empty($orderDetail['shipped_at']) ? Response::e(date('Y-m-d\TH:i', strtotime((string) $orderDetail['shipped_at']))) : '' ?>"
                      >
                    </div>
                    <div>
                      <label for="shippingRecipient">Nama Penerima</label>
                      <input
                        id="shippingRecipient"
                        type="text"
                        name="recipient_name"
                        class="form-input-sm"
                        value="<?= Response::e($orderDetail['recipient_name'] ?? '') ?>"
                      >
                    </div>
                  </div>
                  <div class="form-group" style="margin-bottom:0;">
                    <label for="shippingAddress">Alamat Tujuan</label>
                    <textarea id="shippingAddress" name="destination_address" class="form-input-sm" rows="2"><?= Response::e($orderDetail['destination_address'] ?? '') ?></textarea>
                  </div>
                <?php endif; ?>
              <?php endif; ?>

              <?php if (($currentRole === 'logistics_leader' && ($canManageLogistics || $canAssignLogistics || $canManageComplaints)) || ($currentRole === 'admin' && $canManageComplaints)): ?>
                <fieldset class="edit-fieldset" style="margin-bottom:0;">
                  <legend><?= $currentRole === 'logistics_leader' ? 'Persiapan Bahan Baku' : 'Catatan Operasional & Keluhan' ?></legend>
                  <div class="form-grid-2" style="margin-bottom:0;">
                    <?php if ($currentRole === 'logistics_leader' && ($canManageLogistics || $canAssignLogistics)): ?>
                      <div>
                        <label for="packageMaterialStatus">Status Persiapan Bahan Baku</label>
                        <select id="packageMaterialStatus" name="package_material_status" class="form-input-sm">
                          <?php foreach (['Belum Disiapkan', 'Sedang Disiapkan', 'Siap'] as $materialStatus): ?>
                            <option value="<?= Response::e($materialStatus) ?>" <?= ($orderDetail['package_material_status'] ?? 'Belum Disiapkan') === $materialStatus ? 'selected' : '' ?>><?= Response::e($materialStatus) ?></option>
                          <?php endforeach; ?>
                        </select>
                      </div>
                      <div>
                        <label for="packageMaterialHandler">Petugas Penyiapan Bahan Baku</label>
                        <select id="packageMaterialHandler" name="package_material_handler_id" class="form-input-sm">
                          <option value="">Pilih petugas</option>
                          <?php foreach ($logisticsHandlers as $handler): ?>
                            <option value="<?= (int) $handler['id'] ?>" <?= (int) ($orderDetail['package_material_handler_id'] ?? 0) === (int) $handler['id'] ? 'selected' : '' ?>><?= Response::e($handler['name']) ?></option>
                          <?php endforeach; ?>
                        </select>
                      </div>
                      <div style="grid-column:1/-1;">
                        <label for="packageMaterialNote">Catatan Persiapan Bahan Baku</label>
                        <textarea id="packageMaterialNote" name="package_material_note" class="form-input-sm" rows="2" placeholder="Catat progres atau bahan yang masih kurang."><?= Response::e($orderDetail['package_material_note'] ?? '') ?></textarea>
                      </div>
                    <?php endif; ?>
                    <?php if ($currentRole === 'logistics_leader' && $canManageLogistics): ?>
                      <div>
                        <label for="editGoodsChangeType">Perubahan Barang</label>
                        <select id="editGoodsChangeType" name="goods_change_type" class="form-input-sm">
                          <option value="">Tidak ada</option>
                          <?php foreach (['Pengurangan', 'Penambahan', 'Revisi', 'Tukar'] as $changeType): ?>
                            <option value="<?= Response::e($changeType) ?>" <?= ($orderDetail['goods_change_type'] ?? '') === $changeType ? 'selected' : '' ?>>
                              <?= Response::e($changeType) ?>
                            </option>
                          <?php endforeach; ?>
                        </select>
                      </div>
                      <div>
                        <label for="editFinishedDate">Tanggal Selesai Barang</label>
                        <input id="editFinishedDate" type="date" name="finished_date" class="form-input-sm" value="<?= Response::e($orderDetail['finished_date'] ?? '') ?>">
                      </div>
                      <div style="grid-column:1/-1;">
                        <label for="editGoodsChangeNote">Catatan Kekurangan Barang dari Percetakan</label>
                        <textarea id="editGoodsChangeNote" name="goods_change_note" class="form-input-sm" rows="2" placeholder="Catat barang yang kurang atau tulis Tidak ada jika lengkap."><?= Response::e($orderDetail['goods_change_note'] ?? '') ?></textarea>
                      </div>
                    <?php endif; ?>

                    <?php if ($currentRole === 'logistics_leader' && $canAssignLogistics): ?>
                      <div>
                        <label for="editLogisticsHandler">PIC Logistik / Handle JO</label>
                        <select id="editLogisticsHandler" name="logistics_handler_id" class="form-input-sm">
                          <option value="">Pilih PIC</option>
                          <?php foreach ($logisticsHandlers as $handler): ?>
                            <option value="<?= (int) $handler['id'] ?>" <?= (int) ($orderDetail['logistics_handler_id'] ?? 0) === (int) $handler['id'] ? 'selected' : '' ?>>
                              <?= Response::e($handler['name']) ?>
                            </option>
                          <?php endforeach; ?>
                        </select>
                      </div>
                    <?php endif; ?>

                    <?php if ($canEditAdminOrder && $canManageComplaints): ?>
                      <div style="grid-column:1/-1;">
                        <label for="editComplaint">Keluhan dari Mitra / CRM</label>
                        <textarea id="editComplaint" name="complaint" class="form-input-sm" rows="2"><?= Response::e($orderFeedbackText) ?></textarea>
                      </div>
                    <?php endif; ?>

                    <?php if ($currentRole === 'logistics_leader' && $canManageComplaints): ?>
                      <div>
                        <label for="editComplaintResolvedDate">Tanggal Keluhan Selesai</label>
                        <input id="editComplaintResolvedDate" type="date" name="complaint_resolved_date" class="form-input-sm" value="<?= Response::e($orderDetail['complaint_resolved_date'] ?? '') ?>">
                      </div>
                      <div style="grid-column:1/-1;">
                        <label for="editComplaintSolution">Solusi / Tindak Lanjut</label>
                        <textarea id="editComplaintSolution" name="complaint_solution" class="form-input-sm" rows="2"><?= Response::e($orderDetail['complaint_solution'] ?? '') ?></textarea>
                      </div>
                    <?php endif; ?>
                  </div>
                </fieldset>
              <?php endif; ?>
            </div>
          </div>

          <div class="edit-actions-bar">
            <a href="<?= Response::e($detailBaseUrl) ?>" class="btn btn-white btn-sm">Batal</a>
            <button type="submit" class="btn btn-primary btn-sm">
              <i class="fa-solid fa-save"></i> Simpan Perubahan
            </button>
          </div>
        </form>
      </section>
    <?php endif; ?>

    <section class="orders-clean-section">
      <div class="detail-section-head">
        <div>
          <h2 class="detail-section-title">Informasi Lengkap Pesanan</h2>
          <p class="detail-section-subtitle">Rincian mitra, spesifikasi unit, dan tujuan pengiriman</p>
        </div>
      </div>

      <div class="detail-info-grid">
        <div class="detail-card">
          <div class="detail-card-head">
            <span class="detail-card-icon"><i class="fa-solid fa-user-check"></i></span>
            <h3>Mitra & Closing</h3>
          </div>
          <div class="detail-card-body">
            <div class="table-responsive">
              <table class="detail-info-table">
                <tbody>
                  <tr>
                    <th scope="row">Nama Mitra</th>
                    <td><?= Response::e($orderDetail['lead_name'] ?? '-') ?></td>
                  </tr>
                  <tr>
                    <th scope="row">ID Mitra</th>
                    <td><span class="detail-mitra-badge"><?= Response::e($orderDetail['mitra_id'] ?? '-') ?></span></td>
                  </tr>
                  <tr>
                    <th scope="row">No. Lead</th>
                    <td><?= Response::e($orderDetail['external_lead_id'] ?? '-') ?></td>
                  </tr>
                  <tr>
                    <th scope="row">No. Faktur Closing</th>
                    <td><?= Response::e($closingInvoiceNumber ?: '-') ?></td>
                  </tr>
                  <tr>
                    <th scope="row">Admin Sales</th>
                    <td><?= Response::e($closingAdminHandle ?: '-') ?></td>
                  </tr>
                  <tr>
                    <th scope="row">Telepon</th>
                    <td><?= Response::e($orderDetail['phone'] ?? '-') ?></td>
                  </tr>
                  <tr>
                    <th scope="row">Domisili</th>
                    <td><?= Response::e($orderDetail['domisili'] ?? '-') ?></td>
                  </tr>
                  <tr>
                    <th scope="row">Alamat</th>
                    <td class="is-soft"><?= nl2br(Response::e($orderDetail['address'] ?? '-')) ?></td>
                  </tr>
                  <tr>
                    <th scope="row">Tgl Closing</th>
                    <td><?= App\Helpers\tgl_indo($orderDetail['closing_date'] ?? null) ?></td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <div class="detail-card">
          <div class="detail-card-head">
            <span class="detail-card-icon"><i class="fa-solid fa-box-open"></i></span>
            <h3>Produk & Unit Fisik</h3>
          </div>
          <div class="detail-card-body">
            <div class="table-responsive">
              <table class="detail-info-table">
                <tbody>
                  <tr>
                    <th scope="row">Brand</th>
                    <td><?= Response::e($effectiveBrandName ?: '-') ?></td>
                  </tr>
                  <tr>
                    <th scope="row">Produk Dipesan</th>
                    <td><?= Response::e($orderDetail['product_name_override'] ?? $orderDetail['brand_name'] ?? $orderDetail['product_name'] ?? '-') ?></td>
                  </tr>
                  <tr>
                    <th scope="row">Jenis Paket</th>
                    <td><?= Response::e($orderDetail['package_name_override'] ?? $orderDetail['package_name'] ?? $orderDetail['variant_name'] ?? '-') ?></td>
                  </tr>
                  <tr>
                    <th scope="row">Desain</th>
                    <td>
                      <?= ($orderDetail['customization_type'] ?? 'standard') === 'custom' ? 'Custom' : 'Standar' ?>
                      <?php if (!empty($orderDetail['custom_design_drive_url'])): ?>
                        · <a href="<?= Response::e($orderDetail['custom_design_drive_url']) ?>" target="_blank" rel="noopener">Google Drive</a>
                      <?php endif; ?>
                    </td>
                  </tr>
                  <tr>
                    <th scope="row">Custom Menu / Booth</th>
                    <td><?= Response::e(($orderDetail['custom_menu'] ?? '') ?: '-') ?> / <?= Response::e(($orderDetail['custom_booth'] ?? '') ?: '-') ?></td>
                  </tr>
                  <tr>
                    <th scope="row">Warna</th>
                    <td><?= Response::e(($orderDetail['custom_color_detail'] ?? '') ?: (($orderDetail['custom_color'] ?? '') ?: '-')) ?></td>
                  </tr>
                  <tr>
                    <th scope="row">Versi Desain</th>
                    <td><?= !empty($orderDetail['design_version_date']) ? date('d/m/Y', strtotime((string) $orderDetail['design_version_date'])) : '-' ?></td>
                  </tr>
                  <tr>
                    <th scope="row">Ukuran</th>
                    <td><?php if (!empty($orderDetail['container_height_m']) || !empty($orderDetail['container_length_m']) || !empty($orderDetail['container_width_m'])): ?>Tinggi <?= Response::e($orderDetail['container_height_m'] ?? '-') ?> m · Panjang <?= Response::e($orderDetail['container_length_m'] ?? '-') ?> m · Lebar <?= Response::e($orderDetail['container_width_m'] ?? '-') ?> m<?php else: ?><?= Response::e($orderDetail['custom_size'] ?? $orderDetail['container_size'] ?? '-') ?><?php endif; ?></td>
                  </tr>
                  <?php if (($orderDetail['fulfillment_type'] ?? '') === 'Kontainer'): ?>
                  <tr>
                    <th scope="row">Kondisi Kontainer</th>
                    <td><?= Response::e($orderDetail['container_condition'] ?? 'Belum diperiksa') ?></td>
                  </tr>
                  <?php endif; ?>
                  <tr>
                    <th scope="row">Nama Vendor</th>
                    <td><?= Response::e($orderDetail['vendor_name'] ?? '-') ?></td>
                  </tr>
                  <tr>
                    <th scope="row">Lokasi Ambil</th>
                    <td class="is-soft"><?= nl2br(Response::e($orderDetail['vendor_pickup_location'] ?? '-')) ?></td>
                  </tr>
                  <tr>
                    <th scope="row">Instruksi Vendor</th>
                    <td class="is-soft"><?= nl2br(Response::e($orderDetail['vendor_notes'] ?? '-')) ?></td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

          <?php if ($matchedProductVendor !== null): ?>
            <div class="detail-card-footer">
              Acuan Vendor: <strong><?= Response::e($matchedProductVendor[2]) ?></strong>
            </div>
          <?php endif; ?>
        </div>

        <div class="detail-card">
          <div class="detail-card-head">
            <span class="detail-card-icon"><i class="fa-solid fa-map-location-dot"></i></span>
            <h3>Tujuan & Logistik</h3>
          </div>
          <div class="detail-card-body">
            <div class="table-responsive">
              <table class="detail-info-table">
                <tbody>
                  <tr>
                    <th scope="row">Tgl Order</th>
                    <td><?= App\Helpers\tgl_indo($orderDetail['created_at'] ?? null, true, true) ?></td>
                  </tr>
                  <tr>
                    <th scope="row">No. Faktur Kirim</th>
                    <td><?= Response::e($orderDetail['invoice_number'] ?? '-') ?></td>
                  </tr>
                  <tr>
                    <th scope="row">Jenis Order</th>
                    <td><?= Response::e($orderDetail['fulfillment_type'] ?? '-') ?></td>
                  </tr>
                  <tr>
                    <th scope="row">Status Order</th>
                    <td><?= App\Helpers\badge_status($orderDetail['status'] ?? '-', 'order') ?></td>
                  </tr>
                  <?php if (($orderDetail['package_source'] ?? '') === 'Jepara' && !empty($orderDetail['package_date'])): ?>
                  <tr>
                    <th scope="row">Tgl Paket Jepara</th>
                    <td><?= App\Helpers\tgl_indo($orderDetail['package_date']) ?></td>
                  </tr>
                  <?php endif; ?>
                  <tr>
                    <th scope="row">Jadwal Kirim</th>
                    <td><?= App\Helpers\tgl_indo($orderDetail['delivery_date'] ?? null) ?></td>
                  </tr>
                  <tr>
                    <th scope="row">Jam Towing</th>
                    <td><?= Response::e($orderDetail['towing_arrival_time'] ?? '-') ?></td>
                  </tr>
                  <tr>
                    <th scope="row">Pengiriman Bahan Baku</th>
                    <td><?= Response::e($orderDetail['package_source'] ?? '-') ?></td>
                  </tr>
                  <tr>
                    <th scope="row">Barang Selesai</th>
                    <td><?= App\Helpers\tgl_indo($orderDetail['finished_date'] ?? null) ?></td>
                  </tr>
                  <tr>
                    <th scope="row">PIC Logistik</th>
                    <td><?= Response::e($orderDetail['logistics_handler_name'] ?? '-') ?></td>
                  </tr>
                  <tr>
                    <th scope="row">Status Kirim</th>
                    <td><?= Response::e($orderDetail['shipping_status'] ?? 'Belum ada pengiriman') ?></td>
                  </tr>
                  <tr>
                    <th scope="row">Penerima</th>
                    <td><?= Response::e($orderDetail['recipient_name'] ?? '-') ?></td>
                  </tr>
                  <tr>
                    <th scope="row">Alamat Kirim</th>
                    <td class="is-soft"><?= nl2br(Response::e($orderDetail['destination_address'] ?? $orderDetail['address'] ?? '-')) ?></td>
                  </tr>
                  <tr>
                    <th scope="row">Google Maps</th>
                    <td><?= App\Helpers\maps_link($orderDetail['google_maps_url'] ?? $orderDetail['package_google_maps_url'] ?? null, 'Buka Titik Peta') ?></td>
                  </tr>
                  <tr>
                    <th scope="row">Estimasi Ongkir</th>
                    <td><?= ($orderDetail['estimated_shipping_cost'] ?? $orderDetail['order_estimated_shipping_cost']) !== null ? App\Helpers\rupiah($orderDetail['estimated_shipping_cost'] ?? $orderDetail['order_estimated_shipping_cost']) : '-' ?></td>
                  </tr>
                  <tr>
                    <th scope="row">Ongkir Aktual</th>
                    <td style="color:#047857;"><?= ($orderDetail['actual_shipping_cost'] ?? $orderDetail['order_actual_shipping_cost']) !== null ? App\Helpers\rupiah($orderDetail['actual_shipping_cost'] ?? $orderDetail['order_actual_shipping_cost']) : '-' ?></td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>

      <div class="detail-sub-grid">
        <div class="detail-card">
          <div class="detail-card-head">
            <span class="detail-card-icon"><i class="fa-solid fa-note-sticky"></i></span>
            <h3>Catatan & Perubahan Barang</h3>
          </div>
          <div class="detail-card-body">
            <div class="table-responsive">
              <table class="detail-info-table">
                <tbody>
                  <tr>
                    <th scope="row">Catatan DM</th>
                    <td class="is-soft"><?= nl2br(Response::e($orderDetail['notes'] ?? '-')) ?></td>
                  </tr>
                  <tr>
                    <th scope="row">Catatan Logistik</th>
                    <td class="is-soft"><?= nl2br(Response::e($orderDetail['logistics_note'] ?? '-')) ?></td>
                  </tr>
                  <tr>
                    <th scope="row">Perubahan Barang</th>
                    <td class="is-soft">
                      <?= Response::e($orderDetail['goods_change_type'] ?? '-') ?>
                      <?= !empty($orderDetail['goods_change_note']) ? ': ' . Response::e($orderDetail['goods_change_note']) : '' ?>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <div class="detail-card">
          <div class="detail-card-head">
            <span class="detail-card-icon"><i class="fa-solid fa-triangle-exclamation"></i></span>
            <h3>Keluhan & Tindak Lanjut</h3>
          </div>
          <div class="detail-card-body">
            <div class="table-responsive">
              <table class="detail-info-table">
                <tbody>
                  <tr>
                    <th scope="row">Keluhan / Feedback</th>
                    <td class="is-soft">
                      <?= nl2br(Response::e($orderFeedbackText ?: '-')) ?>
                      <?php if (($orderDetail['shipping_feedback_status'] ?? '') === 'damaged'): ?>
                        <div class="feedback-alert-note">
                          <strong>Laporan penerimaan rusak</strong>
                          · <?= Response::e($orderDetail['shipping_feedback_reporter'] ?: 'Tanpa nama') ?>
                          · <?= App\Helpers\tgl_indo($orderDetail['shipping_feedback_submitted_at'] ?? null, true, true) ?>
                        </div>
                      <?php endif; ?>
                      <?php if ($detailFeedbackImages !== []): ?>
                        <div class="feedback-images-wrap">
                          <?php foreach ($detailFeedbackImages as $feedbackImage): ?>
                            <a href="<?= Response::e(Response::url('/shipping-feedback-image.php?id=' . (int) $feedbackImage['id'])) ?>" target="_blank" rel="noopener">
                              <img src="<?= Response::e(Response::url('/shipping-feedback-image.php?id=' . (int) $feedbackImage['id'])) ?>" alt="Foto keluhan pengiriman" width="76" height="58" loading="lazy">
                            </a>
                          <?php endforeach; ?>
                        </div>
                      <?php endif; ?>
                    </td>
                  </tr>
                  <tr>
                    <th scope="row">Solusi Keluhan</th>
                    <td class="is-soft">
                      <?= nl2br(Response::e($orderDetail['complaint_solution'] ?? '-')) ?>
                      <?= !empty($orderDetail['complaint_resolved_date']) ? ' · ' . App\Helpers\tgl_indo($orderDetail['complaint_resolved_date']) : '' ?>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    </section>

    <?php if ($canEditShipping): ?>
      <section class="orders-clean-section">
        <div class="detail-section-head">
          <div>
            <h3 class="detail-section-title">
              <i class="fa-solid fa-truck-fast" style="color:var(--primary, #2563eb);"></i> Pengiriman
            </h3>
            <?php if (empty($orderDetail['invoice_number']) && in_array((string) $orderDetail['status'], ['Barang Ready', 'Pick Up', 'Siap Kirim'], true)): ?>
              <p class="detail-section-subtitle">Buat catatan pengiriman dari halaman order ini setelah barang siap.</p>
            <?php endif; ?>
          </div>
        </div>

        <div class="shipping-panel">
          <?php if (empty($orderDetail['invoice_number']) && in_array((string) $orderDetail['status'], ['Barang Ready', 'Pick Up', 'Siap Kirim'], true)): ?>
            <form method="POST" action="orders.php" class="shipping-create-grid">
              <?= App\Core\Csrf::field() ?>
              <input type="hidden" name="action" value="create_shipping">
              <input type="hidden" name="order_id" value="<?= (int) $orderDetail['id'] ?>">
              <input type="hidden" name="back" value="<?= Response::e($detailBackUrl) ?>">

              <div>
                <label for="createCourierName">Pengirim / Ekspedisi</label>
                <input id="createCourierName" name="courier_name" class="form-input-sm" required maxlength="190">
              </div>
              <div>
                <label for="createRecipient">Penerima</label>
                <input id="createRecipient" name="recipient_name" class="form-input-sm" required value="<?= Response::e($orderDetail['lead_name'] ?? '') ?>">
              </div>
              <div>
                <label for="createShippingCost">Estimasi Ongkir (Rp)</label>
                <input id="createShippingCost" type="text" name="estimated_shipping_cost" class="form-input-sm" inputmode="numeric" data-money-input pattern="[0-9]+|[0-9]{1,3}(\.[0-9]{3})+" placeholder="Contoh: 4.000.000" required value="<?= Response::e(\App\Helpers\Money::formatInput($orderDetail['estimated_shipping_cost'] ?? $orderDetail['order_estimated_shipping_cost'] ?? '')) ?>">
              </div>
              <div class="span-full">
                <label for="createDestination">Alamat Tujuan</label>
                <textarea id="createDestination" name="destination_address" class="form-input-sm" rows="2" required><?= Response::e($orderDetail['destination_address'] ?? $orderDetail['address'] ?? '') ?></textarea>
              </div>
              <?php if (($orderDetail['fulfillment_type'] ?? '') !== 'Booth Kayu'): ?>
                <div class="span-full">
                  <label for="createShippingMaps">Google Maps Lokasi</label>
                  <input id="createShippingMaps" type="url" name="google_maps_url" class="form-input-sm" required value="<?= Response::e($orderDetail['google_maps_url'] ?? '') ?>">
                </div>
              <?php endif; ?>
              <div class="span-full" style="display:flex; justify-content:flex-end;">
                <button type="submit" class="btn btn-primary btn-sm">
                  <i class="fa-solid fa-plus"></i> Buat Catatan Pengiriman
                </button>
              </div>
            </form>
          <?php elseif (!empty($orderDetail['invoice_number'])): ?>
            <div class="table-responsive">
              <table class="detail-data-table">
                <thead>
                  <tr>
                    <th>No. Faktur</th>
                    <th>Status Pengiriman</th>
                    <th>Kurir / Ekspedisi</th>
                    <th>Penerima</th>
                    <th>Waktu Berangkat</th>
                    <th>Waktu Sampai</th>
                  </tr>
                </thead>
                <tbody>
                  <tr>
                    <td><strong><?= Response::e($orderDetail['invoice_number']) ?></strong></td>
                    <td><strong><?= Response::e($orderDetail['shipping_status'] ?? '-') ?></strong></td>
                    <td><?= Response::e(App\Helpers\nama_ekspedisi((string) ($orderDetail['courier_name'] ?? ''))) ?></td>
                    <td><?= Response::e($orderDetail['recipient_name'] ?? '-') ?></td>
                    <td class="col-time"><?= !empty($orderDetail['shipped_at']) ? App\Helpers\tgl_indo($orderDetail['shipped_at'], true, true) : '-' ?></td>
                    <td class="col-time"><?= !empty($orderDetail['delivered_at']) ? App\Helpers\tgl_indo($orderDetail['delivered_at'], true, true) : '-' ?></td>
                  </tr>
                </tbody>
              </table>
            </div>

            <?php if ($shippingTransitionOptions !== [] && $canUpdateShippingStatus): ?>
              <form method="POST" action="orders.php" class="shipping-status-form">
                <?= App\Core\Csrf::field() ?>
                <input type="hidden" name="action" value="update_shipping_status">
                <input type="hidden" name="shipping_id" value="<?= (int) $orderDetail['shipping_id'] ?>">
                <input type="hidden" name="order_id" value="<?= (int) $orderDetail['id'] ?>">
                <input type="hidden" name="back" value="<?= Response::e($detailBackUrl) ?>">
                <div>
                  <label for="nextShippingStatus">Perbarui Status Pengiriman</label>
                  <select id="nextShippingStatus" name="shipping_status" class="form-input-sm" style="width:auto; min-width:220px;">
                    <?php foreach ($shippingTransitionOptions as $nextShippingStatus): ?>
                      <option value="<?= Response::e($nextShippingStatus) ?>">
                        <?= Response::e($nextShippingStatus === 'Shipped' ? 'Dalam Perjalanan' : 'Sampai') ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <button type="submit" class="btn btn-primary btn-sm">Simpan Pengiriman</button>
              </form>
            <?php endif; ?>
          <?php else: ?>
            <p class="detail-section-subtitle">Pengiriman bisa dibuat setelah status barang menjadi Barang Ready.</p>
          <?php endif; ?>
        </div>
      </section>
    <?php endif; ?>

    <section class="orders-clean-section">
      <div class="detail-section-head">
        <div>
          <h3 class="detail-section-title">
            <i class="fa-solid fa-clock-rotate-left" style="color:var(--primary, #2563eb);"></i> Riwayat Perubahan Status
          </h3>
          <p class="detail-section-subtitle">Kronologi perpindahan status pesanan dari awal hingga terkini</p>
        </div>
      </div>

      <div class="detail-table-card">
        <div class="table-responsive">
          <table class="detail-data-table">
            <thead>
              <tr>
                <th class="col-time">Waktu</th>
                <th class="col-status">Perubahan Status</th>
                <th>Catatan</th>
                <th class="col-actor">Diubah Oleh</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($statusHistory as $history): ?>
                <tr>
                  <td class="col-time"><?= App\Helpers\tgl_indo($history['created_at'], true, true) ?></td>
                  <td class="col-status">
                    <span class="status-arrow-chip">
                      <span class="status-from-pill"><?= Response::e($productionStatus($history['from_status'])) ?></span>
                      <span aria-hidden="true" style="color:#94a3b8;">→</span>
                      <span class="status-to-pill"><?= Response::e($productionStatus($history['to_status'])) ?></span>
                    </span>
                  </td>
                  <td><?= Response::e($history['display_notes'] ?: '-') ?></td>
                  <td class="col-actor"><?= Response::e($productionActor($history)) ?></td>
                </tr>
              <?php endforeach; ?>
              <?php if ($statusHistory === []): ?>
                <tr>
                  <td colspan="4" class="col-empty">Belum ada catatan riwayat perubahan.</td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </section>

    <section class="orders-clean-section">
      <div class="detail-section-head">
        <div>
          <h3 class="detail-section-title">
            <i class="fa-solid fa-list-check" style="color:var(--primary, #2563eb);"></i> Aktivitas Pesanan
          </h3>
          <p class="detail-section-subtitle">Log pembaruan data operasional pesanan</p>
        </div>
      </div>

      <div class="detail-table-card">
        <div class="table-responsive">
          <table class="detail-data-table">
            <thead>
              <tr>
                <th class="col-time">Waktu</th>
                <th class="col-status">Aktivitas</th>
                <th>Catatan</th>
                <th class="col-actor">Petugas</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($operationLogs as $log): ?>
                <tr>
                  <td class="col-time"><?= App\Helpers\tgl_indo($log['created_at'], true, true) ?></td>
                  <td class="col-status"><strong><?= Response::e($log['action_label']) ?></strong></td>
                  <td><?= nl2br(Response::e($log['note'] ?? '-')) ?></td>
                  <td class="col-actor"><?= Response::e($productionActor($log)) ?></td>
                </tr>
              <?php endforeach; ?>
              <?php if ($operationLogs === []): ?>
                <tr>
                  <td colspan="4" class="col-empty">Belum ada catatan operasional.</td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </section>

    <script>
      function copyOrderSummary() {
        const text = <?= json_encode(implode("\n", [
            'Mitra & Closing: ' . ($orderDetail['lead_name'] ?? '-') . ' · ID ' . ($orderDetail['mitra_id'] ?? '-'),
            'WhatsApp: ' . ($orderDetail['phone'] ?? '-'),
            'Produk & Paket: ' . ($orderDetail['brand_name'] ?? '-') . ' · ' . ($orderDetail['package_name_override'] ?? $orderDetail['package_name'] ?? '-'),
            'Jenis Order: ' . ($orderDetail['fulfillment_type'] ?? '-'),
            'Kustomisasi: ' . (($orderDetail['customization_type'] ?? 'standard') === 'custom' ? 'Custom' : 'Standar') . ' · Menu ' . ($orderDetail['custom_menu'] ?? '-') . ' · Booth ' . ($orderDetail['custom_booth'] ?? '-') . ' · Warna ' . ($orderDetail['custom_color_detail'] ?: ($orderDetail['custom_color'] ?? '-')),
            'Ukuran unit: ' . ($orderDetail['container_size'] ?? 'Belum diisi') . ' · Vendor: ' . ($orderDetail['vendor_name'] ?? 'Belum dipilih'),
            'Vendor/lokasi ambil: ' . ($orderDetail['vendor_name'] ?? '-') . ' · ' . ($orderDetail['vendor_pickup_location'] ?? '-'),
            'Tujuan: ' . ($orderDetail['destination_address'] ?? $orderDetail['address'] ?? '-'),
            'Google Maps: ' . ($orderDetail['google_maps_url'] ?? $orderDetail['package_google_maps_url'] ?? '-'),
            'Tanggal paket: ' . ($orderDetail['package_date'] ?? '-') . ' · Sumber ' . ($orderDetail['package_source'] ?? '-'),
            'Jadwal pengiriman: ' . ($orderDetail['delivery_date'] ?? '-') . ' · Jam towing ' . ($orderDetail['towing_arrival_time'] ?? '-'),
            'Catatan DM: ' . ($orderDetail['notes'] ?? '-'),
            'Catatan logistik: ' . ($orderDetail['logistics_note'] ?? '-'),
            'Status: ' . ($orderDetail['status'] ?? '-'),
        ]), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
        navigator.clipboard.writeText(text).then(() => {
          alert('Detail order berhasil disalin.');
        });
      }

      async function shareOrderSummary() {
        const text = <?= json_encode((string) $orderDetail['order_number'] . ' · ' . (string) ($orderDetail['lead_name'] ?? '-') . ' · ' . (string) ($orderDetail['delivery_date'] ?? '-'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
        if (navigator.share) {
          try {
            await navigator.share({
              title: 'Detail Pesanan <?= Response::e($orderDetail['order_number']) ?>',
              text,
              url: window.location.href,
            });
          } catch (error) {
            if (error.name !== 'AbortError') {
              copyOrderSummary();
            }
          }
        } else {
          copyOrderSummary();
        }
      }

      const orderPackageOptionsByBrand = <?= json_encode($orderPackageOptionGroups, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
      function syncBrandPackageOptions(clearSelection = false) {
        const brand = document.getElementById('orderBrandId');
        const packages = document.getElementById('orderPackageName');
        if (!brand || !packages || packages.tagName !== 'SELECT') return;
        const previous = clearSelection ? '' : packages.value;
        packages.replaceChildren(new Option('Pilih jenis paket', ''));
        (orderPackageOptionsByBrand[brand.value] || []).forEach((name) => packages.add(new Option(name, name)));
        packages.value = [...packages.options].some((option) => option.value === previous) ? previous : '';
        packages.disabled = !brand.value || packages.options.length < 2;
      }
      document.getElementById('orderBrandId')?.addEventListener('change', () => syncBrandPackageOptions(true));
      syncBrandPackageOptions();

      function syncOrderEditFields() {
        const designType = document.getElementById('orderCustomizationType')?.value;
        const designFields = document.getElementById('editDesignFields');
        const designDrive = document.getElementById('editDesignDriveUrl');
        if (designFields) designFields.hidden = designType !== 'custom';
        const customOptions = document.getElementById('editCustomOptionsRow');
        if (customOptions) customOptions.hidden = designType !== 'custom';
        const customColorField = document.getElementById('editCustomColorField');
        if (customColorField) customColorField.hidden = designType !== 'custom';
        if (designDrive) designDrive.required = designType === 'custom';
        if (designType !== 'custom') {
          ['editDesignDriveUrl', 'orderCustomMenu', 'orderCustomBooth', 'orderCustomColor', 'editCustomColorDetail', 'editDesignVersionDate'].forEach((id) => {
            const field = document.getElementById(id);
            if (field) field.value = '';
          });
        }
        const selectedBrand = document.getElementById('orderBrandId')?.selectedOptions[0]?.textContent || '';
        const versionField = document.getElementById('editDesignVersionField');
        if (versionField) versionField.hidden = !(designType === 'custom' && /benice|nicepresso/i.test(selectedBrand));
        const colorDetail = document.getElementById('editCustomColorDetail');
        if (colorDetail) colorDetail.hidden = document.getElementById('orderCustomColor')?.value !== 'Custom';
        const orderFulfillmentType = document.getElementById('orderFulfillmentType')?.value || <?= json_encode((string) ($orderDetail['fulfillment_type'] ?? 'Kontainer'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
        const isWoodenBooth = orderFulfillmentType === 'Booth Kayu';
        const dimensionsField = document.getElementById('editContainerDimensions');
        if (dimensionsField) dimensionsField.hidden = isWoodenBooth;
        const purchasingSizeCheck = document.getElementById('purchasingContainerSizeCheck');
        if (purchasingSizeCheck) purchasingSizeCheck.hidden = isWoodenBooth;
        const conditionField = document.getElementById('orderContainerConditionField');
        if (conditionField) conditionField.hidden = isWoodenBooth;
        const scheduleSection = document.getElementById('orderScheduleSection');
        if (scheduleSection) scheduleSection.hidden = isWoodenBooth;
        const towingField = document.getElementById('editTowingField');
        const source = document.getElementById('orderPackageSource')?.value;
        if (towingField) towingField.hidden = isWoodenBooth || source !== 'Mobil Towing';
        const sourceInput = document.getElementById('orderPackageSource');
        if (sourceInput) {
          sourceInput.disabled = isWoodenBooth;
          sourceInput.required = !isWoodenBooth;
        }
        const packageDate = document.getElementById('editPackageDate');
        const packageDateField = document.getElementById('editPackageDateField');
        if (packageDate) {
          packageDate.disabled = isWoodenBooth || source !== 'Jepara';
          packageDate.required = !isWoodenBooth && source === 'Jepara';
          if (packageDate.disabled) packageDate.value = '';
        }
        if (packageDateField) packageDateField.hidden = isWoodenBooth || source !== 'Jepara';
        const deliveryDateHint = document.getElementById('editDeliveryDateHint');
        if (deliveryDateHint) deliveryDateHint.hidden = isWoodenBooth || source !== 'Mobil Towing';
        const deliveryDate = document.getElementById('editDeliveryDate');
        if (deliveryDate) {
          deliveryDate.disabled = isWoodenBooth;
          deliveryDate.required = !isWoodenBooth;
          if (deliveryDate.disabled) deliveryDate.value = '';
        }
        const towingTime = document.getElementById('editTowingTime');
        if (towingTime) {
          towingTime.disabled = isWoodenBooth || source !== 'Mobil Towing';
          if (towingTime.disabled) towingTime.value = '';
        }
      }
      ['orderCustomizationType', 'orderBrandId', 'orderCustomColor', 'orderFulfillmentType', 'orderPackageSource'].forEach((id) => {
        document.getElementById(id)?.addEventListener('change', syncOrderEditFields);
      });
      document.getElementById('orderCustomColor')?.addEventListener('change', () => {
        const detail = document.getElementById('orderPurchasingColorDetail');
        if (detail) {
          detail.hidden = document.getElementById('orderCustomColor')?.value !== 'Custom';
          if (detail.hidden) detail.value = '';
        }
      });
      const customSizeInput = document.getElementById('orderCustomSize');
      syncOrderEditFields();

    </script>
    <?php
    $content = ob_get_clean();
    require BASE_PATH . '/views/layouts/app.php';
    exit;
}
