<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Gate;
use App\Core\Response;
use App\Helpers;
use App\Services\DashboardService;

Auth::requireAuth();
Gate::authorize('dashboard.view');

$metrics      = DashboardService::getMetrics();
$recentOrders = DashboardService::getRecentOrders(8);
$breakdown    = DashboardService::getStatusBreakdown();

$renderBreakdown = static function (array $items, array $labels = [], string $emptyMessage = 'Data belum tersedia.', string $barTone = 'primary'): void {
    $total = array_sum(array_map('intval', $items));
    if ($total === 0) {
        echo '<div class="corp-empty-state"><i class="fa-regular fa-folder-open"></i><span>' . Response::e($emptyMessage) . '</span></div>';
        return;
    }

    foreach ($items as $status => $count) {
        $count   = (int) $count;
        $percent = (int) round(($count / $total) * 100);
        $label   = (string) ($labels[$status] ?? $status);
        ?>
        <div class="corp-status-row">
          <div class="corp-status-meta">
            <span class="corp-status-name"><?= Response::e($label) ?></span>
            <span class="corp-status-count">
              <strong><?= number_format($count) ?></strong>
              <small>(<?= $percent ?>%)</small>
            </span>
          </div>
          <div class="corp-status-track" role="progressbar" aria-label="<?= Response::e($label) ?>" aria-valuemin="0" aria-valuemax="<?= $total ?>" aria-valuenow="<?= $count ?>">
            <span class="tone-<?= Response::e($barTone) ?>" style="width:<?= $percent ?>%"></span>
          </div>
        </div>
        <?php
    }
};

$pageTitle  = 'Dashboard Operasional';
$activeMenu = 'dashboard';
$pageClass  = 'dashboard-page';

