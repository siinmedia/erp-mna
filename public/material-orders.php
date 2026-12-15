<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Database;
use App\Core\Gate;
use App\Core\Response;
use App\Core\Session;
use App\Services\MaterialOrderService;

Auth::requireAuth();
Gate::authorize('materials.view');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['action'] ?? '') === 'create')) {
    Gate::authorize('materials.manage');
    App\Core\Csrf::verifyOrFail();
    try {
        MaterialOrderService::create($_POST);
        Session::flash('success', 'Pemesanan bahan baku berhasil dibuat.');
    } catch (\Throwable $e) {
        Session::flash('danger', $e->getMessage());
    }
    Response::redirect('/material-orders.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['action'] ?? '') === 'update')) {
    Gate::authorize('materials.manage');
    App\Core\Csrf::verifyOrFail();
    $orderId = (int) ($_POST['order_id'] ?? 0);
    try {
        MaterialOrderService::update($orderId, $_POST);
        Session::flash('success', 'Pemesanan bahan baku berhasil diperbarui.');
    } catch (\Throwable $e) {
        Session::flash('danger', $e->getMessage());
    }
    Response::redirect('/material-orders.php?detail=' . $orderId);
}

$detailId = isset($_GET['detail']) ? (int) $_GET['detail'] : 0;
if ($detailId > 0) {
    $order = MaterialOrderService::find($detailId);
    if ($order === null) {
        Response::abort(404, 'Pemesanan bahan baku tidak ditemukan.');
    }

    $itemsTotal = 0.0;
    foreach ($order['items'] as $item) {
        $itemsTotal += (float) $item['quantity'] * (float) $item['unit_price'];
    }

    $pageTitle = 'Detail Pemesanan Bahan Baku';
    $activeMenu = 'materials';
    ob_start();
    ?>
    <div class="page-header">
      <div class="page-title">
        <h1>Detail Pemesanan Bahan Baku</h1>
        <p><?= Response::e($order['order_number']) ?></p>
      </div>
      <a href="/material-orders.php" class="btn btn-white"><i class="fa-solid fa-arrow-left"></i> Kembali ke daftar</a>
    </div>

    <section class="panel" style="padding:16px; margin-bottom:14px;">
      <h2 style="font-size:15px; margin-bottom:12px;">Bahan yang dipesan</h2>
      <div class="table-responsive">
        <table class="table-compact">
          <thead><tr><th>Nama Bahan</th><th>Jumlah</th><th>Harga Satuan</th><th>Subtotal</th><th>Catatan</th></tr></thead>
          <tbody>
            <?php foreach ($order['items'] as $item): ?>
              <tr>
                <td><?= Response::e($item['material_name']) ?></td>
                <td><?= Response::e($item['quantity']) ?> <?= Response::e($item['unit']) ?></td>
                <td><?= App\Helpers\rupiah($item['unit_price']) ?></td>
                <td><?= App\Helpers\rupiah((float) $item['quantity'] * (float) $item['unit_price']) ?></td>
                <td><?= Response::e($item['notes'] ?? '-') ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot><tr><th colspan="3" style="text-align:right;">Total bahan</th><th><?= App\Helpers\rupiah($itemsTotal) ?></th><th></th></tr></tfoot>
        </table>
      </div>
    </section>

    <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(280px,1fr)); gap:14px;">
      <section class="panel" style="padding:16px;">
        <h2 style="font-size:15px; margin-bottom:12px;">Informasi Pemesanan</h2>
        <dl style="display:grid; grid-template-columns:155px 1fr; gap:8px 12px;">
          <dt>No. Pesanan</dt><dd><?= Response::e($order['order_number']) ?></dd>
          <dt>Supplier</dt><dd><?= Response::e($order['supplier_name']) ?></dd>
          <dt>Status</dt><dd><?= Response::e($order['status']) ?></dd>
          <dt>Tanggal dibuat</dt><dd><?= App\Helpers\tgl_indo($order['created_at'], true, true) ?></dd>
          <dt>Perkiraan diterima</dt><dd><?= App\Helpers\tgl_indo($order['expected_delivery']) ?></dd>
          <dt>Catatan</dt><dd><?= nl2br(Response::e($order['notes'] ?? '-')) ?></dd>
        </dl>
      </section>

      <section class="panel" style="padding:16px;">
        <h2 style="font-size:15px; margin-bottom:12px;">Biaya Pengiriman</h2>
        <dl style="display:grid; grid-template-columns:155px 1fr; gap:8px 12px;">
          <dt>Estimasi ongkir</dt><dd><?= App\Helpers\rupiah($order['estimated_shipping_cost']) ?></dd>
          <dt>Biaya aktual</dt><dd><?= $order['actual_shipping_cost'] !== null ? App\Helpers\rupiah($order['actual_shipping_cost']) : '-' ?></dd>
        </dl>
      </section>
    </div>

    <?php if (Gate::allows('materials.manage')): ?>
      <section class="panel" style="padding:16px; margin-top:14px;">
        <h2 style="font-size:15px; margin-bottom:12px;">Perbarui Status dan Ongkir</h2>
        <form method="POST" action="material-orders.php?detail=<?= (int) $order['id'] ?>" style="display:grid; grid-template-columns:repeat(auto-fit,minmax(190px,1fr)); gap:12px; align-items:end;">
          <?= App\Core\Csrf::field() ?>
          <input type="hidden" name="action" value="update">
          <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
          <div>
            <label for="materialStatus" style="display:block; margin-bottom:5px;">Status</label>
            <select id="materialStatus" name="status" class="form-input-sm" style="width:100%;">
              <?php foreach (MaterialOrderService::statuses() as $status): ?>
                <option value="<?= Response::e($status) ?>" <?= $order['status'] === $status ? 'selected' : '' ?>><?= Response::e($status) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label for="expectedDelivery" style="display:block; margin-bottom:5px;">Perkiraan diterima</label>
            <input id="expectedDelivery" type="date" name="expected_delivery" class="form-input-sm" style="width:100%;" value="<?= Response::e($order['expected_delivery'] ?? '') ?>">
          </div>
          <div>
            <label for="actualShippingCost" style="display:block; margin-bottom:5px;">Biaya kirim aktual</label>
            <input id="actualShippingCost" type="text" name="actual_shipping_cost" class="form-input-sm" inputmode="numeric" data-money-input pattern="[0-9]+|[0-9]{1,3}(\.[0-9]{3})+" placeholder="Contoh: 4.000.000" style="width:100%;" value="<?= Response::e(\App\Helpers\Money::formatInput($order['actual_shipping_cost'] ?? '')) ?>">
          </div>
          <div>
            <label for="materialOrderNotes" style="display:block; margin-bottom:5px;">Catatan</label>
            <input id="materialOrderNotes" type="text" name="notes" class="form-input-sm" style="width:100%;" value="<?= Response::e($order['notes'] ?? '') ?>">
          </div>
          <div><button type="submit" class="btn btn-primary">Simpan Perubahan</button></div>
        </form>
      </section>
    <?php endif; ?>
    <?php
    $content = ob_get_clean();
    require BASE_PATH . '/views/layouts/app.php';
    exit;
}

