<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Response;
use App\Services\MaterialPurchaseService;

$preview = MaterialPurchaseService::sharedDay((string)($_GET['token'] ?? ''));
if (!$preview) Response::abort(404, 'Tautan laporan transaksi tidak ditemukan atau masa berlakunya telah berakhir.');

$h = static fn(mixed $value): string => Response::e((string)$value);
$money = static fn(mixed $value): string => 'Rp ' . number_format((float)$value, 0, ',', '.');
$total = array_sum(array_map(static fn(array $row): float => (float)$row['total_amount'], $preview['rows']));
$formatDate = static fn(string $value): string => date('d/m/Y', strtotime($value));

$txCount = count($preview['rows']);
$accurateCount = count(array_filter($preview['rows'], static fn(array $row): bool => !empty($row['accurate_entered'])));
$arrivedCount = count(array_filter($preview['rows'], static fn(array $row): bool => ($row['status'] ?? '') === 'Sampai'));
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Rekapitulasi Pembelian Barang <?= $h($formatDate($preview['date'])) ?> — ERP MNA</title>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;1,9..40,400&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

  <style>
    :root {
      --navy: #0f172a;
      --navy-mid: #172554;
      --indigo: #1e3a8a;
      --primary: #2563eb;
      --primary-hover: #1d4ed8;
      --primary-subtle: #eff6ff;
      --bg: #f4f7fb;
      --surface: #ffffff;
      --surface-muted: #f8fafc;
      --border: #e2e8f0;
      --border-strong: #cbd5e1;
      --text: #0f172a;
      --text-secondary: #334155;
      --text-muted: #64748b;
      --good-bg: #f0fdf4;
      --good-text: #166534;
      --good-border: #bbf7d0;
      --warn-bg: #fffbeb;
      --warn-text: #92400e;
      --warn-border: #fde68a;
      --neutral-bg: #f1f5f9;
      --neutral-text: #475569;
      --neutral-border: #cbd5e1;
    }

    *, *::before, *::after {
      box-sizing: border-box;
      margin: 0;
      padding: 0;
    }

    html {
      scroll-behavior: smooth;
    }

    /* Background dot-matrix halus tanpa gradient agar tidak polos */
    body {
      min-height: 100dvh;
      background-color: var(--bg);
      background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='20' height='20' viewBox='0 0 20 20'%3E%3Ccircle cx='1' cy='1' r='1' fill='%2364748b' fill-opacity='0.14'/%3E%3C/svg%3E");
      background-size: 20px 20px;
      color: var(--text);
      font-family: 'DM Sans', -apple-system, BlinkMacSystemFont, sans-serif;
      font-size: 13.5px;
      line-height: 1.5;
      -webkit-font-smoothing: antialiased;
    }

    :where(a, button, [tabindex]):focus-visible {
      outline: 2px solid var(--primary);
      outline-offset: 2px;
    }

    .report-shell {
      min-height: 100dvh;
      display: flex;
      flex-direction: column;
    }

    /* ===========================
       HEADER / MASTHEAD LAPORAN
       =========================== */
    .masthead {
      background-color: var(--navy);
      background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='36' height='36' viewBox='0 0 36 36'%3E%3Cpath d='M36 0H0v36' fill='none' stroke='%23ffffff' stroke-opacity='0.035' stroke-width='1'/%3E%3C/svg%3E");
      background-size: 36px 36px;
      color: #ffffff;
      border-bottom: 3px solid var(--primary);
    }

    .masthead-inner {
      width: 100%;
      max-width: 1380px;
      margin-inline: auto;
      padding: 20px clamp(16px, 3vw, 32px);
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 20px;
      flex-wrap: wrap;
    }

    .brand-block {
      display: flex;
      align-items: center;
      gap: 14px;
      min-width: 0;
    }

    .brand-mark {
      width: 42px;
      height: 42px;
      flex-shrink: 0;
      border-radius: 8px;
      background-color: var(--navy-mid);
      border: 1px solid rgba(147, 197, 253, 0.25);
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 18px;
      color: #93c5fd;
    }

    .brand-copy {
      min-width: 0;
    }

    .doc-kicker {
      font-size: 11px;
      font-weight: 600;
      letter-spacing: 0.08em;
      text-transform: uppercase;
      color: #93c5fd;
      margin-bottom: 2px;
    }

    .masthead h1 {
      font-size: clamp(18px, 1.8vw, 22px);
      font-weight: 700;
      letter-spacing: -0.02em;
      line-height: 1.25;
      color: #ffffff;
    }

    .masthead-actions {
      display: flex;
      align-items: center;
      gap: 10px;
      flex-wrap: wrap;
    }

    .period-box {
      min-height: 38px;
      display: inline-flex;
      align-items: center;
      gap: 8px;
      padding: 7px 13px;
      border-radius: 6px;
      background-color: var(--navy-mid);
      border: 1px solid rgba(147, 197, 253, 0.22);
      color: #cbd5e1;
      font-size: 13px;
    }

    .period-box strong {
      color: #ffffff;
      font-weight: 600;
      font-variant-numeric: tabular-nums;
    }

    .btn-print {
      min-height: 38px;
      appearance: none;
      display: inline-flex;
      align-items: center;
      gap: 8px;
      padding: 7px 14px;
      border-radius: 6px;
      border: 1px solid #ffffff;
      background-color: #ffffff;
      color: var(--navy);
      font-family: inherit;
      font-size: 13px;
      font-weight: 600;
      cursor: pointer;
      transition: background-color 0.15s ease, color 0.15s ease;
    }

    .btn-print:hover {
      background-color: var(--primary-subtle);
      border-color: var(--primary-subtle);
      color: var(--primary-hover);
    }

    .masthead :focus-visible {
      outline-color: #93c5fd;
    }

    /* ===========================
       KONTEN UTAMA
       =========================== */
    .report-body {
      flex: 1;
      width: 100%;
      max-width: 1380px;
      margin-inline: auto;
      padding: 24px clamp(16px, 3vw, 32px) 36px;
      display: flex;
      flex-direction: column;
      gap: 18px;
    }

    /* Panel Ringkasan Terpadu (4 Kolom Sekat Garis Tipis) */
    .summary-strip {
      background-color: var(--surface);
      border: 1px solid var(--border);
      border-radius: 8px;
      box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
      display: grid;
      grid-template-columns: 1.25fr 1fr 1fr 1fr;
    }

    .summary-cell {
      padding: 18px 22px;
      border-right: 1px solid var(--border);
      display: flex;
      flex-direction: column;
      gap: 4px;
      min-width: 0;
    }

    .summary-cell:last-child {
      border-right: 0;
    }

    .summary-cell.is-primary {
      background-color: #fcfdff;
    }

    .summary-label {
      font-size: 11.5px;
      font-weight: 600;
      text-transform: uppercase;
      letter-spacing: 0.04em;
      color: var(--text-muted);
    }

    .summary-value {
      font-size: clamp(20px, 1.7vw, 24px);
      font-weight: 700;
      color: var(--navy);
      font-variant-numeric: tabular-nums;
      letter-spacing: -0.02em;
      line-height: 1.25;
      word-break: break-word;
    }

    .summary-cell.is-primary .summary-value {
      color: var(--indigo);
    }

    .summary-note {
      font-size: 12px;
      color: var(--text-muted);
      line-height: 1.4;
    }

    /* ===========================
       PANEL TABEL RINCIAN
       =========================== */
    .sheet {
      background-color: var(--surface);
      border: 1px solid var(--border);
      border-radius: 8px;
      box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
      overflow: hidden;
      display: flex;
      flex-direction: column;
    }

    .sheet-header {
      padding: 16px 22px;
      border-bottom: 1px solid var(--border);
      background-color: var(--surface);
      display: flex;
      align-items: baseline;
      justify-content: space-between;
      gap: 12px;
      flex-wrap: wrap;
    }

    .sheet-title {
      font-size: 15px;
      font-weight: 700;
      color: var(--navy);
      letter-spacing: -0.01em;
    }

    .sheet-meta {
      font-size: 12.5px;
      color: var(--text-muted);
      font-variant-numeric: tabular-nums;
    }

    .table-wrap {
      width: 100%;
      overflow-x: auto;
      -webkit-overflow-scrolling: touch;
      scrollbar-color: var(--border-strong) var(--surface-muted);
    }

    table {
      width: 100%;
      border-collapse: collapse;
      min-width: 1020px;
      font-size: 13px;
      font-variant-numeric: tabular-nums;
    }

    thead th {
      background-color: var(--surface-muted);
      color: var(--text-muted);
      font-size: 11px;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.045em;
      padding: 11px 16px;
      border-bottom: 1px solid var(--border);
      text-align: left;
      white-space: nowrap;
    }

    thead th.col-right,
    tbody td.col-right,
    tfoot td.col-right {
      text-align: right;
    }

    tbody tr {
      border-bottom: 1px solid var(--border);
      transition: background-color 0.12s ease;
    }

    tbody tr:last-child {
      border-bottom: 0;
    }

    tbody tr:hover {
      background-color: #f8fafc;
    }

    tbody td {
      padding: 15px 16px;
      vertical-align: top;
      color: var(--text-secondary);
      line-height: 1.45;
    }

    tfoot td {
      padding: 14px 16px;
      background-color: var(--surface-muted);
      border-top: 2px solid var(--border-strong);
      font-weight: 700;
      color: var(--navy);
    }

    /* Nomor Transaksi & Sub-rincian Item */
    .tx-code {
      font-size: 13.5px;
      font-weight: 700;
      color: var(--navy);
      letter-spacing: -0.01em;
    }

    .test-data-note {
      display: inline-block;
      margin-top: 4px;
      padding: 3px 7px;
      border: 1px solid var(--warn-border);
      border-radius: 4px;
      background: var(--warn-bg);
      color: var(--warn-text);
      font-size: 10px;
      font-weight: 700;
      letter-spacing: .02em;
    }

    .item-list {
      margin-top: 8px;
      border-top: 1px solid var(--border);
      list-style: none;
    }

    .item-row {
      display: flex;
      justify-content: space-between;
      align-items: baseline;
      gap: 14px;
      padding: 6px 0;
      border-bottom: 1px dashed var(--border);
      font-size: 12.5px;
    }

    .item-row:last-child {
      border-bottom: 0;
      padding-bottom: 0;
    }

    .item-main {
      min-width: 0;
      color: var(--text-secondary);
    }

    .item-name {
      font-weight: 600;
      color: var(--text);
    }

    .item-calc {
      color: var(--text-muted);
      font-size: 12px;
      margin-left: 4px;
      white-space: nowrap;
    }

    .item-subtotal {
      flex-shrink: 0;
      font-weight: 600;
      color: var(--navy);
      white-space: nowrap;
    }

    .vendor-name {
      font-weight: 600;
      color: var(--navy);
      margin-bottom: 2px;
    }

    .pic-text {
      font-size: 12px;
      color: var(--text-muted);
    }

    .fund-source {
      font-weight: 500;
      color: var(--text-secondary);
    }

    .money {
      white-space: nowrap;
      font-weight: 700;
      font-size: 13.5px;
      color: var(--navy);
    }

    .money-grand {
      font-size: 15px;
      color: var(--indigo);
    }

    /* Tag Status Ringkas */
    .status-stack {
      display: flex;
      flex-direction: column;
      align-items: flex-start;
      gap: 5px;
    }

    .tag {
      display: inline-block;
      padding: 3px 8px;
      border-radius: 4px;
      background-color: var(--neutral-bg);
      border: 1px solid var(--neutral-border);
      color: var(--neutral-text);
      font-size: 11.5px;
      font-weight: 600;
      line-height: 1.35;
      white-space: nowrap;
    }

    .tag-good {
      background-color: var(--good-bg);
      border-color: var(--good-border);
      color: var(--good-text);
    }

    .tag-warn {
      background-color: var(--warn-bg);
      border-color: var(--warn-border);
      color: var(--warn-text);
    }

    .empty-state {
      padding: 48px 24px;
      text-align: center;
      color: var(--text-muted);
      font-size: 13.5px;
    }

    /* ===========================
       FOOTER DOKUMEN
       =========================== */
    .report-footer {
      background-color: var(--surface);
      border-top: 1px solid var(--border);
      color: var(--text-muted);
      font-size: 12px;
    }

    .report-footer-inner {
      width: 100%;
      max-width: 1380px;
      margin-inline: auto;
      padding: 14px clamp(16px, 3vw, 32px);
      display: flex;
      justify-content: space-between;
      align-items: center;
      flex-wrap: wrap;
      gap: 8px;
    }

    /* ===========================
       RESPONSIVE
       =========================== */
    @media (max-width: 960px) {
      .summary-strip {
        grid-template-columns: repeat(2, minmax(0, 1fr));
      }

      .summary-cell:nth-child(2) {
        border-right: 0;
      }

      .summary-cell:nth-child(1),
      .summary-cell:nth-child(2) {
        border-bottom: 1px solid var(--border);
      }
    }

    @media (max-width: 560px) {
      .summary-strip {
        grid-template-columns: 1fr;
      }

      .summary-cell {
        border-right: 0;
        border-bottom: 1px solid var(--border);
        padding: 15px 18px;
      }

      .summary-cell:last-child {
        border-bottom: 0;
      }

      .masthead-actions {
        width: 100%;
      }

      .period-box,
      .btn-print {
        flex: 1 1 auto;
        justify-content: center;
      }

      .item-row {
        flex-direction: column;
        gap: 2px;
      }
    }

    /* ===========================
       PRINT / EXPORT PDF
       =========================== */
    @media print {
      body {
        background-color: #ffffff;
        background-image: none;
        font-size: 12px;
      }

      .masthead {
        background-color: var(--navy) !important;
        background-image: none !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
      }

      .btn-print {
        display: none;
      }

      .report-body {
        padding: 16px 0 20px;
        gap: 14px;
      }

      .summary-strip,
      .sheet {
        box-shadow: none;
      }

      .table-wrap {
        overflow: visible;
      }

      table {
        min-width: 0;
      }

      thead {
        display: table-header-group;
      }

      tr {
        break-inside: avoid;
      }
    }
  </style>
