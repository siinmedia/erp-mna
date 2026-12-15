<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Gate;
use App\Core\Response;
use App\Core\Session;
use App\Services\MaterialPurchaseService;

Auth::requireAuth();
Gate::authorize('material_purchases.view');

$canManage = Gate::allows('material_purchases.manage');
$canLogistics = Gate::allows('material_purchases.logistics');
$canFinance = Gate::allows('material_purchases.finance');
$isDeveloper = Auth::roleSlug() === 'developer';
$h = static fn (mixed $v): string => Response::e((string) $v);
$money = static fn (mixed $v): string => 'Rp ' . number_format((float) $v, 0, ',', '.');
$vendors = MaterialPurchaseService::purchaseVendors();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::verifyOrFail();
    try {
        if (($_POST['action'] ?? '') === 'create') {
            Gate::authorize('material_purchases.manage');
            $id = MaterialPurchaseService::create($_POST);
            Session::flash('success', 'Transaksi pembelian berhasil disimpan.');
            $created = MaterialPurchaseService::find($id);
            if (!$created) throw new RuntimeException('Transaksi tersimpan, tetapi detailnya belum dapat dibuka.');
            Response::redirect('/purchase.php?no=' . rawurlencode((string)$created['purchase_number']));
        }
        if (($_POST['action'] ?? '') === 'share') {
            Gate::authorize('material_purchases.manage');
            $token = MaterialPurchaseService::createShareLink((string) ($_POST['purchase_date'] ?? ''));
            Session::flash('success', 'Tautan preview harian dibuat. Salin tautan ini untuk dibagikan.');
            Response::redirect('/material-purchases.php?share=' . rawurlencode($token));
        }
        if (($_POST['action'] ?? '') === 'quick_update') {
            $updates = [];
            if (array_key_exists('accurate_entered', $_POST)) {
                Gate::authorize('material_purchases.finance');
                $updates['accurate_entered'] = $_POST['accurate_entered'];
            }
            if (array_key_exists('goods_condition', $_POST)) {
                Gate::authorize('material_purchases.logistics');
                $updates['goods_condition'] = $_POST['goods_condition'];
            }
            if (!$updates) throw new RuntimeException('Tidak ada bagian yang dapat diperbarui oleh akun ini.');
            MaterialPurchaseService::update((int)($_POST['purchase_id'] ?? 0), $updates);
            Session::flash('success', array_key_exists('accurate_entered', $updates)
                ? 'Checklist Accurate tersimpan. Perubahan selanjutnya hanya dapat dilakukan Developer.'
                : 'Checklist pembelian berhasil disimpan.');
            Response::redirect('/material-purchases.php?from=' . rawurlencode((string)($_POST['return_from'] ?? date('Y-m-01'))) . '&to=' . rawurlencode((string)($_POST['return_to'] ?? date('Y-m-d'))));
        }
        throw new RuntimeException('Aksi tidak dikenali.');
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$from = trim((string) ($_GET['from'] ?? date('Y-m-01')));
$to = trim((string) ($_GET['to'] ?? date('Y-m-d')));
$dailyDate = trim((string) ($_GET['day'] ?? date('Y-m-d')));
$dailyDateObject = DateTimeImmutable::createFromFormat('!Y-m-d', $dailyDate);
if (!$dailyDateObject || $dailyDateObject->format('Y-m-d') !== $dailyDate) $dailyDate = date('Y-m-d');
$status = trim((string) ($_GET['status'] ?? ''));
$search = trim((string) ($_GET['search'] ?? ''));

foreach (['from' => &$from, 'to' => &$to] as &$dateFilter) {
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $dateFilter);
    if (!$d || $d->format('Y-m-d') !== $dateFilter) {
        $dateFilter = '';
    }
}
unset($dateFilter);
if (isset($_GET['daily_filter'])) {
    $from = $dailyDate;
    $to = $dailyDate;
}

$filters = [
    'from' => $from,
    'to' => $to,
    'status' => $status,
    'search' => $search,
];
$rows = MaterialPurchaseService::list($filters);
$pendingChecklistAlerts = MaterialPurchaseService::pendingChecklistAlerts();
$newMode = isset($_GET['new']) && $canManage;

$shareUrl = '';
if (!empty($_GET['share']) && preg_match('/^[a-f0-9]{48}$/', (string) $_GET['share'])) {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $shareUrl = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '/material-purchase-share.php?token=' . rawurlencode((string) $_GET['share']);
}

