<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Gate;
use App\Core\Response;
use App\Core\Session;
use App\Services\LeadSyncService;
use App\Services\MasterService;

Auth::requireAuth();
Gate::authorize('leads.view');

$search = trim((string) ($_GET['search'] ?? ''));
$page = (int) ($_GET['page'] ?? 1);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['action'] ?? '') === 'sync')) {
    Gate::authorize('leads.sync');
    App\Core\Csrf::verifyOrFail();
    $result = LeadSyncService::sync();
    Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
    Response::redirect('/leads.php');
}

$leadsData = LeadSyncService::getPaginated($page, 15, $search);
$canManageOrders = Gate::allows('orders.manage');
$canCreateOrdersFromLead = Gate::allows('orders.create_from_lead') && $canManageOrders;
$orderBrands = MasterService::getAllBrands(true);
$leadBrandPackageOptions = MasterService::getBrandPackageNamesByBrand();
$leadPackageSettingsReady = MasterService::supportsBrandPackageTypes();

$pageTitle = 'Data Lead & Order';
$activeMenu = 'leads';
$pageClass = 'package-orders-page package-source-page';

ob_start();
?>
<style>
  /* Full-View Tanpa Card & Compact Padding */
  body.package-source-page {
    --ls-surface: #ffffff;
    --ls-subtle: #f8fafc;
    --ls-soft: #f1f5f9;
    --ls-border: #e2e8f0;
    --ls-border-strong: #cbd5e1;
    --ls-text: #0f172a;
    --ls-body: #334155;
    --ls-muted: #64748b;
    --ls-primary: var(--primary, #2563eb);
    color: var(--ls-text);
  }

  body.package-source-page .app-main {
    background: var(--ls-surface);
  }

  body.package-source-page .app-content {
    padding: 18px 24px 26px !important;
    max-width: none;
  }

  body.package-source-page .page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    padding: 0 0 12px;
    margin-bottom: 12px;
    border-bottom: 1px solid var(--ls-border);
  }

  body.package-source-page .page-title h1 {
    margin: 0 0 2px;
    font-size: 20px;
    font-weight: 700;
    letter-spacing: -0.02em;
    color: var(--ls-text);
    line-height: 1.2;
  }

  body.package-source-page .page-title p {
    margin: 0;
    font-size: 12.5px;
    color: var(--ls-muted);
    line-height: 1.4;
  }

  body.package-source-page .package-table-panel {
    padding: 0 !important;
    margin: 0 !important;
    border: 0 !important;
    border-radius: 0 !important;
    background: transparent !important;
    box-shadow: none !important;
  }

  body.package-source-page .filter-bar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
    padding: 0 0 11px !important;
    margin: 0;
    background: transparent !important;
    border: 0 !important;
    border-bottom: 1px solid var(--ls-border) !important;
    border-radius: 0 !important;
    box-shadow: none !important;
  }

  body.package-source-page .filter-bar .form-input-sm {
    height: 36px;
    min-height: 36px;
    padding: 6px 10px;
    border: 1px solid var(--ls-border-strong);
    border-radius: 6px;
    font-size: 12.5px;
    color: var(--ls-text);
    background: var(--ls-surface);
  }

  body.package-source-page .filter-bar .form-input-sm:focus {
    outline: none;
    border-color: var(--ls-primary);
    box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
  }

  body.package-source-page .filter-bar .btn {
    height: 36px;
    min-height: 36px;
    padding: 0 12px;
    font-size: 12.5px;
  }

  body.package-source-page .lead-total-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 11px;
    border-radius: 999px;
    background: var(--ls-subtle);
    border: 1px solid var(--ls-border);
    font-size: 12px;
    color: var(--ls-muted);
    white-space: nowrap;
    font-variant-numeric: tabular-nums;
  }

  body.package-source-page .lead-total-pill strong {
    color: var(--ls-text);
    font-weight: 700;
  }

  body.package-source-page .table-responsive {
    background: transparent;
    border: 0;
    box-shadow: none;
    margin: 0;
    padding: 0;
  }

  body.package-source-page .table-compact {
    width: 100%;
    border-collapse: collapse;
    font-size: 12.5px;
    line-height: 1.35;
    margin: 0;
  }

  body.package-source-page .table-compact thead th {
    padding: 9px 10px;
    background: var(--ls-subtle);
    border-bottom: 1px solid var(--ls-border);
    font-size: 10.5px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--ls-muted);
    white-space: nowrap;
  }

  body.package-source-page .table-compact tbody td {
    padding: 9px 10px;
    border-bottom: 1px solid var(--ls-soft);
    color: var(--ls-body);
    vertical-align: middle;
    font-variant-numeric: tabular-nums;
  }

  body.package-source-page .table-compact tbody tr:nth-child(even) {
    background: #fcfdff;
  }

  body.package-source-page .table-compact tbody tr:hover {
    background: var(--ls-soft);
  }

  body.package-source-page .table-compact .btn-sm {
    min-height: 30px;
    padding: 4px 9px;
    font-size: 12px;
    border-radius: 6px;
    white-space: nowrap;
  }

  .lead-status-badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 3px 8px;
    border-radius: 999px;
    font-size: 11px;
    font-weight: 600;
    white-space: nowrap;
  }

  .lead-status-badge.is-done {
    background: #ecfdf5;
    color: #047857;
    border: 1px solid #a7f3d0;
  }

  .lead-status-badge.is-pending {
    background: #fffbeb;
    color: #b45309;
    border: 1px solid #fde68a;
  }

  /* Modal Order (Compact & Selaras Corporate Navy) */
  #orderModal [hidden] {
    display: none !important;
  }

  #orderModal .modal-box {
    max-width: 1060px;
    width: min(96vw, 1060px);
    max-height: 92vh;
    display: flex;
    flex-direction: column;
    border-radius: 10px;
    overflow: hidden;
    box-shadow: 0 24px 48px rgba(15, 23, 42, 0.24);
  }

  #orderModal form {
    display: flex;
    flex-direction: column;
    min-height: 0;
    flex: 1;
  }

  #orderModal .modal-header {
    padding: 14px 20px;
    background: linear-gradient(155deg, #0f172a 0%, #172554 58%, #1e3a8a 100%);
    color: #ffffff;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    border-bottom: 1px solid rgba(255, 255, 255, 0.08);
    flex-shrink: 0;
  }

  #orderModal .modal-header-text h3 {
    margin: 0;
    font-size: 15.5px;
    font-weight: 700;
    color: #ffffff;
    letter-spacing: 0.01em;
  }

  #orderModal .modal-header-text p {
    margin: 2px 0 0;
    font-size: 12px;
    color: #cbd5e1;
  }

  #orderModal .modal-close {
    width: 30px;
    height: 30px;
    border-radius: 6px;
    border: 0;
    background: rgba(255, 255, 255, 0.12);
    color: #e2e8f0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: background-color 0.15s ease, color 0.15s ease;
    flex-shrink: 0;
  }

  #orderModal .modal-close:hover {
    background: rgba(255, 255, 255, 0.22);
    color: #ffffff;
  }

  #orderModal .modal-body {
    overflow-y: auto;
    padding: 16px 20px;
    background: #f8fafc;
    flex: 1;
    min-height: 0;
  }

  #orderModal .modal-lead-grid {
    display: grid;
    grid-template-columns: 315px minmax(0, 1fr);
    gap: 16px;
    align-items: start;
  }

  #orderModal .lead-summary-card {
    position: sticky;
    top: 0;
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 14px 16px;
  }

  #orderModal .lead-summary-card h4 {
    margin: 0 0 10px;
    font-size: 12px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: #0f172a;
    border-bottom: 1px solid #e2e8f0;
    padding-bottom: 8px;
    display: flex;
    align-items: center;
    gap: 7px;
  }

  #orderModal .lead-summary-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 12px;
    line-height: 1.4;
  }

  #orderModal .lead-summary-table th,
  #orderModal .lead-summary-table td {
    padding: 5px 4px;
    border-bottom: 1px solid #f1f5f9;
    vertical-align: top;
    text-align: left;
  }

  #orderModal .lead-summary-table tr:last-child th,
  #orderModal .lead-summary-table tr:last-child td {
    border-bottom: 0;
    padding-bottom: 0;
  }

  #orderModal .lead-summary-table th {
    width: 92px;
    color: #64748b;
    font-weight: 500;
    padding-left: 0;
    white-space: nowrap;
  }

  #orderModal .lead-summary-table td {
    color: #0f172a;
    font-weight: 600;
    word-break: break-word;
    padding-right: 0;
  }

  #orderModal .lead-mitra-pill {
    display: inline-block;
    background: #eff6ff;
    color: #1d4ed8;
    padding: 1px 7px;
    border-radius: 4px;
    font-size: 11px;
    font-weight: 700;
  }

  #orderModal .lead-form-stack {
    display: flex;
    flex-direction: column;
    gap: 12px;
  }

  #orderModal .lead-info-banner {
    padding: 10px 12px;
    background: #eff6ff;
    border: 1px solid #bfdbfe;
    border-left: 3px solid #2563eb;
    border-radius: 7px;
    font-size: 12px;
    color: #1e3a8a;
    line-height: 1.4;
  }

  #orderModal .lead-info-banner strong {
    display: block;
    font-size: 12px;
    margin-bottom: 2px;
  }

  #orderModal .lead-validation-summary {
    padding: 9px 12px;
    background: #fef2f2;
    border: 1px solid #fecaca;
    border-left: 3px solid #dc2626;
    border-radius: 7px;
    font-size: 12px;
    font-weight: 600;
    color: #991b1b;
    display: flex;
    align-items: center;
    gap: 8px;
  }

  #orderModal .lead-form-section {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 13px 15px;
    display: flex;
    flex-direction: column;
    gap: 10px;
  }

  #orderModal .lead-section-title {
    margin: 0;
    padding-bottom: 7px;
    border-bottom: 1px solid #f1f5f9;
    font-size: 12px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: #0f172a;
    display: flex;
    align-items: center;
    gap: 7px;
  }

  #orderModal .lead-section-title i {
    color: #2563eb;
    font-size: 12.5px;
  }

  #orderModal .lead-form-row {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 10px;
    align-items: start;
  }

  #orderModal .lead-field label {
    display: block;
    font-size: 11.5px;
    font-weight: 600;
    margin-bottom: 4px;
    color: #334155;
  }

  #orderModal .lead-field .form-input-sm {
    width: 100%;
    box-sizing: border-box;
    background: #ffffff;
    border: 1px solid #cbd5e1;
    border-radius: 6px;
    padding: 6px 10px;
    min-height: 36px;
    font-size: 12.5px;
    color: #0f172a;
    transition: border-color 0.15s ease, box-shadow 0.15s ease, background-color 0.15s ease;
  }

  #orderModal .lead-field textarea.form-input-sm {
    min-height: 60px;
  }

  #orderModal .lead-field .form-input-sm:focus {
    outline: none;
    border-color: #2563eb;
    box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
  }

  #orderModal .lead-field .form-input-sm:disabled {
    background: #f8fafc;
    color: #94a3b8;
    cursor: not-allowed;
  }

  #orderModal .lead-field small {
    display: block;
    margin-top: 3px;
    font-size: 11px;
    color: #64748b;
    line-height: 1.35;
  }

  #orderModal .lead-money-group {
    display: flex;
    align-items: center;
    border: 1px solid #cbd5e1;
    border-radius: 6px;
    background: #ffffff;
    overflow: hidden;
    transition: border-color 0.15s ease, box-shadow 0.15s ease, background-color 0.15s ease;
  }

  #orderModal .lead-money-group:focus-within {
    border-color: #2563eb;
    box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
  }

  #orderModal .lead-money-prefix {
    padding: 6px 10px;
    background: #f8fafc;
    border-right: 1px solid #e2e8f0;
    font-size: 12px;
    font-weight: 700;
    color: #475569;
  }

  #orderModal .lead-money-group .form-input-sm {
    border: 0;
    border-radius: 0;
    box-shadow: none;
    background: transparent;
  }

  #orderModal .lead-money-group .form-input-sm:focus {
    box-shadow: none;
  }

  #orderModal .lead-field .is-invalid {
    border-color: #dc2626 !important;
    background-color: #fef2f2;
  }

  #orderModal .lead-field .is-invalid:focus,
  #orderModal .lead-money-group.is-invalid:focus-within {
    border-color: #dc2626 !important;
    box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.14);
  }

  #orderModal .lead-field-error {
    display: flex;
    align-items: flex-start;
    gap: 5px;
    margin-top: 4px;
    font-size: 11.5px;
    font-weight: 600;
    color: #dc2626;
    line-height: 1.35;
  }

  #orderModal .lead-field-error i {
    margin-top: 2px;
    font-size: 11px;
    flex-shrink: 0;
  }

  #orderModal .modal-footer {
    padding: 12px 20px;
    background: #ffffff;
    border-top: 1px solid #e2e8f0;
    display: flex;
    justify-content: flex-end;
    align-items: center;
    gap: 8px;
    flex-shrink: 0;
  }

  @media (max-width: 900px) {
    #orderModal .modal-lead-grid {
      grid-template-columns: 1fr;
    }

    #orderModal .lead-summary-card {
      position: static;
    }
  }

  @media (max-width: 640px) {
    body.package-source-page .app-content {
      padding: 14px 14px 24px !important;
    }

    #orderModal .modal-header,
    #orderModal .modal-body,
    #orderModal .modal-footer {
      padding-left: 14px;
      padding-right: 14px;
    }

    #orderModal .lead-form-row {
      grid-template-columns: 1fr;
    }
  }
