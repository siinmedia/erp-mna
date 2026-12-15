<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/Support/OrderPageFunctions.php';

use App\Core\Auth;
use App\Core\Database;
use App\Core\Gate;
use App\Core\Response;
use App\Services\OrderService;

Auth::requireAuth();
Gate::authorize('orders.view');
require dirname(__DIR__) . '/app/Http/OrderActions.php';

if (isset($_GET['detail']) && trim((string) $_GET['detail']) !== '') {
    $params = [
        'order' => trim((string) $_GET['detail']),
        'back' => ordersSafeBackUrl($_GET['back'] ?? ''),
    ];
    if (($_GET['edit'] ?? '') === '1') {
        $params['edit'] = '1';
    }
    Response::redirect('/order-detail.php?' . http_build_query($params));
}

$db = Database::getInstance();
$search = trim((string) ($_GET['search'] ?? ''));
$status = trim((string) ($_GET['status'] ?? ''));
$showAllStatuses = $status === 'all';
$complaintsOnly = (($_GET['complaints'] ?? '') === '1');
$requestedPage = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 25;

$where = ['o.deleted_at IS NULL'];
$params = [];
if ((App\Core\Auth::roleSlug() ?? '') === 'purchasing') {
    $where[] = "COALESCE(NULLIF(pod.package_name_override, ''), NULLIF(l.package_name, ''), p.variant_name, '') NOT IN ('Paket Hemat', 'Paket Superhemat')";
}
if ($search !== '') {
    $where[] = '(o.order_number LIKE :q1 OR l.name LIKE :q2 OR l.mitra_id LIKE :q3 OR c.container_code LIKE :q4
                 OR l.external_lead_id LIKE :q5 OR l.product_name LIKE :q6 OR l.package_name LIKE :q7 OR l.domisili LIKE :q8
                 OR pod.product_name_override LIKE :q9 OR pod.package_name_override LIKE :q10 OR l.raw_payload LIKE :q11
                 OR v.name LIKE :q12)';
    $like = '%' . $search . '%';
    $params += [
        'q1'  => $like,
        'q2'  => $like,
        'q3'  => $like,
        'q4'  => $like,
        'q5'  => $like,
        'q6'  => $like,
        'q7'  => $like,
        'q8'  => $like,
        'q9'  => $like,
        'q10' => $like,
        'q11' => $like,
        'q12' => $like,
    ];
}
if ($status !== '' && !$showAllStatuses) {
    $where[] = 'o.status = :st';
    $params['st'] = $status;
} elseif (!$showAllStatuses) {
    $where[] = "o.status NOT IN ('Complete', 'Completed')";
}
if ($complaintsOnly) {
    $where[] = "((o.complaint IS NOT NULL AND TRIM(o.complaint) <> '' AND (o.complaint_solution IS NULL OR TRIM(o.complaint_solution) = ''))
        OR EXISTS (SELECT 1 FROM shippings sx JOIN shipping_feedback sfx ON sfx.shipping_id = sx.id WHERE sx.order_id = o.id AND sx.deleted_at IS NULL AND sfx.condition_status = 'damaged'))";
}

