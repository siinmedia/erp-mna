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
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'refresh_source') {
            $sync = MaterialTransactionService::getPageData(true);
            $syncOk = $sync['ok'];
            Session::flash($syncOk ? 'success' : 'danger', $syncOk
                ? number_format((int) ($sync['sync_count'] ?? 0), 0, ',', '.') . ' transaksi berhasil disimpan ke database.'
                : $sync['message']);
            $query = $_GET;
            Response::redirect('/material-transactions.php' . ($query !== [] ? '?' . http_build_query($query) : ''));
        }
        if ($action === 'add_to_process') {
            $id = MaterialTransactionService::addToProcess((string) ($_POST['transaksi_id'] ?? ''));
            Session::flash('success', 'Transaksi lunas ditambahkan ke proses bahan baku.');
            Response::redirect('/material-transactions.php?detail=' . $id);
        }
        if ($action === 'update_process') {
            $id = (int) ($_POST['id'] ?? 0);
            MaterialTransactionService::updateProcess($id, $_POST);
            Session::flash('success', 'Status proses dan pengecekan barang berhasil disimpan.');
            Response::redirect('/material-transactions.php?detail=' . $id);
        }
        throw new RuntimeException('Aksi transaksi tidak dikenal.');
    } catch (Throwable $e) {
        Session::flash('danger', $e->getMessage());
        $id = (int) ($_POST['id'] ?? 0);
        Response::redirect($id > 0 ? '/material-transactions.php?detail=' . $id : '/material-transactions.php');
    }
}

$search = trim((string) ($_GET['search'] ?? ''));
$processFilter = (string) ($_GET['process_filter'] ?? 'not_processed');
if (!in_array($processFilter, ['not_processed', 'processed'], true)) {
    $processFilter = 'not_processed';
}
$pageData = MaterialTransactionService::getPageData();
$available = $processFilter === 'processed'
    ? array_map(static fn (array $row): array => [
        'transaksi_id' => $row['external_transaction_id'], 'tgl_order' => $row['order_date'],
        'created_at' => $row['source_created_at'] ?? null, 'nama_pembeli' => $row['buyer_name'] ?? null,
        'phone_number' => $row['phone_number'] ?? null, 'domisili' => $row['domicile'] ?? null,
        'produk' => $row['product_name'] ?? null, 'alamat' => $row['destination_address'] ?? null,
        'nominal_harga' => $row['nominal_price'] ?? 0, 'estimasi_ongkir' => $row['estimated_shipping'] ?? null,
        'ongkir_real' => $row['actual_shipping'] ?? null, 'jenis_transaksi' => $row['transaction_type'] ?? null,
        'status_pembayaran' => $row['payment_status'] ?? null, 'no_pesanan_shopee' => $row['shopee_order_number'] ?? null,
        'pengiriman_id' => $row['external_shipment_id'] ?? null, 'jasa_ekspedisi' => $row['courier_name'] ?? null,
        'no_resi' => $row['tracking_number'] ?? null, 'status_pengiriman' => $row['external_shipping_status'] ?? null,
        'last_tracked_at' => $row['last_tracked_at'] ?? null, 'admin_pencatat' => $row['recorded_by_name'] ?? null,
        'local_id' => (int) $row['id'], 'process_status' => $row['process_status'] ?? '',
    ], MaterialTransactionService::getProcessed($search))
    : $pageData['available'];