</style>

<div class="page-header">
  <div class="page-title">
    <h1>Data Lead & Order</h1>
    <p>Closing dari API yang siap diproses menjadi order paket.</p>
  </div>
  <?php if (Gate::allows('leads.sync')): ?>
    <div style="display:flex; gap:8px;">
      <form method="POST" action="leads.php" style="margin:0;">
        <?= App\Core\Csrf::field() ?>
        <input type="hidden" name="action" value="sync">
        <button type="submit" class="btn btn-purple">
          <i class="fa-solid fa-arrows-rotate"></i> Sinkronkan Data Closing
        </button>
      </form>
    </div>
  <?php endif; ?>
</div>

<div class="package-table-panel">
  <div class="filter-bar">
    <form method="GET" action="leads.php" aria-label="Filter data closing" style="display:flex; gap:8px; flex:1;">
      <input type="search" name="search" class="form-input-sm package-search" placeholder="Cari nama, produk, alamat, Mitra ID" value="<?= Response::e($search) ?>">
      <button type="submit" class="btn btn-white btn-sm">
        <i class="fa-solid fa-filter"></i> Filter
      </button>
      <?php if ($search !== ''): ?>
        <a href="leads.php" class="btn btn-white btn-sm">Reset</a>
      <?php endif; ?>
    </form>
    <div class="lead-total-pill">
      <span>Total:</span>
      <strong><?= $leadsData['total'] ?></strong>
      <span>Mitra</span>
    </div>
  </div>

  <div class="table-responsive">
    <table class="table-compact">
      <thead>
        <tr>
          <th>Nomor Faktur</th>
          <th>Nama Mitra</th>
          <th>Kontak</th>
          <th>Domisili</th>
          <th>Brand & Paket</th>
          <th>Alamat Lokasi</th>
          <th>Tanggal Closing</th>
          <th>Status Pesanan</th>
          <th>Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($leadsData['data'] as $lead): ?>
          <tr>
            <td><?= Response::e($lead['invoice_number'] ?? '-') ?></td>
            <td style="font-weight:600; color:#0f172a;"><?= Response::e($lead['name']) ?></td>
            <td>
              <div><?= Response::e($lead['phone'] ?? '-') ?></div>
            </td>
            <td><?= Response::e($lead['domisili'] ?? '-') ?></td>
            <td>
              <span class="package-product"><?= Response::e($lead['product_name'] ?? '-') ?></span>
              <div class="package-name"><?= Response::e($lead['package_name'] ?? '-') ?></div>
            </td>
            <td style="max-width:240px; overflow:hidden; text-overflow:ellipsis;" title="<?= Response::e($lead['address'] ?? '-') ?>">
              <?= Response::e($lead['address'] ?? '-') ?>
            </td>
            <td style="white-space:nowrap;"><?= App\Helpers\tgl_indo($lead['closing_date'], false, true) ?></td>
            <td>
              <?php if (!empty($lead['existing_order_id'])): ?>
                <span class="lead-status-badge is-done">
                  <i class="fa-solid fa-circle-check"></i> Pesanan Dibuat
                </span>
              <?php else: ?>
                <span class="lead-status-badge is-pending">
                  <i class="fa-solid fa-clock"></i> Belum Diproses
                </span>
              <?php endif; ?>
            </td>
            <td>
              <?php if (empty($lead['existing_order_id']) && $canCreateOrdersFromLead): ?>
                <button
                  type="button"
                  class="btn btn-primary btn-sm"
                  onclick="openOrderModal(<?= htmlspecialchars(json_encode($lead, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG), ENT_QUOTES, 'UTF-8') ?>)"
                >
                  <i class="fa-solid fa-cart-plus"></i> Proses Order
                </button>
              <?php elseif (empty($lead['existing_order_id'])): ?>
                <span class="package-name">Perlu Admin membuat order</span>
              <?php else: ?>
                <a href="orders.php?search=<?= urlencode((string) $lead['external_lead_id']) ?>" class="btn btn-white btn-sm">Buka Order</a>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if ($leadsData['data'] === []): ?>
          <tr>
            <td colspan="9" class="package-empty-state">
              <?= $search !== '' ? 'Tidak ada data closing yang cocok dengan pencarian.' : 'Belum ada data closing. Sinkronkan data untuk memuat sumber pemesanan paket.' ?>
            </td>
          </tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="modal-overlay" id="orderModal" aria-hidden="true">
  <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="orderModalTitle">
    <div class="modal-header">
      <div class="modal-header-text">
        <h3 id="orderModalTitle">Proses Closing ke Order Paket</h3>
        <p>Tinjau data closing mitra dan lengkapi detail order untuk diteruskan ke tim logistik.</p>
      </div>
      <button type="button" class="modal-close" aria-label="Tutup dialog" onclick="closeOrderModal()">
        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
      </button>
    </div>

    <form id="orderCreateForm" method="POST" action="orders.php" novalidate>
      <?= App\Core\Csrf::field() ?>
      <input type="hidden" name="action" value="create_from_lead">
      <input type="hidden" name="lead_id" id="m_lead_id">

      <div class="modal-body">
        <div class="modal-lead-grid">
          <aside class="lead-summary-card" aria-labelledby="leadSummaryTitle">
            <h4 id="leadSummaryTitle">
              <i class="fa-solid fa-circle-info" style="color:#2563eb;"></i> Data Closing Mitra
            </h4>
            <table class="lead-summary-table">
              <tbody>
                <tr>
                  <th scope="row">Mitra ID</th>
                  <td><span class="lead-mitra-pill" id="m_mitra_id">-</span></td>
                </tr>
                <tr>
                  <th scope="row">Nama Mitra</th>
                  <td id="m_lead_name">-</td>
                </tr>
                <tr>
                  <th scope="row">Telepon</th>
                  <td id="m_phone">-</td>
                </tr>
                <tr>
                  <th scope="row">No. Faktur</th>
                  <td id="m_invoice_number">-</td>
                </tr>
                <tr>
                  <th scope="row">Admin Handle</th>
                  <td id="m_admin_handle">-</td>
                </tr>
                <tr>
                  <th scope="row">Produk / Brand</th>
                  <td id="m_product">-</td>
                </tr>
                <tr>
                  <th scope="row">Paket</th>
                  <td id="m_package">-</td>
                </tr>
                <tr>
                  <th scope="row">Domisili</th>
                  <td id="m_domicile">-</td>
                </tr>
                <tr>
                  <th scope="row">Alamat</th>
                  <td id="m_address" style="font-size:11.5px; font-weight:500;">-</td>
                </tr>
                <tr>
                  <th scope="row">Tgl Closing</th>
                  <td id="m_closing_date">-</td>
                </tr>
              </tbody>
            </table>
          </aside>

          <div class="lead-form-stack">
            <div class="lead-info-banner">
              <strong>Admin / DM mengisi order awal</strong>
              Lengkapi brand dan paket, ukuran kontainer, jenis desain, jadwal pengiriman, dan data lokasi. Isi link Google Drive jika desain custom.
            </div>

            <div class="lead-validation-summary" id="orderFormValidationSummary" role="alert" hidden>
              <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
              <span id="orderFormValidationSummaryText"></span>
            </div>

            <?php if ($canCreateOrdersFromLead): ?>
              <div class="lead-form-section">
                <h4 class="lead-section-title">
                  <i class="fa-solid fa-cube"></i> Produk & Kustomisasi
                </h4>

                <div class="lead-form-row">
                  <div class="lead-field">
                    <label for="leadOrderBrand">Brand *</label>
                    <select id="leadOrderBrand" name="brand_id" class="form-input-sm" required>
                      <option value="">Pilih brand</option>
                      <?php foreach ($orderBrands as $brand): ?>
                        <option value="<?= (int) $brand['id'] ?>"><?= Response::e($brand['name']) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="lead-field">
                    <label for="leadOrderPackage">Jenis Paket *</label>
                    <?php if ($leadPackageSettingsReady): ?>
                      <select id="leadOrderPackage" name="package_name_override" class="form-input-sm" required disabled>
                        <option value="">Pilih brand dahulu</option>
                      </select>
                    <?php else: ?>
                      <p role="status" style="font-size:11px; margin:0; color:var(--text-muted);">Paket belum siap.</p>
                    <?php endif; ?>
                  </div>
                </div>

                <div class="lead-form-row">
                  <div class="lead-field">
                    <label for="fulfillmentType">Jenis Order</label>
                    <select id="fulfillmentType" name="fulfillment_type" class="form-input-sm">
                      <option value="Kontainer">Booth Kontainer</option>
                      <option value="Booth Kayu">Booth Kayu</option>
                    </select>
                  </div>
                  <div class="lead-field">
                    <label for="customizationType">Desain</label>
                    <select id="customizationType" name="customization_type" class="form-input-sm">
                      <option value="standard">Standar</option>
                      <option value="custom">Custom</option>
                    </select>
                  </div>
                </div>

                <div class="lead-form-section" id="containerDimensionsFields">
                  <h4 class="lead-section-title">Ukuran Kontainer oleh Admin / DM</h4>
                  <div class="lead-form-row">
                    <div class="lead-field">
                      <label for="containerHeight">Tinggi (meter)</label>
                      <input id="containerHeight" type="number" name="container_height_m" class="form-input-sm" min="0.01" max="50" step="0.01" inputmode="decimal" placeholder="Contoh: 2.40">
                    </div>
                    <div class="lead-field">
                      <label for="containerLength">Panjang (meter)</label>
                      <input id="containerLength" type="number" name="container_length_m" class="form-input-sm" min="0.01" max="50" step="0.01" inputmode="decimal" placeholder="Contoh: 6.00">
                    </div>
                    <div class="lead-field">
                      <label for="containerWidth">Lebar (meter)</label>
                      <input id="containerWidth" type="number" name="container_width_m" class="form-input-sm" min="0.01" max="50" step="0.01" inputmode="decimal" placeholder="Contoh: 2.40">
                    </div>
                  </div>
                  <small>Ukuran ini akan diteruskan ke Purchasing untuk pengecekan.</small>
                </div>

                <div class="lead-form-row" id="customDesignFields" hidden>
                  <div class="lead-field">
                    <label for="customDesignDriveUrl">Link Google Drive Desain *</label>
                    <input
                      id="customDesignDriveUrl"
                      type="url"
                      name="custom_design_drive_url"
                      class="form-input-sm"
                      placeholder="https://drive.google.com/..."
                    >
                    <small>Pastikan akses tautan diberikan kepada tim yang memproses order.</small>
                  </div>
                </div>

                <div class="lead-form-row" id="customOptionsRow1" hidden>
                  <div class="lead-field">
                    <label for="customMenu">Custom Menu / Desain</label>
                    <select id="customMenu" name="custom_menu" class="form-input-sm">
                      <option value="">Tidak ada</option>
                      <option value="Menu">Custom Menu</option>
                      <option value="Desain">Custom Desain</option>
                    </select>
                  </div>
                  <div class="lead-field">
                    <label for="customBooth">Custom Booth</label>
                    <select id="customBooth" name="custom_booth" class="form-input-sm">
                      <option value="">Tidak ada</option>
                      <option value="Kontainer">Booth Kontainer</option>
                      <option value="Kayu">Booth Kayu</option>
                    </select>
                  </div>
                </div>

                <div class="lead-form-row">
                  <div class="lead-field" id="customColorField" hidden>
                    <label for="customColor">Warna Custom</label>
                    <select id="customColor" name="custom_color" class="form-input-sm">
                      <option value="">Tidak ada</option>
                      <option value="Putih">Putih</option>
                      <option value="Hitam">Hitam</option>
                      <option value="Merah">Merah</option>
                      <option value="Biru">Biru</option>
                      <option value="Hijau">Hijau</option>
                      <option value="Custom">Warna lain</option>
                    </select>
                    <input
                      id="customColorDetail"
                      type="text"
                      name="custom_color_detail"
                      class="form-input-sm"
                      style="margin-top:6px;"
                      placeholder="Sebutkan warna khusus"
                      hidden
                    >
                  </div>

                  <div class="lead-field" id="designVersionFields" hidden>
                    <label for="designVersionDate">Tanggal Versi Desain</label>
                    <input id="designVersionDate" type="date" name="design_version_date" class="form-input-sm">
                    <small>Khusus pembaruan desain Benice Coffee dan Nicepresso.</small>
                  </div>
                </div>
              </div>

              <div class="lead-form-section" id="packageScheduleSection">
                <h4 class="lead-section-title">
                  <i class="fa-solid fa-calendar-days"></i> Jadwal & Pengiriman Bahan Baku
                </h4>

                <div class="lead-form-row">
                  <div class="lead-field">
                    <label for="packageSource">Pengiriman Bahan Baku *</label>
                    <select id="packageSource" name="package_source" class="form-input-sm" required>
                      <option value="">Pilih sumber paket</option>
                      <option value="Jepara">Jepara</option>
                      <option value="Mobil Towing">Mobil Towing</option>
                    </select>
                  </div>
                  <div class="lead-field" id="packageDateField">
                    <label id="packageDateLabel" for="packageDate">Tanggal Paket *</label>
                    <input id="packageDate" type="date" name="package_date" class="form-input-sm" required>
                    <small id="packageDateHint">Pilih sumber paket untuk menyesuaikan keterangannya.</small>
                  </div>
                </div>

                <div class="lead-form-row">
                  <div class="lead-field">
                    <label for="deliveryDate">Tanggal Pengiriman *</label>
                    <input id="deliveryDate" type="date" name="delivery_date" class="form-input-sm" required>
                    <small id="deliveryDateHint" hidden>Jadwal mengikuti pengiriman kontainer. Tanggal paket terpisah tidak perlu diisi.</small>
                  </div>
                  <div class="lead-field" id="towingArrivalField">
                    <label for="towingArrivalTime">Jam Kedatangan Towing (batas maksimal)</label>
                    <input id="towingArrivalTime" type="time" name="towing_arrival_time" class="form-input-sm">
                    <small>Batas waktu terakhir towing dapat diterima mitra.</small>
                  </div>
                </div>

              </div>

              <div class="lead-form-section">
                <div class="lead-field">
                  <label for="logisticsNote">Catatan untuk Leader Logistik</label>
                  <textarea
                    id="logisticsNote"
                    name="logistics_note"
                    class="form-input-sm"
                    rows="2"
                    placeholder="Catatan untuk persiapan paket"
                  ></textarea>
                </div>
              </div>

              <div class="lead-form-section">
                <h4 class="lead-section-title">
                  <i class="fa-solid fa-truck-fast"></i> Lokasi & Estimasi Ongkir
                </h4>

                <div class="lead-form-row">
                  <div class="lead-field">
                    <label for="packageMapsUrl">Link Google Maps Lokasi</label>
                    <input
                      id="packageMapsUrl"
                      type="url"
                      name="google_maps_url"
                      class="form-input-sm"
                      placeholder="https://maps.app.goo.gl/..."
                      autocomplete="url"
                    >
                    <small>Tidak wajib untuk Booth Kayu.</small>
                  </div>

                  <div class="lead-field">
                    <label for="estimatedShippingCost">Estimasi Ongkos Kirim (Rp) *</label>
                    <div class="lead-money-group lead-shipping-estimate__input">
                      <span class="lead-money-prefix">Rp</span>
                      <input
                        id="estimatedShippingCost"
                        type="text"
                        name="estimated_shipping_cost"
                        class="form-input-sm"
                        inputmode="numeric"
                        data-money-input
                        pattern="[0-9]+|[0-9]{1,3}(\.[0-9]{3})+"
                        placeholder="4.000.000"
                        required
                      >
                    </div>
                    <small>Nominal dapat disesuaikan kembali saat pengiriman.</small>
                  </div>
                </div>

                <div class="lead-field">
                  <label for="packageOrderNotes">Catatan Pesanan</label>
                  <textarea
                    id="packageOrderNotes"
                    name="notes"
                    class="form-input-sm"
                    rows="2"
                    placeholder="Instruksi perakitan atau catatan khusus pengiriman"
                  ></textarea>
                </div>
              </div>
            <?php else: ?>
              <div class="lead-form-section">
                <div class="lead-field">
                  <label for="packageOrderNotes">Catatan Pesanan</label>
                  <textarea
                    id="packageOrderNotes"
                    name="notes"
                    class="form-input-sm"
                    rows="3"
                    placeholder="Instruksi perakitan atau catatan khusus pengiriman"
                  ></textarea>
                </div>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-white btn-sm" onclick="closeOrderModal()">Batal</button>
        <button type="submit" class="btn btn-primary btn-sm">
          <i class="fa-solid fa-check"></i> Buat Order Paket
        </button>
      </div>
    </form>
  </div>
