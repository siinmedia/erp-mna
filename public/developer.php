<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Gate;
use App\Core\Response;
use App\Core\Session;
use App\Services\BrevoService;
use App\Services\HealthService;
use App\Services\LeadSyncService;
use App\Services\SettingsService;

Auth::requireAuth();
Gate::authorize('developer.setup');

// Handle Update Pengaturan di DB
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['action'] ?? '') === 'save_settings')) {
    App\Core\Csrf::verifyOrFail();
    $settingsInput = is_array($_POST['settings'] ?? null) ? $_POST['settings'] : [];
    $materialApiKey = trim((string) ($settingsInput['material_transactions_api_key'] ?? ''));
    unset($settingsInput['material_transactions_api_key']);
    if ($materialApiKey !== '' && !str_starts_with($materialApiKey, '••••')) {
        SettingsService::set(
            'material_transactions_api_key',
            $materialApiKey,
            'integrations',
            true,
            'Kunci API untuk mengambil transaksi bahan baku'
        );
    }
    SettingsService::updateMany($settingsInput);
    Session::flash('success', 'Konfigurasi sistem berhasil disimpan langsung ke database.');
    Response::redirect('/developer.php');
}

// Handle Test Email Brevo
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['action'] ?? '') === 'test_brevo')) {
    App\Core\Csrf::verifyOrFail();
    $targetEmail = trim((string) ($_POST['test_email'] ?? ''));
    $res = BrevoService::send($targetEmail, 'Test Developer', 'Uji Koneksi Brevo API - ERP MNA', '<p>Halo Developer, ini adalah email uji coba dari ERP MNA via Brevo API v3.</p>');
    Session::flash($res['ok'] ? 'success' : 'danger', $res['message']);
    Response::redirect('/developer.php');
}

// Handle Test Sinkronisasi Lead
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['action'] ?? '') === 'test_sync')) {
    App\Core\Csrf::verifyOrFail();
    $res = LeadSyncService::sync();
    Session::flash($res['ok'] ? 'success' : 'danger', $res['message']);
    Response::redirect('/developer.php');
}

$health = HealthService::checkAll();
$healthDefaults = [
    'database' => ['ok' => false, 'message' => 'Status database belum tersedia.', 'latency_ms' => null],
    'sse' => ['ok' => false, 'message' => 'Status notifikasi real-time belum tersedia.'],
    'storage' => ['ok' => false, 'message' => 'Status penyimpanan belum tersedia.', 'free_disk_space_mb' => 0],
    'environment' => ['ok' => false, 'message' => 'Status lingkungan server belum tersedia.', 'php_version' => PHP_VERSION, 'missing_ext' => []],
    'brevo' => ['ok' => false, 'message' => 'Status Brevo belum tersedia.', 'configured' => false, 'sender_email' => '(belum diatur)'],
    'lead_sync' => ['ok' => false, 'message' => 'Status sinkronisasi Lead belum tersedia.', 'endpoint_url' => '(belum diatur)', 'has_token' => false, 'last_sync_at' => 'Belum pernah sinkronisasi'],
];
foreach ($healthDefaults as $key => $defaults) {
    $health[$key] = array_replace($defaults, is_array($health[$key] ?? null) ? $health[$key] : []);
}
$settings = SettingsService::getAll();
$errorLogs = HealthService::getLatestLogs('error', 40);

$pageTitle = 'Developer Setup & System Health';
$activeMenu = 'developer';
$pageClass = 'developer-health-page';

