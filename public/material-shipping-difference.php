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
    'date_from' => trim((string) ($_GET['date_from'] ?? '')),
    'date_to' => trim((string) ($_GET['date_to'] ?? '')),
];
foreach (['date_from', 'date_to'] as $key) {
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $filters[$key]);
    if ($filters[$key] !== '' && ($date === false || $date->format('Y-m-d') !== $filters[$key])) {
        $filters[$key] = '';
    }
}
$totalPeople = MaterialTransactionService::countShippingDifferencePeople($filters);
$summary = MaterialTransactionService::getShippingDifferencePeopleSummary($filters);
$perPage = 50;
$pageCount = max(1, (int) ceil($totalPeople / $perPage));
$page = min($pageCount, max(1, (int) ($_GET['page'] ?? 1)));
$offset = ($page - 1) * $perPage;
$rows = MaterialTransactionService::getShippingDifferencePeople($filters, $perPage, $offset);
$firstRow = $totalPeople > 0 ? $offset + 1 : 0;
$lastRow = min($offset + $perPage, $totalPeople);
$pageUrl = static fn (int $target): string => '/material-shipping-difference.php?' . http_build_query(array_filter(
    $filters + ['page' => $target],
    static fn ($value): bool => $value !== ''
));
$pageNumbers = range(max(1, $page - 2), min($pageCount, $page + 2));

$pageTitle = 'Selisih Ongkir per Pembeli';
$activeMenu = 'material_shipping_difference';
$pageClass = 'material-shipping-difference-page';

