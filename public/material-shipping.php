<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Gate;
use App\Core\Response;
use App\Core\Session;
use App\Services\MaterialTransactionService;

Auth::requireAuth();
Gate::authorize('material_transactions.view');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Gate::authorize('material_transactions.manage');
    App\Core\Csrf::verifyOrFail();
    if (($_POST['action'] ?? '') === 'sync_api') {
        $syncResult = MaterialTransactionService::getPageData(true);
        $syncOk = $syncResult['ok'] && empty($syncResult['warning']);
        Session::flash($syncOk ? 'success' : 'danger', $syncOk
            ? 'Status pengiriman berhasil disinkronkan dari API.'
            : ($syncResult['warning'] ?? $syncResult['message']));
        $query = $_GET;
        Response::redirect('/material-shipping.php' . ($query !== [] ? '?' . http_build_query($query) : ''));
    }
    Response::abort(400, 'Aksi tidak dikenal.');
}

$filters = [
    'search' => trim((string) ($_GET['search'] ?? '')),
    'process_status' => trim((string) ($_GET['process_status'] ?? '')),
    'shipping_status' => trim((string) ($_GET['shipping_status'] ?? '')),
    'date_from' => trim((string) ($_GET['date_from'] ?? '')),
    'date_to' => trim((string) ($_GET['date_to'] ?? '')),
];
$processStatuses = MaterialTransactionService::processStatuses();
if (!in_array($filters['process_status'], $processStatuses, true)) {
    $filters['process_status'] = '';
}
foreach (['date_from', 'date_to'] as $key) {
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $filters[$key]);
    if ($filters[$key] !== '' && ($date === false || $date->format('Y-m-d') !== $filters[$key])) {
        $filters[$key] = '';
    }
}
$shippingStatuses = MaterialTransactionService::getShipmentStatuses();
if ($filters['shipping_status'] !== '' && !in_array($filters['shipping_status'], $shippingStatuses, true)) {
    $filters['shipping_status'] = '';
}
$totalRows = MaterialTransactionService::countShipments($filters);
$perPage = 50;
$pageCount = max(1, (int) ceil($totalRows / $perPage));
$page = min($pageCount, max(1, (int) ($_GET['page'] ?? 1)));
$offset = ($page - 1) * $perPage;
$rows = MaterialTransactionService::getShipmentRows($filters, $perPage, $offset);
$lastSyncAt = MaterialTransactionService::getSourceCacheTimestamp();
$firstRow = $totalRows > 0 ? $offset + 1 : 0;
$lastRow = min($offset + $perPage, $totalRows);
$pageUrl = static fn (int $target): string => '/material-shipping.php?' . http_build_query(array_filter(
    $filters + ['page' => $target],
    static fn ($value): bool => $value !== ''
));
$pageNumbers = range(max(1, $page - 2), min($pageCount, $page + 2));

$pageTitle = 'Pengiriman Bahan Baku';
$activeMenu = 'material_shipping';
$pageClass = 'material-shipping-page';

