<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Gate;
use App\Core\Response;
use App\Services\AuditService;
use App\Services\MasterService;
use App\Services\ReportService;

Auth::requireAuth();
Gate::authorize('reports.view');

$allowedTabs = ['analytics', 'orders', 'shipping_diff', 'audit', 'archive'];
$tab = trim((string) ($_GET['tab'] ?? 'orders'));
if (!in_array($tab, $allowedTabs, true)) {
    $tab = 'orders';
}
$defaultDateFrom = $tab === 'analytics' ? date('Y-01-01') : date('Y-m-01');
$validDate = static function (mixed $value, string $fallback): string {
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return $fallback;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value ? $value : $fallback;
};
$dateFrom = $validDate($_GET['date_from'] ?? null, $defaultDateFrom);
$dateTo = $validDate($_GET['date_to'] ?? null, date('Y-m-d'));
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$brandFilter = filter_var($_GET['brand_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$vendorFilter = filter_var($_GET['vendor_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$fulfillmentFilter = trim((string) ($_GET['fulfillment_type'] ?? ''));
$statusOptions = ['Draft', 'Diproses', 'Request', 'Menunggu Dikirim', 'Barang Ready', 'Pick Up', 'Dalam Perjalanan', 'Sampai', 'Complete', 'Cancelled'];
$fulfillmentOptions = ['Kontainer', 'Booth Kayu'];
$statusFilter = in_array($statusFilter, $statusOptions, true) ? $statusFilter : '';
$fulfillmentFilter = in_array($fulfillmentFilter, $fulfillmentOptions, true) ? $fulfillmentFilter : '';
$brandOptions = MasterService::getAllBrands(true);
$vendorOptions = MasterService::getAllVendors(true);
$filters = [
    'date_from' => $dateFrom,
    'date_to' => $dateTo,
    'status' => $statusFilter,
    'brand_id' => $brandFilter,
    'vendor_id' => $vendorFilter,
    'fulfillment_type' => $fulfillmentFilter,
];

$orderReport = [];
$shippingDiffReport = [];
$auditLogs = [];
$archived = [];
$analytics = [];

if ($tab === 'analytics') {
    $analytics = ReportService::getOrderAnalytics($filters);
} elseif ($tab === 'orders') {
    $orderReport = ReportService::getOrderReport($filters);
} elseif ($tab === 'shipping_diff') {
    $shippingDiffReport = ReportService::getShippingDiffReport(50);
} elseif ($tab === 'audit') {
    $auditLogs = AuditService::getLogs(1, 40, ['date_from' => $dateFrom, 'date_to' => $dateTo])['data'];
} elseif ($tab === 'archive') {
    $archived = ReportService::getArchivedRecords('orders', 30);
}

$pageTitle = 'Laporan & Audit Trail';
$activeMenu = 'reports';

ob_start();
?>
<style>
  .reports-analytics { display: grid; gap: 16px; }
  .reports-analytics-filter { display: grid; grid-template-columns: repeat(6, minmax(130px, 1fr)); align-items: end; gap: 10px; padding: 14px 16px; border-bottom: 1px solid var(--border); }
  .reports-analytics-filter label { display: grid; gap: 5px; color: var(--text-secondary); font-size: 11.5px; font-weight: 600; }
  .reports-analytics-filter .form-input-sm { width: 100%; min-width: 0; }
  .reports-analytics-filter-actions { display: flex; gap: 7px; }
  .reports-analytics-summary { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: 10px; }
  .reports-analytics-stat { min-width: 0; padding: 14px; border: 1px solid var(--border); border-radius: 7px; background: #fff; }
  .reports-analytics-stat span { display: block; color: var(--text-muted); font-size: 11px; line-height: 1.35; }
  .reports-analytics-stat strong { display: block; margin-top: 7px; color: var(--text); font-size: 23px; line-height: 1.1; }
  .reports-analytics-stat.is-accent { border-top: 3px solid var(--primary); }
  .reports-analytics-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
  .reports-analytics-panel { min-width: 0; padding: 16px; border: 1px solid var(--border); border-radius: 7px; background: #fff; }
  .reports-analytics-panel h2 { margin: 0 0 3px; color: var(--text); font-size: 14px; }
  .reports-analytics-panel > p { margin: 0 0 13px; color: var(--text-muted); font-size: 11px; }
  .reports-analytics-bars { display: grid; gap: 10px; }
  .reports-analytics-bar { display: grid; grid-template-columns: minmax(92px, 150px) minmax(40px, 1fr) 38px; align-items: center; gap: 8px; }
  .reports-analytics-bar-label { overflow-wrap: anywhere; color: var(--text-secondary); font-size: 11px; }
  .reports-analytics-bar-track { height: 9px; overflow: hidden; border-radius: 3px; background: #e8edf3; }
  .reports-analytics-bar-fill { height: 100%; min-width: 2px; border-radius: inherit; background: var(--primary); }
  .reports-analytics-bar-value { text-align: right; color: var(--text); font-size: 11px; font-weight: 700; }
  .reports-analytics-empty { padding: 18px 10px; color: var(--text-muted); font-size: 12px; text-align: center; }
  .reports-analytics-latest { margin-top: 14px; }
  @media (max-width: 1100px) { .reports-analytics-filter { grid-template-columns: repeat(3, minmax(0, 1fr)); } .reports-analytics-summary { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
  @media (max-width: 720px) { .reports-analytics-filter { grid-template-columns: repeat(2, minmax(0, 1fr)); padding: 12px; } .reports-analytics-filter-actions { grid-column: 1 / -1; } .reports-analytics-filter-actions .btn { flex: 1; min-height: 42px; } .reports-analytics-summary { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; } .reports-analytics-stat { padding: 11px; } .reports-analytics-stat strong { font-size: 20px; } .reports-analytics-grid { grid-template-columns: 1fr; } .reports-analytics-bar { grid-template-columns: minmax(80px, 120px) minmax(30px, 1fr) 34px; gap: 6px; } }
</style>
<div class="page-header">
  <div class="page-title">
    <h1>Laporan Operasional & Audit Trail</h1>
    <p>Pusat pelaporan riwayat pesanan, audit selisih ongkir, log aktivitas user, dan pemulihan arsip data</p>
  </div>
  <div style="display:flex; gap:8px;">
    <button type="button" class="btn btn-white" onclick="window.print()"><i class="fa-solid fa-print"></i> Cetak / PDF</button>
  </div>
</div>

<!-- Tab Navigation -->
<div style="display:flex; gap:4px; border-bottom:1px solid var(--border); margin-bottom:16px;">
  <a href="reports.php?tab=analytics" class="btn <?= $tab === 'analytics' ? 'btn-primary' : 'btn-white' ?> btn-sm"><i class="fa-solid fa-chart-column"></i> Analitik</a>
  <a href="reports.php?tab=orders" class="btn <?= $tab === 'orders' ? 'btn-primary' : 'btn-white' ?> btn-sm"><i class="fa-solid fa-list-check"></i> Laporan Pesanan</a>
  <a href="reports.php?tab=shipping_diff" class="btn <?= $tab === 'shipping_diff' ? 'btn-primary' : 'btn-white' ?> btn-sm"><i class="fa-solid fa-receipt"></i> Selisih Ongkir</a>
  <a href="reports.php?tab=audit" class="btn <?= $tab === 'audit' ? 'btn-primary' : 'btn-white' ?> btn-sm"><i class="fa-solid fa-user-shield"></i> User Activity Log</a>
  <a href="reports.php?tab=archive" class="btn <?= $tab === 'archive' ? 'btn-primary' : 'btn-white' ?> btn-sm"><i class="fa-solid fa-box-archive"></i> Riwayat Arsip (Soft Delete)</a>
</div>

<div class="panel">
  <?php if ($tab === 'analytics'): ?>
    <div class="reports-analytics">
      <form method="GET" action="reports.php" class="reports-analytics-filter">
        <input type="hidden" name="tab" value="analytics">
        <label>Mulai tanggal<input type="date" name="date_from" class="form-input-sm" value="<?= Response::e($dateFrom) ?>"></label>
        <label>Sampai tanggal<input type="date" name="date_to" class="form-input-sm" value="<?= Response::e($dateTo) ?>"></label>
        <label>Brand<select name="brand_id" class="form-input-sm"><option value="">Semua brand</option><?php foreach ($brandOptions as $brand): ?><option value="<?= (int) $brand['id'] ?>" <?= (int) $brandFilter === (int) $brand['id'] ? 'selected' : '' ?>><?= Response::e($brand['name']) ?></option><?php endforeach; ?></select></label>
        <label>Status<select name="status" class="form-input-sm"><option value="">Semua status</option><?php foreach ($statusOptions as $option): ?><option value="<?= Response::e($option) ?>" <?= $statusFilter === $option ? 'selected' : '' ?>><?= Response::e($option) ?></option><?php endforeach; ?></select></label>
        <label>Jenis unit<select name="fulfillment_type" class="form-input-sm"><option value="">Semua jenis</option><?php foreach ($fulfillmentOptions as $option): ?><option value="<?= Response::e($option) ?>" <?= $fulfillmentFilter === $option ? 'selected' : '' ?>><?= Response::e($option) ?></option><?php endforeach; ?></select></label>
        <label>Vendor<select name="vendor_id" class="form-input-sm"><option value="">Semua vendor</option><?php foreach ($vendorOptions as $vendor): ?><option value="<?= (int) $vendor['id'] ?>" <?= (int) $vendorFilter === (int) $vendor['id'] ? 'selected' : '' ?>><?= Response::e($vendor['name']) ?></option><?php endforeach; ?></select></label>
        <div class="reports-analytics-filter-actions"><button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-filter"></i> Terapkan Filter</button><a href="reports.php?tab=analytics" class="btn btn-white btn-sm">Reset</a></div>
      </form>

      <?php $summary = $analytics['summary'] ?? []; ?>
      <div class="reports-analytics-summary" aria-label="Ringkasan analitik pesanan">
        <div class="reports-analytics-stat is-accent"><span>Order ditemukan</span><strong><?= number_format((int) ($summary['total_orders'] ?? 0), 0, ',', '.') ?></strong></div>
        <div class="reports-analytics-stat"><span>Masih berjalan</span><strong><?= number_format((int) ($summary['active_orders'] ?? 0), 0, ',', '.') ?></strong></div>
        <div class="reports-analytics-stat"><span>Selesai</span><strong><?= number_format((int) ($summary['completed_orders'] ?? 0), 0, ',', '.') ?></strong></div>
        <div class="reports-analytics-stat"><span>Bahan baku siap</span><strong><?= number_format((int) ($summary['materials_ready'] ?? 0), 0, ',', '.') ?></strong></div>
        <div class="reports-analytics-stat"><span>Bahan baku menunggu</span><strong><?= number_format((int) ($summary['materials_pending'] ?? 0), 0, ',', '.') ?></strong></div>
        <div class="reports-analytics-stat"><span>Keluhan belum selesai</span><strong><?= number_format((int) ($summary['open_complaints'] ?? 0), 0, ',', '.') ?></strong></div>
      </div>

      <div class="reports-analytics-grid">
        <?php foreach ([['title' => 'Order per Status', 'rows' => $analytics['statuses'] ?? []], ['title' => 'Order per Brand', 'rows' => $analytics['brands'] ?? []], ['title' => 'Jenis Unit', 'rows' => $analytics['fulfillment'] ?? []], ['title' => 'Order per Vendor', 'rows' => $analytics['vendors'] ?? []], ['title' => 'Tren Order Bulanan', 'rows' => $analytics['monthly'] ?? []]] as $chart): ?>
          <?php $maxValue = max(1, ...array_map(static fn (array $row): int => (int) $row['total'], $chart['rows'])); ?>
          <section class="reports-analytics-panel" aria-label="<?= Response::e($chart['title']) ?>">
            <h2><?= Response::e($chart['title']) ?></h2>
            <p>Jumlah pesanan pada filter aktif</p>
            <?php if ($chart['rows'] === []): ?>
              <div class="reports-analytics-empty">Belum ada data untuk filter ini.</div>
            <?php else: ?>
              <div class="reports-analytics-bars">
                <?php foreach ($chart['rows'] as $row): ?>
                  <div class="reports-analytics-bar"><span class="reports-analytics-bar-label"><?= Response::e($row['label'] ?: 'Belum ditentukan') ?></span><span class="reports-analytics-bar-track"><span class="reports-analytics-bar-fill" style="display:block;width:<?= min(100, max(2, (int) round(((int) $row['total'] / $maxValue) * 100))) ?>%;"></span></span><strong class="reports-analytics-bar-value"><?= number_format((int) $row['total'], 0, ',', '.') ?></strong></div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </section>
        <?php endforeach; ?>
      </div>

      <section class="reports-analytics-panel reports-analytics-latest">
        <h2>Pesanan Terbaru</h2>
        <p>Maksimal 15 pesanan, mengikuti filter yang dipilih.</p>
        <div class="table-responsive"><table class="table-compact"><thead><tr><th>No. Pesanan</th><th>Mitra</th><th>Brand & Paket</th><th>Jenis Unit</th><th>Vendor</th><th>Status</th><th>Waktu Order</th></tr></thead><tbody>
          <?php if (($analytics['latest_orders'] ?? []) === []): ?><tr><td colspan="7" class="reports-analytics-empty">Tidak ada pesanan pada filter ini.</td></tr><?php else: foreach ($analytics['latest_orders'] as $row): ?><tr><td><a href="order-detail.php?<?= http_build_query(['order' => $row['order_number'], 'back' => '/reports.php?tab=analytics']) ?>"><strong><?= Response::e($row['order_number']) ?></strong></a></td><td><?= Response::e($row['mitra_name']) ?></td><td><?= Response::e($row['brand_name']) ?><small style="display:block;color:var(--text-muted);"><?= Response::e($row['package_name']) ?></small></td><td><?= Response::e($row['fulfillment_type'] ?? '-') ?></td><td><?= Response::e($row['vendor_name']) ?></td><td><?= App\Helpers\badge_status($row['status'], 'order') ?></td><td><?= App\Helpers\tgl_indo($row['created_at'], true, true) ?></td></tr><?php endforeach; endif; ?>
        </tbody></table></div>
      </section>
    </div>

  <?php elseif ($tab === 'orders'): ?>
    <div class="filter-bar">
      <form method="GET" action="reports.php" style="display:flex; gap:8px; align-items:center;">
        <input type="hidden" name="tab" value="orders">
        <label style="font-size:11.5px; font-weight:600;">Periode:</label>
        <input type="date" name="date_from" class="form-input-sm" value="<?= Response::e($dateFrom) ?>">
        <span>s/d</span>
        <input type="date" name="date_to" class="form-input-sm" value="<?= Response::e($dateTo) ?>">
        <button type="submit" class="btn btn-white btn-sm"><i class="fa-solid fa-filter"></i> Terapkan</button>
      </form>
    </div>
    <div class="table-responsive">
      <table class="table-compact">
        <thead>
          <tr>
            <th>No. Pesanan</th>
            <th>Mitra</th>
            <th>Brand</th>
            <th>Kontainer</th>
            <th>Faktur Pengiriman</th>
            <th>Status</th>
            <th>Tgl Buat</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!empty($orderReport)): ?>
            <?php foreach ($orderReport as $r): ?>
              <tr>
                <td style="font-weight:700; color:var(--primary);"><?= Response::e($r['order_number']) ?></td>
                <td><?= Response::e($r['lead_name']) ?> (<?= Response::e($r['mitra_id'] ?? '-') ?>)</td>
                <td><?= Response::e($r['brand_name']) ?></td>
                <td><?= Response::e($r['container_code'] ?? '-') ?></td>
                <td><?= Response::e($r['invoice_number'] ?? '-') ?></td>
                <td><?= App\Helpers\badge_status($r['status'], 'order') ?></td>
                <td><?= App\Helpers\tgl_indo($r['created_at'], true, true) ?></td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr><td colspan="7" style="text-align:center; padding:24px; color:var(--text-muted);">Tidak ada data pesanan pada periode tanggal ini.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

  <?php elseif ($tab === 'shipping_diff'): ?>
    <div class="table-responsive">
      <table class="table-compact">
        <thead>
          <tr>
            <th>No. Faktur</th>
            <th>No. Pesanan</th>
            <th>Penerima</th>
            <th>Estimasi Ongkir</th>
            <th>Ongkir Aktual</th>
            <th>Selisih Ongkir</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!empty($shippingDiffReport)): ?>
            <?php foreach ($shippingDiffReport as $sd): ?>
              <tr>
                <td style="font-weight:700;"><?= Response::e($sd['invoice_number']) ?></td>
                <td><?= Response::e($sd['order_number']) ?></td>
                <td><?= Response::e($sd['recipient_name']) ?></td>
                <td><?= App\Helpers\rupiah($sd['estimated_shipping_cost']) ?></td>
                <td><?= App\Helpers\rupiah($sd['actual_shipping_cost']) ?></td>
                <td><?= App\Helpers\format_selisih_ongkir((float) $sd['shipping_cost_diff']) ?></td>
                <td><?= App\Helpers\badge_status($sd['status'], 'shipping') ?></td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr><td colspan="7" style="text-align:center; padding:24px; color:var(--text-muted);">Belum ada selisih ongkir tercatat.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

  <?php elseif ($tab === 'audit'): ?>
    <div class="table-responsive">
      <table class="table-compact">
        <thead>
          <tr>
            <th>Waktu & Aktor</th>
            <th>Aksi (Action)</th>
            <th>Entitas</th>
            <th>Deskripsi Perubahan</th>
            <th>IP Address / Browser</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!empty($auditLogs)): ?>
            <?php foreach ($auditLogs as $log): ?>
              <tr>
                <td>
                  <div style="font-weight:600;"><?= Response::e($log['user_name'] ?? 'System') ?></div>
                  <small style="color:var(--text-muted); font-size:11px;"><?= App\Helpers\tgl_indo($log['created_at'], true, true) ?></small>
                </td>
                <td><span class="erp-badge" style="background:#f1f5f9; color:#475569; padding:2px 8px; border-radius:999px;"><?= Response::e($log['action']) ?></span></td>
                <td><strong><?= Response::e($log['entity_type']) ?> #<?= (int) ($log['entity_id'] ?? 0) ?></strong></td>
                <td><?= Response::e($log['description']) ?></td>
                <td><small style="color:var(--text-muted);"><?= Response::e($log['ip_address'] ?? '127.0.0.1') ?></small></td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr><td colspan="5" style="text-align:center; padding:24px; color:var(--text-muted);">Belum ada riwayat aktivitas log.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

  <?php elseif ($tab === 'archive'): ?>
    <div class="table-responsive">
      <table class="table-compact">
        <thead>
          <tr>
            <th>ID Data</th>
            <th>Nomor Order Terhapus</th>
            <th>Waktu Dihapus (deleted_at)</th>
            <th>Dihapus Oleh (deleted_by)</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!empty($archived)): ?>
            <?php foreach ($archived as $arc): ?>
              <tr>
                <td>#<?= $arc['id'] ?></td>
                <td style="color:#b91c1c; font-weight:700;"><?= Response::e($arc['order_number'] ?? '-') ?></td>
                <td><?= App\Helpers\tgl_indo($arc['deleted_at'], true, true) ?></td>
                <td><?= Response::e($arc['deleted_by_name'] ?? 'Admin') ?></td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr><td colspan="4" style="text-align:center; padding:24px; color:var(--text-muted);">Tidak ada data yang dihapus (Soft Delete aman).</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