ob_start();
?>
<style>
  .corp-dash {
    --c-navy: #0f172a;
    --c-indigo: #1e3a8a;
    --c-blue: #2563eb;
    --c-blue-hover: #1d4ed8;
    --c-surface: #ffffff;
    --c-bg-subtle: #f8fafc;
    --c-border: #e2e8f0;
    --c-border-strong: #cbd5e1;
    --c-text: #0f172a;
    --c-text-secondary: #334155;
    --c-text-muted: #64748b;
    display: flex;
    flex-direction: column;
    gap: 18px;
    color: var(--c-text);
  }

  /* Header Bar */
  .corp-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 16px;
    padding-bottom: 16px;
    border-bottom: 1px solid var(--c-border);
    flex-wrap: wrap;
  }

  .corp-header-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: var(--c-blue);
    margin-bottom: 5px;
  }

  .corp-header h1 {
    margin: 0 0 4px;
    font-size: clamp(21px, 1.7vw, 26px);
    font-weight: 700;
    letter-spacing: -0.025em;
    color: var(--c-navy);
    line-height: 1.2;
  }

  .corp-header p {
    margin: 0;
    font-size: 13px;
    color: var(--c-text-muted);
    line-height: 1.5;
  }

  .corp-header-actions {
    display: flex;
    align-items: center;
    gap: 9px;
    flex-wrap: wrap;
  }

  .corp-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 40px;
    padding: 0 15px;
    font-size: 13px;
    font-weight: 600;
    border-radius: 7px;
    text-decoration: none;
    transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease, transform 0.1s ease;
    white-space: nowrap;
    cursor: pointer;
  }

  .corp-btn:active {
    transform: translateY(1px);
  }

  .corp-btn-primary {
    background: var(--c-blue);
    color: #ffffff;
    border: 1px solid var(--c-blue);
    box-shadow: 0 1px 3px rgba(37, 99, 235, 0.2);
  }

  .corp-btn-primary:hover {
    background: var(--c-blue-hover);
    border-color: var(--c-blue-hover);
    color: #ffffff;
  }

  .corp-btn-outline {
    background: var(--c-surface);
    color: var(--c-text-secondary);
    border: 1px solid var(--c-border-strong);
  }

  .corp-btn-outline:hover {
    background: var(--c-bg-subtle);
    border-color: var(--c-navy);
    color: var(--c-navy);
  }

  .corp-btn-sm {
    min-height: 32px;
    padding: 0 11px;
    font-size: 12px;
    border-radius: 6px;
  }

  /* Unified KPI Strip */
  .corp-kpi-strip {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    background: var(--c-surface);
    border: 1px solid var(--c-border);
    border-radius: 10px;
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.03);
    overflow: hidden;
  }

  .corp-kpi-cell {
    padding: 17px 18px;
    border-right: 1px solid var(--c-border);
    border-top: 3px solid transparent;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    gap: 9px;
    transition: background-color 0.15s ease;
  }

  .corp-kpi-cell:last-child { border-right: none; }
  .corp-kpi-cell:hover { background-color: #fafcff; }
  .corp-kpi-cell.tone-blue { border-top-color: #2563eb; }
  .corp-kpi-cell.tone-indigo { border-top-color: #4f46e5; }
  .corp-kpi-cell.tone-green { border-top-color: #059669; }
  .corp-kpi-cell.tone-purple { border-top-color: #6d28d9; }
  .corp-kpi-cell.tone-amber { border-top-color: #d97706; }

  .corp-kpi-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
  }

  .corp-kpi-label {
    font-size: 11.5px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--c-text-muted);
  }

  .corp-kpi-icon {
    width: 34px;
    height: 34px;
    border-radius: 7px;
    background: #eff6ff;
    color: #2563eb;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 13.5px;
    flex-shrink: 0;
  }

  .corp-kpi-icon.indigo { color: #4f46e5; background: #eef2ff; }
  .corp-kpi-icon.green { color: #059669; background: #ecfdf5; }
  .corp-kpi-icon.purple { color: #6d28d9; background: #f5f3ff; }
  .corp-kpi-icon.amber { color: #d97706; background: #fffbeb; }

  .corp-kpi-value {
    font-size: 26px;
    font-weight: 700;
    letter-spacing: -0.02em;
    color: var(--c-navy);
    line-height: 1.15;
    font-variant-numeric: tabular-nums;
  }

  .corp-kpi-value.currency {
    font-size: 19px;
  }

  .corp-kpi-sub {
    font-size: 12px;
    color: var(--c-text-muted);
    line-height: 1.35;
  }

  .corp-kpi-sub strong.blue { color: #2563eb; font-weight: 600; }
  .corp-kpi-sub strong.green { color: #059669; font-weight: 600; }
  .corp-kpi-sub strong.purple { color: #6d28d9; font-weight: 600; }

  /* Operational Quick Strip */
  .corp-ops-strip {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px;
  }

  .corp-ops-strip.single {
    grid-template-columns: 1fr;
  }

  .corp-ops-item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    padding: 14px 18px;
    background: var(--c-surface);
    border: 1px solid var(--c-border);
    border-left: 3px solid var(--c-blue);
    border-radius: 9px;
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.03);
  }

  .corp-ops-item.is-warning {
    border-left-color: #d97706;
  }

  .corp-ops-info {
    display: flex;
    align-items: center;
    gap: 13px;
  }

  .corp-ops-badge {
    width: 36px;
    height: 36px;
    border-radius: 7px;
    background: #eff6ff;
    color: var(--c-blue);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 14px;
    flex-shrink: 0;
  }

  .corp-ops-item.is-warning .corp-ops-badge {
    background: #fffbeb;
    color: #d97706;
  }

  .corp-ops-title {
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--c-text-muted);
    margin-bottom: 2px;
  }

  .corp-ops-desc {
    font-size: 13px;
    color: var(--c-text);
  }

  .corp-ops-desc strong {
    font-weight: 700;
    color: var(--c-navy);
  }

  /* Breakdown & Table Sections */
  .corp-grid-2 {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
  }

  .corp-section {
    background: var(--c-surface);
    border: 1px solid var(--c-border);
    border-radius: 10px;
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.03);
    overflow: hidden;
    display: flex;
    flex-direction: column;
  }

  .corp-section-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    min-height: 52px;
    padding: 11px 18px;
    background: linear-gradient(90deg, #f8fafc 0%, #ffffff 100%);
    border-bottom: 1px solid var(--c-border);
  }

  .corp-section-title {
    display: flex;
    align-items: center;
    gap: 9px;
    margin: 0;
    font-size: 14px;
    font-weight: 700;
    color: var(--c-navy);
    letter-spacing: -0.01em;
  }

  .corp-section-title i {
    width: 26px;
    height: 26px;
    border-radius: 6px;
    background: #eff6ff;
    color: var(--c-blue);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 12.5px;
  }

  .corp-section-body {
    padding: 16px 18px;
  }

  /* Breakdown Progress Bars */
  .corp-status-row {
    margin-bottom: 12px;
  }

  .corp-status-row:last-child {
    margin-bottom: 0;
  }

  .corp-status-meta {
    display: flex;
    justify-content: space-between;
    align-items: baseline;
    font-size: 13px;
    margin-bottom: 5px;
  }

  .corp-status-name {
    color: var(--c-text-secondary);
    font-weight: 500;
  }

  .corp-status-count strong {
    color: var(--c-navy);
    font-weight: 700;
    font-variant-numeric: tabular-nums;
  }

  .corp-status-count small {
    color: var(--c-text-muted);
    font-size: 11.5px;
    margin-left: 3px;
  }

  .corp-status-track {
    width: 100%;
    height: 6px;
    background: #f1f5f9;
    border-radius: 999px;
    overflow: hidden;
  }

  .corp-status-track > span {
    display: block;
    height: 100%;
    border-radius: 999px;
    transition: width 0.25s ease;
  }

  .corp-status-track > span.tone-primary {
    background: linear-gradient(90deg, #2563eb 0%, #60a5fa 100%);
  }

  .corp-status-track > span.tone-navy {
    background: linear-gradient(90deg, #0f172a 0%, #1e3a8a 100%);
  }

  .corp-empty-state {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 14px 16px;
    background: var(--c-bg-subtle);
    border: 1px dashed var(--c-border-strong);
    border-radius: 7px;
    font-size: 13px;
    color: var(--c-text-muted);
  }

  /* Corporate Table */
  .corp-table-wrap {
    width: 100%;
    overflow-x: auto;
    overscroll-behavior-inline: contain;
  }

  .corp-table {
    width: 100%;
    min-width: 920px;
    border-collapse: collapse;
    font-size: 13px;
    text-align: left;
    font-variant-numeric: tabular-nums;
  }

  .corp-table thead th {
    padding: 10px 12px;
    background: var(--c-bg-subtle);
    border-bottom: 1px solid var(--c-border);
    font-size: 10.5px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.045em;
    color: var(--c-text-muted);
    white-space: nowrap;
  }

  .corp-table tbody td {
    padding: 11px 12px;
    border-bottom: 1px solid #f1f5f9;
    color: var(--c-text-secondary);
    vertical-align: middle;
    line-height: 1.45;
  }

  .corp-table tbody tr:nth-child(even) {
    background: #fcfdff;
  }

  .corp-table tbody tr:last-child td {
    border-bottom: none;
  }

  .corp-table tbody tr:hover {
    background: #f1f5f9;
  }

  .corp-order-no {
    font-weight: 700;
    color: var(--c-blue);
    white-space: nowrap;
  }

  .corp-cell-main {
    font-weight: 600;
    color: var(--c-navy);
  }

  .corp-cell-sub {
    display: block;
    font-size: 11px;
    color: var(--c-text-muted);
    margin-top: 2px;
  }

  .corp-action-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 30px;
    height: 30px;
    border-radius: 6px;
    border: 1px solid var(--c-border-strong);
    background: var(--c-surface);
    color: var(--c-text-secondary);
    text-decoration: none;
    transition: all 0.15s ease;
  }

  .corp-action-icon:hover {
    border-color: var(--c-blue);
    color: var(--c-blue);
    background: #eff6ff;
  }

  /* Responsive */
  @media (max-width: 1200px) {
    .corp-kpi-strip {
      grid-template-columns: repeat(3, minmax(0, 1fr));
    }
    .corp-kpi-cell {
      border-bottom: 1px solid var(--c-border);
    }
    .corp-kpi-cell:nth-child(3n) {
      border-right: none;
    }
    .corp-kpi-cell:nth-last-child(-n+2) {
      border-bottom: none;
    }
  }

  @media (max-width: 900px) {
    .corp-grid-2,
    .corp-ops-strip {
      grid-template-columns: 1fr;
    }
  }

  @media (max-width: 680px) {
    .corp-header {
      align-items: stretch;
      flex-direction: column;
    }
    .corp-header-actions {
      width: 100%;
    }
    .corp-header-actions .corp-btn {
      flex: 1 1 160px;
    }
    .corp-kpi-strip {
      grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .corp-kpi-cell {
      border-right: 1px solid var(--c-border) !important;
      border-bottom: 1px solid var(--c-border) !important;
    }
    .corp-kpi-cell:nth-child(2n) {
      border-right: none !important;
    }
    .corp-kpi-cell:last-child {
      grid-column: 1 / -1;
      border-right: none !important;
      border-bottom: none !important;
    }
    .corp-ops-item {
      flex-direction: column;
      align-items: flex-start;
    }
  }

  @media (max-width: 420px) {
    .corp-kpi-strip {
      grid-template-columns: 1fr;
    }
    .corp-kpi-cell {
      border-right: none !important;
    }
  }
</style>

<div class="corp-dash">
  <!-- Corporate Header -->
  <div class="corp-header">
    <div>
      <div class="corp-header-eyebrow">
        <i class="fa-solid fa-layer-group"></i>
        <span>ERP MNA &bull; Ringkasan Eksekutif</span>
      </div>
      <h1>Monitoring Operasional Terpadu</h1>
      <p>Ringkasan real-time pesanan, persediaan kontainer, produksi vendor, dan pengiriman</p>
    </div>
    <div class="corp-header-actions">
      <a href="leads.php" class="corp-btn corp-btn-primary">
        <i class="fa-solid fa-plus"></i> Buat Pesanan dari Lead
      </a>
      <a href="reports.php" class="corp-btn corp-btn-outline">
        <i class="fa-solid fa-download"></i> Ekspor Laporan
      </a>
    </div>
  </div>

  <!-- Unified KPI Strip -->
  <div class="corp-kpi-strip">
    <div class="corp-kpi-cell tone-blue">
      <div class="corp-kpi-top">
        <span class="corp-kpi-label">Pesanan Aktif</span>
        <span class="corp-kpi-icon"><i class="fa-solid fa-cart-flatbed"></i></span>
      </div>
      <div class="corp-kpi-value"><?= number_format((int) ($metrics['active_orders'] ?? 0)) ?></div>
      <div class="corp-kpi-sub"><strong class="blue"><i class="fa-solid fa-clock"></i> Diproses sistem</strong></div>
    </div>

    <div class="corp-kpi-cell tone-indigo">
      <div class="corp-kpi-top">
        <span class="corp-kpi-label">Unit PO Berjalan</span>
        <span class="corp-kpi-icon indigo"><i class="fa-solid fa-industry"></i></span>
      </div>
      <div class="corp-kpi-value"><?= number_format((int) ($metrics['po_in_production'] ?? 0)) ?></div>
      <div class="corp-kpi-sub">Disetujui, dikirim, atau produksi</div>
    </div>

    <div class="corp-kpi-cell tone-green">
      <div class="corp-kpi-top">
        <span class="corp-kpi-label">Kontainer Tersedia</span>
        <span class="corp-kpi-icon green"><i class="fa-solid fa-boxes-stacked"></i></span>
      </div>
      <div class="corp-kpi-value"><?= number_format((int) ($metrics['available_containers'] ?? 0)) ?></div>
      <div class="corp-kpi-sub"><strong class="green"><i class="fa-solid fa-circle-check"></i> Siap dialokasikan</strong></div>
    </div>

    <div class="corp-kpi-cell tone-purple">
      <div class="corp-kpi-top">
        <span class="corp-kpi-label">Siap Kirim</span>
        <span class="corp-kpi-icon purple"><i class="fa-solid fa-truck-ramp-box"></i></span>
      </div>
      <div class="corp-kpi-value"><?= number_format((int) ($metrics['ready_to_ship_orders'] ?? 0)) ?></div>
      <div class="corp-kpi-sub"><strong class="purple"><i class="fa-solid fa-truck-fast"></i> Siap dipickup</strong></div>
    </div>

    <div class="corp-kpi-cell tone-amber">
      <div class="corp-kpi-top">
        <span class="corp-kpi-label">Selisih Ongkir</span>
        <span class="corp-kpi-icon amber"><i class="fa-solid fa-receipt"></i></span>
      </div>
      <div class="corp-kpi-value currency"><?= App\Helpers\rupiah($metrics['shipping_diff'] ?? 0) ?></div>
      <div class="corp-kpi-sub"><?= App\Helpers\format_selisih_ongkir($metrics['shipping_diff'] ?? 0) ?></div>
    </div>
  </div>

  <!-- Operational Quick Strip -->
  <?php $hasComplaints = Gate::allows('orders.complaints'); ?>
  <div class="corp-ops-strip <?= $hasComplaints ? '' : 'single' ?>">
    <div class="corp-ops-item">
      <div class="corp-ops-info">
        <div class="corp-ops-badge"><i class="fa-solid fa-handshake"></i></div>
        <div>
          <div class="corp-ops-title">Pesanan Vendor</div>
          <div class="corp-ops-desc">Pesanan aktif dengan vendor terpilih: <strong><?= number_format((int) ($metrics['vendor_orders'] ?? 0)) ?></strong></div>
        </div>
      </div>
      <a href="orders.php?status=Request" class="corp-btn corp-btn-outline corp-btn-sm">Buka Antrian</a>
    </div>

    <?php if ($hasComplaints): ?>
    <div class="corp-ops-item is-warning">
      <div class="corp-ops-info">
        <div class="corp-ops-badge"><i class="fa-solid fa-triangle-exclamation"></i></div>
        <div>
          <div class="corp-ops-title">Keluhan Belum Selesai</div>
          <div class="corp-ops-desc"><strong><?= number_format((int) ($metrics['pending_complaints'] ?? 0)) ?></strong> keluhan menunggu solusi</div>
        </div>
      </div>
      <a href="orders.php?complaints=1" class="corp-btn corp-btn-outline corp-btn-sm">Lihat Keluhan</a>
    </div>
    <?php endif; ?>
  </div>

  <!-- Breakdown Grid -->
  <div class="corp-grid-2">
    <section class="corp-section">
      <div class="corp-section-head">
        <h3 class="corp-section-title"><i class="fa-solid fa-chart-bar"></i> Status Pesanan</h3>
        <a href="orders.php" class="corp-btn corp-btn-outline corp-btn-sm">Buka Order</a>
      </div>
      <div class="corp-section-body">
        <?php $renderBreakdown($breakdown['orders'] ?? [], ['Draft' => 'Draft', 'Diproses' => 'Diproses', 'Request' => 'Request ke vendor', 'Menunggu Dikirim' => 'Menunggu dikirim', 'Menunggu Kontainer' => 'Menunggu unit', 'Barang Ready' => 'Barang ready', 'Pick Up' => 'Sudah pickup', 'Dalam Perjalanan' => 'Dalam perjalanan', 'Sampai' => 'Sampai', 'Complete' => 'Selesai', 'Siap Kirim' => 'Siap kirim', 'Shipped' => 'Dikirim', 'Completed' => 'Selesai', 'Cancelled' => 'Dibatalkan'], 'Belum ada pesanan tercatat. Buat pesanan dari lead untuk mulai memantau status.', 'primary'); ?>
      </div>
    </section>

    <section class="corp-section">
      <div class="corp-section-head">
        <h3 class="corp-section-title"><i class="fa-solid fa-cubes"></i> Status Kontainer</h3>
        <a href="stock.php" class="corp-btn corp-btn-outline corp-btn-sm">Buka Stok</a>
      </div>
      <div class="corp-section-body">
        <?php $renderBreakdown($breakdown['containers'] ?? [], ['Available' => 'Tersedia', 'Reserved' => 'Terpesan', 'Ready to Ship' => 'Siap kirim', 'Shipped' => 'Dikirim', 'Returned' => 'Dikembalikan', 'Damaged' => 'Rusak'], 'Belum ada kontainer tercatat. Tambahkan stok kontainer untuk memantau ketersediaan.', 'navy'); ?>
      </div>
    </section>
  </div>

  <!-- Recent Orders Table -->
  <section class="corp-section">
    <div class="corp-section-head">
      <h3 class="corp-section-title"><i class="fa-solid fa-list-check"></i> Pesanan Terbaru</h3>
      <a href="orders.php" class="corp-btn corp-btn-outline corp-btn-sm">Lihat Semua Order</a>
    </div>
    <div class="corp-table-wrap">
      <table class="corp-table">
        <thead>
          <tr>
            <th>Nomor Order</th>
            <th>Mitra / Penerima</th>
            <th>Brand</th>
            <th>Jenis Order</th>
            <th>Vendor</th>
            <th>Jadwal Kirim</th>
            <th>Kontainer</th>
            <th>Status</th>
            <th style="text-align:center;">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($recentOrders as $ord): ?>
            <tr>
              <td class="corp-order-no"><?= Response::e((string) ($ord['order_number'] ?? '-')) ?></td>
              <td>
                <span class="corp-cell-main"><?= Response::e((string) ($ord['lead_name'] ?? '-')) ?></span>
                <span class="corp-cell-sub"><?= Response::e((string) ($ord['mitra_id'] ?? '-')) ?></span>
              </td>
              <td><?= Response::e((string) ($ord['brand_name'] ?? '-')) ?></td>
              <td><?= Response::e(($ord['fulfillment_type'] ?? '') === 'Booth Kayu' ? 'Booth Kayu' : 'Booth Kontainer') ?></td>
              <td><?= Response::e((string) ($ord['vendor_name'] ?? '-')) ?></td>
              <td style="white-space:nowrap;"><?= App\Helpers\tgl_indo($ord['delivery_date'] ?? null) ?></td>
              <td>
                <span class="corp-cell-main"><?= Response::e((string) ($ord['container_code'] ?? 'Belum Ditentukan')) ?></span>
                <span class="corp-cell-sub"><?= Response::e((string) ($ord['container_size'] ?? '-')) ?></span>
              </td>
              <td><?= App\Helpers\badge_status((string) ($ord['status'] ?? ''), 'order') ?></td>
              <td style="text-align:center;">
                <a href="orders.php?search=<?= urlencode((string) ($ord['order_number'] ?? '')) ?>" class="corp-action-icon" title="Lihat Detail Order">
                  <i class="fa-solid fa-eye"></i>
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if ($recentOrders === []): ?>
            <tr>
              <td colspan="9" style="padding:32px; text-align:center; color:var(--c-text-muted);">
                Belum ada pesanan paket. <a href="leads.php" style="color:var(--c-blue); font-weight:600; text-decoration:none;">Buat pesanan dari lead</a>.
              </td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>
</div>
<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
