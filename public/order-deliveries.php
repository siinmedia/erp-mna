<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Database;
use App\Core\Gate;
use App\Core\Response;

Auth::requireAuth();
Gate::authorizeAny(['orders.view', 'shipping.view']);

$db = Database::getInstance();
$search = trim((string) ($_GET['search'] ?? ''));
$filter = (string) ($_GET['filter'] ?? 'in_transit');
if (!in_array($filter, ['in_transit', 'delivered', 'all'], true)) {
    $filter = 'in_transit';
}
$requestedPage = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 25;

$joins = ' FROM orders o
           LEFT JOIN shippings s ON s.order_id = o.id AND s.deleted_at IS NULL
           LEFT JOIN leads l ON l.id = o.lead_id
           LEFT JOIN brands b ON b.id = o.brand_id
           LEFT JOIN vendors v ON v.id = o.vendor_id
           LEFT JOIN package_order_details pod ON pod.order_id = o.id
           LEFT JOIN packages p ON p.id = o.package_id
           LEFT JOIN container_sizes cs ON cs.id = o.container_size_id';

$counts = $db->fetch(
    "SELECT COUNT(DISTINCT CASE WHEN s.status = 'Shipped' OR o.status IN ('Dalam Perjalanan', 'Shipped') THEN o.id END) AS in_transit,
            COUNT(DISTINCT CASE WHEN s.status = 'Delivered' OR o.status IN ('Sampai', 'Complete', 'Completed') THEN o.id END) AS delivered
     " . $joins . " WHERE o.deleted_at IS NULL"
) ?? ['in_transit' => 0, 'delivered' => 0];

$params = [];
$where = ['o.deleted_at IS NULL'];
if ($filter === 'in_transit') {
    $where[] = "(s.status = 'Shipped' OR o.status IN ('Dalam Perjalanan', 'Shipped'))";
} elseif ($filter === 'delivered') {
    $where[] = "(s.status = 'Delivered' OR o.status IN ('Sampai', 'Complete', 'Completed'))";
} else {
    $where[] = "(s.status IN ('Shipped', 'Delivered') OR o.status IN ('Dalam Perjalanan', 'Shipped', 'Sampai', 'Complete', 'Completed'))";
}

if ($search !== '') {
    $where[] = '(s.invoice_number LIKE :q1 OR o.order_number LIKE :q2 OR COALESCE(s.recipient_name, l.name) LIKE :q3 OR COALESCE(s.destination_address, l.address) LIKE :q4 OR s.courier_name LIKE :q5 OR b.name LIKE :q6 OR v.name LIKE :q7 OR pod.package_name_override LIKE :q8 OR l.package_name LIKE :q9)';
    $like = '%' . $search . '%';
    for ($i = 1; $i <= 9; $i++) {
        $params['q' . $i] = $like;
    }
}

$whereSql = implode(' AND ', $where);
$total = (int) $db->fetchColumn('SELECT COUNT(DISTINCT o.id)' . $joins . ' WHERE ' . $whereSql, $params);
$totalPages = max(1, (int) ceil($total / $perPage));
$page = min($requestedPage, $totalPages);
$offset = ($page - 1) * $perPage;

$sql = "SELECT s.id AS shipping_id, s.invoice_number, s.status AS shipping_status, s.shipped_at, s.delivered_at,
               s.courier_name, COALESCE(s.recipient_name, l.name) AS recipient_name,
               COALESCE(s.destination_address, l.address) AS destination_address,
               o.order_number, o.fulfillment_type, o.status AS order_status, o.delivery_date, o.package_date,
               o.package_source, COALESCE(o.custom_size, cs.name, p.custom_size) AS unit_size,
               b.name AS brand_name, v.name AS vendor_name,
               COALESCE(NULLIF(pod.package_name_override, ''), l.package_name, p.variant_name) AS package_name" . $joins . "
        WHERE " . $whereSql . "
        ORDER BY COALESCE(s.shipped_at, s.created_at, o.updated_at, o.created_at) DESC, o.id DESC
        LIMIT :limit OFFSET :offset";

$stmt = $db->pdo()->prepare($sql);
foreach ($params as $key => $value) {
    $stmt->bindValue(':' . $key, $value);
}
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$shipments = $stmt->fetchAll();

$currentBackUrl = '/order-deliveries.php?' . http_build_query([
    'filter' => $filter,
    'search' => $search,
    'page'   => $page,
]);