ob_start();
?>
<style>
  body.material-shipping-page .app-content { max-width: none; }
  .material-shipping-page .ms-screen { display: grid; gap: 16px; }
  .material-shipping-page .ms-heading { margin: 0; }
  .material-shipping-page .ms-heading p { max-width: 780px; }
  .material-shipping-page .ms-alert { padding: 11px 14px; border-left: 3px solid #c27818; background: #fff7e8; color: #74501c; font-size: 12px; line-height: 1.5; }
  .material-shipping-page .ms-alert p { margin: 0; }
  .material-shipping-page .ms-panel-head { display: flex; align-items: flex-end; justify-content: space-between; gap: 12px; padding: 14px 16px; border-bottom: 1px solid var(--border); }
  .material-shipping-page .ms-panel-head h2 { margin: 0; color: var(--text); font-size: 14px; }
  .material-shipping-page .ms-panel-head p { margin: 4px 0 0; color: var(--text-muted); font-size: 11px; }
  .material-shipping-page .ms-count { color: var(--text-muted); font-size: 11px; white-space: nowrap; }
  .material-shipping-page .ms-count strong { color: var(--text); }
  .material-shipping-page .ms-filter { display: grid; grid-template-columns: minmax(190px, 1.5fr) repeat(4, minmax(130px, 1fr)) auto auto; gap: 9px; align-items: end; padding: 14px 16px; }
  .material-shipping-page .ms-filter-field { display: grid; gap: 5px; min-width: 0; }
  .material-shipping-page .ms-filter-field label { color: var(--text-secondary); font-size: 10.5px; font-weight: 650; }
  .material-shipping-page .ms-filter-field .form-input-sm { width: 100%; min-height: 38px; }
  .material-shipping-page .ms-table { min-width: 1260px; }
  .material-shipping-page .ms-primary { display: block; color: var(--text); font-weight: 700; }
  .material-shipping-page .ms-secondary { display: block; margin-top: 3px; color: var(--text-muted); font-size: 10.5px; }
  .material-shipping-page .ms-status { display: inline-flex; align-items: center; padding: 4px 7px; border: 1px solid #d4dfeb; border-radius: 4px; background: #f5f8fb; color: #294766; font-size: 10.5px; font-weight: 700; white-space: nowrap; }
  .material-shipping-page .ms-api-status { color: #17623d; border-color: #b9dfc9; background: #f0f9f3; }
  .material-shipping-page .ms-empty { padding: 28px 16px !important; color: var(--text-muted); text-align: center; }
  .material-shipping-page .ms-pagination { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 16px; border-top: 1px solid var(--border); }
  .material-shipping-page .ms-pages { display: flex; align-items: center; justify-content: flex-end; gap: 5px; flex-wrap: wrap; }
  .material-shipping-page .ms-pages .is-current { pointer-events: none; }
  @media (max-width: 1120px) { .material-shipping-page .ms-filter { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
  @media (max-width: 680px) {
    .material-shipping-page .ms-panel-head { align-items: stretch; flex-direction: column; }
    .material-shipping-page .ms-filter { grid-template-columns: repeat(2, minmax(0, 1fr)); padding: 12px; }
    .material-shipping-page .ms-filter-field--search { grid-column: 1 / -1; }
    .material-shipping-page .ms-filter .btn { min-height: 42px; }
    .material-shipping-page .ms-pagination { align-items: stretch; flex-direction: column; padding: 12px; }
    .material-shipping-page .ms-pages { justify-content: flex-start; }
    .material-shipping-page .ms-pages .btn { min-height: 40px; }
  }
</style>
<div class="ms-screen">
  <div class="page-header">
    <div class="page-title ms-heading">
      <h1>Pengiriman Bahan Baku</h1>
      <p>Daftar proses Leader Logistik tersimpan di ERP. Status pengiriman diambil dari API saat sinkronisasi.</p>
    </div>
  </div>

  <section class="panel">
    <div class="ms-panel-head">
      <div><h2>Daftar proses bahan baku</h2><p>Status pengiriman bersumber dari API; tahap persiapan dicatat oleh Leader Logistik.</p><span class="ms-count">Sinkron terakhir: <?= App\Helpers\tgl_indo($lastSyncAt, true, true) ?></span></div>
      <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
        <span class="ms-count"><strong><?= number_format($totalRows, 0, ',', '.') ?></strong> transaksi</span>
        <?php if (Gate::allows('material_transactions.manage')): ?>
          <form method="POST" action="/material-shipping.php<?= $_GET !== [] ? '?' . Response::e(http_build_query($_GET)) : '' ?>">
            <?= App\Core\Csrf::field() ?>
            <input type="hidden" name="action" value="sync_api">
            <button type="submit" class="btn btn-white btn-sm"><i class="fa-solid fa-rotate" aria-hidden="true"></i> Perbarui status API</button>
          </form>
        <?php endif; ?>
      </div>
    </div>

    <form method="GET" action="/material-shipping.php" class="ms-filter" role="search">
      <div class="ms-filter-field ms-filter-field--search">
        <label for="shipmentSearch">Cari transaksi</label>
        <input id="shipmentSearch" type="search" name="search" class="form-input-sm" value="<?= Response::e($filters['search']) ?>" placeholder="ID, pembeli, produk, atau resi">
      </div>
      <div class="ms-filter-field">
        <label for="processStatusFilter">Tahap proses</label>
        <select id="processStatusFilter" name="process_status" class="form-input-sm">
          <option value="">Semua tahap</option>
          <?php foreach ($processStatuses as $status): ?><option value="<?= Response::e($status) ?>" <?= $filters['process_status'] === $status ? 'selected' : '' ?>><?= Response::e($status) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="ms-filter-field">
        <label for="shippingStatusFilter">Status pengiriman API</label>
        <select id="shippingStatusFilter" name="shipping_status" class="form-input-sm">
          <option value="">Semua status kirim</option>
          <?php foreach ($shippingStatuses as $status): ?><option value="<?= Response::e($status) ?>" <?= $filters['shipping_status'] === $status ? 'selected' : '' ?>><?= Response::e($status) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="ms-filter-field">
        <label for="dateFromFilter">Tanggal order dari</label>
        <input id="dateFromFilter" type="date" name="date_from" class="form-input-sm" value="<?= Response::e($filters['date_from']) ?>">
      </div>
      <div class="ms-filter-field">
        <label for="dateToFilter">Sampai tanggal</label>
        <input id="dateToFilter" type="date" name="date_to" class="form-input-sm" value="<?= Response::e($filters['date_to']) ?>">
      </div>
      <button type="submit" class="btn btn-primary"><i class="fa-solid fa-filter" aria-hidden="true"></i> Filter</button>
      <a href="/material-shipping.php" class="btn btn-white">Reset</a>
    </form>

    <div class="table-responsive">
      <table class="table-compact ms-table">
        <thead><tr><th>ID / Tanggal</th><th>Pembeli / Produk</th><th>Qty</th><th>Tahap Proses</th><th>PIC Logistik</th><th>Status Kirim API</th><th>Ekspedisi / Resi</th><th>Petugas / Pembaruan</th><th>Aksi</th></tr></thead>
        <tbody>
          <?php foreach ($rows as $row): ?>
            <tr>
              <td><span class="ms-primary">#<?= Response::e($row['external_transaction_id']) ?></span><span class="ms-secondary"><?= App\Helpers\tgl_indo($row['order_date']) ?></span></td>
              <td><span class="ms-primary"><?= Response::e($row['buyer_name'] ?? '-') ?></span><span class="ms-secondary"><?= Response::e($row['product_name'] ?? '-') ?> · Penerima: <?= Response::e($row['recipient_name'] ?? '-') ?></span></td>
              <td><?= Response::e($row['quantity']) ?></td>
              <td><span class="ms-status"><?= Response::e($row['process_status']) ?></span></td>
              <td><?= Response::e($row['logistics_handler_name'] ?? 'Belum ditentukan') ?></td>
              <td><span class="ms-status ms-api-status"><?= Response::e($row['external_shipping_status'] ?? 'Belum ada status') ?></span></td>
              <td><span class="ms-primary"><?= Response::e(App\Helpers\nama_ekspedisi((string) ($row['courier_name'] ?? ''))) ?></span><span class="ms-secondary"><?= Response::e($row['tracking_number'] ?? '-') ?></span></td>
              <td><span class="ms-primary"><?= Response::e($row['updated_by_name'] ?? $row['added_by_name'] ?? 'Belum diperbarui') ?></span><span class="ms-secondary"><?= App\Helpers\tgl_indo($row['updated_at'] ?? $row['created_at'], true, true) ?></span></td>
              <td><a href="/material-transactions.php?detail=<?= (int) $row['id'] ?>" class="btn btn-white btn-sm">Detail</a></td>
            </tr>
          <?php endforeach; ?>
          <?php if ($rows === []): ?><tr><td colspan="9" class="ms-empty">Tidak ada transaksi yang sesuai dengan filter.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>

    <?php if ($totalRows > 0): ?>
      <nav class="ms-pagination" aria-label="Navigasi halaman pengiriman bahan baku">
        <span class="ms-count">Menampilkan <?= number_format($firstRow, 0, ',', '.') ?>–<?= number_format($lastRow, 0, ',', '.') ?> dari <?= number_format($totalRows, 0, ',', '.') ?> transaksi</span>
        <div class="ms-pages">
          <?php if ($page > 1): ?><a class="btn btn-white btn-sm" href="<?= Response::e($pageUrl($page - 1)) ?>" aria-label="Halaman sebelumnya">Sebelumnya</a><?php endif; ?>
          <?php foreach ($pageNumbers as $pageNumber): ?><a class="btn <?= $pageNumber === $page ? 'btn-primary is-current' : 'btn-white' ?> btn-sm" href="<?= Response::e($pageUrl($pageNumber)) ?>" <?= $pageNumber === $page ? 'aria-current="page"' : '' ?>><?= $pageNumber ?></a><?php endforeach; ?>
          <?php if ($page < $pageCount): ?><a class="btn btn-white btn-sm" href="<?= Response::e($pageUrl($page + 1)) ?>" aria-label="Halaman berikutnya">Berikutnya</a><?php endif; ?>
        </div>
      </nav>
    <?php endif; ?>
  </section>
</div>
<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