ob_start();
?>
<style>
  body.material-shipping-difference-page .app-content { max-width: none; }
  .material-shipping-difference-page .msd-screen { display: grid; gap: 16px; }
  .material-shipping-difference-page .msd-heading { margin: 0; }
  .material-shipping-difference-page .msd-heading p { max-width: 820px; }
  .material-shipping-difference-page .msd-kpis { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; }
  .material-shipping-difference-page .msd-kpi { min-width: 0; padding: 14px; border-top: 2px solid #cbd7e3; }
  .material-shipping-difference-page .msd-kpi-label { color: var(--text-muted); font-size: 10.5px; }
  .material-shipping-difference-page .msd-kpi-value { margin-top: 7px; color: var(--text); font-size: clamp(19px, 2vw, 25px); font-weight: 750; overflow-wrap: anywhere; }
  .material-shipping-difference-page .msd-kpi--difference { border-top-color: #c27818; }
  .material-shipping-difference-page .msd-head { display: flex; align-items: flex-end; justify-content: space-between; gap: 12px; padding: 14px 16px; border-bottom: 1px solid var(--border); }
  .material-shipping-difference-page .msd-head h2 { margin: 0; color: var(--text); font-size: 14px; }
  .material-shipping-difference-page .msd-head p { margin: 4px 0 0; color: var(--text-muted); font-size: 11px; }
  .material-shipping-difference-page .msd-filter { display: grid; grid-template-columns: minmax(220px, 1.5fr) repeat(2, minmax(150px, 1fr)) auto auto; gap: 9px; align-items: end; padding: 14px 16px; }
  .material-shipping-difference-page .msd-field { display: grid; gap: 5px; min-width: 0; }
  .material-shipping-difference-page .msd-field label { color: var(--text-secondary); font-size: 10.5px; font-weight: 650; }
  .material-shipping-difference-page .msd-field .form-input-sm { width: 100%; min-height: 38px; }
  .material-shipping-difference-page .msd-table { min-width: 950px; }
  .material-shipping-difference-page .msd-primary { display: block; color: var(--text); font-weight: 700; }
  .material-shipping-difference-page .msd-secondary { display: block; margin-top: 3px; color: var(--text-muted); font-size: 10.5px; }
  .material-shipping-difference-page .msd-diff { color: #8a4c08; font-weight: 750; white-space: nowrap; }
  .material-shipping-difference-page .msd-empty { padding: 26px 16px !important; color: var(--text-muted); text-align: center; }
  .material-shipping-difference-page .msd-pagination { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 16px; border-top: 1px solid var(--border); }
  .material-shipping-difference-page .msd-pages { display: flex; align-items: center; justify-content: flex-end; gap: 5px; flex-wrap: wrap; }
  .material-shipping-difference-page .msd-pages .is-current { pointer-events: none; }
  @media (max-width: 900px) { .material-shipping-difference-page .msd-filter { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
  @media (max-width: 680px) {
    .material-shipping-difference-page .msd-kpis { grid-template-columns: 1fr; }
    .material-shipping-difference-page .msd-kpi { padding: 12px; }
    .material-shipping-difference-page .msd-head { align-items: stretch; flex-direction: column; }
    .material-shipping-difference-page .msd-filter { grid-template-columns: 1fr; padding: 12px; }
    .material-shipping-difference-page .msd-filter .btn { min-height: 42px; }
    .material-shipping-difference-page .msd-pagination { align-items: stretch; flex-direction: column; padding: 12px; }
    .material-shipping-difference-page .msd-pages { justify-content: flex-start; }
    .material-shipping-difference-page .msd-pages .btn { min-height: 40px; }
  }
</style>
<div class="msd-screen">
  <div class="page-header">
    <div class="page-title msd-heading">
      <h1>Selisih Ongkir per Pembeli</h1>
      <p>Rekap ongkir estimasi dibanding ongkir aktual yang dikelompokkan per nomor telepon pembeli. Setiap pembeli dihitung satu kali, meski memiliki beberapa transaksi.</p>
    </div>
  </div>

  <section class="msd-kpis" aria-label="Ringkasan selisih ongkir per pembeli">
    <article class="panel msd-kpi"><div class="msd-kpi-label">Pembeli dengan selisih</div><div class="msd-kpi-value"><?= number_format((int) ($summary['people_count'] ?? 0), 0, ',', '.') ?></div></article>
    <article class="panel msd-kpi"><div class="msd-kpi-label">Transaksi yang memiliki selisih</div><div class="msd-kpi-value"><?= number_format((int) ($summary['transaction_count'] ?? 0), 0, ',', '.') ?></div></article>
    <article class="panel msd-kpi msd-kpi--difference"><div class="msd-kpi-label">Total selisih aktual − estimasi</div><div class="msd-kpi-value"><?= App\Helpers\rupiah($summary['difference_total'] ?? 0) ?></div></article>
  </section>

  <section class="panel">
    <div class="msd-head">
      <div><h2>Rekap per pembeli</h2><p>Hanya transaksi dengan ongkir estimasi dan aktual yang tersedia; pembeli dikelompokkan berdasarkan nomor telepon.</p></div>
      <span class="msd-secondary"><?= number_format($totalPeople, 0, ',', '.') ?> pembeli</span>
    </div>
    <form method="GET" action="/material-shipping-difference.php" class="msd-filter" role="search">
      <div class="msd-field"><label for="shippingDiffSearch">Cari pembeli</label><input id="shippingDiffSearch" type="search" name="search" class="form-input-sm" value="<?= Response::e($filters['search']) ?>" placeholder="Nama atau nomor telepon"></div>
      <div class="msd-field"><label for="shippingDiffFrom">Order dari</label><input id="shippingDiffFrom" type="date" name="date_from" class="form-input-sm" value="<?= Response::e($filters['date_from']) ?>"></div>
      <div class="msd-field"><label for="shippingDiffTo">Sampai</label><input id="shippingDiffTo" type="date" name="date_to" class="form-input-sm" value="<?= Response::e($filters['date_to']) ?>"></div>
      <button type="submit" class="btn btn-primary"><i class="fa-solid fa-filter" aria-hidden="true"></i> Filter</button>
      <a href="/material-shipping-difference.php" class="btn btn-white">Reset</a>
    </form>
    <div class="table-responsive">
      <table class="table-compact msd-table">
        <thead><tr><th>Pembeli</th><th>Transaksi dibandingkan</th><th>Transaksi berselisih</th><th>Total estimasi</th><th>Total aktual</th><th>Selisih total</th><th>Order terakhir</th></tr></thead>
        <tbody>
          <?php foreach ($rows as $row): ?>
            <tr>
              <td><span class="msd-primary"><?= Response::e($row['buyer_name'] ?: 'Nama tidak tersedia') ?></span><span class="msd-secondary"><?= Response::e($row['phone_number'] ?: 'Nomor telepon tidak tersedia') ?></span></td>
              <td><?= number_format((int) $row['compared_transactions'], 0, ',', '.') ?></td>
              <td><?= number_format((int) $row['transactions_with_difference'], 0, ',', '.') ?></td>
              <td><?= App\Helpers\rupiah($row['estimated_shipping_total']) ?></td>
              <td><?= App\Helpers\rupiah($row['actual_shipping_total']) ?></td>
              <td class="msd-diff"><?= App\Helpers\format_selisih_ongkir((float) $row['shipping_difference_total']) ?></td>
              <td><?= App\Helpers\tgl_indo($row['latest_order_date']) ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if ($rows === []): ?><tr><td colspan="7" class="msd-empty">Tidak ada pembeli dengan selisih ongkir untuk filter ini. Pastikan ongkir aktual sudah tersedia di data transaksi.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
    <?php if ($totalPeople > 0): ?>
      <nav class="msd-pagination" aria-label="Navigasi rekap selisih ongkir">
        <span class="msd-secondary">Menampilkan <?= number_format($firstRow, 0, ',', '.') ?>–<?= number_format($lastRow, 0, ',', '.') ?> dari <?= number_format($totalPeople, 0, ',', '.') ?> pembeli</span>
        <div class="msd-pages">
          <?php if ($page > 1): ?><a class="btn btn-white btn-sm" href="<?= Response::e($pageUrl($page - 1)) ?>">Sebelumnya</a><?php endif; ?>
          <?php foreach ($pageNumbers as $pageNumber): ?><a class="btn <?= $pageNumber === $page ? 'btn-primary is-current' : 'btn-white' ?> btn-sm" href="<?= Response::e($pageUrl($pageNumber)) ?>" <?= $pageNumber === $page ? 'aria-current="page"' : '' ?>><?= $pageNumber ?></a><?php endforeach; ?>
          <?php if ($page < $pageCount): ?><a class="btn btn-white btn-sm" href="<?= Response::e($pageUrl($page + 1)) ?>">Berikutnya</a><?php endif; ?>
        </div>
      </nav>
    <?php endif; ?>
  </section>
</div>
<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
