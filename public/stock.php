<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Database;
use App\Core\Gate;
use App\Core\Response;
use App\Core\Session;
use App\Services\MasterService;
use App\Services\StockService;

Auth::requireAuth();
if (($_GET['tab'] ?? '') === 'settings') {
    Gate::authorizeAny(['stock.view', 'master.view']);
} else {
    Gate::authorize('stock.view');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['action'] ?? '') === 'create')) {
    Gate::authorize('stock.manage');
    App\Core\Csrf::verifyOrFail();
    try {
        StockService::create($_POST);
        Session::flash('success', 'Unit berhasil dicatat ke stok.');
    } catch (\Throwable $e) {
        Session::flash('danger', 'Unit belum tersimpan: ' . $e->getMessage());
    }
    Response::redirect('/stock.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['action'] ?? '') === 'update')) {
    Gate::authorize('stock.manage');
    App\Core\Csrf::verifyOrFail();
    try {
        StockService::update((int) ($_POST['id'] ?? 0), $_POST);
        Session::flash('success', 'Data unit berhasil diperbarui.');
    } catch (\Throwable $e) {
        Session::flash('danger', 'Perubahan unit belum tersimpan: ' . $e->getMessage());
    }
    Response::redirect('/stock.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['action'] ?? '') === 'save_brand_package_types')) {
    Gate::authorizeAny(['stock.manage', 'master.manage']);
    App\Core\Csrf::verifyOrFail();
    $selectedBrandId = (int) ($_POST['brand_id'] ?? 0);
    try {
        $packageNames = $_POST['package_names'] ?? [];
        if (!is_array($packageNames)) {
            throw new InvalidArgumentException('Pilihan jenis paket tidak valid.');
        }
        $savedCount = MasterService::saveBrandPackageNames($selectedBrandId, $packageNames);
        Session::flash('success', "{$savedCount} jenis paket disimpan untuk brand.");
    } catch (\Throwable $e) {
        Session::flash('danger', $e->getMessage());
    }
    Response::redirect('/stock.php?tab=settings&package_brand_id=' . $selectedBrandId);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array(($_POST['action'] ?? ''), ['save_product', 'save_size', 'save_vendor', 'save_brand'], true)) {
    Gate::authorizeAny(['stock.manage', 'master.manage']);
    App\Core\Csrf::verifyOrFail();
    try {
        $recordId = !empty($_POST['id']) ? (int) $_POST['id'] : null;
        if (($_POST['action'] ?? '') === 'save_product') {
            StockService::saveStockProduct($_POST, $recordId);
            Session::flash('success', 'Data produk stok berhasil disimpan. Pilihan pada form penerimaan unit ikut diperbarui.');
        } elseif (($_POST['action'] ?? '') === 'save_brand') {
            MasterService::saveBrand($_POST, $recordId);
            Session::flash('success', 'Brand berhasil disimpan. Brand ini tersedia pada pencatatan unit stok.');
        } elseif (($_POST['action'] ?? '') === 'save_size') {
            MasterService::saveContainerSize($_POST, $recordId);
            Session::flash('success', 'Ukuran kontainer berhasil disimpan. Pilihan ukuran pada stok, pesanan, dan PO ikut diperbarui.');
        } else {
            MasterService::saveVendor($_POST, $recordId);
            Session::flash('success', 'Data vendor berhasil disimpan untuk pendataan stok.');
        }
    } catch (\Throwable $e) {
        Session::flash('danger', $e->getMessage());
    }
    Response::redirect('/stock.php?tab=settings');
}

$search = trim((string) ($_GET['search'] ?? ''));
$status = trim((string) ($_GET['status'] ?? ''));
$vendorId = (int) ($_GET['vendor_id'] ?? 0);
$brandId = (int) ($_GET['brand_id'] ?? 0);
$category = trim((string) ($_GET['category'] ?? ''));
$page = (int) ($_GET['page'] ?? 1);
$activeTab = ($_GET['tab'] ?? '') === 'settings' ? 'settings' : 'inventory';

if ($activeTab === 'settings') {
    MasterService::syncBrandsFromLeadProducts();
}

$stockFilters = [
    'search'    => $search,
    'status'    => $status,
    'vendor_id' => $vendorId,
    'brand_id'  => $brandId,
    'category'  => $category,
];
$stockData = $activeTab === 'inventory' ? StockService::getPaginated($page, 15, $stockFilters) : ['data' => [], 'total' => 0];
$stockSummary = $activeTab === 'inventory' ? StockService::getInventorySummary($stockFilters) : [];
$sizes = MasterService::getAllContainerSizes($activeTab !== 'settings');
$vendors = MasterService::getAllVendors($activeTab !== 'settings');
$brands = MasterService::getAllBrands($activeTab !== 'settings');
$brandPackageSchemaReady = $activeTab === 'settings' && MasterService::supportsBrandPackageTypes();
$brandPackageOptions = MasterService::getBrandPackageOptions();
$selectedPackageBrandId = (int) ($_GET['package_brand_id'] ?? 0);
if ($activeTab === 'settings' && $brands !== [] && !in_array($selectedPackageBrandId, array_map('intval', array_column($brands, 'id')), true)) {
    $selectedPackageBrandId = (int) $brands[0]['id'];
}
$selectedBrandPackageNames = $brandPackageSchemaReady ? MasterService::getBrandPackageNames($selectedPackageBrandId) : [];
$unitModels = StockService::getUnitModels();
$productCatalog = StockService::getProductCatalog(false);
$productVendorIds = StockService::getProductVendorIds();
$brandPackageTypeRows = MasterService::getBrandPackageTypeRowsByBrand();
$stockPackageTypeReady = StockService::supportsUnitPackageType();
$stockSchemaReady = StockService::supportsUnitInventory();
$canManageStock = Gate::allows('stock.manage');
$canManageSettings = Gate::allowsAny(['stock.manage', 'master.manage']);

$pageTitle = 'Stok Unit';
$activeMenu = 'stock';
$pageClass = 'stock-page';

ob_start();
?>
<style>
  .stock-page {
    width: 100%;
  }

  .stock-page [hidden] {
    display: none !important;
  }

  .stock-page .stock-clean-container,
  .stock-page .stock-settings-section,
  .stock-page .stock-settings-table-wrap,
  .stock-page .table-responsive {
    width: 100%;
    background: transparent;
    border: 0;
    border-radius: 0;
    box-shadow: none;
    padding: 0;
  }

  .stock-page .stock-settings-section {
    padding: 20px 0;
    border-bottom: 1px solid var(--border-color, #e2e8f0);
  }

  .stock-page .stock-settings-section:last-of-type {
    border-bottom: 0;
  }

  .stock-page .stock-tabs {
    display: flex;
    gap: 18px;
    border-bottom: 1px solid var(--border-color, #e2e8f0);
    margin-bottom: 16px;
  }

  .stock-page .stock-tab {
    padding: 10px 4px;
    font-size: 13px;
    font-weight: 600;
    color: var(--text-muted, #64748b);
    text-decoration: none;
    border-bottom: 2px solid transparent;
    margin-bottom: -1px;
  }

  .stock-page .stock-tab.is-active {
    color: var(--primary, #2563eb);
    border-bottom-color: var(--primary, #2563eb);
  }

  .stock-page .filter-bar {
    padding: 12px 0 16px;
    border-bottom: 1px solid var(--border-color, #e2e8f0);
    margin-bottom: 18px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    background: transparent;
  }

  .stock-page .stock-filter-form {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    flex: 1;
    align-items: center;
  }

  .stock-page .stock-summary-table {
    padding-bottom: 18px;
    margin-bottom: 18px;
    border-bottom: 1px solid var(--border-color, #e2e8f0);
  }

  .stock-page .stock-summary-table caption {
    caption-side: top;
    text-align: left;
    font-size: 13px;
    font-weight: 700;
    color: #1e293b;
    padding: 0 0 10px;
  }

  .stock-page .stock-summary-badge {
    display: inline-block;
    padding: 2px 7px;
    border-radius: 6px;
    font-size: 11px;
    font-weight: 700;
  }

  .stock-page .stock-unit-size-badge {
    background: #f5f3ff;
    color: #6d28d9;
    padding: 2px 8px;
    border-radius: 999px;
    font-size: 11px;
    font-weight: 600;
  }

  .stock-page .stock-settings-heading {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 14px;
  }

  .stock-page .stock-settings-heading h2 {
    margin: 0 0 4px;
    font-size: 15px;
    font-weight: 700;
    color: #0f172a;
  }

  .stock-page .stock-settings-heading p {
    margin: 0;
    font-size: 12px;
    color: var(--text-muted, #64748b);
  }

  .stock-page .brand-package-brand-select {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 14px;
  }

  .stock-page .brand-package-brand-select label {
    font-size: 12px;
    font-weight: 600;
    color: #334155;
  }

  .stock-page .brand-package-fieldset {
    border: 0;
    border-top: 1px solid #e2e8f0;
    border-bottom: 1px solid #e2e8f0;
    padding: 14px 0;
    margin: 0 0 14px;
  }

  .stock-page .brand-package-fieldset legend {
    font-size: 12px;
    font-weight: 700;
    color: #1e293b;
    padding: 0 8px 0 0;
  }

  .stock-page .brand-package-options {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
    gap: 10px;
  }

  .stock-page .brand-package-option {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 13px;
    color: #1e293b;
    cursor: pointer;
  }

  #createModal .modal-box {
    max-width: 820px;
    width: 95%;
    max-height: 90vh;
    display: flex;
    flex-direction: column;
  }

  #createModal .modal-body {
    overflow-y: auto;
    padding: 18px 24px;
  }

  .modal-two-columns {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 16px 20px;
  }

  .modal-full-col {
    grid-column: span 2;
  }

  .modal-field-label {
    display: block;
    font-size: 12px;
    font-weight: 600;
    margin-bottom: 4px;
  }

  .modal-field-input {
    width: 100%;
    box-sizing: border-box;
  }

  @media (max-width: 768px) {
    .modal-two-columns {
      grid-template-columns: 1fr;
    }

    .modal-full-col {
      grid-column: span 1;
    }
  }
</style>

<div class="page-header">
  <div class="page-title">
    <h1><?= $activeTab === 'settings' ? 'Pengaturan Stok Kontainer' : 'Stok Unit' ?></h1>
    <p><?= $activeTab === 'settings' ? 'Atur ukuran unit dan data pemasok yang dipakai pada pencatatan stok.' : 'Catat unit fisik langsung saat masuk. Satu unit memakai satu kode; vendor hanya dicatat sebagai informasi pemasok.' ?></p>
  </div>
  <?php if ($activeTab === 'inventory' && $canManageStock && $stockSchemaReady): ?>
    <div>
      <button type="button" class="btn btn-primary" onclick="openCreateModal()">
        <i class="fa-solid fa-plus"></i> Catat Unit Masuk
      </button>
    </div>
  <?php endif; ?>
</div>

<nav class="stock-tabs" aria-label="Halaman stok">
  <a
    href="stock.php"
    class="stock-tab<?= $activeTab === 'inventory' ? ' is-active' : '' ?>"
    <?= $activeTab === 'inventory' ? ' aria-current="page"' : '' ?>
  >Stok unit</a>
  <a
    href="stock.php?tab=settings"
    class="stock-tab<?= $activeTab === 'settings' ? ' is-active' : '' ?>"
    <?= $activeTab === 'settings' ? ' aria-current="page"' : '' ?>
  >Pengaturan</a>
</nav>

<?php if ($activeTab === 'settings'): ?>
  <section class="stock-settings-section" aria-labelledby="stockBrandsTitle">
    <div class="stock-settings-heading">
      <div>
        <h2 id="stockBrandsTitle">Brand stok</h2>
        <p>Daftar acuan dan nama dari field products pada data lead tersinkron ditambahkan otomatis tanpa duplikat.</p>
      </div>
      <div style="display:flex; align-items:center; gap:10px;">
        <span class="stock-settings-count"><?= count($brands) ?> brand</span>
        <?php if ($canManageSettings): ?>
          <button type="button" class="btn btn-white btn-sm" onclick="openBrandModal()">
            <i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah brand
          </button>
        <?php endif; ?>
      </div>
    </div>

    <?php if ($brands !== []): ?>
      <div class="table-responsive stock-settings-table-wrap">
        <table class="table-compact stock-settings-table">
          <thead>
            <tr>
              <th>Nama brand</th>
              <th>Kode</th>
              <th>Status</th>
              <?php if ($canManageSettings): ?>
                <th>Aksi</th>
              <?php endif; ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($brands as $brand): ?>
              <tr>
                <td><strong><?= Response::e($brand['name']) ?></strong></td>
                <td><?= Response::e($brand['code']) ?></td>
                <td><?= (int) $brand['is_active'] === 1 ? 'Aktif' : 'Nonaktif' ?></td>
                <?php if ($canManageSettings): ?>
                  <td>
                    <button
                      type="button"
                      class="btn btn-white btn-sm"
                      aria-label="Edit brand <?= Response::e($brand['name']) ?>"
                      onclick='editBrand(<?= json_encode($brand, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) ?>)'
                    >Edit</button>
                  </td>
                <?php endif; ?>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php else: ?>
      <p class="stock-settings-empty">Belum ada brand. Tambahkan brand sebelum mencatat unit stok.</p>
    <?php endif; ?>
  </section>

  <section class="stock-settings-section" aria-labelledby="brandPackageTypesTitle">
    <div class="stock-settings-heading">
      <div>
        <h2 id="brandPackageTypesTitle">Jenis paket per brand</h2>
        <p>Pilih brand, lalu tandai paket yang tersedia untuk brand tersebut. Pilihan tiap brand disimpan terpisah.</p>
      </div>
    </div>

    <?php if (!$brandPackageSchemaReady): ?>
      <p class="stock-schema-notice" role="status">Pengaturan jenis paket membutuhkan migrasi database 012_brand_package_types.sql.</p>
    <?php elseif ($brands === []): ?>
      <p class="stock-settings-empty">Tambahkan brand terlebih dahulu untuk mengatur jenis paket.</p>
    <?php elseif (!$canManageSettings): ?>
      <p class="stock-schema-notice" role="status">Perlu izin pengelolaan stok atau master data untuk mengubah jenis paket per brand.</p>
    <?php else: ?>
      <form method="GET" action="stock.php" class="brand-package-brand-select">
        <input type="hidden" name="tab" value="settings">
        <label for="packageBrandSelect">Brand</label>
        <select id="packageBrandSelect" name="package_brand_id" class="form-input-sm">
          <?php foreach ($brands as $brand): ?>
            <option value="<?= (int) $brand['id'] ?>" <?= $selectedPackageBrandId === (int) $brand['id'] ? 'selected' : '' ?>>
              <?= Response::e($brand['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-white btn-sm">Pilih brand</button>
      </form>

      <form method="POST" action="stock.php" class="brand-package-form">
        <?= App\Core\Csrf::field() ?>
        <input type="hidden" name="action" value="save_brand_package_types">
        <input type="hidden" name="brand_id" value="<?= $selectedPackageBrandId ?>">
        <fieldset class="brand-package-fieldset">
          <legend>Paket untuk <?= Response::e((string) (array_column($brands, 'name', 'id')[$selectedPackageBrandId] ?? 'brand terpilih')) ?></legend>
          <div class="brand-package-options">
            <?php foreach ($brandPackageOptions as $packageName): ?>
              <label class="brand-package-option">
                <input
                  type="checkbox"
                  name="package_names[]"
                  value="<?= Response::e($packageName) ?>"
                  <?= in_array($packageName, $selectedBrandPackageNames, true) ? 'checked' : '' ?>
                >
                <span><?= Response::e($packageName) ?></span>
              </label>
            <?php endforeach; ?>
          </div>
        </fieldset>
        <button type="submit" class="btn btn-primary">Simpan jenis paket</button>
      </form>
    <?php endif; ?>
  </section>

  <section class="stock-settings-section" aria-labelledby="stockSizesTitle">
    <div class="stock-settings-heading">
      <div>
        <h2 id="stockSizesTitle">Ukuran kontainer</h2>
        <p>Ukuran aktif muncul otomatis pada form stok, pesanan, dan purchase order.</p>
      </div>
      <?php if ($canManageSettings): ?>
        <button type="button" class="btn btn-primary btn-sm" onclick="openSizeModal()">
          <i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah ukuran
        </button>
      <?php endif; ?>
    </div>

    <?php if ($sizes !== []): ?>
      <div class="table-responsive stock-settings-table-wrap">
        <table class="table-compact stock-settings-table">
          <thead>
            <tr>
              <th>Kode</th>
              <th>Nama ukuran</th>
              <th>Dimensi</th>
              <th>Penggunaan</th>
              <th>Status</th>
              <?php if ($canManageSettings): ?>
                <th>Aksi</th>
              <?php endif; ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($sizes as $size): ?>
              <?php $dimension = array_filter([$size['length_m'], $size['width_m'], $size['height_m']], static fn ($value): bool => $value !== null && $value !== ''); ?>
              <tr>
                <td><?= Response::e($size['code']) ?></td>
                <td>
                  <strong><?= Response::e($size['name']) ?></strong>
                  <?= (int) $size['is_default'] === 1 ? '<small class="stock-settings-default" style="display:block; color:var(--text-muted); font-size:11px;">Ukuran default</small>' : '' ?>
                </td>
                <td>
                  <?= $dimension !== [] ? Response::e(implode(' × ', array_map(static fn ($value): string => rtrim(rtrim((string) $value, '0'), '.') . ' m', $dimension))) : 'Dimensi belum diisi' ?>
                </td>
                <td><?= (int) $size['is_custom'] === 1 ? 'Kustom' : 'Standar' ?></td>
                <td><?= (int) $size['is_active'] === 1 ? 'Aktif' : 'Nonaktif' ?></td>
                <?php if ($canManageSettings): ?>
                  <td>
                    <button
                      type="button"
                      class="btn btn-white btn-sm"
                      aria-label="Edit ukuran <?= Response::e($size['name']) ?>"
                      onclick='editSize(<?= json_encode($size, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) ?>)'
                    >Edit</button>
                  </td>
                <?php endif; ?>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php else: ?>
      <p class="stock-settings-empty">Belum ada ukuran. Tambahkan ukuran sebelum mencatat unit Gerobak Kontainer.</p>
    <?php endif; ?>
  </section>

  <section class="stock-settings-section" aria-labelledby="stockVendorsTitle">
    <div class="stock-settings-heading">
      <div>
        <h2 id="stockVendorsTitle">Data vendor pemasok</h2>
        <p>Vendor tidak menentukan proses penambahan stok. Data ini hanya untuk pencatatan, dan boleh dikosongkan saat unit masuk.</p>
      </div>
      <?php if ($canManageSettings): ?>
        <button type="button" class="btn btn-white btn-sm" onclick="openVendorModal()">
          <i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah vendor
        </button>
      <?php endif; ?>
    </div>

    <?php if ($vendors !== []): ?>
      <div class="table-responsive stock-settings-table-wrap">
        <table class="table-compact stock-settings-table">
          <thead>
            <tr>
              <th>Nama vendor</th>
              <th>Kode</th>
              <th>Kontak</th>
              <th>Status</th>
              <?php if ($canManageSettings): ?>
                <th>Aksi</th>
              <?php endif; ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($vendors as $vendor): ?>
              <tr>
                <td><strong><?= Response::e($vendor['name']) ?></strong></td>
                <td><?= Response::e($vendor['code']) ?></td>
                <td><?= Response::e($vendor['contact_person'] ?: $vendor['phone'] ?: 'Belum dicatat') ?></td>
                <td><?= (int) $vendor['is_active'] === 1 ? 'Aktif' : 'Nonaktif' ?></td>
                <?php if ($canManageSettings): ?>
                  <td>
                    <button
                      type="button"
                      class="btn btn-white btn-sm"
                      aria-label="Edit vendor <?= Response::e($vendor['name']) ?>"
                      onclick='editVendor(<?= json_encode($vendor, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) ?>)'
                    >Edit</button>
                  </td>
                <?php endif; ?>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php else: ?>
      <p class="stock-settings-empty">Belum ada vendor tersimpan. Anda tetap bisa mencatat unit tanpa vendor.</p>
    <?php endif; ?>
  </section>

  <?php if ($canManageSettings): ?>
    <div class="modal-overlay" id="brandSettingsModal">
      <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="brandSettingsTitle">
        <div class="modal-header">
          <h3 id="brandSettingsTitle">Tambah brand stok</h3>
          <button type="button" class="modal-close" aria-label="Tutup" onclick="closeSettingsModal('brandSettingsModal')">
            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
          </button>
        </div>
        <form method="POST" action="stock.php?tab=settings">
          <?= App\Core\Csrf::field() ?>
          <input type="hidden" name="action" value="save_brand">
          <input type="hidden" name="id" id="stockBrandId">
          <div class="modal-body stock-settings-form">
            <div style="margin-bottom:12px;">
              <label for="stockBrandName" class="modal-field-label">Nama brand</label>
              <input type="text" name="name" id="stockBrandName" class="form-input-sm modal-field-input" maxlength="150" required>
            </div>
            <div style="margin-bottom:12px;">
              <label for="stockBrandCode" class="modal-field-label">Kode brand</label>
              <input type="text" name="code" id="stockBrandCode" class="form-input-sm modal-field-input" maxlength="50" required>
            </div>
            <label class="stock-check" style="font-size:12px;">
              <input type="checkbox" name="is_active" id="stockBrandActive" value="1" checked> Aktif untuk pencatatan stok
            </label>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-white btn-sm" onclick="closeSettingsModal('brandSettingsModal')">Batal</button>
            <button type="submit" class="btn btn-primary btn-sm">Simpan brand</button>
          </div>
        </form>
      </div>
    </div>

    <div class="modal-overlay" id="sizeSettingsModal">
      <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="sizeSettingsTitle" style="max-width:540px;">
        <div class="modal-header">
          <h3 id="sizeSettingsTitle">Tambah ukuran kontainer</h3>
          <button type="button" class="modal-close" aria-label="Tutup" onclick="closeSettingsModal('sizeSettingsModal')">
            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
          </button>
        </div>
        <form method="POST" action="stock.php?tab=settings">
          <?= App\Core\Csrf::field() ?>
          <input type="hidden" name="action" value="save_size">
          <input type="hidden" name="id" id="stockSizeId">
          <div class="modal-body stock-settings-form">
            <div style="display:grid; grid-template-columns:1fr 2fr; gap:12px; margin-bottom:12px;">
              <div>
                <label for="stockSizeCode" class="modal-field-label">Kode ukuran</label>
                <input type="text" name="code" id="stockSizeCode" class="form-input-sm modal-field-input" maxlength="50" required>
              </div>
              <div>
                <label for="stockSizeName" class="modal-field-label">Nama ukuran</label>
                <input type="text" name="name" id="stockSizeName" class="form-input-sm modal-field-input" maxlength="100" required>
              </div>
            </div>
            <label class="modal-field-label">Dimensi Unit (Meter)</label>
            <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:10px; margin-bottom:14px;">
              <div>
                <input type="number" step="0.01" min="0" placeholder="Panjang (m)" name="length_m" id="stockSizeLength" class="form-input-sm modal-field-input">
              </div>
              <div>
                <input type="number" step="0.01" min="0" placeholder="Lebar (m)" name="width_m" id="stockSizeWidth" class="form-input-sm modal-field-input">
              </div>
              <div>
                <input type="number" step="0.01" min="0" placeholder="Tinggi (m)" name="height_m" id="stockSizeHeight" class="form-input-sm modal-field-input">
              </div>
            </div>
            <div style="display:flex; flex-direction:column; gap:6px; font-size:12px;">
              <label class="stock-check"><input type="checkbox" name="is_custom" id="stockSizeCustom" value="1"> Ukuran kustom</label>
              <label class="stock-check"><input type="checkbox" name="is_default" id="stockSizeDefault" value="1"> Jadikan ukuran default</label>
              <label class="stock-check"><input type="checkbox" name="is_active" id="stockSizeActive" value="1" checked> Aktif dan tersedia untuk dipilih</label>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-white btn-sm" onclick="closeSettingsModal('sizeSettingsModal')">Batal</button>
            <button type="submit" class="btn btn-primary btn-sm">Simpan ukuran</button>
          </div>
        </form>
      </div>
    </div>

    <div class="modal-overlay" id="vendorSettingsModal">
      <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="vendorSettingsTitle" style="max-width:580px;">
        <div class="modal-header">
          <h3 id="vendorSettingsTitle">Tambah vendor pemasok</h3>
          <button type="button" class="modal-close" aria-label="Tutup" onclick="closeSettingsModal('vendorSettingsModal')">
            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
          </button>
        </div>
        <form method="POST" action="stock.php?tab=settings">
          <?= App\Core\Csrf::field() ?>
          <input type="hidden" name="action" value="save_vendor">
          <input type="hidden" name="id" id="stockVendorId">
          <div class="modal-body stock-settings-form">
            <div style="display:grid; grid-template-columns:2fr 1fr; gap:12px; margin-bottom:10px;">
              <div>
                <label for="stockVendorName" class="modal-field-label">Nama vendor</label>
                <input type="text" name="name" id="stockVendorName" class="form-input-sm modal-field-input" maxlength="150" required>
              </div>
              <div>
                <label for="stockVendorCode" class="modal-field-label">Kode vendor</label>
                <input type="text" name="code" id="stockVendorCode" class="form-input-sm modal-field-input" maxlength="50" required>
              </div>
            </div>
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:10px;">
              <div>
                <label for="stockVendorContact" class="modal-field-label">Kontak person</label>
                <input type="text" name="contact_person" id="stockVendorContact" class="form-input-sm modal-field-input">
              </div>
              <div>
                <label for="stockVendorPhone" class="modal-field-label">Nomor telepon</label>
                <input type="text" name="phone" id="stockVendorPhone" class="form-input-sm modal-field-input">
              </div>
            </div>
            <input type="hidden" name="email" id="stockVendorEmail" value="">
            <div style="margin-bottom:10px;">
              <label for="stockVendorAddress" class="modal-field-label">Alamat</label>
              <textarea name="address" id="stockVendorAddress" class="form-input-sm modal-field-input" style="height:45px;"></textarea>
            </div>
            <div style="margin-bottom:10px;">
              <label for="stockVendorNotes" class="modal-field-label">Catatan</label>
              <textarea name="notes" id="stockVendorNotes" class="form-input-sm modal-field-input" style="height:45px;"></textarea>
            </div>
            <label class="stock-check" style="font-size:12px;">
              <input type="checkbox" name="is_active" id="stockVendorActive" value="1" checked> Aktif untuk pendataan
            </label>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-white btn-sm" onclick="closeSettingsModal('vendorSettingsModal')">Batal</button>
            <button type="submit" class="btn btn-primary btn-sm">Simpan vendor</button>
          </div>
        </form>
      </div>
    </div>

    <script>
      function openBrandModal() {
        document.getElementById('stockBrandId').value = '';
        document.getElementById('stockBrandName').value = '';
        document.getElementById('stockBrandCode').value = '';
        document.getElementById('stockBrandActive').checked = true;
        document.getElementById('brandSettingsTitle').textContent = 'Tambah brand stok';
        document.getElementById('brandSettingsModal').classList.add('open');
        document.getElementById('stockBrandName').focus();
      }

      function editBrand(brand) {
        document.getElementById('stockBrandId').value = brand.id;
        document.getElementById('stockBrandName').value = brand.name || '';
        document.getElementById('stockBrandCode').value = brand.code || '';
        document.getElementById('stockBrandActive').checked = Number(brand.is_active) === 1;
        document.getElementById('brandSettingsTitle').textContent = 'Edit brand stok';
        document.getElementById('brandSettingsModal').classList.add('open');
        document.getElementById('stockBrandName').focus();
      }

      function openSizeModal() {
        document.getElementById('sizeSettingsTitle').textContent = 'Tambah ukuran kontainer';
        document.getElementById('stockSizeId').value = '';
        ['Code', 'Name', 'Length', 'Width', 'Height'].forEach((key) => {
          document.getElementById('stockSize' + key).value = '';
        });
        document.getElementById('stockSizeCustom').checked = false;
        document.getElementById('stockSizeDefault').checked = false;
        document.getElementById('stockSizeActive').checked = true;
        document.getElementById('sizeSettingsModal').classList.add('open');
        document.getElementById('stockSizeCode').focus();
      }

      function editSize(size) {
        document.getElementById('sizeSettingsTitle').textContent = 'Edit ukuran kontainer';
        document.getElementById('stockSizeId').value = size.id;
        document.getElementById('stockSizeCode').value = size.code;
        document.getElementById('stockSizeName').value = size.name;
        document.getElementById('stockSizeLength').value = size.length_m || '';
        document.getElementById('stockSizeWidth').value = size.width_m || '';
        document.getElementById('stockSizeHeight').value = size.height_m || '';
        document.getElementById('stockSizeCustom').checked = Number(size.is_custom) === 1;
        document.getElementById('stockSizeDefault').checked = Number(size.is_default) === 1;
        document.getElementById('stockSizeActive').checked = Number(size.is_active) === 1;
        document.getElementById('sizeSettingsModal').classList.add('open');
        document.getElementById('stockSizeCode').focus();
      }

      const stockReferenceVendorCodes = <?= json_encode(array_values(array_unique(array_filter(array_column($productCatalog, 'vendor_code')))), JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) ?>;

      function openVendorModal() {
        document.getElementById('stockVendorId').value = '';
        ['Name', 'Code', 'Contact', 'Phone', 'Email', 'Address', 'Notes'].forEach((key) => {
          document.getElementById('stockVendor' + key).value = '';
        });
        document.getElementById('stockVendorCode').readOnly = false;
        document.getElementById('stockVendorActive').checked = true;
        document.getElementById('vendorSettingsTitle').textContent = 'Tambah vendor pemasok';
        document.getElementById('vendorSettingsModal').classList.add('open');
        document.getElementById('stockVendorName').focus();
      }

      function editVendor(vendor) {
        document.getElementById('stockVendorId').value = vendor.id;
        document.getElementById('stockVendorName').value = vendor.name || '';
        document.getElementById('stockVendorCode').value = vendor.code || '';
        document.getElementById('stockVendorCode').readOnly = stockReferenceVendorCodes.includes(vendor.code);
        document.getElementById('stockVendorContact').value = vendor.contact_person || '';
        document.getElementById('stockVendorPhone').value = vendor.phone || '';
        document.getElementById('stockVendorEmail').value = vendor.email || '';
        document.getElementById('stockVendorAddress').value = vendor.address || '';
        document.getElementById('stockVendorNotes').value = vendor.notes || '';
        document.getElementById('stockVendorActive').checked = Number(vendor.is_active) === 1;
        document.getElementById('vendorSettingsTitle').textContent = 'Edit data vendor';
        document.getElementById('vendorSettingsModal').classList.add('open');
        document.getElementById('stockVendorName').focus();
      }

      function closeSettingsModal(id) {
        document.getElementById(id).classList.remove('open');
      }

      document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
          document.querySelectorAll('.stock-page .modal-overlay.open').forEach((modal) => {
            modal.classList.remove('open');
          });
        }
      });
    </script>
  <?php endif; ?>
<?php else: ?>

  <?php if (!$stockSchemaReady): ?>
    <div class="stock-schema-notice" role="status" style="margin-bottom:14px; font-size:12px;">
      Pencatatan stok berdasarkan brand dan vendor menunggu migrasi database <code>009_inventory_unit_vendor.sql</code>. Data stok lama tetap bisa dilihat.
    </div>
  <?php endif; ?>

  <div class="stock-clean-container">
    <div class="filter-bar">
      <form method="GET" action="stock.php" class="stock-filter-form">
        <input
          type="search"
          name="search"
          class="form-input-sm"
          style="min-width:180px;"
          placeholder="Cari model, kode, vendor..."
          value="<?= Response::e($search) ?>"
          aria-label="Cari stok"
        >
        <select name="brand_id" class="form-input-sm" aria-label="Filter brand">
          <option value="">Semua brand</option>
          <?php foreach ($brands as $brand): ?>
            <option value="<?= (int) $brand['id'] ?>" <?= $brandId === (int) $brand['id'] ? 'selected' : '' ?>>
              <?= Response::e($brand['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <select name="vendor_id" class="form-input-sm" aria-label="Filter vendor">
          <option value="">Semua vendor</option>
          <?php foreach ($vendors as $vendor): ?>
            <option value="<?= (int) $vendor['id'] ?>" <?= $vendorId === (int) $vendor['id'] ? 'selected' : '' ?>>
              <?= Response::e($vendor['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <select name="category" class="form-input-sm" aria-label="Filter jenis unit">
          <option value="">Semua jenis unit</option>
          <?php foreach (array_keys($unitModels) as $unitCategory): ?>
            <option value="<?= Response::e($unitCategory) ?>" <?= $category === $unitCategory ? 'selected' : '' ?>>
              <?= Response::e($unitCategory) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <select name="status" class="form-input-sm" aria-label="Filter status stok">
          <option value="">-- Semua Status --</option>
          <?php foreach (['Available', 'Reserved', 'Ready to Ship', 'Shipped', 'Returned', 'Damaged'] as $st): ?>
            <option value="<?= $st ?>" <?= $status === $st ? 'selected' : '' ?>><?= $st ?></option>
          <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-white btn-sm">
          <i class="fa-solid fa-filter"></i> Tampilkan
        </button>
        <?php if ($search !== '' || $status !== '' || $vendorId > 0 || $brandId > 0 || $category !== ''): ?>
          <a href="stock.php" class="btn btn-white btn-sm">Reset</a>
        <?php endif; ?>
      </form>
      <div class="stock-result-count" style="font-size:12px; color:var(--text-muted);">
        Unit fisik: <strong><?= $stockData['total'] ?></strong>
      </div>
    </div>

    <div class="table-responsive stock-summary-table">
      <table class="table-compact">
        <caption>Jumlah unit per brand, jenis, ukuran, dan vendor.</caption>
        <thead>
          <tr>
            <th>Brand</th>
            <th>Jenis</th>
            <th>Model</th>
            <th>Ukuran</th>
            <th>Vendor</th>
            <th>Total</th>
            <th>Tersedia</th>
            <th>Dipesan</th>
            <th>Siap Kirim</th>
            <th>Terkirim</th>
            <th>Lainnya</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($stockSummary as $summary): ?>
            <tr>
              <td><strong><?= Response::e($summary['brand_name']) ?></strong></td>
              <td><?= Response::e($summary['category_name']) ?></td>
              <td><?= Response::e($summary['model_name']) ?></td>
              <td><?= Response::e($summary['size_name']) ?></td>
              <td><?= Response::e($summary['vendor_name']) ?></td>
              <td><strong style="color:var(--primary); font-size:13px;"><?= (int) $summary['total_units'] ?></strong></td>
              <td><span class="stock-summary-badge" style="background:#dcfce7; color:#15803d;"><?= (int) $summary['available_units'] ?></span></td>
              <td><span class="stock-summary-badge" style="background:#fef3c7; color:#b45309;"><?= (int) $summary['reserved_units'] ?></span></td>
              <td><span class="stock-summary-badge" style="background:#e0e7ff; color:#4338ca;"><?= (int) $summary['ready_units'] ?></span></td>
              <td><span class="stock-summary-badge" style="background:#f1f5f9; color:#475569;"><?= (int) $summary['shipped_units'] ?></span></td>
              <td><span class="stock-summary-badge" style="background:#fee2e2; color:#b91c1c;"><?= (int) $summary['other_units'] ?></span></td>
            </tr>
          <?php endforeach; ?>
          <?php if ($stockSummary === []): ?>
            <tr>
              <td colspan="11" class="stock-empty">Belum ada unit untuk filter ini. Catat unit masuk atau ubah filter vendor dan jenis.</td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <div class="table-responsive">
      <table class="table-compact">
        <thead>
          <tr>
            <th>Brand</th>
            <th>Kode Unit</th>
            <th>Jenis / Model</th>
            <th>Jenis Paket</th>
            <th>Vendor</th>
            <th>Ukuran</th>
            <th>Lokasi Penyimpanan</th>
            <th>Tgl Produksi</th>
            <th>Status Stok</th>
            <th>Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($stockData['data'] as $c): ?>
            <tr>
              <td><strong><?= Response::e($c['brand_name']) ?></strong></td>
              <td style="font-weight:700; color:var(--purple);"><?= Response::e($c['container_code']) ?></td>
              <td>
                <strong><?= Response::e($c['category_name']) ?></strong>
                <small class="stock-cell-secondary" style="display:block; font-size:11px; color:var(--text-muted);"><?= Response::e($c['model_name']) ?></small>
              </td>
              <td><?= Response::e($c['package_name'] ?? 'Belum dipilih') ?></td>
              <td><?= Response::e($c['vendor_name']) ?></td>
              <td>
                <span class="erp-badge stock-unit-size-badge">
                  <?= Response::e($c['size_name'] ?? 'Tidak pakai ukuran') ?>
                </span>
              </td>
              <td>
                <i class="fa-solid fa-location-dot" style="color:#64748b; margin-right:4px;"></i>
                <?= Response::e($c['location']) ?>
              </td>
              <td><?= !empty($c['production_date']) ? App\Helpers\tgl_indo($c['production_date'], false, true) : '-' ?></td>
              <td><?= App\Helpers\badge_status($c['status'], 'stock') ?></td>
              <td>
                <div style="display:flex; gap:4px;">
                  <a href="reports.php?tab=movements&container_id=<?= $c['id'] ?>" class="btn btn-white btn-sm" title="Lihat History Perpindahan">
                    <i class="fa-solid fa-timeline" aria-hidden="true"></i>
                  </a>
                  <?php if ($canManageStock && $stockSchemaReady): ?>
                    <button
                      type="button"
                      class="btn btn-white btn-sm"
                      onclick="openEditModal(<?= htmlspecialchars(json_encode($c, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG), ENT_QUOTES, 'UTF-8') ?>)"
                    >
                      <i class="fa-solid fa-pen" aria-hidden="true"></i> Edit
                    </button>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if ($stockData['data'] === []): ?>
            <tr>
              <td colspan="10" class="stock-empty">Belum ada unit yang tercatat. Catat unit masuk untuk mulai menghitung stok.</td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="modal-overlay" id="createModal">
    <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="stockModalTitle">
      <div class="modal-header">
        <h3 id="stockModalTitle">Catat Unit Masuk</h3>
        <button type="button" class="modal-close" onclick="closeCreateModal()">
          <i class="fa-solid fa-xmark"></i>
        </button>
      </div>
      <form method="POST" action="stock.php">
        <?= App\Core\Csrf::field() ?>
        <input type="hidden" name="action" value="create">
        <input type="hidden" name="id" value="">

        <div class="modal-body">
          <div class="modal-two-columns">
            <div>
              <label for="stockBrand" class="modal-field-label">Brand unit</label>
              <select id="stockBrand" name="brand_id" class="form-input-sm modal-field-input" required>
                <option value="">Pilih brand</option>
                <?php foreach ($brands as $brand): ?>
                  <option value="<?= (int) $brand['id'] ?>"><?= Response::e($brand['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <div>
              <label for="stockCode" class="modal-field-label">Kode unit</label>
              <input id="stockCode" type="text" name="container_code" class="form-input-sm modal-field-input" style="font-weight:700;" placeholder="Contoh: KTR-001" required>
            </div>

            <div>
              <label for="stockUnitCategory" class="modal-field-label">Jenis unit</label>
              <select id="stockUnitCategory" name="unit_category" class="form-input-sm modal-field-input" required>
                <option value="">Pilih jenis unit</option>
                <?php foreach (StockService::INVENTORY_CATEGORIES as $unitCategory): ?>
                  <option value="<?= Response::e($unitCategory) ?>"><?= Response::e($unitCategory) ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <div>
              <label for="stockUnitModel" class="modal-field-label">Model unit</label>
              <input id="stockUnitModel" name="unit_model" class="form-input-sm modal-field-input" list="stockUnitModelOptions" maxlength="150" required disabled placeholder="Pilih atau ketik model unit">
              <datalist id="stockUnitModelOptions"></datalist>
            </div>

            <div>
              <label for="stockPackageType" class="modal-field-label">Jenis paket</label>
              <select id="stockPackageType" name="brand_package_type_id" class="form-input-sm modal-field-input" disabled>
                <option value="">Pilih brand terlebih dahulu</option>
              </select>
            </div>

            <div>
              <label for="stockVendor" class="modal-field-label">Vendor pemasok</label>
              <select id="stockVendor" name="vendor_id" class="form-input-sm modal-field-input">
                <option value="">Tidak dicatat</option>
                <?php foreach ($vendors as $vendor): ?>
                  <option value="<?= (int) $vendor['id'] ?>" data-vendor-name="<?= Response::e($vendor['name']) ?>">
                    <?= Response::e($vendor['name']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div id="stockSizeField" hidden>
              <label for="stockSizeSelect" class="modal-field-label">Ukuran kontainer</label>
              <select name="container_size_id" class="form-input-sm modal-field-input" id="stockSizeSelect" disabled>
                <option value="">Pilih ukuran standar</option>
                <?php foreach ($sizes as $s): ?>
                  <option value="<?= $s['id'] ?>"><?= Response::e($s['name']) ?> <?= $s['is_default'] ? '(Default)' : '' ?></option>
                <?php endforeach; ?>
                <option value="custom">Ukuran kustom</option>
              </select>
            </div>

            <div id="stockCustomSizeField" hidden>
              <label for="stockCustomSize" class="modal-field-label">Ukuran kustom</label>
              <input type="text" name="custom_size" id="stockCustomSize" class="form-input-sm modal-field-input" maxlength="150" placeholder="Contoh: 2,5 m x 1,5 m x tinggi">
            </div>

            <div>
              <label for="stockLocation" class="modal-field-label">Lokasi Penyimpanan / Gudang</label>
              <input id="stockLocation" type="text" name="location" class="form-input-sm modal-field-input" placeholder="Contoh: Gudang Barat" required>
            </div>

            <div id="stockProductionDateField">
              <label for="stockProductionDate" class="modal-field-label">Tanggal Produksi / Selesai</label>
              <input id="stockProductionDate" type="date" name="production_date" class="form-input-sm modal-field-input" value="<?= date('Y-m-d') ?>">
            </div>

            <div class="modal-full-col" id="stockStatusField" hidden>
              <label for="stockStatus" class="modal-field-label">Status Stok</label>
              <select id="stockStatus" name="status" class="form-input-sm modal-field-input">
                <?php foreach (['Available', 'Reserved', 'Ready to Ship', 'Shipped', 'Returned', 'Damaged'] as $st): ?>
                  <option value="<?= Response::e($st) ?>"><?= Response::e($st) ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="modal-full-col" id="stockNotesField" hidden>
              <label for="stockNotes" class="modal-field-label">Catatan Unit</label>
              <textarea id="stockNotes" name="notes" class="form-input-sm modal-field-input" style="height:55px;" placeholder="Kondisi fisik atau catatan khusus unit"></textarea>
            </div>
          </div>
        </div>

        <div class="modal-footer">
          <small id="stockVendorHint" style="color:var(--text-muted); font-size:11px; margin-right:auto;"></small>
          <button type="button" class="btn btn-white btn-sm" onclick="closeCreateModal()">Batal</button>
          <button type="submit" class="btn btn-primary btn-sm" id="stockSubmitLabel">
            <i class="fa-solid fa-save"></i> Simpan Unit
          </button>
        </div>
      </form>
    </div>
  </div>

  <script>
    const stockUnitModels = <?= json_encode($unitModels, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) ?>;
    const stockPackageTypesByBrand = <?= json_encode($brandPackageTypeRows, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) ?>;
    const stockPackageTypeReady = <?= $stockPackageTypeReady ? 'true' : 'false' ?>;
    const stockProductVendorIds = <?= json_encode($productVendorIds, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) ?>;
    const stockVendorSelect = document.getElementById('stockVendor');
    const stockVendorHint = document.getElementById('stockVendorHint');

    function setProductVendor(category, model) {
      const vendorId = stockProductVendorIds[`${category}::${model}`];
      if (!vendorId) {
        stockVendorSelect.value = '';
        stockVendorHint.textContent = '';
        return;
      }
      const vendorOption = Array.from(stockVendorSelect.options).find((option) => Number(option.value) === Number(vendorId));
      if (vendorOption) {
        stockVendorSelect.value = vendorOption.value;
        stockVendorHint.textContent = `Acuan vendor: ${vendorOption.dataset.vendorName}`;
      } else {
        stockVendorSelect.value = '';
        stockVendorHint.textContent = 'Vendor acuan nonaktif.';
      }
    }

    function updateStockModels(modelValue = '') {
      const category = document.getElementById('stockUnitCategory').value;
      const input = document.getElementById('stockUnitModel');
      const options = document.getElementById('stockUnitModelOptions');
      const models = stockUnitModels[category] || [];
      options.replaceChildren(...models.map((model) => {
        const option = document.createElement('option');
        option.value = model;
        return option;
      }));
      input.disabled = !category;
      input.value = modelValue;
      const sizeField = document.getElementById('stockSizeField');
      const sizeSelect = document.getElementById('stockSizeSelect');
      const isContainer = category === 'Kontainer' || category === 'Gerobak Kontainer';
      sizeField.hidden = !isContainer;
      sizeSelect.disabled = !isContainer;
      sizeSelect.required = isContainer;
      if (!isContainer) {
        sizeSelect.value = '';
      }
      updateStockCustomSize();
    }

    function updateStockPackageTypes(selectedId = '') {
      const brandId = document.getElementById('stockBrand').value;
      const select = document.getElementById('stockPackageType');
      const choices = stockPackageTypesByBrand[brandId] || [];
      select.replaceChildren(
        new Option(
          brandId
            ? (choices.length ? 'Pilih jenis paket' : 'Belum ada jenis paket untuk brand ini')
            : 'Pilih brand terlebih dahulu',
          ''
        )
      );
      choices.forEach((choice) => select.add(new Option(choice.name, choice.id)));
      select.disabled = !stockPackageTypeReady || !brandId || choices.length === 0;
      select.required = stockPackageTypeReady && choices.length > 0;
      select.value = selectedId ? String(selectedId) : '';
    }

    function updateStockCustomSize() {
      const select = document.getElementById('stockSizeSelect');
      const input = document.getElementById('stockCustomSize');
      const wrapper = document.getElementById('stockCustomSizeField');
      const isCustom = select.value === 'custom';
      wrapper.hidden = !isCustom;
      input.disabled = !isCustom;
      input.required = isCustom;
      if (!isCustom) {
        input.value = '';
      }
    }

    function openCreateModal() {
      const form = document.querySelector('#createModal form');
      form.reset();
      form.querySelector('[name="action"]').value = 'create';
      form.elements.id.value = '';
      form.elements.container_code.readOnly = false;
      form.elements.unit_category.value = '';
      updateStockModels();
      form.elements.vendor_id.value = '';
      stockVendorHint.textContent = '';
      form.elements.brand_id.value = '';
      updateStockPackageTypes();
      form.elements.container_size_id.value = '';
      form.elements.custom_size.value = '';
      updateStockCustomSize();
      Array.from(form.elements.status.options).forEach((option) => {
        option.disabled = false;
      });
      document.getElementById('stockStatusField').hidden = true;
      document.getElementById('stockNotesField').hidden = true;
      document.querySelector('#createModal .modal-header h3').textContent = 'Catat Unit Masuk';
      document.getElementById('stockSubmitLabel').innerHTML = '<i class="fa-solid fa-save" aria-hidden="true"></i> Simpan Unit';
      document.getElementById('createModal').classList.add('open');
      form.elements.brand_id.focus();
    }

    function openEditModal(container) {
      const form = document.querySelector('#createModal form');
      form.reset();
      form.querySelector('[name="action"]').value = 'update';
      form.elements.id.value = container.id;
      form.elements.container_code.value = container.container_code || '';
      form.elements.container_code.readOnly = true;
      const savedCategory = container.unit_category || container.category_name || 'Kontainer';
      if (!Array.from(form.elements.unit_category.options).some((option) => option.value === savedCategory)) {
        form.elements.unit_category.add(new Option(`${savedCategory} (data lama)`, savedCategory));
      }
      form.elements.unit_category.value = savedCategory;
      updateStockModels(container.unit_model || container.model_name || container.container_type || '');
      form.elements.vendor_id.value = container.vendor_id || '';
      form.elements.brand_id.value = container.brand_id || '';
      updateStockPackageTypes(container.brand_package_type_id || '');
      form.elements.container_size_id.value = container.container_size_id || (container.custom_size ? 'custom' : '');
      form.elements.custom_size.value = container.custom_size || '';
      updateStockCustomSize();
      form.elements.location.value = container.location || '';
      form.elements.production_date.value = container.production_date || '';
      Array.from(form.elements.status.options).forEach((option) => {
        option.disabled = false;
      });
      form.elements.status.value = container.status || 'Available';
      const allowedTransitions = {
        'Available': ['Available', 'Damaged'],
        'Reserved': ['Reserved'],
        'Ready to Ship': ['Ready to Ship', 'Shipped', 'Damaged'],
        'Shipped': ['Shipped', 'Returned', 'Damaged'],
        'Returned': ['Returned', 'Available', 'Damaged'],
        'Damaged': ['Damaged', 'Available']
      };
      Array.from(form.elements.status.options).forEach((option) => {
        option.disabled = !allowedTransitions[container.status || 'Available'].includes(option.value);
      });
      form.elements.notes.value = container.notes || '';
      document.getElementById('stockStatusField').hidden = false;
      document.getElementById('stockNotesField').hidden = false;
      document.querySelector('#createModal .modal-header h3').textContent = 'Edit Data Unit';
      document.getElementById('stockSubmitLabel').innerHTML = '<i class="fa-solid fa-save" aria-hidden="true"></i> Simpan Perubahan';
      document.getElementById('createModal').classList.add('open');
      form.elements.brand_id.focus();
    }

    function closeCreateModal() {
      document.getElementById('createModal').classList.remove('open');
    }

    document.getElementById('stockSizeSelect').addEventListener('change', updateStockCustomSize);
    document.getElementById('stockBrand').addEventListener('change', () => updateStockPackageTypes());
    document.getElementById('stockUnitModel').addEventListener('input', (event) => {
      setProductVendor(document.getElementById('stockUnitCategory').value, event.target.value);
    });
    document.getElementById('stockUnitCategory').addEventListener('change', () => {
      stockVendorSelect.value = '';
      stockVendorHint.textContent = '';
      updateStockModels();
    });
    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape' && document.getElementById('createModal').classList.contains('open')) {
        closeCreateModal();
      }
    });
  </script>
<?php endif; ?>
<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';