</head>
<body>
<div class="report-shell">
  <header class="masthead">
    <div class="masthead-inner">
      <div class="brand-block">
        <div class="brand-mark" aria-hidden="true">
          <i class="fa-solid fa-cubes-stacked"></i>
        </div>
        <div class="brand-copy">
          <div class="doc-kicker">ERP MNA &middot; Laporan Harian Pengadaan</div>
          <h1>Rekapitulasi Pembelian Barang</h1>
        </div>
      </div>

      <div class="masthead-actions">
        <div class="period-box">
          <i class="fa-regular fa-calendar" aria-hidden="true"></i>
          <span>Periode Laporan:</span>
          <strong><?= $h($formatDate($preview['date'])) ?></strong>
        </div>
        <button type="button" class="btn-print" onclick="window.print()">
          <i class="fa-solid fa-print" aria-hidden="true"></i>
          Cetak Laporan
        </button>
      </div>
    </div>
  </header>

  <main class="report-body">
    <section class="summary-strip" aria-label="Ringkasan Eksekutif">
      <div class="summary-cell is-primary">
        <span class="summary-label">Total Nilai Pengadaan</span>
        <strong class="summary-value"><?= $money($total) ?></strong>
        <span class="summary-note">Akumulasi nilai pembelian pada tanggal laporan</span>
      </div>

      <div class="summary-cell">
        <span class="summary-label">Volume Transaksi</span>
        <strong class="summary-value"><?= number_format($txCount, 0, ',', '.') ?> Nota / PO</strong>
        <span class="summary-note">Jumlah transaksi pembelian yang tercatat</span>
      </div>

      <div class="summary-cell">
        <span class="summary-label">Realisasi Penerimaan</span>
        <strong class="summary-value"><?= number_format($arrivedCount, 0, ',', '.') ?> dari <?= number_format($txCount, 0, ',', '.') ?></strong>
        <span class="summary-note">Transaksi dengan status barang telah sampai</span>
      </div>

      <div class="summary-cell">
        <span class="summary-label">Verifikasi Pembukuan</span>
        <strong class="summary-value"><?= number_format($accurateCount, 0, ',', '.') ?> dari <?= number_format($txCount, 0, ',', '.') ?></strong>
        <span class="summary-note">Transaksi telah terinput ke sistem Accurate</span>
      </div>
    </section>

    <section class="sheet">
      <div class="sheet-header">
        <h2 class="sheet-title">Rincian Transaksi &amp; Daftar Item</h2>
        <span class="sheet-meta">
          <?= number_format($txCount, 0, ',', '.') ?> transaksi tercatat &middot; Tanggal <?= $h($formatDate($preview['date'])) ?>
        </span>
      </div>

      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th style="width: 34%;">No. Transaksi &amp; Rincian Item</th>
              <th>Vendor &amp; PIC Logistik</th>
              <th>Sumber Dana</th>
              <th>Status Barang</th>
              <th>Pembayaran &amp; Accurate</th>
              <th>Kondisi Fisik</th>
              <th class="col-right">Nilai Transaksi</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($preview['rows'] as $row): ?>
            <tr>
              <td>
                <div class="tx-code"><?= $h($row['purchase_number']) ?></div>
                <?php if(str_starts_with((string)($row['notes']??''),'DATA UJI')): ?><div class="test-data-note">DATA UJI · bukan transaksi riil</div><?php endif; ?>
                <?php if (!empty($row['items'])): ?>
                  <ul class="item-list">
                    <?php foreach ($row['items'] as $item): ?>
                      <?php $unit = trim((string)($item['unit_name'] ?? '')); ?>
                      <li class="item-row">
                        <div class="item-main">
                          <span class="item-name"><?= $h($item['item_name']) ?></span>
                          <span class="item-calc">
                            (<?= number_format((float)$item['quantity'], 3, ',', '.') ?><?= $unit !== '' ? ' ' . $h($unit) : '' ?> &times; <?= $money($item['unit_price']) ?>)
                          </span>
                        </div>
                        <span class="item-subtotal"><?= $money($item['line_total']) ?></span>
                      </li>
                    <?php endforeach; ?>
                  </ul>
                <?php endif; ?>
              </td>
              <td>
                <div class="vendor-name"><?= $h($row['vendor_name']) ?></div>
                <div class="pic-text">PIC: <?= $h($row['logistics_pic_name'] ?? '—') ?></div>
              </td>
              <td>
                <span class="fund-source"><?= $h($row['fund_source']) ?></span>
              </td>
              <td>
                <span class="tag <?= ($row['status'] ?? '') === 'Sampai' ? 'tag-good' : '' ?>">
                  <?= $h($row['status']) ?>
                </span>
              </td>
              <td>
                <div class="status-stack">
                  <span class="tag <?= ($row['payment_status'] ?? 'Lunas') === 'Lunas' ? 'tag-good' : 'tag-warn' ?>">
                    Pembayaran: <?= $h($row['payment_status'] ?? 'Lunas') ?>
                  </span>
                  <span class="tag <?= !empty($row['accurate_entered']) ? 'tag-good' : 'tag-warn' ?>">
                    Accurate: <?= !empty($row['accurate_entered']) ? 'Sudah Dicatat' : 'Belum Dicatat' ?>
                  </span>
                </div>
              </td>
              <td>
                <span class="tag <?= ($row['goods_condition'] ?? '') === 'Layak' ? 'tag-good' : (($row['goods_condition'] ?? '') === 'Perlu Perbaikan' ? 'tag-warn' : '') ?>">
                  <?= $h($row['goods_condition'] ?? (!empty($row['goods_checked']) ? 'Sudah Diperiksa' : 'Belum Diperiksa')) ?>
                </span>
              </td>
              <td class="col-right money"><?= $money($row['total_amount']) ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$preview['rows']): ?>
            <tr>
              <td colspan="7" class="empty-state">
                Tidak terdapat transaksi pembelian barang yang tercatat pada tanggal <?= $h($formatDate($preview['date'])) ?>.
              </td>
            </tr>
          <?php endif; ?>
          </tbody>
          <?php if ($preview['rows']): ?>
          <tfoot>
            <tr>
              <td colspan="6" class="col-right">
                Total Nilai Pembelian (<?= number_format($txCount, 0, ',', '.') ?> Transaksi)
              </td>
              <td class="col-right money money-grand"><?= $money($total) ?></td>
            </tr>
          </tfoot>
          <?php endif; ?>
        </table>
      </div>
    </section>
  </main>

  <footer class="report-footer">
    <div class="report-footer-inner">
      <span>Dokumen laporan ini diterbitkan melalui sistem ERP MNA untuk keperluan peninjauan manajemen.</span>
      <span>Tautan bersifat baca-saja dan berlaku selama 7 hari sejak diterbitkan.</span>
    </div>
  </footer>
</div>
</body>
</html>