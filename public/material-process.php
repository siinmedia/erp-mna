<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Gate;
use App\Core\Response;
use App\Services\MaterialTransactionService;

Auth::requireAuth();
Gate::authorize('material_transactions.view');

$filters = [
    'search' => trim((string) ($_GET['search'] ?? '')),
    'process_status' => trim((string) ($_GET['process_status'] ?? '')),
    'handler_id' => trim((string) ($_GET['handler_id'] ?? '')),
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
$handlers = MaterialTransactionService::getLogisticsHandlers();
$validHandlerIds = array_map(static fn (array $handler): string => (string) $handler['id'], $handlers);
if ($filters['handler_id'] !== '' && !in_array($filters['handler_id'], $validHandlerIds, true)) {
    $filters['handler_id'] = '';
}
$totalRows = MaterialTransactionService::countShipments($filters);
$perPage = 50;
$pageCount = max(1, (int) ceil($totalRows / $perPage));
$page = min($pageCount, max(1, (int) ($_GET['page'] ?? 1)));
$offset = ($page - 1) * $perPage;
$rows = MaterialTransactionService::getShipmentRows($filters, $perPage, $offset);
$firstRow = $totalRows > 0 ? $offset + 1 : 0;
$lastRow = min($offset + $perPage, $totalRows);
$pageUrl = static fn (int $target): string => '/material-process.php?' . http_build_query(array_filter(
    $filters + ['page' => $target],
    static fn ($value): bool => $value !== ''
));
$pageNumbers = range(max(1, $page - 2), min($pageCount, $page + 2));

$pageTitle = 'Transaksi Dalam Proses';
$activeMenu = 'material_process';
$pageClass = 'material-process-page';

ob_start();
?>
<style>
  body.material-process-page .app-content { max-width: none; }
  .material-process-page .mp-screen { display: grid; gap: 16px; }
  .material-process-page .mp-heading { margin: 0; }
  .material-process-page .mp-heading p { max-width: 780px; }
  .material-process-page .mp-panel-head { display: flex; align-items: flex-end; justify-content: space-between; gap: 12px; padding: 14px 16px; border-bottom: 1px solid var(--border); }
  .material-process-page .mp-panel-head h2 { margin: 0; color: var(--text); font-size: 14px; }
  .material-process-page .mp-panel-head p { margin: 4px 0 0; color: var(--text-muted); font-size: 11px; }
  .material-process-page .mp-count { color: var(--text-muted); font-size: 11px; white-space: nowrap; }
  .material-process-page .mp-filter { display: grid; grid-template-columns: minmax(190px, 1.4fr) repeat(4, minmax(130px, 1fr)) auto auto; gap: 9px; align-items: end; padding: 14px 16px; }
  .material-process-page .mp-field { display: grid; gap: 5px; min-width: 0; }
  .material-process-page .mp-field label { color: var(--text-secondary); font-size: 10.5px; font-weight: 650; }
  .material-process-page .mp-field .form-input-sm { width: 100%; min-height: 38px; }
  .material-process-page .mp-table { min-width: 1160px; }
  .material-process-page .mp-primary { display: block; color: var(--text); font-weight: 700; }
  .material-process-page .mp-clickable-row { cursor: pointer; }
  .material-process-page .mp-clickable-row:hover { background: #f7f9fb; }
  .material-process-page .mp-clickable-row:focus-visible { outline: 2px solid #315f89; outline-offset: -2px; }
  .material-process-page .mp-secondary { display: block; margin-top: 3px; color: var(--text-muted); font-size: 10.5px; }
  .material-process-page .mp-status { display: inline-flex; align-items: center; padding: 4px 7px; border: 1px solid #d4dfeb; border-radius: 4px; background: #f5f8fb; color: #294766; font-size: 10.5px; font-weight: 700; white-space: nowrap; }
  .material-process-page .mp-api-status { color: #17623d; border-color: #b9dfc9; background: #f0f9f3; }
  .material-process-page .mp-empty { padding: 28px 16px !important; color: var(--text-muted); text-align: center; }
  .material-process-page .mp-pagination { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 16px; border-top: 1px solid var(--border); }
  .material-process-page .mp-pages { display: flex; align-items: center; justify-content: flex-end; gap: 5px; flex-wrap: wrap; }
  .material-process-page .mp-pages .is-current { pointer-events: none; }
  @media (max-width: 1050px) { .material-process-page .mp-filter { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
  @media (max-width: 680px) {
    .material-process-page .mp-panel-head { align-items: stretch; flex-direction: column; }
    .material-process-page .mp-filter { grid-template-columns: repeat(2, minmax(0, 1fr)); padding: 12px; }
    .material-process-page .mp-field--search { grid-column: 1 / -1; }
    .material-process-page .mp-filter .btn { min-height: 42px; }
    .material-process-page .mp-pagination { align-items: stretch; flex-direction: column; padding: 12px; }
    .material-process-page .mp-pages { justify-content: flex-start; }
    .material-process-page .mp-pages .btn { min-height: 40px; }
  }
</style>
<div class="mp-screen">
  <div class="page-header">
    <div class="page-title mp-heading">
      <h1>Transaksi Dalam Proses</h1>
      <p>Daftar transaksi yang sudah dimasukkan Leader Logistik ke proses bahan baku. Buka detail untuk memperbarui tahap, PIC, dan pengecekan barang.</p>
    </div>
  </div>

  <section class="panel">
    <div class="mp-panel-head">
      <div><h2>Daftar penanganan Leader Logistik</h2><p>Data dibaca langsung dari database ERP. Status pengiriman berasal dari sinkronisasi API.</p></div>
      <span class="mp-count"><strong><?= number_format($totalRows, 0, ',', '.') ?></strong> transaksi</span>
    </div>
    <form method="GET" action="/material-process.php" class="mp-filter" role="search">
      <div class="mp-field mp-field--search"><label for="processSearch">Cari transaksi</label><input id="processSearch" type="search" name="search" class="form-input-sm" value="<?= Response::e($filters['search']) ?>" placeholder="ID, pembeli, produk, atau resi"></div>
      <div class="mp-field"><label for="processStatus">Tahap proses</label><select id="processStatus" name="process_status" class="form-input-sm"><option value="">Semua tahap</option><?php foreach ($processStatuses as $status): ?><option value="<?= Response::e($status) ?>" <?= $filters['process_status'] === $status ? 'selected' : '' ?>><?= Response::e($status) ?></option><?php endforeach; ?></select></div>
      <div class="mp-field"><label for="processHandler">PIC logistik</label><select id="processHandler" name="handler_id" class="form-input-sm"><option value="">Semua PIC</option><?php foreach ($handlers as $handler): ?><option value="<?= (int) $handler['id'] ?>" <?= $filters['handler_id'] === (string) $handler['id'] ? 'selected' : '' ?>><?= Response::e($handler['name']) ?></option><?php endforeach; ?></select></div>
      <div class="mp-field"><label for="processDateFrom">Order dari</label><input id="processDateFrom" type="date" name="date_from" class="form-input-sm" value="<?= Response::e($filters['date_from']) ?>"></div>
      <div class="mp-field"><label for="processDateTo">Sampai</label><input id="processDateTo" type="date" name="date_to" class="form-input-sm" value="<?= Response::e($filters['date_to']) ?>"></div>
      <button type="submit" class="btn btn-primary"><i class="fa-solid fa-filter" aria-hidden="true"></i> Filter</button>
      <a href="/material-process.php" class="btn btn-white">Reset</a>
    </form>
    <div class="table-responsive">
      <table class="table-compact mp-table">
        <thead><tr><th>ID / Tanggal</th><th>Pembeli / Produk</th><th>Tahap Proses</th><th>PIC Logistik</th><th>Pengecekan</th><th>Status Kirim API</th><th>Diperbarui oleh</th><th>Detail</th></tr></thead>
        <tbody>
          <?php foreach ($rows as $row): ?>
            <tr class="mp-clickable-row" data-row-href="/material-transactions.php?detail=<?= (int) $row['id'] ?>" tabindex="0" role="link" aria-label="Buka detail transaksi #<?= Response::e($row['external_transaction_id']) ?>" title="Klik untuk membuka detail transaksi">
              <td><span class="mp-primary">#<?= Response::e($row['external_transaction_id']) ?></span><span class="mp-secondary"><?= App\Helpers\tgl_indo($row['order_date']) ?></span></td>
              <td><span class="mp-primary"><?= Response::e($row['buyer_name'] ?? '-') ?></span><span class="mp-secondary"><?= Response::e($row['product_name'] ?? '-') ?></span></td>
              <td><span class="mp-status"><?= Response::e($row['process_status']) ?></span></td>
              <td><?= Response::e($row['logistics_handler_name'] ?? 'Belum ditentukan') ?></td>
              <td><?= Response::e($row['goods_check_status']) ?><?php if (!empty($row['goods_check_note'])): ?><span class="mp-secondary"><?= Response::e($row['goods_check_note']) ?></span><?php endif; ?></td>
              <td><span class="mp-status mp-api-status"><?= Response::e($row['external_shipping_status'] ?? 'Belum ada status') ?></span></td>
              <td><span class="mp-primary"><?= Response::e($row['updated_by_name'] ?? $row['added_by_name'] ?? 'Belum diperbarui') ?></span><span class="mp-secondary"><?= App\Helpers\tgl_indo($row['updated_at'] ?? $row['created_at'], true, true) ?></span></td>
              <td><span class="mp-status">Buka detail</span></td>
            </tr>
          <?php endforeach; ?>
          <?php if ($rows === []): ?><tr><td colspan="8" class="mp-empty">Belum ada transaksi yang sesuai dengan filter.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
    <?php if ($totalRows > 0): ?>
      <nav class="mp-pagination" aria-label="Navigasi transaksi dalam proses">
        <span class="mp-count">Menampilkan <?= number_format($firstRow, 0, ',', '.') ?>–<?= number_format($lastRow, 0, ',', '.') ?> dari <?= number_format($totalRows, 0, ',', '.') ?> transaksi</span>
        <div class="mp-pages">
          <?php if ($page > 1): ?><a class="btn btn-white btn-sm" href="<?= Response::e($pageUrl($page - 1)) ?>">Sebelumnya</a><?php endif; ?>
          <?php foreach ($pageNumbers as $pageNumber): ?><a class="btn <?= $pageNumber === $page ? 'btn-primary is-current' : 'btn-white' ?> btn-sm" href="<?= Response::e($pageUrl($pageNumber)) ?>" <?= $pageNumber === $page ? 'aria-current="page"' : '' ?>><?= $pageNumber ?></a><?php endforeach; ?>
          <?php if ($page < $pageCount): ?><a class="btn btn-white btn-sm" href="<?= Response::e($pageUrl($page + 1)) ?>">Berikutnya</a><?php endif; ?>
        </div>
      </nav>
    <?php endif; ?>
  </section>
</div>
<script>
  document.querySelectorAll('.mp-clickable-row[data-row-href]').forEach((row) => {
    const openDetail = () => window.location.assign(row.dataset.rowHref);
    row.addEventListener('click', openDetail);
    row.addEventListener('keydown', (event) => {
      if (event.target === row && (event.key === 'Enter' || event.key === ' ')) {
        event.preventDefault();
        openDetail();
      }
    });
  });
</script>
<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