$pageTitle = 'Status Pengiriman';
$activeMenu = 'order_deliveries';
$pageClass = 'order-deliveries-page';
ob_start();
?>
<style>
  .order-deliveries-page {
    width: 100%;
  }

  .order-deliveries-page .page-header {
    padding-bottom: 16px;
    margin-bottom: 0;
  }

  .order-deliveries-page .delivery-summary {
    display: flex;
    align-items: stretch;
    gap: 28px;
    border-bottom: 1px solid var(--border-color, #e2e8f0);
    margin-bottom: 4px;
    flex-wrap: wrap;
  }

  .order-deliveries-page .delivery-summary a {
    display: inline-flex;
    align-items: baseline;
    gap: 10px;
    padding: 12px 2px;
    border: 0;
    border-bottom: 2px solid transparent;
    margin-bottom: -1px;
    background: transparent;
    color: var(--text-muted, #64748b);
    text-decoration: none;
    transition: color 0.15s ease, border-color 0.15s ease;
  }

  .order-deliveries-page .delivery-summary a:hover {
    color: #0f172a;
  }

  .order-deliveries-page .delivery-summary a[aria-current="page"] {
    color: var(--primary, #2563eb);
    border-bottom-color: var(--primary, #2563eb);
  }

  .order-deliveries-page .delivery-summary strong {
    font-size: 20px;
    font-weight: 800;
    line-height: 1;
    color: #0f172a;
  }

  .order-deliveries-page .delivery-summary a[aria-current="page"] strong {
    color: var(--primary, #2563eb);
  }

  .order-deliveries-page .delivery-summary span {
    font-size: 13px;
    font-weight: 600;
  }

  .order-deliveries-page .deliveries-clean-section {
    width: 100%;
    background: transparent;
    border: 0;
    box-shadow: none;
    padding: 0;
  }

  .order-deliveries-page .filter-bar {
    padding: 14px 0;
    border-bottom: 1px solid var(--border-color, #e2e8f0);
    margin-bottom: 4px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    background: transparent;
  }

  .order-deliveries-page .filter-form {
    display: flex;
    gap: 8px;
    align-items: center;
    flex: 1;
    flex-wrap: wrap;
  }

  .order-deliveries-page .filter-search-input {
    min-width: 240px;
    max-width: 380px;
    width: 100%;
  }

  .order-deliveries-page .filter-total {
    font-size: 12px;
    color: var(--text-muted, #64748b);
    white-space: nowrap;
  }

  .order-deliveries-page .table-responsive {
    width: 100%;
    background: transparent;
    border: 0;
    border-radius: 0;
    box-shadow: none;
    padding: 0;
    overflow-x: auto;
  }

  .order-deliveries-page .table-compact {
    width: 100%;
    background: transparent;
  }

  .order-deliveries-page .table-compact thead th {
    background: transparent;
    border-bottom: 2px solid #e2e8f0;
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--text-muted, #64748b);
    white-space: nowrap;
  }

  .order-deliveries-page .stock-cell-secondary {
    display: block;
    font-size: 11px;
    color: var(--text-muted, #64748b);
    margin-top: 2px;
    font-weight: 400;
  }

  .order-deliveries-page .delivery-destination {
    min-width: 220px;
    max-width: 360px;
    white-space: normal;
  }

  .order-deliveries-page .delivery-status-badge {
    display: inline-block;
    padding: 3px 9px;
    border-radius: 999px;
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
  }

  .order-deliveries-page .delivery-status-badge.is-transit {
    background: rgba(37, 99, 235, 0.1);
    color: #1d4ed8;
  }

  .order-deliveries-page .delivery-status-badge.is-delivered {
    background: rgba(16, 185, 129, 0.12);
    color: #047857;
  }

  .order-deliveries-page .orders-pagination {
    margin-top: 16px;
    padding-top: 14px;
    border-top: 1px solid var(--border-color, #e2e8f0);
  }

  @media (max-width: 700px) {
    .order-deliveries-page .delivery-summary {
      gap: 18px;
    }

    .order-deliveries-page .filter-search-input {
      min-width: 0;
      max-width: none;
    }
  }
</style>

<div class="page-header">
  <div class="page-title">
    <h1>Status Pengiriman</h1>
    <p>Pantau booth dan paket yang sedang dalam perjalanan atau sudah sampai.</p>
  </div>
</div>

<nav class="delivery-summary" aria-label="Filter status pengiriman">
  <a
    href="<?= Response::e('/order-deliveries.php?' . http_build_query(array_filter(['filter' => 'in_transit', 'search' => $search]))) ?>"
    <?= $filter === 'in_transit' ? 'aria-current="page"' : '' ?>
  >
    <strong><?= number_format((int) ($counts['in_transit'] ?? 0), 0, ',', '.') ?></strong>
    <span>Dalam perjalanan</span>
  </a>
  <a
    href="<?= Response::e('/order-deliveries.php?' . http_build_query(array_filter(['filter' => 'delivered', 'search' => $search]))) ?>"
    <?= $filter === 'delivered' ? 'aria-current="page"' : '' ?>
  >
    <strong><?= number_format((int) ($counts['delivered'] ?? 0), 0, ',', '.') ?></strong>
    <span>Sudah sampai</span>
  </a>
</nav>

<section class="deliveries-clean-section">
  <div class="filter-bar">
    <form method="get" action="order-deliveries.php" class="filter-form">
      <input type="hidden" name="filter" value="<?= Response::e($filter) ?>">
      <input
        type="search"
        name="search"
        class="form-input-sm filter-search-input"
        value="<?= Response::e($search) ?>"
        placeholder="Cari nomor order, mitra, vendor, paket..."
        aria-label="Cari pengiriman"
      >
      <button type="submit" class="btn btn-white btn-sm">
        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Cari
      </button>
      <?php if ($search !== ''): ?>
        <a class="btn btn-white btn-sm" href="<?= Response::e('/order-deliveries.php?' . http_build_query(['filter' => $filter])) ?>">Reset</a>
      <?php endif; ?>
    </form>
    <span class="filter-total">Total: <strong><?= number_format($total, 0, ',', '.') ?></strong> pengiriman</span>
  </div>

  <div class="table-responsive">
    <table class="table-compact">
      <thead>
        <tr>
          <th>Order / Faktur</th>
          <th>Jenis</th>
          <th>Brand & Paket</th>
          <th>Vendor / Ukuran</th>
          <th>Penerima & Tujuan</th>
          <th>Kurir</th>
          <th>Jadwal</th>
          <th>Berangkat</th>
          <th>Status</th>
          <th>Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($shipments as $shipment): ?>
          <?php
            $detailUrl = '/order-detail.php?' . http_build_query([
                'order' => $shipment['order_number'],
                'back'  => $currentBackUrl,
            ]);
            $isTransit = ($shipment['shipping_status'] ?? '') === 'Shipped'
                || in_array($shipment['order_status'], ['Dalam Perjalanan', 'Shipped'], true);
          ?>
          <tr>
            <td>
              <a href="<?= Response::e($detailUrl) ?>">
                <strong><?= Response::e($shipment['order_number']) ?></strong>
              </a>
              <small class="stock-cell-secondary"><?= Response::e($shipment['invoice_number'] ?? 'Belum ada faktur') ?></small>
            </td>
            <td><?= Response::e($shipment['fulfillment_type'] ?? 'Kontainer') ?></td>
            <td>
              <strong><?= Response::e($shipment['brand_name'] ?? '-') ?></strong>
              <small class="stock-cell-secondary"><?= Response::e($shipment['package_name'] ?? '-') ?></small>
            </td>
            <td>
              <?= Response::e($shipment['vendor_name'] ?? '-') ?>
              <small class="stock-cell-secondary"><?= Response::e($shipment['unit_size'] ?? '-') ?></small>
            </td>
            <td class="delivery-destination">
              <strong><?= Response::e($shipment['recipient_name']) ?></strong>
              <small class="stock-cell-secondary"><?= nl2br(Response::e($shipment['destination_address'])) ?></small>
            </td>
            <td><?= Response::e(App\Helpers\nama_ekspedisi((string) ($shipment['courier_name'] ?? ''))) ?></td>
            <td><?= App\Helpers\tgl_indo($shipment['delivery_date'] ?? null) ?></td>
            <td><?= App\Helpers\tgl_indo($shipment['shipped_at'] ?? null, true, true) ?></td>
            <td>
              <span class="delivery-status-badge <?= $isTransit ? 'is-transit' : 'is-delivered' ?>">
                <?= $isTransit ? 'Dalam perjalanan' : 'Sudah sampai' ?>
              </span>
              <?php if (!empty($shipment['delivered_at'])): ?>
                <small class="stock-cell-secondary"><?= App\Helpers\tgl_indo($shipment['delivered_at'], true, true) ?></small>
              <?php endif; ?>
            </td>
            <td>
              <a href="<?= Response::e($detailUrl) ?>" class="btn btn-white btn-sm">Detail</a>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if ($shipments === []): ?>
          <tr>
            <td colspan="10" class="package-empty-state">Belum ada pengiriman pada filter ini.</td>
          </tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<?php if ($totalPages > 1): ?>
  <nav aria-label="Halaman pengiriman" class="orders-pagination">
    <?php for ($pageNumber = 1; $pageNumber <= $totalPages; $pageNumber++): ?>
      <a
        class="<?= $pageNumber === $page ? 'is-current' : '' ?>"
        href="<?= Response::e('/order-deliveries.php?' . http_build_query(array_filter(['filter' => $filter, 'search' => $search, 'page' => $pageNumber > 1 ? $pageNumber : null]))) ?>"
        <?= $pageNumber === $page ? 'aria-current="page"' : '' ?>
      ><?= $pageNumber ?></a>
    <?php endfor; ?>
  </nav>
<?php endif; ?>
<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