$whereSql = implode(' AND ', $where);
$totalOrders = (int) $db->fetchColumn(
    "SELECT COUNT(DISTINCT o.id)
     FROM orders o
     LEFT JOIN leads l ON l.id = o.lead_id
     LEFT JOIN vendors v ON v.id = o.vendor_id
     LEFT JOIN package_order_details pod ON pod.order_id = o.id
     LEFT JOIN packages p ON p.id = o.package_id
     LEFT JOIN containers c ON c.id = o.container_id
     WHERE {$whereSql}",
    $params
);
$totalPages = max(1, (int) ceil($totalOrders / $perPage));
$page = min($requestedPage, $totalPages);
$offset = ($page - 1) * $perPage;
$listParams = $params;
$ordersSql =
    "SELECT o.*, l.name AS lead_name, l.mitra_id, l.phone, l.domisili, l.external_lead_id,
            l.product_name, l.package_name, l.closing_date, b.name AS brand_name, v.name AS vendor_name,
            pod.product_name_override, pod.package_name_override,
            c.container_code, COALESCE(o.custom_size, cs.name) AS container_size,
            CASE
              WHEN COALESCE(o.fulfillment_type, 'Kontainer') = 'Kontainer'
               AND NOT EXISTS (
                 SELECT 1 FROM order_status_histories osh WHERE osh.order_id = o.id
               )
              THEN 1 ELSE 0
            END AS is_unupdated_container,
            COALESCE(s.estimated_shipping_cost, pod.estimated_shipping_cost) AS estimated_shipping_cost,
            COALESCE(s.actual_shipping_cost, pod.actual_shipping_cost) AS actual_shipping_cost
     FROM orders o
     LEFT JOIN leads l ON l.id = o.lead_id
     LEFT JOIN brands b ON b.id = o.brand_id
     LEFT JOIN vendors v ON v.id = o.vendor_id
     LEFT JOIN package_order_details pod ON pod.order_id = o.id
     LEFT JOIN packages p ON p.id = o.package_id
     LEFT JOIN containers c ON c.id = o.container_id
     LEFT JOIN container_sizes cs ON cs.id = o.container_size_id
     LEFT JOIN shippings s ON s.order_id = o.id AND s.deleted_at IS NULL
     WHERE {$whereSql}
     ORDER BY is_unupdated_container DESC, o.id DESC
     LIMIT :row_limit OFFSET :row_offset";
$ordersStmt = $db->pdo()->prepare($ordersSql);
foreach ($listParams as $key => $value) {
    $ordersStmt->bindValue(':' . $key, $value);
}
$ordersStmt->bindValue(':row_limit', $perPage, PDO::PARAM_INT);
$ordersStmt->bindValue(':row_offset', $offset, PDO::PARAM_INT);
$ordersStmt->execute();
$orders = $ordersStmt->fetchAll();

$listState = [];
if ($search !== '') {
    $listState['search'] = $search;
}
if ($status !== '') {
    $listState['status'] = $status;
}
if ($complaintsOnly) {
    $listState['complaints'] = 1;
}
if ($page > 1) {
    $listState['page'] = $page;
}
$listBackUrl = '/orders.php' . ($listState !== [] ? '?' . http_build_query($listState) : '');

$pageTitle = 'Daftar Order';
$activeMenu = 'orders';
$pageClass = 'package-orders-page package-list-page';