if ($search !== '') {
    $needle = mb_strtolower($search);
    $available = array_values(array_filter($available, static function (array $row) use ($needle): bool {
        $haystack = mb_strtolower(implode(' ', array_map(static fn ($key): string => (string) ($row[$key] ?? ''), [
            'transaksi_id', 'nama_pembeli', 'nama_penerima', 'produk', 'phone_number', 'no_resi',
        ])));
        return str_contains($haystack, $needle);
    }));
}
$availableTotal = count($available);
$availablePerPage = 50;
$availablePageCount = max(1, (int) ceil($availableTotal / $availablePerPage));
$availablePage = min($availablePageCount, max(1, (int) ($_GET['page'] ?? 1)));
$availableOffset = ($availablePage - 1) * $availablePerPage;
$availableStart = $availableTotal > 0 ? $availableOffset + 1 : 0;
$availableEnd = min($availableOffset + $availablePerPage, $availableTotal);
$available = array_slice($available, $availableOffset, $availablePerPage);
$pageUrl = static fn (int $page): string => '/material-transactions.php?' . http_build_query(array_filter(
    ['search' => $search, 'process_filter' => $processFilter, 'page' => $page],
    static fn ($value): bool => $value !== ''
));
$pageNumbers = range(max(1, $availablePage - 2), min($availablePageCount, $availablePage + 2));
$detailId = max(0, (int) ($_GET['detail'] ?? 0));
$detail = $detailId > 0 ? MaterialTransactionService::find($detailId) : null;
if ($detailId > 0 && $detail === null) {
    Response::abort(404, 'Transaksi bahan baku tidak ditemukan.');
}
$hasDetailValue = static function (mixed $value): bool {
    return $value !== null && trim((string) $value) !== '' && trim((string) $value) !== '-';
};
$detailSource = $detail !== null ? (json_decode((string) ($detail['source_payload'] ?? ''), true) ?: []) : [];
$detailActualShipping = $detail['actual_shipping'] ?? null;
if (!$hasDetailValue($detailActualShipping ?? null) && array_key_exists('ongkir_real', $detailSource)) {
    $rawActualShipping = $detailSource['ongkir_real'];
    if (is_numeric($rawActualShipping)) {
        $detailActualShipping = (float) $rawActualShipping;
    } elseif (is_string($rawActualShipping) && trim($rawActualShipping) !== '' && trim($rawActualShipping) !== '-') {
        $digits = preg_replace('/[^0-9]/', '', $rawActualShipping);
        $detailActualShipping = $digits !== '' ? (float) $digits : null;
    }
}
$detailLogs = $detail !== null ? MaterialTransactionService::getLogs($detailId) : [];
$detailPaymentStatus = trim((string) ($detail['payment_status'] ?? ''));
$detailPaymentStatusLabel = $detailPaymentStatus === '' ? '-' : mb_strtoupper(mb_substr($detailPaymentStatus, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($detailPaymentStatus, 1, null, 'UTF-8');
$detailTransactionType = match (mb_strtolower(trim((string) ($detail['transaction_type'] ?? '')), 'UTF-8')) {
    'wa', 'whatsapp' => 'WhatsApp',
    'shopee' => 'Shopee',
    default => trim((string) ($detail['transaction_type'] ?? '')) !== '' ? trim((string) $detail['transaction_type']) : '-',
};
$pageTitle = $detail !== null ? 'Detail Transaksi Bahan Baku' : 'Transaksi Bahan Baku';
$activeMenu = 'material_transactions';
$pageClass = 'material-transactions-page';

ob_start();
?>
<style>
  body.material-transactions-page .app-content { max-width: none; }
  .material-transactions-page .mt-screen { display: grid; gap: 16px; }
  .material-transactions-page .mt-heading { margin-bottom: 0; }
  .material-transactions-page .mt-heading p { max-width: 780px; }
  .material-transactions-page .mt-notice { display: flex; align-items: flex-start; gap: 10px; padding: 12px 14px; border-left: 3px solid #2563eb; background: #eef4fb; color: #294766; font-size: 12px; line-height: 1.5; }
  .material-transactions-page .mt-notice p { margin: 0; }
  .material-transactions-page .mt-section-head { display: flex; align-items: flex-end; justify-content: space-between; gap: 12px; padding: 14px 16px; border-bottom: 1px solid var(--border); }
  .material-transactions-page .mt-section-head h2 { margin: 0; color: var(--text); font-size: 14px; }
  .material-transactions-page .mt-section-head p { margin: 4px 0 0; color: var(--text-muted); font-size: 11px; }
  .material-transactions-page .mt-count { color: var(--text-muted); font-size: 11px; white-space: nowrap; }
  .material-transactions-page .mt-count strong { color: var(--text); }
  .material-transactions-page .mt-pagination { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 16px; border-top: 1px solid var(--border); }
  .material-transactions-page .mt-page-links { display: flex; align-items: center; justify-content: flex-end; gap: 5px; flex-wrap: wrap; }
  .material-transactions-page .mt-page-links .is-current { pointer-events: none; }
  .material-transactions-page .mt-toolbar { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 12px 16px; }
  .material-transactions-page .mt-search { display: flex; align-items: center; gap: 7px; width: min(100%, 580px); }
  .material-transactions-page .mt-search input { flex: 1; min-width: 0; }
  .material-transactions-page .mt-table { min-width: 920px; }
  .material-transactions-page .mt-primary { display: block; color: var(--text); font-weight: 700; }
  .material-transactions-page .mt-clickable-row { cursor: pointer; }
  .material-transactions-page .mt-clickable-row:hover { background: #f7f9fb; }
  .material-transactions-page .mt-clickable-row:focus-visible { outline: 2px solid #315f89; outline-offset: -2px; }
  .material-transactions-page .mt-secondary { display: block; margin-top: 3px; color: var(--text-muted); font-size: 10.5px; }
  .material-transactions-page .mt-status { display: inline-flex; align-items: center; padding: 4px 7px; border: 1px solid #d4dfeb; border-radius: 4px; background: #f5f8fb; color: #294766; font-size: 10.5px; font-weight: 700; white-space: nowrap; }
  .material-transactions-page .mt-source-status { color: #17623d; border-color: #b9dfc9; background: #f0f9f3; }
  .material-transactions-page .mt-payment-status { border: 1px solid #b9dfc9; background: #f0f9f3; color: #17623d; text-transform: capitalize; }
  .material-transactions-page .mt-empty { padding: 28px 16px !important; color: var(--text-muted); text-align: center; }
  .material-transactions-page .mt-details summary { color: var(--primary); cursor: pointer; font-size: 11px; font-weight: 650; }
  .material-transactions-page .mt-source-fields { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 0 16px; padding: 12px 16px; background: #f8fafc; }
  .material-transactions-page .mt-source-fields > div { padding: 8px 0; border-bottom: 1px solid #e9eef4; min-width: 0; }
  .material-transactions-page .mt-source-fields dt { margin-bottom: 3px; color: var(--text-muted); font-size: 10px; }
  .material-transactions-page .mt-source-fields dd { margin: 0; color: var(--text); font-size: 11.5px; overflow-wrap: anywhere; }
  .material-transactions-page .mt-detail-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
  .material-transactions-page .mt-detail-grid { display: grid; grid-template-columns: minmax(0, 1.2fr) minmax(300px, .8fr); gap: 14px; align-items: start; }
  .material-transactions-page .mt-detail-panel { min-width: 0; padding: 16px; }
  .material-transactions-page .mt-detail-panel h2 { margin: 0 0 12px; font-size: 14px; }
  .material-transactions-page .mt-data-list { display: grid; grid-template-columns: minmax(130px, .75fr) minmax(0, 1.25fr); gap: 9px 12px; margin: 0; }
  .material-transactions-page .mt-data-list dt { color: var(--text-muted); font-size: 11px; }
  .material-transactions-page .mt-data-list dd { margin: 0; color: var(--text); font-size: 12px; overflow-wrap: anywhere; }
  .material-transactions-page .mt-form { display: grid; gap: 12px; }
  .material-transactions-page .mt-field { display: grid; gap: 5px; }
  .material-transactions-page .mt-field label { color: var(--text-secondary); font-size: 11px; font-weight: 650; }
  .material-transactions-page .mt-field .form-input-sm { width: 100%; min-height: 40px; }
  .material-transactions-page .mt-help { margin: 0; color: var(--text-muted); font-size: 10.5px; line-height: 1.45; }
  .material-transactions-page .mt-timeline { display: grid; gap: 0; }
  .material-transactions-page .mt-log { display: grid; grid-template-columns: 132px minmax(0, 1fr); gap: 10px; padding: 10px 0; border-bottom: 1px solid var(--border); }
  .material-transactions-page .mt-log:last-child { border-bottom: 0; }
  .material-transactions-page .mt-log time { color: var(--text-muted); font-size: 10px; }
  .material-transactions-page .mt-log strong { display: block; color: var(--text); font-size: 11.5px; }
  .material-transactions-page .mt-log p { margin: 3px 0 0; color: var(--text-secondary); font-size: 11px; white-space: pre-wrap; }
  @media (max-width: 1000px) { .material-transactions-page .mt-detail-grid { grid-template-columns: 1fr; } .material-transactions-page .mt-source-fields { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
  @media (max-width: 680px) {
    .material-transactions-page .mt-section-head, .material-transactions-page .mt-toolbar, .material-transactions-page .mt-detail-head { align-items: stretch; flex-direction: column; }
    .material-transactions-page .mt-toolbar { padding: 10px 12px; }
    .material-transactions-page .mt-search { width: 100%; }
    .material-transactions-page .mt-search input { min-height: 42px; }
    .material-transactions-page .mt-search .btn { min-height: 42px; }
    .material-transactions-page .mt-pagination { align-items: stretch; flex-direction: column; padding: 12px; }
    .material-transactions-page .mt-page-links { justify-content: flex-start; }
    .material-transactions-page .mt-page-links .btn { min-height: 40px; }
    .material-transactions-page .mt-source-fields { grid-template-columns: 1fr; padding: 10px 12px; }
    .material-transactions-page .mt-detail-panel { padding: 13px; }
    .material-transactions-page .mt-data-list { grid-template-columns: minmax(112px, .7fr) minmax(0, 1.3fr); gap: 8px; }
    .material-transactions-page .mt-form .btn { min-height: 44px; }
    .material-transactions-page .mt-log { grid-template-columns: 1fr; gap: 4px; }
  }
</style>
<div class="mt-screen">
  <div class="page-header">
    <div class="page-title mt-heading">
      <h1><?= $detail !== null ? 'Detail Transaksi Bahan Baku' : 'Transaksi Bahan Baku' ?></h1>
      <p><?= $detail !== null ? 'Pantau data sumber, status pengiriman dari API, dan proses bahan baku oleh Leader Logistik.' : 'Daftar transaksi lunas dari sumber API untuk dipilih ke proses persiapan bahan baku.' ?></p>
    </div>
    <?php if ($detail !== null): ?>
      <a href="/material-transactions.php" class="btn btn-white"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Kembali ke daftar</a>
    <?php endif; ?>
  </div>

  <div class="mt-notice">
    <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
    <p>Data transaksi dan status pengiriman berasal dari API. Leader Logistik dapat menambahkan transaksi lunas ke proses, memperbarui tahapan persiapan, dan mencatat hasil pengecekan barang.</p>
  </div>

  <?php if (!$pageData['ok'] || !empty($pageData['warning'])): ?>
    <div class="alert alert-warning" role="status"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> <?= Response::e($pageData['warning'] ?? $pageData['message']) ?><?php if (!$pageData['ok'] && $detail === null): ?> <a href="/developer.php">Buka Developer Setup</a><?php endif; ?></div>
  <?php endif; ?>

  <?php if ($detail !== null): ?>
    <?php
      $processStatuses = MaterialTransactionService::processStatuses();
      $logisticsHandlers = MaterialTransactionService::getLogisticsHandlers();
    ?>
    <div class="mt-detail-head">
      <div>
        <span class="mt-primary">Transaksi #<?= Response::e($detail['external_transaction_id']) ?></span>
        <span class="mt-secondary">Ditambahkan <?= App\Helpers\tgl_indo($detail['created_at'], true, true) ?></span>
      </div>
      <div style="display:flex; gap:7px; flex-wrap:wrap;">
        <span class="mt-status"><?= Response::e($detail['process_status']) ?></span>
        <?php if ($hasDetailValue($detail['external_shipping_status'] ?? null)): ?><span class="mt-status mt-source-status">Pengiriman API: <?= Response::e($detail['external_shipping_status']) ?></span><?php endif; ?>
      </div>
    </div>

    <div class="mt-detail-grid">
      <section class="panel mt-detail-panel">
        <h2>Data transaksi dari sumber</h2>
        <dl class="mt-data-list">
          <?php if ($hasDetailValue($detail['order_date'] ?? null)): ?><dt>Tanggal transaksi</dt><dd><?= App\Helpers\tgl_indo($detail['order_date']) ?></dd><?php endif; ?>
          <?php if ($hasDetailValue($detail['source_created_at'] ?? null)): ?><dt>Waktu dicatat sumber</dt><dd><?= App\Helpers\tgl_indo($detail['source_created_at'], true, true) ?></dd><?php endif; ?>
          <?php if ($hasDetailValue($detail['buyer_name'] ?? null)): ?><dt>Pembeli</dt><dd><?= Response::e($detail['buyer_name']) ?></dd><?php endif; ?>
          <?php if ($hasDetailValue($detail['phone_number'] ?? null)): ?><dt>Telepon</dt><dd><?= Response::e($detail['phone_number']) ?></dd><?php endif; ?>
          <?php if ($hasDetailValue($detail['domicile'] ?? null)): ?><dt>Domisili</dt><dd><?= Response::e($detail['domicile']) ?></dd><?php endif; ?>
          <?php if ($hasDetailValue($detail['product_name'] ?? null)): ?><dt>Produk</dt><dd><?= Response::e($detail['product_name']) ?></dd><?php endif; ?>
          <?php if ($hasDetailValue($detail['nominal_price'] ?? null)): ?><dt>Nominal transaksi</dt><dd><?= App\Helpers\rupiah($detail['nominal_price']) ?></dd><?php endif; ?>
          <?php if ($hasDetailValue($detailPaymentStatusLabel)): ?><dt>Status pembayaran</dt><dd><span class="mt-status mt-payment-status"><?= Response::e($detailPaymentStatusLabel) ?></span></dd><?php endif; ?>
          <?php if ($hasDetailValue($detailTransactionType)): ?><dt>Jenis transaksi</dt><dd><?= Response::e($detailTransactionType) ?></dd><?php endif; ?>
          <?php if ($hasDetailValue($detail['destination_address'] ?? null)): ?><dt>Alamat tujuan</dt><dd><?= nl2br(Response::e($detail['destination_address'])) ?></dd><?php endif; ?>
          <?php if ($hasDetailValue($detail['shopee_order_number'] ?? null)): ?><dt>Nomor pesanan Shopee</dt><dd><?= Response::e($detail['shopee_order_number']) ?></dd><?php endif; ?>
          <?php
            $hasEstimatedShipping = $hasDetailValue($detail['estimated_shipping'] ?? null);
            $hasActualShipping = $hasDetailValue($detailActualShipping);
          ?>
          <?php if ($hasEstimatedShipping || $hasActualShipping): ?>
            <dt><?= $hasEstimatedShipping && $hasActualShipping ? 'Ongkir estimasi / aktual' : ($hasEstimatedShipping ? 'Ongkir estimasi' : 'Ongkir aktual') ?></dt>
            <dd><?= $hasEstimatedShipping ? App\Helpers\rupiah($detail['estimated_shipping']) : '' ?><?= $hasEstimatedShipping && $hasActualShipping ? ' / ' : '' ?><?= $hasActualShipping ? App\Helpers\rupiah($detailActualShipping) : '' ?></dd>
          <?php endif; ?>
          <?php if ($hasDetailValue($detail['courier_name'] ?? null)): ?><dt>Ekspedisi</dt><dd><?= Response::e(App\Helpers\nama_ekspedisi((string) $detail['courier_name'])) ?></dd><?php endif; ?>
          <?php if ($hasDetailValue($detail['tracking_number'] ?? null)): ?><dt>Nomor resi</dt><dd><?= Response::e($detail['tracking_number']) ?></dd><?php endif; ?>
          <?php if ($hasDetailValue($detail['external_shipping_status'] ?? null)): ?><dt>Status pengiriman dari API</dt><dd><span class="mt-status mt-source-status"><?= Response::e($detail['external_shipping_status']) ?></span></dd><?php endif; ?>
          <?php if ($hasDetailValue($detail['last_tracked_at'] ?? null)): ?><dt>Pembaruan pelacakan</dt><dd><?= App\Helpers\tgl_indo($detail['last_tracked_at'], true, true) ?></dd><?php endif; ?>
          <?php if ($hasDetailValue($detail['source_synced_at'] ?? null)): ?><dt>Data API terakhir disinkronkan</dt><dd><?= App\Helpers\tgl_indo($detail['source_synced_at'], true, true) ?></dd><?php endif; ?>
          <?php if ($hasDetailValue($detail['recorded_by_name'] ?? null)): ?><dt>Admin pencatat sumber</dt><dd><?= Response::e($detail['recorded_by_name']) ?></dd><?php endif; ?>
        </dl>
      </section>

      <div style="display:grid; gap:14px;">
        <section class="panel mt-detail-panel">
          <h2>Proses Leader Logistik</h2>
          <form method="POST" action="/material-transactions.php?detail=<?= (int) $detail['id'] ?>" class="mt-form">
            <?= App\Core\Csrf::field() ?>
            <input type="hidden" name="action" value="update_process">
            <input type="hidden" name="id" value="<?= (int) $detail['id'] ?>">
            <div class="mt-field">
              <label for="processStatus">Tahap proses</label>
              <select id="processStatus" name="process_status" class="form-input-sm" required>
                <?php foreach ($processStatuses as $status): ?>
                  <option value="<?= Response::e($status) ?>" <?= $detail['process_status'] === $status ? 'selected' : '' ?>><?= Response::e($status) ?></option>
                <?php endforeach; ?>
              </select>
              <p class="mt-help">Pilih tahap yang sesuai dengan kondisi aktual. Status kirim tetap dibaca dari API.</p>
            </div>
            <div class="mt-field">
              <label for="logisticsHandler">Nama logistik</label>
              <select id="logisticsHandler" name="logistics_handler_id" class="form-input-sm">
                <option value="">Pilih PIC logistik</option>
                <?php foreach ($logisticsHandlers as $handler): ?>
                  <option value="<?= (int) $handler['id'] ?>" <?= (int) ($detail['logistics_handler_id'] ?? 0) === (int) $handler['id'] ? 'selected' : '' ?>><?= Response::e($handler['name']) ?></option>
                <?php endforeach; ?>
              </select>
              <p class="mt-help">Pilih petugas yang menangani persiapan atau pengiriman transaksi ini.</p>
            </div>
            <div class="mt-field">
              <label for="goodsCheckStatus">Pengecekan barang</label>
              <select id="goodsCheckStatus" name="goods_check_status" class="form-input-sm" required>
                <?php foreach (MaterialTransactionService::goodsCheckStatuses() as $status): ?>
                  <option value="<?= Response::e($status) ?>" <?= $detail['goods_check_status'] === $status ? 'selected' : '' ?>><?= Response::e($status) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="mt-field">
              <label for="goodsCheckNote">Catatan kekurangan atau penggantian</label>
              <textarea id="goodsCheckNote" name="goods_check_note" class="form-input-sm" rows="4" maxlength="5000" placeholder="Tulis nama barang yang kurang atau barang penggantinya."><?= Response::e($detail['goods_check_note'] ?? '') ?></textarea>
              <p class="mt-help">Wajib diisi jika barang kurang atau diganti.</p>
            </div>
            <?php if ($detail['process_status'] === 'Complete'): ?><p class="mt-help">Tahap proses sudah Complete. PIC logistik dan hasil pengecekan masih dapat diperbarui.</p><?php endif; ?>
            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Simpan Proses</button>
          </form>
        </section>

        <section class="panel mt-detail-panel">
          <h2>Riwayat proses</h2>
          <div class="mt-timeline">
            <?php foreach ($detailLogs as $log): ?>
              <div class="mt-log">
                <time><?= App\Helpers\tgl_indo($log['created_at'], true, true) ?></time>
                <div>
                  <strong>
                    <?php if ($log['action'] === 'added_to_process'): ?>Ditambahkan ke proses
                    <?php elseif ($log['action'] === 'handler_assigned'): ?>PIC logistik diperbarui
                    <?php elseif ($log['action'] === 'status_updated'): ?><?= Response::e($log['from_status'] ?? '-') ?> → <?= Response::e($log['to_status'] ?? '-') ?>
                    <?php else: ?>Pengecekan barang diperbarui<?php endif; ?>
                  </strong>
                  <p><?= Response::e($log['actor_name'] ?? 'Pengguna') ?><?= !empty($log['goods_check_status']) ? ' · ' . Response::e($log['goods_check_status']) : '' ?><?= !empty($log['note']) ? "\n" . Response::e($log['note']) : '' ?></p>
                </div>
              </div>
            <?php endforeach; ?>
            <?php if ($detailLogs === []): ?><p class="mt-help">Belum ada riwayat proses.</p><?php endif; ?>
          </div>
        </section>
      </div>
    </div>
  <?php else: ?>
    <section class="panel">
      <div class="mt-section-head">
        <div><h2><?= $processFilter === 'processed' ? 'Transaksi sudah diproses' : 'Transaksi lunas di database' ?></h2><p><?= $processFilter === 'processed' ? 'Transaksi yang sudah masuk proses Leader Logistik. Buka detail untuk melihat perkembangannya.' : 'Pilih transaksi lunas yang belum masuk proses Leader Logistik.' ?></p></div>
        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
          <span class="mt-count"><strong><?= number_format($availableTotal, 0, ',', '.') ?></strong> <?= $processFilter === 'processed' ? 'sudah diproses' : 'belum diproses' ?><?php if ($pageData['fetched_at']): ?> · data <?= Response::e($pageData['fetched_at']) ?><?php endif; ?></span>
          <?php if (Gate::allows('material_transactions.manage')): ?>
            <form method="POST" action="/material-transactions.php<?= $_GET !== [] ? '?' . Response::e(http_build_query($_GET)) : '' ?>">
              <?= App\Core\Csrf::field() ?>
              <input type="hidden" name="action" value="refresh_source">
              <button type="submit" class="btn btn-white btn-sm"><i class="fa-solid fa-rotate" aria-hidden="true"></i> Perbarui Data API</button>
            </form>
          <?php endif; ?>
        </div>
      </div>
      <div class="mt-toolbar">
        <form method="GET" action="/material-transactions.php" class="mt-search" role="search">
          <input type="search" name="search" class="form-input-sm" value="<?= Response::e($search) ?>" placeholder="Cari ID, pembeli, produk, atau resi" aria-label="Cari transaksi">
          <select name="process_filter" class="form-input-sm" aria-label="Filter status proses">
            <option value="not_processed" <?= $processFilter === 'not_processed' ? 'selected' : '' ?>>Belum diproses</option>
            <option value="processed" <?= $processFilter === 'processed' ? 'selected' : '' ?>>Sudah diproses</option>
          </select>
          <button type="submit" class="btn btn-white btn-sm"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Cari</button>
          <?php if ($search !== '' || $processFilter !== 'not_processed'): ?><a href="/material-transactions.php" class="btn btn-white btn-sm">Reset</a><?php endif; ?>
        </form>
        <span class="mt-count">Status awal: belum diproses. Status pengiriman dibaca dari sumber API.</span>
      </div>
      <div class="table-responsive">
        <table class="table-compact mt-table">
          <thead><tr><th>ID Transaksi</th><th>Tanggal Order</th><th>Pembeli</th><th>Produk</th><th>Nominal</th><th>Status Pembayaran</th><th>Ekspedisi / Resi</th><th>Status Pengiriman API</th><th><?= $processFilter === 'processed' ? 'Detail' : 'Aksi' ?></th></tr></thead>
          <tbody>
            <?php foreach ($available as $item): ?>
              <?php
                $rawPaymentStatus = trim((string) ($item['status_pembayaran'] ?? ''));
                $paymentStatusLabel = $rawPaymentStatus === '' ? '-' : mb_strtoupper(mb_substr($rawPaymentStatus, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($rawPaymentStatus, 1, null, 'UTF-8');
                $rawTransactionType = trim((string) ($item['jenis_transaksi'] ?? ''));
                $transactionTypeLabel = match (mb_strtolower($rawTransactionType, 'UTF-8')) {
                  'wa', 'whatsapp' => 'WhatsApp',
                  'shopee' => 'Shopee',
                  default => $rawTransactionType !== '' ? $rawTransactionType : '-',
                };
              ?>
              <tr<?php if ($processFilter === 'processed'): ?> class="mt-clickable-row" data-row-href="/material-transactions.php?detail=<?= (int) $item['local_id'] ?>" tabindex="0" role="link" aria-label="Buka detail transaksi #<?= Response::e((string) $item['transaksi_id']) ?>" title="Klik untuk membuka detail transaksi"<?php endif; ?>>
                <td><span class="mt-primary">#<?= Response::e((string) $item['transaksi_id']) ?></span><span class="mt-secondary"><?= Response::e($transactionTypeLabel) ?></span></td>
                <td><?= App\Helpers\tgl_indo($item['tgl_order'] ?? null) ?></td>
                <td><span class="mt-primary"><?= Response::e($item['nama_pembeli'] ?? '-') ?></span></td>
                <td><?= Response::e($item['produk'] ?? '-') ?></td>
                <td><?= App\Helpers\rupiah($item['nominal_harga'] ?? 0) ?></td>
                <td><span class="mt-status mt-payment-status"><?= Response::e($paymentStatusLabel) ?></span></td>
                <td><span class="mt-primary"><?= Response::e(App\Helpers\nama_ekspedisi((string) ($item['jasa_ekspedisi'] ?? ''))) ?></span><span class="mt-secondary"><?= Response::e($item['no_resi'] ?? '-') ?></span></td>
                <td><span class="mt-status mt-source-status"><?= Response::e($item['status_pengiriman'] ?? 'Belum ada status') ?></span></td>
                <td>
                  <?php if ($processFilter === 'processed'): ?>
                    <span class="mt-status">Buka detail</span>
                  <?php else: ?>
                  <form method="POST" action="/material-transactions.php">
                    <?= App\Core\Csrf::field() ?>
                    <input type="hidden" name="action" value="add_to_process">
                    <input type="hidden" name="transaksi_id" value="<?= Response::e((string) $item['transaksi_id']) ?>">
                    <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-arrow-right-to-bracket" aria-hidden="true"></i> Tambahkan</button>
                  </form>
                  <?php endif; ?>
                </td>
              </tr>
              <tr>
                <td colspan="9" style="padding:0;">
                  <details class="mt-details">
                    <summary style="padding:7px 12px;">Informasi tambahan</summary>
                    <dl class="mt-source-fields">
                      <?php foreach ([
                        'created_at' => 'Waktu dibuat sumber',
                        'phone_number' => 'Telepon', 'domisili' => 'Domisili', 'alamat' => 'Alamat',
                        'estimasi_ongkir' => 'Estimasi ongkir', 'ongkir_real' => 'Ongkir aktual', 'no_pesanan_shopee' => 'No. Shopee',
                        'pengiriman_id' => 'ID pengiriman', 'last_tracked_at' => 'Update pelacakan', 'admin_pencatat' => 'Admin pencatat',
                      ] as $key => $label): ?>
                        <div><dt><?= Response::e($label) ?></dt><dd><?= Response::e($key === 'jasa_ekspedisi' ? App\Helpers\nama_ekspedisi((string) ($item[$key] ?? '')) : (string) ($item[$key] ?? '-')) ?></dd></div>
                      <?php endforeach; ?>
                    </dl>
                  </details>
                </td>
              </tr>
            <?php endforeach; ?>
            <?php if ($available === []): ?>
              <tr><td colspan="9" class="mt-empty">
                <?php if ($processFilter === 'processed'): ?><?php if ($search !== ''): ?>Tidak ada transaksi yang sudah diproses dan cocok dengan pencarian.<?php else: ?>Belum ada transaksi yang dimasukkan ke proses Leader Logistik.<?php endif; ?><?php elseif (!$pageData['ok']): ?>Belum dapat memuat transaksi dari API. Periksa kunci API dan koneksi sumber.<?php elseif ($search !== ''): ?>Tidak ada transaksi lunas yang belum diproses dan cocok dengan pencarian.<?php elseif (!$pageData['fetched_at']): ?>Data API belum dimuat ke database. Klik “Perbarui Data API” untuk mengambil data awal.<?php else: ?>Tidak ada transaksi lunas yang belum diproses.<?php endif; ?>
              </td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
      <?php if ($availableTotal > 0): ?>
        <nav class="mt-pagination" aria-label="Navigasi halaman transaksi lunas">
          <span class="mt-count">Menampilkan <?= number_format($availableStart, 0, ',', '.') ?>–<?= number_format($availableEnd, 0, ',', '.') ?> dari <?= number_format($availableTotal, 0, ',', '.') ?> transaksi</span>
          <div class="mt-page-links">
            <?php if ($availablePage > 1): ?><a class="btn btn-white btn-sm" href="<?= Response::e($pageUrl($availablePage - 1)) ?>" aria-label="Halaman sebelumnya">Sebelumnya</a><?php endif; ?>
            <?php foreach ($pageNumbers as $pageNumber): ?>
              <a class="btn <?= $pageNumber === $availablePage ? 'btn-primary is-current' : 'btn-white' ?> btn-sm" href="<?= Response::e($pageUrl($pageNumber)) ?>" <?= $pageNumber === $availablePage ? 'aria-current="page"' : '' ?>><?= $pageNumber ?></a>
            <?php endforeach; ?>
            <?php if ($availablePage < $availablePageCount): ?><a class="btn btn-white btn-sm" href="<?= Response::e($pageUrl($availablePage + 1)) ?>" aria-label="Halaman berikutnya">Berikutnya</a><?php endif; ?>
          </div>
        </nav>
      <?php endif; ?>
    </section>
  <?php endif; ?>
</div>
<script>
  document.querySelectorAll('.mt-clickable-row[data-row-href]').forEach((row) => {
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