</div>

<script>
  const leadBrandPackageOptions = <?= json_encode($leadBrandPackageOptions, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
  const leadBrandChoices = <?= json_encode(array_map(static fn (array $brand): array => ['id' => (int) $brand['id'], 'name' => (string) $brand['name']], $orderBrands), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

  function isValidHttpUrl(value) {
    try {
      const parsed = new URL(value);
      return parsed.protocol === 'http:' || parsed.protocol === 'https:';
    } catch {
      return false;
    }
  }

  function isValidMoneyFormat(value) {
    return /^(?:[0-9]+|[0-9]{1,3}(?:\.[0-9]{3})+)$/.test(value);
  }

  function isFieldVisibleAndEnabled(field) {
    if (!field || field.disabled) return false;
    return !field.closest('[hidden]') && !field.hasAttribute('hidden');
  }

  function getFieldErrorMessage(field) {
    if (!isFieldVisibleAndEnabled(field)) return '';
    const value = String(field.value || '').trim();

    switch (field.id) {
      case 'leadOrderBrand':
        return value === '' ? 'Brand wajib dipilih.' : '';
      case 'leadOrderPackage':
        return value === '' ? 'Jenis paket wajib dipilih.' : '';
      case 'customDesignDriveUrl':
        if (value === '') return 'Link Google Drive desain wajib diisi untuk desain custom.';
        return isValidHttpUrl(value) ? '' : 'Link Google Drive tidak valid (harus diawali https:// atau http://).';
      case 'customColorDetail':
        return value === '' ? 'Sebutkan warna khusus yang diinginkan.' : '';
      case 'packageSource':
        return value === '' ? 'Sumber paket wajib dipilih.' : '';
      case 'packageDate':
        return value === '' ? 'Tanggal paket wajib diisi.' : '';
      case 'deliveryDate':
        return value === '' ? 'Tanggal pengiriman wajib diisi.' : '';
      case 'packageMapsUrl':
        if (value === '') return '';
        return isValidHttpUrl(value) ? '' : 'Format link Google Maps tidak valid (harus diawali https:// atau http://).';
      case 'estimatedShippingCost':
        if (value === '') return 'Estimasi ongkos kirim wajib diisi.';
        return isValidMoneyFormat(value) ? '' : 'Format nominal tidak valid (contoh: 4.000.000 atau 4000000).';
      default:
        return '';
    }
  }

  function setFieldError(field, message) {
    if (!field) return;
    const container = field.closest('.lead-field');
    if (!container) return;

    const targetBox = field.closest('.lead-money-group') || field;
    const errorId = field.id + '__error';
    let errorNode = document.getElementById(errorId);

    if (message) {
      targetBox.classList.add('is-invalid');
      field.setAttribute('aria-invalid', 'true');
      if (!errorNode) {
        errorNode = document.createElement('div');
        errorNode.id = errorId;
        errorNode.className = 'lead-field-error';
        errorNode.setAttribute('role', 'alert');
        const moneyGroup = field.closest('.lead-money-group');
        const anchor = moneyGroup || field;
        anchor.insertAdjacentElement('afterend', errorNode);
      }
      errorNode.innerHTML = '<i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><span></span>';
      errorNode.querySelector('span').textContent = message;
    } else {
      targetBox.classList.remove('is-invalid');
      field.removeAttribute('aria-invalid');
      if (errorNode) errorNode.remove();
    }
  }

  function clearFieldError(field) {
    if (!field) return;
    delete field.dataset.touched;
    setFieldError(field, '');
  }

  function validateSingleOrderField(field, forceValidate = false) {
    if (!field) return true;
    if (!isFieldVisibleAndEnabled(field)) {
      clearFieldError(field);
      return true;
    }
    if (!forceValidate && field.dataset.touched !== 'true') {
      return true;
    }
    const message = getFieldErrorMessage(field);
    setFieldError(field, message);
    return message === '';
  }

  const orderValidatedFieldIds = [
    'leadOrderBrand',
    'leadOrderPackage',
    'customDesignDriveUrl',
    'customColorDetail',
    'packageSource',
    'packageDate',
    'deliveryDate',
    'packageMapsUrl',
    'estimatedShippingCost'
  ];

  function updateValidationSummary(showIfInvalid = false) {
    const summary = document.getElementById('orderFormValidationSummary');
    const summaryText = document.getElementById('orderFormValidationSummaryText');
    if (!summary || !summaryText) return;

    const invalidFields = orderValidatedFieldIds
      .map((id) => document.getElementById(id))
      .filter((field) => field && isFieldVisibleAndEnabled(field) && getFieldErrorMessage(field) !== '');

    if (invalidFields.length === 0) {
      summary.hidden = true;
      summaryText.textContent = '';
      return;
    }

    if (showIfInvalid || !summary.hidden) {
      summary.hidden = false;
      summaryText.textContent = `Terdapat ${invalidFields.length} kolom yang belum lengkap atau formatnya belum sesuai. Perbaiki kolom yang ditandai merah di bawah.`;
    }
  }

  function clearAllOrderErrors() {
    orderValidatedFieldIds.forEach((id) => clearFieldError(document.getElementById(id)));
    const summary = document.getElementById('orderFormValidationSummary');
    if (summary) summary.hidden = true;
  }

  orderValidatedFieldIds.forEach((id) => {
    const field = document.getElementById(id);
    if (!field) return;

    field.addEventListener('blur', () => {
      field.dataset.touched = 'true';
      validateSingleOrderField(field, true);
      updateValidationSummary(false);
    });

    field.addEventListener('change', () => {
      field.dataset.touched = 'true';
      validateSingleOrderField(field, true);
      updateValidationSummary(false);
    });

    field.addEventListener('input', () => {
      if (field.dataset.touched === 'true' || field.getAttribute('aria-invalid') === 'true') {
        validateSingleOrderField(field, true);
        updateValidationSummary(false);
      }
    });
  });

  document.getElementById('orderCreateForm')?.addEventListener('submit', (event) => {
    let firstInvalidField = null;

    orderValidatedFieldIds.forEach((id) => {
      const field = document.getElementById(id);
      if (!field || !isFieldVisibleAndEnabled(field)) return;
      field.dataset.touched = 'true';
      const isValid = validateSingleOrderField(field, true);
      if (!isValid && !firstInvalidField) {
        firstInvalidField = field;
      }
    });

    if (firstInvalidField) {
      event.preventDefault();
      updateValidationSummary(true);
      firstInvalidField.scrollIntoView({ behavior: 'smooth', block: 'center' });
      firstInvalidField.focus({ preventScroll: true });
    }
  });

  function syncLeadPackageOptions(brandId, reset = true) {
    const select = document.getElementById('leadOrderPackage');
    if (!select) return;
    const previous = reset ? '' : select.value;
    select.replaceChildren(new Option(brandId ? 'Pilih jenis paket' : 'Pilih brand terlebih dahulu', ''));
    (leadBrandPackageOptions[brandId] || []).forEach((name) => select.add(new Option(name, name)));
    select.disabled = !brandId || select.options.length < 2;
    select.value = [...select.options].some((option) => option.value === previous) ? previous : '';
    clearFieldError(select);
  }

  document.getElementById('leadOrderBrand')?.addEventListener('change', (event) => {
    syncLeadPackageOptions(event.target.value);
  });

  function openOrderModal(lead) {
    const modal = document.getElementById('orderModal');
    const form = modal.querySelector('form');
    if (form) form.reset();
    clearAllOrderErrors();

    document.getElementById('m_lead_id').value = lead.id;

    const brandSelect = document.getElementById('leadOrderBrand');
    if (brandSelect) {
      const productName = String(lead.product_name || '').trim().toLocaleLowerCase('id-ID');
      const matchingBrand = leadBrandChoices.find((brand) => brand.name.trim().toLocaleLowerCase('id-ID') === productName);
      brandSelect.value = matchingBrand ? String(matchingBrand.id) : '';
      syncLeadPackageOptions(brandSelect.value);
      const packageSelect = document.getElementById('leadOrderPackage');
      if (packageSelect && lead.package_name) {
        packageSelect.value = [...packageSelect.options].some((option) => option.value === lead.package_name) ? lead.package_name : '';
      }
    }

    const summary = {
      mitra_id: lead.mitra_id,
      lead_name: lead.name,
      phone: lead.phone,
      invoice_number: lead.invoice_number,
      admin_handle: lead.admin_handle,
      product: lead.product_name,
      package: lead.package_name,
      domicile: lead.domisili,
      address: lead.address
    };
    Object.entries(summary).forEach(([key, value]) => {
      const target = document.getElementById('m_' + key);
      if (target) target.textContent = value || '-';
    });

    const closingValue = String(lead.closing_date || '');
    let normalizedClosingDate = closingValue;
    if (/^\d{4}-\d{2}-\d{2}$/.test(closingValue)) {
      normalizedClosingDate += 'T00:00:00+07:00';
    } else if (!/(Z|[+-]\d{2}:\d{2})$/i.test(closingValue)) {
      normalizedClosingDate = closingValue.replace(' ', 'T') + '+07:00';
    }
    const closingDate = closingValue ? new Date(normalizedClosingDate) : null;
    document.getElementById('m_closing_date').textContent = closingDate && !Number.isNaN(closingDate.getTime())
      ? new Intl.DateTimeFormat('id-ID', { day: '2-digit', month: 'short', year: 'numeric', timeZone: 'Asia/Jakarta' }).format(closingDate)
      : '-';

    syncOrderCustomFields();
    modal.classList.add('open');
    modal.setAttribute('aria-hidden', 'false');

    const body = modal.querySelector('.modal-body');
    if (body) body.scrollTop = 0;

    (document.getElementById('leadOrderBrand') || document.getElementById('packageOrderNotes'))?.focus();
  }

  function closeOrderModal() {
    const modal = document.getElementById('orderModal');
    modal.classList.remove('open');
    modal.setAttribute('aria-hidden', 'true');
  }

  function syncOrderCustomFields() {
    const designType = document.getElementById('customizationType')?.value;
    const customFields = document.getElementById('customDesignFields');
    const driveField = document.getElementById('customDesignDriveUrl');
    if (customFields) customFields.hidden = designType !== 'custom';
    const customOptions = document.getElementById('customOptionsRow1');
    if (customOptions) customOptions.hidden = designType !== 'custom';
    const colorField = document.getElementById('customColorField');
    if (colorField) colorField.hidden = designType !== 'custom';
    if (designType !== 'custom') {
      ['customMenu', 'customBooth', 'customColor', 'customColorDetail', 'customDesignDriveUrl', 'designVersionDate'].forEach((id) => {
        const field = document.getElementById(id);
        if (field) {
          field.value = '';
          clearFieldError(field);
        }
      });
    }
    if (driveField) driveField.required = designType === 'custom';

    const colorDetail = document.getElementById('customColorDetail');
    if (colorDetail) {
      colorDetail.hidden = document.getElementById('customColor')?.value !== 'Custom';
      colorDetail.required = !colorDetail.hidden;
      if (colorDetail.hidden) {
        colorDetail.value = '';
        clearFieldError(colorDetail);
      }
    }

    const brandText = document.getElementById('leadOrderBrand')?.selectedOptions[0]?.textContent || '';
    const isVersionedBrand = /benice|nicepresso/i.test(brandText);
    const versionFields = document.getElementById('designVersionFields');
    if (versionFields) versionFields.hidden = !(isVersionedBrand && designType === 'custom');

    const isWoodenBooth = document.getElementById('fulfillmentType')?.value === 'Booth Kayu';
    const containerDimensions = document.getElementById('containerDimensionsFields');
    if (containerDimensions) containerDimensions.hidden = isWoodenBooth;
    ['containerHeight', 'containerLength', 'containerWidth'].forEach((id) => {
      const field = document.getElementById(id);
      if (field) {
        field.disabled = isWoodenBooth;
        if (isWoodenBooth) field.value = '';
      }
    });
    const scheduleSection = document.getElementById('packageScheduleSection');
    if (scheduleSection) scheduleSection.hidden = isWoodenBooth;
    const towingField = document.getElementById('towingArrivalField');
    const source = document.getElementById('packageSource')?.value;
    if (towingField) towingField.hidden = isWoodenBooth || source !== 'Mobil Towing';
    const towingInput = document.getElementById('towingArrivalTime');
    if (towingInput) {
      towingInput.disabled = isWoodenBooth || source !== 'Mobil Towing';
      if (towingInput.disabled) towingInput.value = '';
    }

    const sourceInput = document.getElementById('packageSource');
    const packageDate = document.getElementById('packageDate');
    const packageDateField = document.getElementById('packageDateField');
    const deliveryDate = document.getElementById('deliveryDate');
    if (sourceInput) {
      sourceInput.disabled = isWoodenBooth;
      sourceInput.required = !isWoodenBooth;
    }
    if (packageDate) {
      packageDate.disabled = isWoodenBooth || source !== 'Jepara';
      packageDate.required = !isWoodenBooth && source === 'Jepara';
      if (packageDate.disabled) packageDate.value = '';
    }
    if (packageDateField) packageDateField.hidden = isWoodenBooth || source !== 'Jepara';
    if (deliveryDate) {
      deliveryDate.disabled = isWoodenBooth;
      deliveryDate.required = !isWoodenBooth;
      if (deliveryDate.disabled) deliveryDate.value = '';
    }
    const deliveryDateHint = document.getElementById('deliveryDateHint');
    if (deliveryDateHint) deliveryDateHint.hidden = isWoodenBooth || source !== 'Mobil Towing';
    const dateLabel = document.getElementById('packageDateLabel');
    const dateHint = document.getElementById('packageDateHint');
    if (dateLabel) dateLabel.textContent = 'Tanggal Paket dari Jepara *';
    if (dateHint) {
      dateHint.textContent = source === 'Jepara'
        ? 'Tanggal paket disiapkan atau berangkat dari Jepara.'
        : source === 'Mobil Towing'
          ? 'Tanggal paket mengikuti jadwal pengiriman kontainer.'
          : 'Pilih sumber paket untuk menyesuaikan keterangannya.';
    }

    updateValidationSummary(false);
  }

  ['customizationType', 'customColor', 'fulfillmentType', 'packageSource', 'leadOrderBrand'].forEach((id) => {
    document.getElementById(id)?.addEventListener('change', syncOrderCustomFields);
  });
  syncOrderCustomFields();

  window.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') closeOrderModal();
  });
</script>
<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';