$pageTitle = 'Daftar Pembelian';
$activeMenu = 'material_purchases';
$pageClass = 'material-purchases-page';
ob_start();
?>
<style>
  body.material-purchases-page .app-content {
    max-width: none;
  }

  .mp-page {
    --mp-bg: #ffffff;
    --mp-surface: #f8fafc;
    --mp-border: #dce4ec;
    --mp-input-border: #cad5e1;
    --mp-text: #1e293b;
    --mp-text-muted: #64748b;
    --mp-primary: #1d3348;
    --mp-primary-hover: #142536;
    --mp-accent: #174f7a;
    --mp-focus: rgba(29, 51, 72, 0.16);
    --mp-radius: 10px;
    --mp-radius-sm: 7px;

    display: grid;
    gap: 18px;
    color: var(--mp-text);
  }

  .mp-page,
  .mp-page *,
  .mp-page *::before,
  .mp-page *::after {
    box-sizing: border-box;
  }

  .mp-page [hidden] { display: none !important; }

  .mp-page input,
  .mp-page select,
  .mp-page textarea,
  .mp-page button {
    font-family: inherit;
    font-size: 14px;
  }

  /* Header */
  .mp-head {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 16px;
    flex-wrap: wrap;
  }

  .mp-head h1 {
    margin: 0 0 4px;
    font-size: clamp(22px, 2.5vw, 26px);
    line-height: 1.2;
    letter-spacing: -0.025em;
    color: #0f172a;
  }

  .mp-head p {
    margin: 0;
    color: var(--mp-text-muted);
    font-size: 14px;
  }

  .mp-actions {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
  }

  /* Panel & Typography */
  .mp-panel {
    background: var(--mp-bg);
    border: 1px solid var(--mp-border);
    border-radius: var(--mp-radius);
    padding: 20px;
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.03);
  }

  .mp-title {
    margin: 0 0 14px;
    font-size: 16px;
    font-weight: 700;
    color: #0f172a;
  }

  .mp-subtitle {
    margin: 22px 0 10px;
    font-size: 14px;
    font-weight: 700;
    color: #20384e;
  }

  .mp-note {
    margin: 0;
    color: var(--mp-text-muted);
    font-size: 12px;
    line-height: 1.45;
  }

  /* Alerts & Notes */
  .mp-error {
    padding: 12px 14px;
    background: #fef2f2;
    border: 1px solid #fecaca;
    color: #991b1b;
    border-radius: var(--mp-radius-sm);
    font-size: 14px;
  }

  .mp-receipt-note {
    padding: 12px 14px;
    margin-bottom: 18px;
    border: 1px solid #d7e3ee;
    border-left: 4px solid #3c6382;
    border-radius: var(--mp-radius-sm);
    background: #f3f7fa;
    color: #334e68;
    font-size: 13px;
    line-height: 1.5;
  }

  .mp-flow-next {
    margin: -2px 0 18px;
    padding: 13px 15px;
    border: 1px solid #dce4ec;
    border-radius: var(--mp-radius-sm);
    background: #f8fafc;
    color: #40536a;
    font-size: 13px;
    line-height: 1.55;
  }

  .mp-flow-next strong {
    color: #20384e;
  }

  /* Buttons */
  .mp-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    min-height: 40px;
    padding: 8px 15px;
    border: 1px solid var(--mp-input-border);
    border-radius: var(--mp-radius-sm);
    background: #ffffff;
    color: #24384e;
    text-decoration: none;
    font-size: 14px;
    font-weight: 600;
    line-height: 1.2;
    cursor: pointer;
    white-space: nowrap;
    transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
  }

  .mp-button:hover {
    background: #f8fafc;
    border-color: #94a3b8;
  }

  .mp-button:focus-visible {
    outline: none;
    box-shadow: 0 0 0 3px var(--mp-focus);
  }

  .mp-button--primary {
    background: var(--mp-primary);
    border-color: var(--mp-primary);
    color: #ffffff;
  }

  .mp-button--primary:hover {
    background: var(--mp-primary-hover);
    border-color: var(--mp-primary-hover);
  }

  .mp-button--small {
    min-height: 34px;
    padding: 6px 11px;
    font-size: 12.5px;
  }

  .mp-button--danger-icon {
    width: 38px;
    height: 40px;
    min-height: 40px;
    padding: 0;
    font-size: 16px;
    color: #64748b;
  }

  .mp-button--danger-icon:hover {
    background: #fef2f2;
    border-color: #fca5a5;
    color: #b91c1c;
  }

  /* Share Box */
  .mp-share {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    gap: 10px;
    align-items: center;
    margin-bottom: 10px;
  }

  .mp-share input {
    width: 100%;
    min-height: 40px;
    padding: 8px 12px;
    border: 1px solid var(--mp-input-border);
    border-radius: var(--mp-radius-sm);
    background: var(--mp-surface);
    color: var(--mp-text);
  }

  /* Filter Bar */
  .mp-filter {
    display: grid;
    grid-template-columns: minmax(140px, 1fr) minmax(140px, 1fr) minmax(150px, 1fr) minmax(220px, 1.6fr) auto;
    gap: 12px;
    align-items: end;
  }

  /* Form Layout */
  .mp-form-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px 16px;
    align-items: start;
  }

  .mp-section-label {
    grid-column: 1 / -1;
    margin: 8px 0 2px;
    padding-bottom: 8px;
    border-bottom: 1px solid #e6ecf2;
    font-size: 14px;
    font-weight: 700;
    color: #20384e;
  }

  .mp-section-label:first-child {
    margin-top: 0;
  }

  .mp-field {
    display: grid;
    gap: 6px;
    min-width: 0;
  }

  .mp-field label {
    font-size: 12.5px;
    font-weight: 600;
    color: #334155;
  }

  .mp-field input,
  .mp-field select,
  .mp-field textarea,
  .mp-item-row input {
    width: 100%;
    min-width: 0;
    height: 40px;
    border: 1px solid var(--mp-input-border);
    border-radius: var(--mp-radius-sm);
    padding: 8px 11px;
    background: #ffffff;
    color: var(--mp-text);
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
  }

  .mp-field textarea {
    height: auto;
    min-height: 84px;
    resize: vertical;
  }

  .mp-field input:focus,
  .mp-field select:focus,
  .mp-field textarea:focus,
  .mp-item-row input:focus,
  .mp-share input:focus {
    outline: none;
    border-color: var(--mp-primary);
    box-shadow: 0 0 0 3px var(--mp-focus);
  }

  .mp-item-row input[readonly] {
    background: #f1f5f9;
    color: #475569;
    cursor: default;
  }

  .mp-check {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    min-height: 40px;
    align-self: end;
    color: #334155;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
  }

  .mp-check input {
    width: 17px;
    height: 17px;
    margin: 0;
    accent-color: var(--mp-primary);
    cursor: pointer;
  }

  /* Item Rows */
  .mp-item-caption {
    display: flex;
    justify-content: space-between;
    align-items: baseline;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 22px;
    margin-bottom: 10px;
    padding-bottom: 8px;
    border-bottom: 1px solid #e6ecf2;
  }

  .mp-item-caption .mp-subtitle {
    margin: 0;
  }

  .mp-item-total {
    font-size: 12px;
    color: var(--mp-text-muted);
  }

  .mp-item-list {
    display: grid;
    gap: 8px;
    margin-bottom: 12px;
  }

  .mp-item-row {
    display: grid;
    grid-template-columns: minmax(200px, 2.2fr) minmax(90px, 0.7fr) minmax(110px, 0.85fr) minmax(140px, 1fr) 38px;
    gap: 10px;
    align-items: center;
  }

  .mp-item-row--head {
    margin-bottom: 6px;
    font-size: 12px;
    font-weight: 600;
    color: var(--mp-text-muted);
  }

  .mp-form-actions {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    flex-wrap: wrap;
    margin-top: 22px;
    padding-top: 16px;
    border-top: 1px solid #e6ecf2;
  }

  /* Table */
  .mp-table-wrap {
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    margin: 0 -4px;
    padding: 0 4px;
  }

  .mp-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 740px;
  }

  .mp-table th,
  .mp-table td {
    padding: 12px 12px;
    text-align: left;
    border-bottom: 1px solid #e8edf2;
    font-size: 13.5px;
    vertical-align: middle;
  }

  .mp-table th {
    background: var(--mp-surface);
    color: #475569;
    font-size: 11.5px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    white-space: nowrap;
  }

  .mp-th-note { display:block; margin-top:3px; color:var(--mp-text-muted); font-size:10px; font-weight:500; text-transform:none; letter-spacing:0; white-space:normal; }

  .mp-table tbody tr {
    transition: background-color 0.12s ease;
  }

  .mp-table tbody tr:hover {
    background: #f8fafc;
  }

  .mp-table tbody tr:last-child td {
    border-bottom: 0;
  }

  .mp-table a {
    color: var(--mp-accent);
    font-weight: 650;
    text-decoration: none;
  }

  .mp-table a:hover {
    text-decoration: underline;
  }

  .mp-table .mp-num {
    text-align: right;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
  }

  .mp-table .mp-nowrap {
    white-space: nowrap;
  }

  .mp-quick-form { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
  .mp-quick-check { display: inline-flex; align-items: center; gap: 6px; min-height: 30px; font-size: 12px; font-weight: 600; white-space: nowrap; }
  .mp-quick-check input { width: 16px; height: 16px; accent-color: #17663a; }
  .mp-quick-form select { min-height: 34px; max-width: 170px; padding: 5px 7px; border: 1px solid var(--mp-input-border); border-radius: 6px; background: #fff; }
  .mp-quick-form .mp-button { min-height: 32px; padding: 5px 9px; font-size: 12px; }
  .mp-quick-readonly { color: var(--mp-text-muted); font-size: 12px; white-space: nowrap; }
  .mp-audit-meta { display:block; flex-basis:100%; color:var(--mp-text-muted); font-size:11px; line-height:1.45; white-space:normal; }

  .mp-status {
    display: inline-flex;
    align-items: center;
    padding: 4px 9px;
    border-radius: 999px;
    background: #eef3f8;
    color: #36516d;
    font-size: 11.5px;
    font-weight: 700;
    white-space: nowrap;
  }

  .mp-status--arrived {
    background: #e8f5ed;
    color: #17663a;
  }

  .mp-status--late {
    background: #fff1dc;
    color: #92590b;
  }

  .mp-empty {
    padding: 28px 16px;
    text-align: center;
    color: var(--mp-text-muted);
  }

  /* Tablet */
  @media (max-width: 960px) {
    .mp-filter {
      grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .mp-filter .mp-button {
      grid-column: 1 / -1;
      justify-self: end;
      min-width: 140px;
    }

    .mp-form-grid {
      grid-template-columns: repeat(2, minmax(0, 1fr));
    }
  }

  /* Mobile */
  @media (max-width: 720px) {
    .mp-panel {
      padding: 15px;
    }

    .mp-item-row--head {
      display: none;
    }

    .mp-item-list .mp-item-row {
      grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) 38px;
      padding: 12px;
      border: 1px solid #e2e8f0;
      border-radius: 8px;
      background: var(--mp-surface);
      gap: 8px;
    }

    .mp-item-list .mp-item-row input[name="item_name[]"] {
      grid-column: 1 / -1;
    }

    .mp-item-list .mp-item-row input[name="unit_name[]"] {
      grid-column: 2 / -1;
    }

    .mp-item-list .mp-item-row input[name="unit_price[]"] {
      grid-column: 1 / 3;
    }
  }

  @media (max-width: 600px) {
    .mp-head {
      flex-direction: column;
      align-items: stretch;
    }

    .mp-actions {
      width: 100%;
    }

    .mp-actions .mp-button {
      flex: 1 1 auto;
    }

    .mp-filter,
    .mp-form-grid,
    .mp-share {
      grid-template-columns: 1fr;
    }

    .mp-filter .mp-button {
      width: 100%;
      justify-self: stretch;
    }

    .mp-check {
      align-self: auto;
      min-height: auto;
      padding: 4px 0;
    }

    .mp-form-actions {
      flex-direction: column-reverse;
    }

    .mp-form-actions .mp-button {
      width: 100%;
    }
  }
</style>

<main class="mp-page">
  <?php require BASE_PATH . '/views/partials/material_purchase_checklist_alert.php'; ?>
  <header class="mp-head">
    <div>
      <h1>Daftar Pembelian</h1>
      <p>Catat transaksi, cari riwayat, dan buka detail pembelian.</p>
    </div>
    <div class="mp-actions">
      <?php if ($canManage): ?>
        <a class="mp-button mp-button--primary" href="/material-purchases.php?new=1">Input pembelian</a>
      <?php endif; ?>
      <?php if (!$newMode): ?>
        <a class="mp-button" href="/material-purchase-dashboard.php">Dashboard Pembelian</a>
      <?php endif; ?>
    </div>
  </header>

  <?php if ($error !== ''): ?>
    <div class="mp-error" role="alert"><?= $h($error) ?></div>
  <?php endif; ?>

  <?php if ($shareUrl !== ''): ?>
    <section class="mp-panel">
      <h2 class="mp-title">Tautan preview transaksi harian</h2>
      <div class="mp-share">
        <input id="shareUrl" readonly value="<?= $h($shareUrl) ?>" aria-label="Tautan preview">
        <button
          class="mp-button mp-button--primary"
          type="button"
          onclick="navigator.clipboard.writeText(document.getElementById('shareUrl').value).then(() => { this.textContent = 'Tersalin'; })"
        >Salin tautan</button>
      </div>
      <p class="mp-note">Tautan hanya menampilkan transaksi tanggal yang dipilih dan berlaku selama 7 hari.</p>
    </section>
  <?php endif; ?>

  <?php if ($newMode): ?>
    <form class="mp-panel" method="post">
      <h2 class="mp-title">Input pembelian &middot; satu struk</h2>
      <div class="mp-receipt-note">
        <strong>Satu kali simpan = satu struk.</strong> Jika struk berisi beberapa barang, tambahkan setiap barang sebagai baris di bawah. Nomor transaksi dibuat otomatis saat disimpan.
      </div>
      <div class="mp-flow-next">
        <strong>Alur berjalan paralel:</strong> Logistik memperbarui status dan memeriksa barang. Finance dapat mencatat pembayaran serta Accurate secara terpisah, tanpa menunggu status barang selesai.
      </div>
      <?= Csrf::field() ?>
      <input type="hidden" name="action" value="create">

      <div class="mp-form-grid">
        <div class="mp-section-label">Informasi struk dan pembelian</div>

        <div class="mp-field">
          <label for="purchase_date">Tanggal pembelian</label>
          <input id="purchase_date" type="date" name="purchase_date" required value="<?= date('Y-m-d') ?>">
        </div>

        <div class="mp-field">
          <label for="logistics_pic_name">PIC pembelian (Logistik)</label>
          <select id="logistics_pic_name" name="logistics_pic_name" required>
            <option value="">Pilih PIC</option>
            <option>Ari</option>
            <option>Nasir</option>
          </select>
        </div>

        <div class="mp-field">
          <label for="purchase_channel">Cara pembelian</label>
          <select id="purchase_channel" name="purchase_channel" required>
            <option value="offline">Offline</option>
            <option value="shopee">Shopee</option>
          </select>
          <small class="mp-note">Offline mendukung pembayaran DP dan biaya kurir. Shopee wajib lunas sesuai harga final.</small>
        </div>

        <div class="mp-field">
          <label for="vendor_id">Vendor pembelian</label>
          <select id="vendor_id" name="vendor_id">
            <option value="">Pilih vendor pembelian</option>
            <?php foreach ($vendors as $v): ?>
              <option value="<?= (int) $v['id'] ?>"><?= $h($v['name']) ?></option>
            <?php endforeach; ?>
            <option value="shopee">Shopee</option>
            <option value="other">Vendor lainnya</option>
          </select>
          <small class="mp-note">Daftar ini khusus Pembelian Barang, terpisah dari vendor paket dan unit.</small>
        </div>

        <div class="mp-field" id="vendor-other-field" hidden>
          <label for="vendor_other">Vendor lain</label>
          <input id="vendor_other" name="vendor_other" placeholder="Contoh: Shopee">
        </div>

        <div class="mp-field">
          <label for="fund_source">Sumber dana perusahaan</label>
          <select id="fund_source" name="fund_source" required>
            <option value="">Pilih sumber dana</option>
            <?php foreach (['BCA Maha Niaga', 'BRI Maha Niaga', 'BCA Jafa Maha', 'BCA Pak Jamal', 'BRI Jafa Mitra Investama', 'BRI Jafa Mitra', 'Lainnya'] as $fund): ?>
              <option><?= $h($fund) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="mp-field" id="fund-other-field" hidden>
          <label for="fund_other">Nama sumber dana lainnya</label>
          <input id="fund_other" name="fund_other" placeholder="Isi jika memilih Lainnya">
        </div>

        <div class="mp-section-label mp-shopee-only" hidden>Informasi pengiriman Shopee</div>

        <div class="mp-field mp-shopee-only" hidden>
          <label for="courier_name">Ekspedisi / kurir</label>
          <input id="courier_name" name="courier_name">
        </div>

        <div class="mp-field mp-shopee-only" hidden>
          <label for="tracking_number">Nomor resi Shopee</label>
          <input id="tracking_number" name="tracking_number">
        </div>
      </div>

      <div class="mp-item-caption">
        <h3 class="mp-subtitle">Rincian barang pada struk</h3>
        <span class="mp-item-total">Satu baris untuk setiap nama barang di Accurate</span>
      </div>

      <div class="mp-item-row mp-item-row--head" aria-hidden="true">
        <span>Nama barang sesuai Accurate</span>
        <span>Jumlah</span>
        <span>Satuan</span>
        <span>Harga satuan / final</span>
        <span></span>
      </div>

      <div id="items" class="mp-item-list">
        <div class="mp-item-row">
          <input name="item_name[]" list="accurateItemOptions" autocomplete="off" required placeholder="Cari barang Accurate…">
          <input name="quantity[]" type="number" min="0.001" step="0.001" required placeholder="Jumlah">
          <input name="unit_name[]" readonly aria-label="Satuan dari Item Accurate" placeholder="Satuan">
          <input name="unit_price[]" type="number" min="0" step="1" required placeholder="Harga satuan">
          <button class="mp-button mp-button--danger-icon" type="button" aria-label="Hapus barang" onclick="this.parentElement.remove()">&times;</button>
        </div>
      </div>

      <datalist id="accurateItemOptions"></datalist>
      <button class="mp-button mp-button--small" type="button" id="addItem">+ Tambah barang</button>

      <h3 class="mp-subtitle">Rincian nominal pada struk</h3>
      <div class="mp-form-grid">
        <div class="mp-field mp-offline-only">
          <label for="courier_cost">Biaya kurir (Rp)</label>
          <input id="courier_cost" name="courier_cost" type="number" min="0" step="1" value="0">
        </div>

        <div class="mp-field mp-offline-only">
          <label for="admin_cost">Biaya admin (Rp)</label>
          <input id="admin_cost" name="admin_cost" type="number" min="0" step="1" value="0">
        </div>

        <div class="mp-field mp-offline-only">
          <label for="fee_cost">Fee (Rp)</label>
          <input id="fee_cost" name="fee_cost" type="number" min="0" step="1" value="0">
        </div>

        <div class="mp-field mp-offline-only">
          <label for="parking_cost">Parkir (Rp)</label>
          <input id="parking_cost" name="parking_cost" type="number" min="0" step="1" value="0">
        </div>

        <div class="mp-field mp-shopee-only" hidden>
          <label for="shopee_final_total">Total final Shopee (Rp)</label>
          <input id="shopee_final_total" name="shopee_final_total" type="number" min="1" step="1" placeholder="Isi total yang dibayar di Shopee">
          <small class="mp-note">Jika struk dari Shopee, masukkan total final yang dibayar.</small>
        </div>

        <div class="mp-field mp-offline-only">
          <label for="payment_status">Pembayaran offline</label>
          <select id="payment_status" name="payment_status"><option value="Lunas">Lunas</option><option value="DP">DP</option></select>
        </div>

        <div class="mp-field mp-dp-only" hidden>
          <label for="paid_amount">Nominal DP (Rp)</label>
          <input id="paid_amount" name="paid_amount" type="number" min="1" step="1" placeholder="Masukkan nominal DP">
          <small class="mp-note">Finance dapat mencatat pelunasan berikutnya di detail transaksi.</small>
        </div>

        <div class="mp-field mp-offline-only">
          <label for="offline_total_preview">Perkiraan total offline</label>
          <input id="offline_total_preview" readonly value="Rp 0">
        </div>

        <div class="mp-field">
          <label for="notes">Catatan</label>
          <input id="notes" name="notes" placeholder="Catatan tambahan (opsional)">
        </div>

      </div>

      <div class="mp-form-actions">
        <a class="mp-button" href="/material-purchases.php">Batal</a>
        <button class="mp-button mp-button--primary" type="submit">Simpan pembelian</button>
      </div>
    </form>
  <?php else: ?>
    <section class="mp-panel">
      <form class="mp-filter" method="get">
        <div class="mp-field">
          <label for="day">Tanggal harian</label>
          <input id="day" type="date" name="day" value="<?= $h($dailyDate) ?>">
        </div>
        <div class="mp-field">
          <label for="from">Dari tanggal</label>
          <input id="from" type="date" name="from" value="<?= $h($from) ?>">
        </div>

        <div class="mp-field">
          <label for="to">Sampai tanggal</label>
          <input id="to" type="date" name="to" value="<?= $h($to) ?>">
        </div>

        <div class="mp-field">
          <label for="status-filter">Status</label>
          <select id="status-filter" name="status">
            <option value="">Semua status</option>
            <?php foreach (MaterialPurchaseService::STATUSES as $s): ?>
              <option <?= $status === $s ? 'selected' : '' ?>><?= $h($s) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="mp-field">
          <label for="search">Cari nomor, barang, vendor</label>
          <input id="search" name="search" value="<?= $h($search) ?>" placeholder="Kata kunci…">
        </div>

        <button class="mp-button" type="submit" name="daily_filter" value="1">Tampilkan tanggal</button>
        <button class="mp-button mp-button--primary" type="submit">Terapkan rentang</button>
      </form>
    </section>

    <?php if ($canManage): ?><section class="mp-panel"><h2 class="mp-title">Bagikan transaksi harian</h2><form class="mp-share" method="post"><?= Csrf::field() ?><input type="hidden" name="action" value="share"><div class="mp-field"><label for="daily-share-date">Tanggal yang dibagikan</label><input id="daily-share-date" type="date" name="purchase_date" value="<?= $h($dailyDate) ?>" required></div><button class="mp-button mp-button--primary" type="submit">Buat tautan publik</button></form><p class="mp-note">Tautan hanya-baca menampilkan transaksi pada tanggal yang dipilih dan kedaluwarsa dalam 7 hari.</p></section><?php endif; ?>

    <section class="mp-panel" id="purchase-list">
      <h2 class="mp-title">Transaksi pembelian</h2>
      <div class="mp-table-wrap">
        <table class="mp-table">
          <thead>
            <tr>
              <th>No. transaksi</th>
              <th>Tanggal</th>
              <th>Barang</th>
              <th>Vendor</th>
              <th>PIC logistik</th>
              <th>Status</th>
              <th>Input Accurate <small class="mp-th-note">Tanggal otomatis saat dicentang</small></th>
              <th class="mp-num">Total</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $row): ?>
              <tr>
                <td class="mp-nowrap">
                  <a href="/purchase.php?no=<?= rawurlencode((string)$row['purchase_number']) ?>"><?= $h($row['purchase_number']) ?></a>
                  <small class="mp-audit-meta">Diinput <?= $h($row['created_by_name']??'—') ?> · <?= $h(date('d/m/Y H:i',strtotime($row['created_at']))) ?></small>
                </td>
                <td class="mp-nowrap"><?= $h(date('d/m/Y', strtotime($row['purchase_date']))) ?></td>
                <td class="mp-nowrap"><?= number_format((int) $row['item_count'], 0, ',', '.') ?> item</td>
                <td><?= $h($row['vendor_name']) ?></td>
                <td><?= $h($row['logistics_pic_name'] ?? '—') ?></td>
                <td class="mp-nowrap">
                  <span class="mp-status <?= $row['status'] === 'Sampai' ? 'mp-status--arrived' : '' ?>"><?= $h($row['status']) ?></span>
                </td>
                <td class="mp-nowrap">
                  <?php if ($canFinance && (!$row['accurate_entered'] || $isDeveloper)): ?>
                    <form class="mp-quick-form" method="post" onsubmit="return ((<?= (int)$row['accurate_entered'] ?> === 0) && !this.querySelector('input[name=accurate_entered][type=checkbox]').checked) || confirm('Checklist Accurate akan tersimpan. Perubahan selanjutnya hanya dapat dilakukan Developer. Lanjutkan?')">
                      <?= Csrf::field() ?><input type="hidden" name="action" value="quick_update"><input type="hidden" name="purchase_id" value="<?= (int)$row['id'] ?>"><input type="hidden" name="return_from" value="<?= $h($from) ?>"><input type="hidden" name="return_to" value="<?= $h($to) ?>">
                      <input type="hidden" name="accurate_entered" value="0">
                      <label class="mp-quick-check"><input type="checkbox" name="accurate_entered" value="1" <?= $row['accurate_entered']?'checked':'' ?>><?= $row['accurate_entered']?'Sudah':'Belum' ?></label>
                      <button class="mp-button mp-button--small" type="submit">Simpan</button>
                    </form>
                  <?php else: ?><span class="mp-quick-readonly"><?= $row['accurate_entered']?'Sudah':'Belum' ?></span><?php endif; ?>
                  <?php if($row['accurate_entered']): ?><small class="mp-audit-meta">Dicentang <?= $h($row['accurate_checked_by_name']??'—') ?><?= $row['accurate_checked_at']?' · '.date('d/m/Y H:i',strtotime($row['accurate_checked_at'])):'' ?> · Terkunci bagi pengguna lain; Developer dapat mengubah.</small><?php endif; ?>
                </td>
                <td class="mp-num"><?= $money($row['total_amount']) ?></td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?>
              <tr>
                <td colspan="8" class="mp-empty">Tidak ada pembelian pada filter ini. Ubah rentang tanggal atau input transaksi baru.</td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>
  <?php endif; ?>
</main>

<script>
const vendorSelect = document.getElementById('vendor_id');
const vendorOther = document.getElementById('vendor_other');
const purchaseChannel = document.getElementById('purchase_channel');
const courierCost = document.getElementById('courier_cost');
const trackingNumber = document.getElementById('tracking_number');
const shopeeFinalTotal = document.getElementById('shopee_final_total');
const paymentStatus = document.getElementById('payment_status');
const paidAmount = document.getElementById('paid_amount');
const offlineTotalPreview = document.getElementById('offline_total_preview');
const rupiah = (value) => 'Rp ' + new Intl.NumberFormat('id-ID').format(value || 0);
function calculateOfflineTotal() {
  const items = [...document.querySelectorAll('#items .mp-item-row')].reduce((sum, row) => {
    const qty = Number(row.querySelector('[name="quantity[]"]')?.value || 0);
    const price = Number(row.querySelector('[name="unit_price[]"]')?.value || 0);
    return sum + qty * price;
  }, 0);
  const extras = ['courier_cost','admin_cost','fee_cost','parking_cost'].reduce((sum,id) => sum + Number(document.getElementById(id)?.value || 0), 0);
  const total = Math.round(items + extras);
  if (offlineTotalPreview) offlineTotalPreview.value = rupiah(total);
  if (paidAmount && !paidAmount.value && paymentStatus?.value === 'DP') paidAmount.max = String(Math.max(0,total - 1));
}
function syncShopeeFields() {
  const isShopee = purchaseChannel?.value === 'shopee';
  document.querySelectorAll('.mp-shopee-only').forEach((field) => { field.hidden = !isShopee; });
  document.querySelectorAll('.mp-offline-only').forEach((field) => { field.hidden = isShopee; });
  document.querySelectorAll('.mp-dp-only').forEach((field) => { field.hidden = isShopee || paymentStatus?.value !== 'DP'; });
  if (vendorSelect) {
    const shopeeOption = [...vendorSelect.options].find(option => option.value === 'shopee');
    if (shopeeOption) shopeeOption.disabled = !isShopee;
    if (isShopee) vendorSelect.value = 'shopee';
    else if (vendorSelect.value === 'shopee') vendorSelect.value = '';
  }
  if (trackingNumber) trackingNumber.required = Boolean(isShopee);
  if (shopeeFinalTotal) shopeeFinalTotal.required = Boolean(isShopee);
  if (paymentStatus) paymentStatus.disabled = Boolean(isShopee);
  if (paidAmount) paidAmount.required = !isShopee && paymentStatus?.value === 'DP';
  const isOtherVendor = vendorSelect?.value === 'other';
  const isOtherFund = document.getElementById('fund_source')?.value === 'Lainnya';
  document.getElementById('vendor-other-field')?.toggleAttribute('hidden', !isOtherVendor);
  document.getElementById('fund-other-field')?.toggleAttribute('hidden', !isOtherFund);
  if (vendorOther) vendorOther.required = Boolean(isOtherVendor);
  const fundOther = document.getElementById('fund_other');
  if (fundOther) fundOther.required = Boolean(isOtherFund);
  calculateOfflineTotal();
}
purchaseChannel?.addEventListener('change', syncShopeeFields);
vendorSelect?.addEventListener('change', syncShopeeFields);
vendorOther?.addEventListener('input', syncShopeeFields);
document.getElementById('fund_source')?.addEventListener('change', syncShopeeFields);
paymentStatus?.addEventListener('change', syncShopeeFields);
document.getElementById('items')?.addEventListener('input', calculateOfflineTotal);
['courier_cost','admin_cost','fee_cost','parking_cost'].forEach(id => document.getElementById(id)?.addEventListener('input', calculateOfflineTotal));
syncShopeeFields();

  const itemOptions = document.getElementById('accurateItemOptions');
  let itemSearchTimer;

  document.getElementById('items')?.addEventListener('input', (event) => {
    if (!event.target.matches('input[name="item_name[]"]')) return;

    const input = event.target;
    const unit = input.parentElement.querySelector('input[name="unit_name[]"]');
    unit.value = '';
    clearTimeout(itemSearchTimer);

    const q = input.value.trim();
    if (q.length < 2) {
      itemOptions.replaceChildren();
      return;
    }

    itemSearchTimer = setTimeout(async () => {
      try {
        const response = await fetch('/material-purchase-item-search.php?q=' + encodeURIComponent(q), {
          headers: { Accept: 'application/json' }
        });
        if (!response.ok) return;

        const result = await response.json();
        itemOptions.replaceChildren(
          ...result.data.map((item) => {
            const option = document.createElement('option');
            option.value = item.name;
            option.label = [item.accurate_code, item.unit_name].filter(Boolean).join(' · ');
            return option;
          })
        );

        const exact = result.data.find((item) => item.name.toLocaleLowerCase() === q.toLocaleLowerCase());
        if (exact) {
          unit.value = exact.unit_name || '';
        }
      } catch {
        // Abaikan error pencarian sementara
      }
    }, 180);
  });

  document.getElementById('addItem')?.addEventListener('click', () => {
    const row = document.createElement('div');
    row.className = 'mp-item-row';
    row.innerHTML =
      '<input name="item_name[]" list="accurateItemOptions" autocomplete="off" required placeholder="Cari barang Accurate…">' +
      '<input name="quantity[]" type="number" min="0.001" step="0.001" required placeholder="Jumlah">' +
      '<input name="unit_name[]" readonly aria-label="Satuan dari Item Accurate" placeholder="Satuan">' +
      '<input name="unit_price[]" type="number" min="0" step="1" required placeholder="Harga satuan">' +
      '<button class="mp-button mp-button--danger-icon" type="button" aria-label="Hapus barang">&times;</button>';

    row.querySelector('button').addEventListener('click', () => row.remove());
    document.getElementById('items').append(row);
  });
</script>
<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