ob_start();
?>
<style>
  body.developer-health-page .app-content { max-width: none; }
  .developer-health-page .developer-screen { display: grid; gap: 18px; }
  .developer-health-page .developer-heading { margin-bottom: 0; }
  .developer-health-page .developer-heading p { max-width: 760px; }
  .developer-health-page .dev-health-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; }
  .developer-health-page .dev-health-grid .kpi-card { min-width: 0; border-top: 2px solid #cfdae6; }
  .developer-health-page .developer-layout { display: grid; grid-template-columns: minmax(0, 1.45fr) minmax(320px, 0.85fr); align-items: start; gap: 14px; }
  .developer-health-page .developer-layout > * { min-width: 0; }
  .developer-health-page .developer-tools { display: grid; gap: 12px; }
  .developer-health-page .developer-panel-title { display: flex; align-items: center; gap: 8px; }
  .developer-health-page .developer-panel-title i { width: 18px; text-align: center; }
  .developer-health-page .developer-section-label { display: flex; align-items: center; gap: 8px; padding-bottom: 7px; margin: 2px 0 12px; border-bottom: 1px solid var(--border); color: var(--text); font-size: 12px; font-weight: 700; }
  .developer-health-page .developer-section-label span { color: var(--text-muted); font-size: 10px; font-weight: 600; }
  .developer-health-page .developer-settings-form { display: grid; gap: 6px; padding: 16px; }
  .developer-health-page .developer-settings-form > div[style*="grid-template-columns"] { grid-template-columns: repeat(2, minmax(0, 1fr)) !important; }
  .developer-health-page .developer-settings-form label { color: var(--text-secondary); }
  .developer-health-page .developer-settings-form .form-input-sm { min-height: 38px; }
  .developer-health-page .developer-secret-note { margin: 5px 0 0; color: var(--text-muted); font-size: 10.5px; line-height: 1.45; }
  .developer-health-page .developer-help { margin: 0 0 12px; color: var(--text-muted); font-size: 11px; line-height: 1.5; }
  .developer-health-page .developer-log { max-height: 300px; overflow: auto; padding: 12px; border-radius: 0 0 7px 7px; background: #111a25; color: #d7e2ec; font: 11px/1.55 ui-monospace, SFMono-Regular, Menlo, monospace; }
  .developer-health-page .developer-log-line { padding: 4px 0; border-bottom: 1px solid rgba(255,255,255,.08); white-space: pre-wrap; overflow-wrap: anywhere; }
  .developer-health-page .developer-log-line:last-child { border-bottom: 0; }
  .developer-health-page .developer-empty-log { padding: 16px 8px; color: #b9c7d5; text-align: center; }
  @media (max-width: 1050px) { .developer-health-page .developer-layout { grid-template-columns: 1fr; } .developer-health-page .developer-tools { grid-template-columns: repeat(2, minmax(0, 1fr)); align-items: start; } .developer-health-page .developer-tools .panel:last-child { grid-column: 1 / -1; } }
  @media (max-width: 900px) { .developer-health-page .dev-health-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } .developer-health-page .developer-tools { grid-template-columns: 1fr; } .developer-health-page .developer-tools .panel:last-child { grid-column: auto; } }
  @media (max-width: 700px) { .developer-health-page .dev-health-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } .developer-health-page .developer-tools { grid-template-columns: 1fr; } .developer-health-page .developer-tools .panel:last-child { grid-column: auto; } .developer-health-page .developer-settings-form > div[style*="grid-template-columns"] { grid-template-columns: 1fr !important; } .developer-health-page .developer-settings-form .form-input-sm { min-height: 42px; } .developer-health-page .developer-tools .btn { min-height: 44px; } }
</style>
<div class="developer-screen">
<div class="page-header">
  <div class="page-title developer-heading">
    <h1>Developer & Kesehatan Sistem</h1>
    <p>Kelola konfigurasi aplikasi, periksa integrasi, dan tinjau log gangguan dari satu halaman.</p>
  </div>
</div>

<div class="dev-health-grid" aria-label="Ringkasan kesehatan sistem">
  <div class="kpi-card">
    <div class="kpi-metric">
      <div class="kpi-label">Koneksi Database</div>
      <div class="kpi-value" style="font-size:16px; color:<?= $health['database']['ok'] ? '#15803d' : '#b91c1c' ?>;">
        <i class="fa-solid <?= $health['database']['ok'] ? 'fa-circle-check' : 'fa-circle-xmark' ?>"></i>
        <?= $health['database']['ok'] ? 'Terhubung (' . $health['database']['latency_ms'] . ' ms)' : 'Gagal' ?>
      </div>
      <div class="kpi-sub"><?= Response::e($health['database']['message']) ?></div>
    </div>
  </div>

  <div class="kpi-card">
    <div class="kpi-metric">
      <div class="kpi-label">Notifikasi Real-Time</div>
      <div class="kpi-value" style="font-size:16px; color:<?= $health['sse']['ok'] ? '#15803d' : '#b45309' ?>;">
        <i class="fa-solid <?= $health['sse']['ok'] ? 'fa-circle-check' : 'fa-triangle-exclamation' ?>"></i>
        <?= $health['sse']['ok'] ? 'Siap' : 'Perlu diperiksa' ?>
      </div>
      <div class="kpi-sub"><?= Response::e($health['sse']['message']) ?></div>
    </div>
  </div>

  <div class="kpi-card">
    <div class="kpi-metric">
      <div class="kpi-label">Integrasi Brevo</div>
      <div class="kpi-value" style="font-size:16px; color:<?= $health['brevo']['ok'] ? '#15803d' : '#b45309' ?>;">
        <i class="fa-solid <?= $health['brevo']['ok'] ? 'fa-envelope-circle-check' : 'fa-envelope' ?>"></i>
        <?= $health['brevo']['ok'] ? 'Siap Digunakan' : 'Belum Lengkap' ?>
      </div>
      <div class="kpi-sub"><?= Response::e($health['brevo']['message']) ?></div>
    </div>
  </div>

  <div class="kpi-card">
    <div class="kpi-metric">
      <div class="kpi-label">Storage & Log Permission</div>
      <div class="kpi-value" style="font-size:16px; color:<?= $health['storage']['ok'] ? '#15803d' : '#b91c1c' ?>;">
        <i class="fa-solid <?= $health['storage']['ok'] ? 'fa-hard-drive' : 'fa-triangle-exclamation' ?>"></i>
        <?= $health['storage']['ok'] ? 'Writable' : 'Read Only' ?>
      </div>
      <div class="kpi-sub">Sisa Disk: <?= $health['storage']['free_disk_space_mb'] ?> MB</div>
    </div>
  </div>
</div>

<div class="developer-layout">
  <!-- FORM PENGATURAN DI DATABASE (Pengganti .env) -->
  <div class="panel">
    <div class="panel-header">
      <h3 class="developer-panel-title"><i class="fa-solid fa-sliders" style="color:var(--primary);"></i> Konfigurasi Sistem</h3>
    </div>
    <form method="POST" action="developer.php" class="developer-settings-form">
      <?= App\Core\Csrf::field() ?>
      <input type="hidden" name="action" value="save_settings">

      <!-- General -->
      <div class="developer-section-label">
        01 <span>Alamat aplikasi dan zona waktu</span>
      </div>
      <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:16px;">
        <div>
          <label style="font-size:11.5px; font-weight:600; display:block; margin-bottom:3px;">App URL</label>
          <input type="url" name="settings[app_url]" class="form-input-sm" style="width:100%;" value="<?= Response::e($settings['general']['app_url']['value'] ?? '') ?>" required>
        </div>
        <div>
          <label style="font-size:11.5px; font-weight:600; display:block; margin-bottom:3px;">Timezone</label>
          <input type="text" name="settings[timezone]" class="form-input-sm" style="width:100%;" value="<?= Response::e($settings['general']['timezone']['value'] ?? 'Asia/Jakarta') ?>" required>
        </div>
      </div>

      <!-- Brevo -->
      <div class="developer-section-label">
        02 <span>Brevo · reset password</span>
      </div>
      <div style="margin-bottom:12px;">
        <label style="font-size:11.5px; font-weight:600; display:block; margin-bottom:3px;">Brevo API Key (Terenkripsi)</label>
        <input type="password" name="settings[brevo_api_key]" class="form-input-sm" style="width:100%;" placeholder="xkeysib-..." value="<?= !empty($settings['brevo']['brevo_api_key']['value']) ? App\Core\Crypto::mask($settings['brevo']['brevo_api_key']['value']) : '' ?>">
      </div>
      <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:16px;">
        <div>
          <label style="font-size:11.5px; font-weight:600; display:block; margin-bottom:3px;">Email Pengirim</label>
          <input type="email" name="settings[brevo_sender_email]" class="form-input-sm" style="width:100%;" value="<?= Response::e($settings['brevo']['brevo_sender_email']['value'] ?? '') ?>">
        </div>
        <div>
          <label style="font-size:11.5px; font-weight:600; display:block; margin-bottom:3px;">Nama Pengirim</label>
          <input type="text" name="settings[brevo_sender_name]" class="form-input-sm" style="width:100%;" value="<?= Response::e($settings['brevo']['brevo_sender_name']['value'] ?? 'ERP MNA') ?>">
        </div>
      </div>

      <!-- Lead Endpoint -->
      <div class="developer-section-label">
        03 <span>Sinkronisasi lead</span>
      </div>
      <div style="margin-bottom:12px;">
        <label style="font-size:11.5px; font-weight:600; display:block; margin-bottom:3px;">URL Endpoint Lead Closing</label>
        <input type="url" name="settings[lead_endpoint_url]" class="form-input-sm" style="width:100%;" placeholder="https://api.domain.com/v1/leads/closing" value="<?= Response::e($settings['lead_sync']['lead_endpoint_url']['value'] ?? '') ?>">
      </div>
      <div style="margin-bottom:16px;">
        <label style="font-size:11.5px; font-weight:600; display:block; margin-bottom:3px;">Bearer Token / Auth Header (Terenkripsi)</label>
        <input type="password" name="settings[lead_endpoint_token]" class="form-input-sm" style="width:100%;" value="<?= !empty($settings['lead_sync']['lead_endpoint_token']['value']) ? App\Core\Crypto::mask($settings['lead_sync']['lead_endpoint_token']['value']) : '' ?>">
      </div>

      <div class="developer-section-label">
        04 <span>Transaksi bahan baku</span>
      </div>
      <div style="margin-bottom:12px;">
        <label for="materialTransactionsApiKey" style="font-size:11.5px; font-weight:600; display:block; margin-bottom:3px;">API key transaksi (terenkripsi)</label>
        <input id="materialTransactionsApiKey" type="password" name="settings[material_transactions_api_key]" class="form-input-sm" style="width:100%;" autocomplete="new-password" placeholder="<?= !empty($settings['integrations']['material_transactions_api_key']['value']) ? 'Kunci tersimpan. Isi hanya jika ingin mengganti.' : 'Masukkan API key get_bahanbaku.php' ?>" value="<?= !empty($settings['integrations']['material_transactions_api_key']['value']) ? App\Core\Crypto::mask($settings['integrations']['material_transactions_api_key']['value']) : '' ?>">
        <p class="developer-secret-note">Endpoint memakai host dan folder yang sama dengan URL sinkronisasi Lead. Kunci disimpan terenkripsi dan tidak ditampilkan kembali.</p>
      </div>

      <button type="submit" class="btn btn-primary"><i class="fa-solid fa-save"></i> Simpan Pengaturan ke Database</button>
    </form>
  </div>

  <!-- TESTING TOOLKIT & LOGS -->
  <div class="developer-tools">
    <!-- Uji Brevo -->
    <div class="panel">
      <div class="panel-header">
        <h3 class="developer-panel-title"><i class="fa-solid fa-paper-plane" style="color:var(--primary);"></i> Uji Email Brevo</h3>
      </div>
      <form method="POST" action="developer.php" style="padding:14px;">
        <?= App\Core\Csrf::field() ?>
        <input type="hidden" name="action" value="test_brevo">
        <div style="display:flex; gap:6px;">
          <input type="email" name="test_email" class="form-input-sm" style="flex:1;" placeholder="Ketik email penerima uji..." required>
          <button type="submit" class="btn btn-purple btn-sm"><i class="fa-solid fa-paper-plane"></i> Tes Kirim</button>
        </div>
      </form>
    </div>

    <!-- Uji Sinkronisasi Lead -->
    <div class="panel">
      <div class="panel-header">
        <h3 class="developer-panel-title"><i class="fa-solid fa-arrows-rotate" style="color:var(--primary);"></i> Uji Sinkronisasi Lead</h3>
      </div>
      <div style="padding:14px;">
        <p class="developer-help">
          Menguji koneksi endpoint lead dan memeriksa respons sinkronisasi.
        </p>
        <form method="POST" action="developer.php">
          <?= App\Core\Csrf::field() ?>
          <input type="hidden" name="action" value="test_sync">
          <button type="submit" class="btn btn-white btn-sm"><i class="fa-solid fa-play"></i> Jalankan Uji Tarik Data</button>
        </form>
      </div>
    </div>

    <!-- Tail Error Log -->
    <div class="panel">
      <div class="panel-header">
        <h3 class="developer-panel-title"><i class="fa-solid fa-triangle-exclamation" style="color:#a8322a;"></i> Catatan Gangguan Terbaru</h3>
      </div>
      <div class="developer-log">
        <?php if (!empty($errorLogs)): ?>
          <?php foreach ($errorLogs as $line): ?>
            <div class="developer-log-line"><?= Response::e($line) ?></div>
          <?php endforeach; ?>
        <?php else: ?>
          <div class="developer-empty-log">Belum ada gangguan yang tercatat.</div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>
</div>
<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
