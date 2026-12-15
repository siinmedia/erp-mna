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
    'shipping_status' => trim((string) ($_GET['shipping_status'] ?? '')),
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
$shippingStatuses = MaterialTransactionService::getShipmentStatuses();
if ($filters['shipping_status'] !== '' && !in_array($filters['shipping_status'], $shippingStatuses, true)) {
    $filters['shipping_status'] = '';
}

$stats = MaterialTransactionService::getShipmentDashboardStats($filters);
$overduePending = MaterialTransactionService::getUnprocessedOverdueSummary(2);
$totalRows = MaterialTransactionService::countShipments($filters);
$perPage = 50;
$pageCount = max(1, (int) ceil($totalRows / $perPage));
$page = min($pageCount, max(1, (int) ($_GET['page'] ?? 1)));
$offset = ($page - 1) * $perPage;
$rows = MaterialTransactionService::getShipmentRows($filters, $perPage, $offset);
$firstRow = $totalRows > 0 ? $offset + 1 : 0;
$lastRow = min($offset + $perPage, $totalRows);
$lastSyncAt = MaterialTransactionService::getSourceCacheTimestamp();
$pageUrl = static fn (int $target): string => '/material-dashboard.php?' . http_build_query(array_filter(
    $filters + ['page' => $target],
    static fn ($value): bool => $value !== ''
));
$pageNumbers = range(max(1, $page - 2), min($pageCount, $page + 2));
$summary = $stats['summary'];

$pageTitle = 'Dashboard Bahan Baku';
$activeMenu = 'material_dashboard';
$pageClass = 'material-dashboard-page';