ob_start();
?>
<style>
  body.package-list-page {
    --pl-surface: #ffffff;
    --pl-subtle: #f8fafc;
    --pl-soft: #f1f5f9;
    --pl-border: #e2e8f0;
    --pl-border-strong: #cbd5e1;
    --pl-text: #0f172a;
    --pl-body: #334155;
    --pl-muted: #64748b;
    --pl-primary: var(--primary, #2563eb);
    --pl-radius-sm: 6px;
    color: var(--pl-text);
  }

  /* Full-View Kanvas Putih Tanpa Pembatas Card */
  body.package-list-page .app-main {
    background: var(--pl-surface);
  }

  body.package-list-page .app-content {
    padding: 18px 24px 26px !important;
    max-width: none;
  }

  /* Compact Corporate Page Header */
  body.package-list-page .page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    padding: 0 0 12px;
    margin-bottom: 12px;
    border-bottom: 1px solid var(--pl-border);
  }

  body.package-list-page .page-title h1 {
    margin: 0 0 2px;
    font-size: 20px;
    font-weight: 700;
    letter-spacing: -0.02em;
    color: var(--pl-text);
    line-height: 1.2;
  }

  body.package-list-page .page-title p {
    margin: 0;
    font-size: 12.5px;
    color: var(--pl-muted);
    line-height: 1.4;
  }

  body.package-list-page .orders-clean-list {
    width: 100%;
    display: flex;
    flex-direction: column;
    gap: 0;
    background: transparent;
    border: 0;
    box-shadow: none;
    padding: 0;
  }

  /* Flat Compact Filter Bar (Tanpa Card) */
  body.package-list-page .filter-bar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
    padding: 0 0 11px !important;
    background: transparent !important;
    border: 0 !important;
    border-bottom: 1px solid var(--pl-border) !important;
    border-radius: 0 !important;
    box-shadow: none !important;
    margin: 0;
  }

  body.package-list-page .filter-form {
    display: flex;
    align-items: center;
    gap: 8px;
    flex: 1 1 640px;
    flex-wrap: wrap;
  }

  body.package-list-page .filter-form .form-input-sm {
    height: 36px;
    min-height: 36px;
    box-sizing: border-box;
    padding: 6px 10px;
    border: 1px solid var(--pl-border-strong);
    border-radius: var(--pl-radius-sm);
    font-size: 12.5px;
    color: var(--pl-text);
    background: var(--pl-surface);
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
  }

  body.package-list-page .filter-form .form-input-sm:focus {
    outline: none;
    border-color: var(--pl-primary);
    box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
  }

  body.package-list-page .filter-form .package-search {
    flex: 1 1 240px;
    min-width: 190px;
  }

  body.package-list-page .filter-form select.form-input-sm {
    flex: 0 1 210px;
    min-width: 165px;
  }

  body.package-list-page .filter-actions {
    display: inline-flex;
    align-items: center;
    gap: 6px;
  }

  body.package-list-page .filter-actions .btn {
    height: 36px;
    min-height: 36px;
    padding: 0 12px;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    white-space: nowrap;
    font-size: 12.5px;
  }

  body.package-list-page .filter-summary {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 11px;
    border-radius: 999px;
    background: var(--pl-subtle);
    border: 1px solid var(--pl-border);
    font-size: 12px;
    color: var(--pl-muted);
    white-space: nowrap;
    font-variant-numeric: tabular-nums;
  }

  body.package-list-page .filter-summary strong {
    color: var(--pl-text);
    font-weight: 700;
  }

  /* Flat Full-View Table (Tanpa Card) */
  body.package-list-page .orders-table-card {
    background: transparent !important;
    border: 0 !important;
    border-radius: 0 !important;
    box-shadow: none !important;
    overflow: visible;
  }

  body.package-list-page .table-responsive {
    width: 100%;
    overflow-x: auto;
    background: transparent;
    border: 0;
    box-shadow: none;
    margin: 0;
    padding: 0;
  }

  body.package-list-page .table-compact {
    width: 100%;
    border-collapse: collapse;
    font-size: 12.5px;
    line-height: 1.35;
    margin: 0;
  }

  body.package-list-page .table-compact thead th {
    background: var(--pl-subtle);
    border-bottom: 1px solid var(--pl-border);
    padding: 9px 10px;
    font-size: 10.5px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--pl-muted);
    text-align: left;
    white-space: nowrap;
    vertical-align: middle;
  }

  body.package-list-page .table-compact thead th.col-center {
    text-align: center;
  }

  body.package-list-page .table-compact thead th.col-right {
    text-align: right;
  }

  body.package-list-page .table-compact tbody td {
    padding: 9px 10px;
    border-bottom: 1px solid var(--pl-soft);
    vertical-align: middle;
    color: var(--pl-text);
    font-variant-numeric: tabular-nums;
  }

  body.package-list-page .table-compact tbody tr:nth-child(even) {
    background: #fcfdff;
  }

  body.package-list-page .table-compact tbody tr {
    transition: background-color 0.12s ease;
  }

  body.package-list-page .table-compact tbody tr:hover {
    background: #f1f5f9;
  }

  /* Unupdated Container Accent */
  body.package-list-page .table-compact tbody tr.order-row--status-unupdated {
    background: #fffdf5;
  }

  body.package-list-page .table-compact tbody tr.order-row--status-unupdated:hover {
    background: #fef9e7;
  }

  body.package-list-page .table-compact tbody tr.order-row--status-unupdated td:first-child {
    box-shadow: inset 3px 0 0 #f59e0b;
  }

  /* Cell Typography & Compact Hierarchy */
  body.package-list-page .cell-order-no {
    white-space: nowrap;
  }

  body.package-list-page .order-number-text {
    display: block;
    font-weight: 700;
    color: var(--pl-primary);
    letter-spacing: -0.01em;
  }

  body.package-list-page .order-status-attention {
    display: inline-flex;
    align-items: center;
    margin-top: 3px;
    padding: 1px 6px;
    border-radius: 4px;
    background: #fef3c7;
    color: #b45309;
    font-size: 10px;
    font-weight: 600;
    line-height: 1.3;
  }

  body.package-list-page .cell-type-badge {
    display: inline-flex;
    align-items: center;
    padding: 2px 8px;
    border-radius: 5px;
    background: var(--pl-soft);
    color: var(--pl-body);
    font-size: 11px;
    font-weight: 600;
    white-space: nowrap;
  }

  body.package-list-page .cell-stack-title {
    font-weight: 600;
    color: var(--pl-text);
    line-height: 1.3;
  }

  body.package-list-page .cell-stack-sub {
    display: block;
    margin-top: 1px;
    color: var(--pl-muted);
    font-size: 11px;
    line-height: 1.3;
  }

  body.package-list-page .cell-nowrap {
    white-space: nowrap;
  }

  body.package-list-page .cell-status {
    text-align: center;
    white-space: nowrap;
  }

  body.package-list-page .cell-shipping-costs {
    min-width: 150px;
  }

  body.package-list-page .order-shipping-cost {
    display: flex;
    justify-content: space-between;
    align-items: baseline;
    gap: 10px;
    font-size: 11.5px;
    line-height: 1.4;
  }

  body.package-list-page .order-shipping-cost + .order-shipping-cost {
    margin-top: 2px;
    padding-top: 2px;
    border-top: 1px dashed var(--pl-border);
  }

  body.package-list-page .order-shipping-cost span {
    color: var(--pl-muted);
    font-size: 10.5px;
    font-weight: 500;
  }

  body.package-list-page .order-shipping-cost strong {
    color: var(--pl-text);
    font-weight: 600;
    white-space: nowrap;
  }

  body.package-list-page .order-shipping-cost.is-actual strong {
    color: #047857;
    font-weight: 700;
  }

  body.package-list-page .cell-actions {
    text-align: right;
    white-space: nowrap;
  }

  body.package-list-page .order-list-actions {
    display: inline-flex;
    align-items: center;
    justify-content: flex-end;
    gap: 5px;
    min-width: 0;
  }

  body.package-list-page .order-list-actions .btn-sm {
    min-height: 30px;
    padding: 4px 9px;
    font-size: 12px;
    border-radius: 6px;
    white-space: nowrap;
  }
  body.package-list-page .order-archive-btn {
    color: #a8322a;
    border-color: #a8322a;
  }
  body.package-list-page .order-archive-btn:hover,
  body.package-list-page .order-archive-btn:focus-visible {
    color: #84251f;
    border-color: #84251f;
    background: #fff6f4;
  }
  @media (max-width: 760px) {
    body.package-list-page .order-list-actions form { margin: 0; }
    body.package-list-page .order-list-actions .order-archive-btn { min-height: 44px; }
  }

  body.package-list-page .package-empty-state {
    text-align: center;
    padding: 36px 16px !important;
    color: var(--pl-muted);
    font-size: 13px;
  }

  /* Flat Compact Pagination Bar (Tanpa Card) */
  body.package-list-page .orders-pagination {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    margin-top: 4px;
    padding: 12px 0 0 !important;
    background: transparent !important;
    border: 0 !important;
    border-top: 1px solid var(--pl-border) !important;
    border-radius: 0 !important;
    box-shadow: none !important;
  }

  body.package-list-page .orders-pagination__summary {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
    font-size: 12px;
    color: var(--pl-muted);
    font-variant-numeric: tabular-nums;
  }

  body.package-list-page .orders-pagination__summary strong {
    color: var(--pl-text);
    font-weight: 700;
  }

  body.package-list-page .orders-pagination__controls {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    flex-wrap: wrap;
  }

  body.package-list-page .orders-pagination__step,
  body.package-list-page .orders-pagination__page {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 5px;
    min-width: 32px;
    height: 32px;
    padding: 0 9px;
    border-radius: var(--pl-radius-sm);
    border: 1px solid var(--pl-border-strong);
    background: var(--pl-surface);
    color: var(--pl-body);
    font-size: 12px;
    font-weight: 600;
    text-decoration: none;
    transition: all 0.15s ease;
    font-variant-numeric: tabular-nums;
  }

  body.package-list-page .orders-pagination__step:hover:not(.is-disabled),
  body.package-list-page .orders-pagination__page:hover:not(.is-current) {
    background: #eff6ff;
    border-color: var(--pl-primary);
    color: var(--pl-primary);
  }

  body.package-list-page .orders-pagination__page.is-current {
    background: var(--pl-primary);
    border-color: var(--pl-primary);
    color: #ffffff;
  }

  body.package-list-page .orders-pagination__step.is-disabled {
    border-color: transparent;
    background: transparent;
    opacity: 0.45;
    cursor: not-allowed;
  }

  body.package-list-page .orders-pagination__ellipsis {
    padding: 0 5px;
    color: var(--pl-muted);
    font-weight: 600;
  }

  /* Corporate Modal */
  body.package-list-page .modal-box {
    border-radius: 10px;
    border: 1px solid var(--pl-border);
    box-shadow: 0 20px 35px rgba(15, 23, 42, 0.2);
    overflow: hidden;
  }

  body.package-list-page .modal-header {
    padding: 14px 20px;
    background: linear-gradient(155deg, #0f172a 0%, #172554 58%, #1e3a8a 100%);
    color: #ffffff;
    border-bottom: 1px solid rgba(255, 255, 255, 0.08);
  }

  body.package-list-page .modal-header h3 {
    margin: 0;
    font-size: 15px;
    font-weight: 700;
    color: #ffffff;
  }

  body.package-list-page .modal-close {
    color: #e2e8f0;
    background: rgba(255, 255, 255, 0.12);
    border-radius: 6px;
  }

  body.package-list-page .modal-close:hover {
    color: #ffffff;
    background: rgba(255, 255, 255, 0.22);
  }

  body.package-list-page .modal-body {
    padding: 16px 20px;
  }

  body.package-list-page .modal-field {
    margin-bottom: 12px;
  }

  body.package-list-page .modal-field:last-child {
    margin-bottom: 0;
  }

  body.package-list-page .modal-field label {
    display: block;
    font-size: 12px;
    font-weight: 600;
    margin-bottom: 5px;
    color: var(--pl-body);
  }

  body.package-list-page .modal-field .form-input-sm {
    width: 100%;
    box-sizing: border-box;
    min-height: 38px;
    padding: 7px 10px;
    border: 1px solid var(--pl-border-strong);
    border-radius: var(--pl-radius-sm);
    font-size: 13px;
  }

  body.package-list-page .modal-field textarea.form-input-sm {
    min-height: 76px;
    resize: vertical;
  }

  body.package-list-page .modal-footer {
    padding: 12px 20px;
    background: var(--pl-subtle);
    border-top: 1px solid var(--pl-border);
    display: flex;
    justify-content: flex-end;
    gap: 8px;
  }

  @media (max-width: 768px) {
    body.package-list-page .app-content {
      padding: 14px 14px 22px !important;
    }

    body.package-list-page .filter-bar {
      padding: 0 0 10px !important;
      align-items: stretch;
    }

    body.package-list-page .filter-form {
      flex-direction: column;
      align-items: stretch;
    }

    body.package-list-page .filter-form .package-search,
    body.package-list-page .filter-form select.form-input-sm {
      width: 100%;
      flex: 1 1 auto;
    }

    body.package-list-page .filter-summary {
      justify-content: center;
    }

    body.package-list-page .orders-pagination {
      flex-direction: column;
      align-items: stretch;
      text-align: center;
    }

    body.package-list-page .orders-pagination__summary,
    body.package-list-page .orders-pagination__controls {
      justify-content: center;
    }
  }
</style>

<div class="page-header">
  <div class="page-title">
    <h1>Daftar Order</h1>
    <p>Pesanan paket yang diproses dari data closing dan sedang disiapkan untuk pengiriman</p>
  </div>
  <?php if (Gate::allows('orders.manage')): ?>
    <div>
      <a href="leads.php" class="btn btn-primary">
        <i class="fa-solid fa-plus"></i> Sumber Closing
      </a>
    </div>
  <?php endif; ?>
</div>

<div class="orders-clean-list">
  <div class="filter-bar">
    <form method="GET" action="orders.php" aria-label="Filter pemesanan paket" class="filter-form">
      <input
        type="search"
        name="search"
        class="form-input-sm package-search"
        placeholder="Cari order, faktur, lead, mitra..."
        value="<?= Response::e($search) ?>"
      >
      <select name="status" class="form-input-sm">
        <option value="" <?= $status === '' ? 'selected' : '' ?>>-- Dalam Proses (belum selesai) --</option>
        <option value="all" <?= $showAllStatuses ? 'selected' : '' ?>>Semua Status termasuk selesai</option>
        <?php foreach (['Draft', 'Diproses', 'Request', 'Menunggu Dikirim', 'Menunggu Kontainer', 'Barang Ready', 'Pick Up', 'Dalam Perjalanan', 'Sampai', 'Complete', 'Siap Kirim', 'Shipped', 'Completed', 'Cancelled'] as $st): ?>
          <option value="<?= $st ?>" <?= $status === $st ? 'selected' : '' ?>><?= $st ?></option>
        <?php endforeach; ?>
      </select>
      <select name="complaints" class="form-input-sm" aria-label="Filter keluhan">
        <option value="">Semua Pesanan</option>
        <option value="1" <?= $complaintsOnly ? 'selected' : '' ?>>Keluhan Belum Selesai</option>
      </select>
      <div class="filter-actions">
        <button type="submit" class="btn btn-white btn-sm">
          <i class="fa-solid fa-filter"></i> Terapkan
        </button>
        <?php if ($search !== '' || $status !== '' || $complaintsOnly): ?>
          <a href="orders.php" class="btn btn-white btn-sm">Reset</a>
        <?php endif; ?>
      </div>
    </form>
    <div class="filter-summary">
      <span>Total:</span>
      <strong><?= number_format($totalOrders, 0, ',', '.') ?></strong>
      <span>Pesanan</span>
    </div>
  </div>

  <div class="orders-table-card">
    <div class="table-responsive">
      <table class="table-compact">
        <thead>
          <tr>
            <th>No. Pesanan</th>
            <th>Jenis</th>
            <th>Mitra & ID</th>
            <th>Produk & Paket</th>
            <th>Vendor</th>
            <th>Jadwal Pengiriman</th>
            <th>Waktu Order</th>
            <th>Ukuran</th>
            <th class="col-center">Status Order</th>
            <th>Biaya Pengiriman</th>
            <th class="col-right">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($orders as $o): ?>
            <?php $statusUnupdated = (int) ($o['is_unupdated_container'] ?? 0) === 1; ?>
            <tr class="<?= $statusUnupdated ? 'order-row--status-unupdated' : '' ?>">
              <td data-label="No. Pesanan" class="cell-order-no">
                <span class="order-number-text"><?= Response::e($o['order_number']) ?></span>
                <?php if ($statusUnupdated): ?>
                  <small class="order-status-attention">Belum ada perubahan status</small>
                <?php endif; ?>
              </td>
              <td data-label="Jenis Order">
                <span class="cell-type-badge"><?= Response::e($o['fulfillment_type'] ?? 'Kontainer') ?></span>
              </td>
              <td data-label="Mitra & ID">
                <div class="cell-stack-title"><?= Response::e($o['lead_name']) ?></div>
                <small class="cell-stack-sub"><?= Response::e($o['mitra_id'] ?? '-') ?></small>
                <small class="cell-stack-sub"><?= Response::e($o['domisili'] ?? '-') ?></small>
              </td>
              <td data-label="Produk & Paket">
                <div class="cell-stack-title"><?= Response::e($o['product_name_override'] ?? $o['brand_name'] ?? $o['product_name'] ?? '-') ?></div>
                <small class="cell-stack-sub"><?= Response::e($o['package_name_override'] ?? $o['package_name'] ?? '-') ?></small>
              </td>
              <td data-label="Vendor"><?= Response::e($o['vendor_name'] ?? '-') ?></td>
              <td data-label="Jadwal Pengiriman" class="cell-nowrap"><?= App\Helpers\tgl_indo($o['delivery_date'] ?? null) ?></td>
              <td data-label="Waktu Order" class="cell-nowrap"><?= App\Helpers\tgl_indo($o['created_at'], true, true) ?></td>
              <td data-label="Ukuran"><?= Response::e($o['container_size'] ?? 'Belum diisi Purchasing') ?></td>
              <td data-label="Status" class="cell-status"><?= App\Helpers\badge_status($o['status'], 'order') ?></td>
              <td data-label="Biaya Pengiriman" class="cell-shipping-costs">
                <div class="order-shipping-cost">
                  <span>Estimasi</span>
                  <strong><?= isset($o['estimated_shipping_cost']) && $o['estimated_shipping_cost'] !== null ? App\Helpers\rupiah($o['estimated_shipping_cost']) : '-' ?></strong>
                </div>
                <div class="order-shipping-cost is-actual">
                  <span>Aktual</span>
                  <strong><?= isset($o['actual_shipping_cost']) && $o['actual_shipping_cost'] !== null ? App\Helpers\rupiah($o['actual_shipping_cost']) : '-' ?></strong>
                </div>
              </td>
              <td data-label="Aksi" class="cell-actions">
                <div class="order-list-actions">
                  <a href="<?= Response::e('/order-detail.php?' . http_build_query(['order' => $o['order_number'], 'back' => $listBackUrl])) ?>" class="btn btn-white btn-sm">
                    <i class="fa-solid fa-eye"></i> Detail
                  </a>
                  <?php $orderPackageName = (string) (($o['package_name_override'] ?? '') ?: ($o['package_name'] ?? '')); ?>
                  <?php $manualTransitions = ordersTransitionsForCurrentUser(OrderService::allowedManualTransitions((string) $o['status'], (string) ($o['fulfillment_type'] ?? 'Kontainer'), $orderPackageName, ($o['package_material_status'] ?? '') === 'Siap'), $orderPackageName, (string) ($o['package_material_status'] ?? '')); ?>
                  <?php if ($manualTransitions !== []): ?>
                    <button
                      type="button"
                      class="btn btn-white btn-sm"
                      onclick="openStatusModal(<?= $o['id'] ?>, '<?= Response::e($o['order_number']) ?>', '<?= Response::e(implode('|', $manualTransitions)) ?>')"
                    >
                      <i class="fa-solid fa-pen-to-square"></i> Status
                    </button>
                  <?php endif; ?>
                  <?php if (Gate::allows('orders.delete')): ?>
                    <form method="POST" action="orders.php" onsubmit="return confirm('Arsipkan pesanan <?= Response::e($o['order_number']) ?>? Pesanan dapat dilihat kembali melalui Riwayat Arsip.');">
                      <?= App\Core\Csrf::field() ?>
                      <input type="hidden" name="action" value="soft_delete_order">
                      <input type="hidden" name="order_id" value="<?= (int) $o['id'] ?>">
                      <input type="hidden" name="back" value="<?= Response::e($listBackUrl) ?>">
                      <button type="submit" class="btn btn-white btn-sm order-archive-btn" aria-label="Arsipkan pesanan <?= Response::e($o['order_number']) ?>" title="Pindahkan ke Riwayat Arsip">
                        <i class="fa-solid fa-box-archive" aria-hidden="true"></i> Arsip
                      </button>
                    </form>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if ($orders === []): ?>
            <tr>
              <td colspan="11" class="package-empty-state">
                <?= $search !== '' || $status !== '' || $complaintsOnly ? 'Tidak ada pesanan yang cocok dengan pencarian atau filter ini.' : 'Belum ada pesanan paket yang diproses dari data closing.' ?>
              </td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php if ($totalPages > 1): ?>
  <?php
    $rangeStart = $totalOrders > 0 ? $offset + 1 : 0;
    $rangeEnd = min($offset + $perPage, $totalOrders);
    $firstPage = max(1, $page - 2);
    $lastPage = min($totalPages, $page + 2);
  ?>
  <nav class="orders-pagination" aria-label="Halaman pesanan">
    <div class="orders-pagination__summary">
      <strong><?= number_format($rangeStart, 0, ',', '.') ?>–<?= number_format($rangeEnd, 0, ',', '.') ?> dari <?= number_format($totalOrders, 0, ',', '.') ?> pesanan</strong>
      <span>Halaman <?= $page ?> dari <?= $totalPages ?></span>
    </div>
    <div class="orders-pagination__controls">
      <?php if ($page > 1): ?>
        <a class="orders-pagination__step" href="<?= Response::e('/orders.php?' . http_build_query(array_merge($listState, ['page' => $page - 1]))) ?>" rel="prev" aria-label="Halaman sebelumnya">
          <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
          <span>Sebelumnya</span>
        </a>
      <?php else: ?>
        <span class="orders-pagination__step is-disabled" aria-disabled="true">
          <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
          <span>Sebelumnya</span>
        </span>
      <?php endif; ?>

      <?php if ($firstPage > 1): ?>
        <a class="orders-pagination__page" href="<?= Response::e('/orders.php?' . http_build_query(array_merge($listState, ['page' => 1]))) ?>" aria-label="Halaman 1">1</a>
        <?php if ($firstPage > 2): ?>
          <span class="orders-pagination__ellipsis" aria-hidden="true">…</span>
        <?php endif; ?>
      <?php endif; ?>

      <?php for ($pageNumber = $firstPage; $pageNumber <= $lastPage; $pageNumber++): ?>
        <?php if ($pageNumber === $page): ?>
          <span class="orders-pagination__page is-current" aria-current="page" aria-label="Halaman <?= $pageNumber ?>, halaman aktif"><?= $pageNumber ?></span>
        <?php else: ?>
          <a class="orders-pagination__page" href="<?= Response::e('/orders.php?' . http_build_query(array_merge($listState, ['page' => $pageNumber]))) ?>" aria-label="Halaman <?= $pageNumber ?>"><?= $pageNumber ?></a>
        <?php endif; ?>
      <?php endfor; ?>

      <?php if ($lastPage < $totalPages): ?>
        <?php if ($lastPage < $totalPages - 1): ?>
          <span class="orders-pagination__ellipsis" aria-hidden="true">…</span>
        <?php endif; ?>
        <a class="orders-pagination__page" href="<?= Response::e('/orders.php?' . http_build_query(array_merge($listState, ['page' => $totalPages]))) ?>" aria-label="Halaman <?= $totalPages ?>"><?= $totalPages ?></a>
      <?php endif; ?>

      <?php if ($page < $totalPages): ?>
        <a class="orders-pagination__step" href="<?= Response::e('/orders.php?' . http_build_query(array_merge($listState, ['page' => $page + 1]))) ?>" rel="next" aria-label="Halaman berikutnya">
          <span>Berikutnya</span>
          <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
        </a>
      <?php else: ?>
        <span class="orders-pagination__step is-disabled" aria-disabled="true">
          <span>Berikutnya</span>
          <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
        </span>
      <?php endif; ?>
    </div>
  </nav>
<?php endif; ?>

<div class="modal-overlay" id="statusModal" aria-hidden="true">
  <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="modalOrderTitle">
    <div class="modal-header">
      <h3 id="modalOrderTitle">Update Status Pesanan</h3>
      <button type="button" class="modal-close" aria-label="Tutup dialog" onclick="closeStatusModal()">
        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
      </button>
    </div>
    <form method="POST" action="orders.php">
      <?= App\Core\Csrf::field() ?>
      <input type="hidden" name="action" value="update_status">
      <input type="hidden" name="order_id" id="m_order_id">
      <input type="hidden" name="back" value="<?= Response::e($listBackUrl) ?>">

      <div class="modal-body">
        <div class="modal-field">
          <label for="m_status_select">Pilih Status Baru</label>
          <select name="status" id="m_status_select" class="form-input-sm">
            <option value="">Pilih status baru</option>
          </select>
        </div>

        <div class="modal-field">
          <label for="statusChangeNotes">Catatan Perubahan Timeline</label>
          <textarea id="statusChangeNotes" name="notes" class="form-input-sm" placeholder="Catatan progres atau alasan perubahan status"></textarea>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-white btn-sm" onclick="closeStatusModal()">Batal</button>
        <button type="submit" class="btn btn-primary btn-sm">
          <i class="fa-solid fa-save"></i> Simpan Status
        </button>
      </div>
    </form>
  </div>
</div>

<script>
  function openStatusModal(id, number, transitions) {
    document.getElementById('m_order_id').value = id;
    document.getElementById('modalOrderTitle').textContent = 'Update Status ' + number;
    const select = document.getElementById('m_status_select');
    select.replaceChildren(...transitions.split('|').filter(Boolean).map((status) => {
      const option = document.createElement('option');
      option.value = status;
      option.textContent = status;
      return option;
    }));
    select.value = select.options[0]?.value || '';
    document.getElementById('statusModal').classList.add('open');
    document.getElementById('statusModal').setAttribute('aria-hidden', 'false');
    document.getElementById('m_status_select').focus();
  }

  function closeStatusModal() {
    const modal = document.getElementById('statusModal');
    modal.classList.remove('open');
    modal.setAttribute('aria-hidden', 'true');
  }

  window.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') closeStatusModal();
  });
</script>
<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