$search = trim((string) ($_GET['search'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$orders = MaterialOrderService::getAll($search, $statusFilter);
$pageTitle = 'Pemesanan Bahan Baku';
$activeMenu = 'materials';

ob_start();
?>
<style>
  .material-item-row { display:grid; grid-template-columns:minmax(180px,2fr) minmax(80px,.8fr) minmax(90px,.8fr) minmax(120px,1fr) auto; gap:8px; align-items:center; }
  @media (max-width: 680px) {
    .material-item-row { grid-template-columns:repeat(2,minmax(0,1fr)); }
    .material-item-row input:first-child { grid-column:1 / -1; }
    .material-item-row .remove-material-item { min-width:44px; min-height:44px; }
  }
</style>
<div class="page-header">
  <div class="page-title">
    <h1>Pemesanan Bahan Baku</h1>
    <p>Daftar pengadaan bahan baku dari supplier.</p>
  </div>
  <?php if (Gate::allows('materials.manage')): ?>
    <button type="button" class="btn btn-primary" onclick="openMaterialOrderModal()"><i class="fa-solid fa-plus"></i> Buat Pemesanan</button>
  <?php endif; ?>
</div>

<section class="panel">
  <div class="filter-bar">
    <form method="GET" action="material-orders.php" style="display:flex; gap:8px; flex:1; align-items:center; flex-wrap:wrap;">
      <input type="search" name="search" class="form-input-sm" style="width:260px;" placeholder="Cari nomor, supplier, bahan..." value="<?= Response::e($search) ?>">
      <select name="status" class="form-input-sm">
        <option value="">Semua status</option>
        <?php foreach (MaterialOrderService::statuses() as $status): ?>
          <option value="<?= Response::e($status) ?>" <?= $statusFilter === $status ? 'selected' : '' ?>><?= Response::e($status) ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="btn btn-white btn-sm"><i class="fa-solid fa-filter"></i> Terapkan</button>
      <?php if ($search !== '' || $statusFilter !== ''): ?><a href="material-orders.php" class="btn btn-white btn-sm">Reset</a><?php endif; ?>
    </form>
    <div style="font-size:12px; color:var(--text-muted);">Total: <strong><?= count($orders) ?></strong> pesanan</div>
  </div>

  <div class="table-responsive">
    <table class="table-compact">
      <thead>
        <tr><th>No. Pesanan</th><th>Supplier</th><th>Bahan</th><th>Total Bahan</th><th>Estimasi Ongkir</th><th>Biaya Kirim Aktual</th><th>Status</th><th>Aksi</th></tr>
      </thead>
      <tbody>
        <?php foreach ($orders as $order): ?>
          <tr>
            <td style="font-weight:700; color:var(--primary);"><?= Response::e($order['order_number']) ?></td>
            <td><?= Response::e($order['supplier_name']) ?></td>
            <td><?= Response::e($order['items_summary'] ?? '-') ?></td>
            <td><?= App\Helpers\rupiah($order['items_total']) ?></td>
            <td><?= App\Helpers\rupiah($order['estimated_shipping_cost']) ?></td>
            <td><?= $order['actual_shipping_cost'] !== null ? App\Helpers\rupiah($order['actual_shipping_cost']) : '-' ?></td>
            <td><span class="erp-badge"><?= Response::e($order['status']) ?></span></td>
            <td><a href="material-orders.php?detail=<?= (int) $order['id'] ?>" class="btn btn-white btn-sm"><i class="fa-solid fa-eye"></i> Detail</a></td>
          </tr>
        <?php endforeach; ?>
        <?php if ($orders === []): ?>
          <tr><td colspan="8" style="padding:24px; text-align:center; color:var(--text-muted);">
            <?= $search !== '' || $statusFilter !== '' ? 'Tidak ada pemesanan yang cocok dengan filter.' : 'Belum ada pemesanan bahan baku.' ?>
          </td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<?php if (Gate::allows('materials.manage')): ?>
  <div class="modal-overlay" id="materialOrderModal">
    <div class="modal-box" style="max-width:760px;">
      <div class="modal-header">
        <h3>Buat Pemesanan Bahan Baku</h3>
        <button type="button" class="modal-close" onclick="closeMaterialOrderModal()" aria-label="Tutup"><i class="fa-solid fa-xmark"></i></button>
      </div>
      <form method="POST" action="material-orders.php">
        <?= App\Core\Csrf::field() ?>
        <input type="hidden" name="action" value="create">
        <div class="modal-body">
          <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:12px; margin-bottom:14px;">
            <div>
              <label for="supplierName" style="display:block; margin-bottom:5px;">Nama supplier</label>
              <input id="supplierName" name="supplier_name" class="form-input-sm" maxlength="190" required style="width:100%;">
            </div>
            <div>
              <label for="expectedDeliveryNew" style="display:block; margin-bottom:5px;">Perkiraan diterima</label>
              <input id="expectedDeliveryNew" type="date" name="expected_delivery" class="form-input-sm" style="width:100%;">
            </div>
          </div>

          <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
            <strong>Daftar bahan</strong>
            <button type="button" class="btn btn-white btn-sm" onclick="addMaterialItem()"><i class="fa-solid fa-plus"></i> Tambah bahan</button>
          </div>
          <div id="materialItemRows" style="display:grid; gap:8px;">
            <div class="material-item-row">
              <input name="items[0][material_name]" class="form-input-sm" placeholder="Nama bahan baku" maxlength="190" required>
              <input name="items[0][unit]" class="form-input-sm" placeholder="Satuan" value="pcs" maxlength="50" required>
              <input name="items[0][quantity]" type="number" class="form-input-sm" placeholder="Jumlah" min="0.001" step="0.001" required>
              <input name="items[0][unit_price]" type="text" class="form-input-sm" placeholder="Harga satuan · 4.000.000" inputmode="numeric" data-money-input pattern="[0-9]+|[0-9]{1,3}(\.[0-9]{3})+" value="0" required>
              <button type="button" class="btn btn-white btn-sm remove-material-item" aria-label="Hapus bahan" disabled><i class="fa-solid fa-trash"></i></button>
            </div>
          </div>

          <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-top:14px;">
            <div>
              <label for="estimatedShippingCost" style="display:block; margin-bottom:5px;">Estimasi ongkir</label>
              <input id="estimatedShippingCost" type="text" name="estimated_shipping_cost" class="form-input-sm" inputmode="numeric" data-money-input pattern="[0-9]+|[0-9]{1,3}(\.[0-9]{3})+" value="0" required style="width:100%;">
            </div>
            <div>
              <label for="actualShippingCostNew" style="display:block; margin-bottom:5px;">Biaya kirim aktual</label>
              <input id="actualShippingCostNew" type="text" name="actual_shipping_cost" class="form-input-sm" inputmode="numeric" data-money-input pattern="[0-9]+|[0-9]{1,3}(\.[0-9]{3})+" placeholder="Contoh: 4.000.000" style="width:100%;">
            </div>
          </div>
          <div style="margin-top:12px;">
            <label for="materialOrderNotesNew" style="display:block; margin-bottom:5px;">Catatan</label>
            <textarea id="materialOrderNotesNew" name="notes" class="form-input-sm" rows="3" style="width:100%;"></textarea>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-white btn-sm" onclick="closeMaterialOrderModal()">Batal</button>
          <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-save"></i> Simpan Pemesanan</button>
        </div>
      </form>
    </div>
  </div>
  <script>
    function openMaterialOrderModal() { document.getElementById('materialOrderModal').classList.add('open'); }
    function closeMaterialOrderModal() { document.getElementById('materialOrderModal').classList.remove('open'); }
    let materialItemIndex = 1;
    const materialItemRows = document.getElementById('materialItemRows');
    function updateMaterialRemoveButtons() {
      const buttons = materialItemRows.querySelectorAll('.remove-material-item');
      buttons.forEach((button) => { button.disabled = buttons.length === 1; });
    }
    function addMaterialItem() {
      const index = materialItemIndex++;
      const row = document.createElement('div');
      row.className = 'material-item-row';
      row.innerHTML = `<input name="items[${index}][material_name]" class="form-input-sm" placeholder="Nama bahan baku" maxlength="190" required><input name="items[${index}][unit]" class="form-input-sm" placeholder="Satuan" value="pcs" maxlength="50" required><input name="items[${index}][quantity]" type="number" class="form-input-sm" placeholder="Jumlah" min="0.001" step="0.001" required><input name="items[${index}][unit_price]" type="text" class="form-input-sm" placeholder="Harga satuan · 4.000.000" inputmode="numeric" data-money-input pattern="[0-9]+|[0-9]{1,3}(\\.[0-9]{3})+" value="0" required><button type="button" class="btn btn-white btn-sm remove-material-item" aria-label="Hapus bahan"><i class="fa-solid fa-trash"></i></button>`;
      materialItemRows.appendChild(row);
      updateMaterialRemoveButtons();
    }
    materialItemRows.addEventListener('click', (event) => {
      const button = event.target.closest('.remove-material-item');
      if (button && !button.disabled) {
        button.closest('.material-item-row').remove();
        updateMaterialRemoveButtons();
      }
    });
    updateMaterialRemoveButtons();
  </script>
<?php endif; ?>
<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