ob_start();
?>
<style>
  body.material-dashboard-page .app-content { max-width: none; }
  .material-dashboard-page .md-screen { display: grid; gap: 16px; }
  .material-dashboard-page .md-heading { margin: 0; }
  .material-dashboard-page .md-heading p { max-width: 820px; }
  .material-dashboard-page .md-heading h1 { margin-bottom: 5px; color: #172b43; letter-spacing: -.025em; }
  .material-dashboard-page .md-sync { display: inline-flex; margin-top: 5px; color: var(--text-muted); font-size: 11px; }
  .material-dashboard-page .md-kpis { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 10px; }
  .material-dashboard-page .md-kpi { min-width: 0; padding: 15px 16px; border: 1px solid #dfe6ed; border-top: 3px solid #526b84; box-shadow: 0 1px 2px rgb(16 35 55 / 4%); }
  .material-dashboard-page .md-kpi-label { color: #617286; font-size: 11px; font-weight: 600; }
  .material-dashboard-page .md-kpi-value { margin-top: 8px; color: #172b43; font-size: clamp(20px, 2.1vw, 27px); font-weight: 750; letter-spacing: -.025em; overflow-wrap: anywhere; }
  .material-dashboard-page .md-kpi-value--currency { font-size: clamp(16px, 1.8vw, 22px); }
  .material-dashboard-page .md-kpi--complete { border-top-color: #22845a; }
  .material-dashboard-page .md-kpi--attention { border-top-color: #c27818; }
  .material-dashboard-page .md-kpi--amount { border-top-color: #315f89; }
  .material-dashboard-page .md-overdue { display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 14px 16px; border: 1px solid #e7c58e; background: #fff8ec; color: #573a13; }
  .material-dashboard-page .md-overdue-copy { display: grid; gap: 3px; }
  .material-dashboard-page .md-overdue-copy strong { font-size: 13px; }
  .material-dashboard-page .md-overdue-copy span { color: #775a32; font-size: 11.5px; line-height: 1.45; }
  .material-dashboard-page .md-overdue-count { flex: none; color: #8b4f0d; font-size: 23px; font-weight: 750; }
  .material-dashboard-page .md-overdue-action { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
  .material-dashboard-page .md-panels { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.3fr); gap: 14px; align-items: start; }
  .material-dashboard-page .md-panel-head { padding: 14px 16px; border-bottom: 1px solid #e5eaf0; background: #fbfcfd; }
  .material-dashboard-page .md-panel-head h2 { margin: 0; color: var(--text); font-size: 14px; }
  .material-dashboard-page .md-panel-head p { margin: 4px 0 0; color: var(--text-muted); font-size: 11px; }
  .material-dashboard-page .md-filter { display: grid; grid-template-columns: minmax(180px, 1.4fr) repeat(5, minmax(125px, 1fr)) auto auto; gap: 9px; align-items: end; padding: 14px 16px; border-bottom: 1px solid #e5eaf0; background: #fbfcfd; }
  .material-dashboard-page .md-filter-field { display: grid; gap: 5px; min-width: 0; }
  .material-dashboard-page .md-filter-field label { color: var(--text-secondary); font-size: 10.5px; font-weight: 650; }
  .material-dashboard-page .md-filter-field .form-input-sm { width: 100%; min-height: 38px; }
  .material-dashboard-page .md-table { min-width: 760px; }
  .material-dashboard-page .md-full-table { min-width: 1450px; }
  .material-dashboard-page .md-primary { display: block; color: var(--text); font-weight: 700; }
  .material-dashboard-page .md-secondary { display: block; margin-top: 3px; color: var(--text-muted); font-size: 10.5px; }
  .material-dashboard-page .md-status { display: inline-flex; align-items: center; padding: 4px 7px; border: 1px solid #d4dfeb; border-radius: 4px; background: #f5f8fb; color: #294766; font-size: 10.5px; font-weight: 700; white-space: nowrap; }
  .material-dashboard-page .md-api-status { color: #17623d; border-color: #b9dfc9; background: #f0f9f3; }
  .material-dashboard-page .md-empty { padding: 24px 14px !important; color: var(--text-muted); text-align: center; }
  .material-dashboard-page .md-pagination { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 16px; border-top: 1px solid var(--border); }
  .material-dashboard-page .md-pages { display: flex; align-items: center; justify-content: flex-end; gap: 5px; flex-wrap: wrap; }
  .material-dashboard-page .md-pages .is-current { pointer-events: none; }
  .material-dashboard-page .md-table-wrap { overflow: auto; }
  .material-dashboard-page .md-table tbody tr:hover { background: #f7f9fb; }
  .material-dashboard-page .md-clickable-row { cursor: pointer; }
  .material-dashboard-page .md-clickable-row:focus-visible { outline: 2px solid #315f89; outline-offset: -2px; }
  @media (max-width: 1100px) {
    .material-dashboard-page .md-kpis { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .material-dashboard-page .md-filter { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .material-dashboard-page .md-panels { grid-template-columns: 1fr; }
  }
  @media (max-width: 680px) {
    .material-dashboard-page .md-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .material-dashboard-page .md-kpi { padding: 12px; }
    .material-dashboard-page .md-filter { grid-template-columns: repeat(2, minmax(0, 1fr)); padding: 12px; }
    .material-dashboard-page .md-filter-field--search { grid-column: 1 / -1; }
    .material-dashboard-page .md-filter .btn { min-height: 42px; }
    .material-dashboard-page .md-pagination { align-items: stretch; flex-direction: column; padding: 12px; }
    .material-dashboard-page .md-pages { justify-content: flex-start; }
    .material-dashboard-page .md-pages .btn { min-height: 40px; }
    .material-dashboard-page .md-overdue { align-items: flex-start; flex-direction: column; gap: 10px; }
  }
</style>
<div class="md-screen">
  <div class="page-header">
    <div class="page-title md-heading">
      <h1>Dashboard Bahan Baku</h1>
      <p>Ringkasan proses, pembagian penanganan PIC logistik, pengecekan barang, dan status pengiriman dari API.</p>
      <span class="md-sync">Data pengiriman terakhir disinkronkan: <?= App\Helpers\tgl_indo($lastSyncAt, true, true) ?></span>
    </div>
  </div>

  <?php if ((int) ($overduePending['total'] ?? 0) > 0): ?>
    <aside class="md-overdue" role="alert">
      <div class="md-overdue-copy"><strong>Ada transaksi belum diproses lebih dari 2 hari</strong><span>Transaksi lunas ini sudah tercatat di database tetapi belum dimasukkan ke proses Leader Logistik. Umur dihitung sejak pertama kali diterima ERP.</span></div>
      <div class="md-overdue-action"><span class="md-overdue-count"><?= number_format((int) $overduePending['total'], 0, ',', '.') ?></span><a href="/material-transactions.php?process_filter=not_processed" class="btn btn-white btn-sm">Buka transaksi belum diproses</a></div>
    </aside>
  <?php endif; ?>

  <section class="md-kpis" aria-label="Ringkasan transaksi bahan baku">
    <article class="panel md-kpi"><div class="md-kpi-label">Total transaksi diproses</div><div class="md-kpi-value"><?= number_format((int) $summary['total'], 0, ',', '.') ?></div></article>
    <article class="panel md-kpi md-kpi--complete"><div class="md-kpi-label">Complete</div><div class="md-kpi-value"><?= number_format((int) $summary['complete'], 0, ',', '.') ?></div></article>
    <article class="panel md-kpi"><div class="md-kpi-label">Belum Complete</div><div class="md-kpi-value"><?= number_format((int) $summary['not_complete'], 0, ',', '.') ?></div></article>
    <article class="panel md-kpi md-kpi--attention"><div class="md-kpi-label">Belum dicek / ada perubahan</div><div class="md-kpi-value"><?= number_format((int) $summary['unchecked'] + (int) $summary['needs_attention'], 0, ',', '.') ?></div></article>
    <article class="panel md-kpi md-kpi--amount"><div class="md-kpi-label">Total nominal transaksi</div><div class="md-kpi-value md-kpi-value--currency"><?= App\Helpers\rupiah($summary['nominal_total'] ?? 0) ?></div></article>
  </section>

  <section class="md-panels">
    <article class="panel">
      <div class="md-panel-head"><h2>Proses berdasarkan tahap</h2><p>Jumlah transaksi pada setiap tahap yang sesuai dengan filter aktif.</p></div>
      <div class="md-table-wrap">
        <table class="table-compact md-table">
          <thead><tr><th>Tahap proses</th><th>Jumlah transaksi</th></tr></thead>
          <tbody>
            <?php foreach ($stats['by_status'] as $statusRow): ?>
              <tr><td><span class="md-status"><?= Response::e($statusRow['process_status']) ?></span></td><td><?= number_format((int) $statusRow['total'], 0, ',', '.') ?></td></tr>
            <?php endforeach; ?>
            <?php if ($stats['by_status'] === []): ?><tr><td colspan="2" class="md-empty">Belum ada data transaksi untuk filter ini.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </article>

    <article class="panel">
      <div class="md-panel-head"><h2>Penanganan PIC logistik</h2><p>Jumlah transaksi yang saat ini ditugaskan kepada setiap PIC.</p></div>
      <div class="md-table-wrap">
        <table class="table-compact md-table">
          <thead><tr><th>Nama PIC</th><th>Transaksi ditangani</th><th>Nominal transaksi</th><th>Complete</th><th>Belum Complete</th><th>Aktivitas terakhir</th></tr></thead>
          <tbody>
            <?php foreach ($stats['by_handler'] as $handlerRow): ?>
              <tr>
                <td><span class="md-primary"><?= Response::e($handlerRow['handler_name']) ?></span></td>
                <td><?= number_format((int) $handlerRow['handled_count'], 0, ',', '.') ?></td>
                <td><?= App\Helpers\rupiah($handlerRow['nominal_handled'] ?? 0) ?></td>
                <td><?= number_format((int) $handlerRow['complete_count'], 0, ',', '.') ?></td>
                <td><?= number_format((int) $handlerRow['handled_count'] - (int) $handlerRow['complete_count'], 0, ',', '.') ?></td>
                <td><?= App\Helpers\tgl_indo($handlerRow['last_activity'], true, true) ?></td>
              </tr>
            <?php endforeach; ?>
            <?php if ($stats['by_handler'] === []): ?><tr><td colspan="6" class="md-empty">Belum ada transaksi yang ditugaskan kepada PIC.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </article>
  </section>

  <section class="panel">
    <div class="md-panel-head"><h2>Data transaksi lengkap</h2><p>Filter berdasarkan transaksi, tahap proses, PIC, status kirim API, dan tanggal order.</p></div>
    <form method="GET" action="/material-dashboard.php" class="md-filter" role="search">
      <div class="md-filter-field md-filter-field--search"><label for="materialSearch">Cari transaksi</label><input id="materialSearch" type="search" name="search" class="form-input-sm" value="<?= Response::e($filters['search']) ?>" placeholder="ID, pembeli, produk, atau resi"></div>
      <div class="md-filter-field"><label for="materialProcess">Tahap proses</label><select id="materialProcess" name="process_status" class="form-input-sm"><option value="">Semua tahap</option><?php foreach ($processStatuses as $status): ?><option value="<?= Response::e($status) ?>" <?= $filters['process_status'] === $status ? 'selected' : '' ?>><?= Response::e($status) ?></option><?php endforeach; ?></select></div>
      <div class="md-filter-field"><label for="materialPic">PIC logistik</label><select id="materialPic" name="handler_id" class="form-input-sm"><option value="">Semua PIC</option><?php foreach ($handlers as $handler): ?><option value="<?= (int) $handler['id'] ?>" <?= $filters['handler_id'] === (string) $handler['id'] ? 'selected' : '' ?>><?= Response::e($handler['name']) ?></option><?php endforeach; ?></select></div>
      <div class="md-filter-field"><label for="materialShippingStatus">Status kirim API</label><select id="materialShippingStatus" name="shipping_status" class="form-input-sm"><option value="">Semua status</option><?php foreach ($shippingStatuses as $status): ?><option value="<?= Response::e($status) ?>" <?= $filters['shipping_status'] === $status ? 'selected' : '' ?>><?= Response::e($status) ?></option><?php endforeach; ?></select></div>
      <div class="md-filter-field"><label for="materialDateFrom">Order dari</label><input id="materialDateFrom" type="date" name="date_from" class="form-input-sm" value="<?= Response::e($filters['date_from']) ?>"></div>
      <div class="md-filter-field"><label for="materialDateTo">Sampai</label><input id="materialDateTo" type="date" name="date_to" class="form-input-sm" value="<?= Response::e($filters['date_to']) ?>"></div>
      <button type="submit" class="btn btn-primary"><i class="fa-solid fa-filter" aria-hidden="true"></i> Filter</button>
      <a href="/material-dashboard.php" class="btn btn-white">Reset</a>
    </form>
    <div class="md-table-wrap">
      <table class="table-compact md-table md-full-table">
        <thead><tr><th>ID / Tanggal order</th><th>Pembeli</th><th>Produk</th><th>Nominal</th><th>PIC logistik</th><th>Tahap proses</th><th>Pengecekan barang</th><th>Status kirim API</th><th>Ekspedisi / Resi</th><th>Diperbarui oleh</th></tr></thead>
        <tbody>
          <?php foreach ($rows as $row): ?>
            <tr class="md-clickable-row" data-row-href="/material-transactions.php?detail=<?= (int) $row['id'] ?>" tabindex="0" role="link" aria-label="Buka detail transaksi #<?= Response::e($row['external_transaction_id']) ?>" title="Klik untuk membuka detail transaksi">
              <td><span class="md-primary">#<?= Response::e($row['external_transaction_id']) ?></span><span class="md-secondary"><?= App\Helpers\tgl_indo($row['order_date']) ?></span></td>
              <td><?= Response::e($row['buyer_name'] ?? '-') ?></td>
              <td><?= Response::e($row['product_name'] ?? '-') ?></td>
              <td><?= App\Helpers\rupiah($row['nominal_price'] ?? 0) ?></td>
              <td><?= Response::e($row['logistics_handler_name'] ?? 'Belum ditentukan') ?></td>
              <td><span class="md-status"><?= Response::e($row['process_status']) ?></span></td>
              <td><?= Response::e($row['goods_check_status']) ?><?php if (!empty($row['goods_check_note'])): ?><span class="md-secondary"><?= Response::e($row['goods_check_note']) ?></span><?php endif; ?></td>
              <td><span class="md-status md-api-status"><?= Response::e($row['external_shipping_status'] ?? 'Belum ada status') ?></span></td>
              <td><span class="md-primary"><?= Response::e(App\Helpers\nama_ekspedisi((string) ($row['courier_name'] ?? ''))) ?></span><span class="md-secondary"><?= Response::e($row['tracking_number'] ?? '-') ?></span></td>
              <td><span class="md-primary"><?= Response::e($row['updated_by_name'] ?? $row['added_by_name'] ?? 'Belum diperbarui') ?></span><span class="md-secondary"><?= App\Helpers\tgl_indo($row['updated_at'] ?? $row['created_at'], true, true) ?></span></td>
            </tr>
          <?php endforeach; ?>
          <?php if ($rows === []): ?><tr><td colspan="10" class="md-empty">Tidak ada transaksi yang cocok dengan filter.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
    <?php if ($totalRows > 0): ?>
      <nav class="md-pagination" aria-label="Navigasi halaman dashboard bahan baku">
        <span class="md-sync">Menampilkan <?= number_format($firstRow, 0, ',', '.') ?>–<?= number_format($lastRow, 0, ',', '.') ?> dari <?= number_format($totalRows, 0, ',', '.') ?> transaksi</span>
        <div class="md-pages">
          <?php if ($page > 1): ?><a class="btn btn-white btn-sm" href="<?= Response::e($pageUrl($page - 1)) ?>">Sebelumnya</a><?php endif; ?>
          <?php foreach ($pageNumbers as $pageNumber): ?><a class="btn <?= $pageNumber === $page ? 'btn-primary is-current' : 'btn-white' ?> btn-sm" href="<?= Response::e($pageUrl($pageNumber)) ?>" <?= $pageNumber === $page ? 'aria-current="page"' : '' ?>><?= $pageNumber ?></a><?php endforeach; ?>
          <?php if ($page < $pageCount): ?><a class="btn btn-white btn-sm" href="<?= Response::e($pageUrl($page + 1)) ?>">Berikutnya</a><?php endif; ?>
        </div>
      </nav>
    <?php endif; ?>
  </section>
</div>
<script>
  document.querySelectorAll('.md-clickable-row[data-row-href]').forEach((row) => {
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
