<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Gate;
use App\Core\Response;
use App\Core\Session;
use App\Services\UserService;

Auth::requireAuth();
Gate::authorize('users.manage');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['action'] ?? '') === 'create')) {
    App\Core\Csrf::verifyOrFail();
    try {
        UserService::create($_POST);
        Session::flash('success', 'Pengguna baru berhasil dibuat dengan password minimal 12 karakter.');
    } catch (\Throwable $e) {
        Session::flash('danger', $e->getMessage());
    }
    Response::redirect('/users.php');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['action'] ?? '') === 'update')) {
    App\Core\Csrf::verifyOrFail();
    try {
        UserService::update((int) ($_POST['id'] ?? 0), $_POST);
        Session::flash('success', 'Data pengguna berhasil diperbarui.');
    } catch (\Throwable $e) {
        Session::flash('danger', $e->getMessage());
    }
    Response::redirect('/users.php');
}

$search = trim((string) ($_GET['search'] ?? ''));
$roleFilter = filter_var($_GET['role_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
$requestedPage = max(1, (int) ($_GET['page'] ?? 1));
$roles = UserService::getAllRoles();
$usersData = UserService::getPaginated($requestedPage, 20, $search, $roleFilter);
$page = $usersData['page'];
$pageState = array_filter(['search' => $search, 'role_id' => $roleFilter], static fn ($value) => $value !== null && $value !== '');
$paginationUrl = static fn (int $targetPage): string => '/users.php?' . http_build_query(array_merge($pageState, ['page' => $targetPage]));

$pageTitle = 'Manajemen Pengguna & Role';
$activeMenu = 'users';
$pageClass = 'users-admin-page';

ob_start();
?>
<style>
  body.users-admin-page .app-content { max-width: none; }
  .users-admin-page .users-screen { display: grid; gap: 16px; }
  .users-admin-page .users-heading { align-items: flex-end; margin-bottom: 0; }
  .users-admin-page .users-heading p { max-width: 760px; }
  .users-admin-page .users-toolbar { display: flex; align-items: end; justify-content: space-between; gap: 14px; padding: 14px 16px; border-bottom: 1px solid var(--border); }
  .users-admin-page .users-filters { display: grid; grid-template-columns: minmax(220px, 360px) minmax(170px, 230px) auto; gap: 8px; width: min(100%, 760px); }
  .users-admin-page .users-filters label { display: grid; gap: 5px; color: var(--text-secondary); font-size: 11px; font-weight: 650; }
  .users-admin-page .users-filters .form-input-sm { width: 100%; min-width: 0; }
  .users-admin-page .users-total { color: var(--text-muted); font-size: 12px; white-space: nowrap; }
  .users-admin-page .users-total strong { color: var(--text); }
  .users-admin-page .user-identity { display: grid; gap: 3px; }
  .users-admin-page .user-name { color: var(--text); font-weight: 700; }
  .users-admin-page .user-email { color: var(--text-muted); font-size: 11px; }
  .users-admin-page .role-badge { display: inline-flex; padding: 4px 8px; border-radius: 4px; background: #eef3fa; color: #304a69; font-size: 11px; font-weight: 700; }
  .users-admin-page .account-status { display: inline-flex; align-items: center; gap: 6px; font-size: 11px; font-weight: 700; }
  .users-admin-page .account-status::before { width: 7px; height: 7px; border-radius: 50%; background: currentColor; content: ''; }
  .users-admin-page .account-status.is-active { color: #16804a; }
  .users-admin-page .account-status.is-inactive { color: #9a4b34; }
  .users-admin-page .users-pagination { display: flex; justify-content: space-between; align-items: center; gap: 10px; padding: 12px 16px; border-top: 1px solid var(--border); color: var(--text-muted); font-size: 11px; }
  .users-admin-page .users-pagination nav { display: flex; gap: 6px; align-items: center; }
  .users-admin-page .users-pagination .is-current { color: var(--text); font-weight: 700; }
  .users-admin-page .users-empty { padding: 34px 16px !important; color: var(--text-muted); text-align: center; }
  .users-admin-page .user-modal-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
  .users-admin-page .user-field { display: grid; gap: 5px; min-width: 0; margin-bottom: 12px; }
  .users-admin-page .user-field label { color: var(--text-secondary); font-size: 11px; font-weight: 650; }
  .users-admin-page .user-field .form-input-sm { width: 100%; }
  .users-admin-page .password-help { color: var(--text-muted); font-size: 10px; }
  .users-admin-page .user-active-toggle { display: flex; align-items: center; gap: 8px; color: var(--text-secondary); font-size: 12px; }
  @media (max-width: 760px) {
    .users-admin-page .users-toolbar { align-items: stretch; flex-direction: column; }
    .users-admin-page .users-filters { grid-template-columns: 1fr 1fr; width: 100%; }
    .users-admin-page .users-filters label:first-child { grid-column: 1 / -1; }
    .users-admin-page .users-filters .form-input-sm { min-height: 42px; }
    .users-admin-page .users-filters .btn,
    .users-admin-page .users-pagination .btn,
    .users-admin-page .modal-footer .btn { min-height: 44px; }
    .users-admin-page .user-modal-grid .form-input-sm { min-height: 42px; }
    .users-admin-page .users-total { text-align: right; }
    .users-admin-page .users-pagination { align-items: flex-start; flex-direction: column; }
    .users-admin-page .user-modal-grid { grid-template-columns: 1fr; gap: 0; }
  }
</style>
<div class="users-screen">
<div class="page-header">
  <div class="page-title users-heading">
    <h1>Pengguna & Hak Akses</h1>
    <p>Kelola akun, peran kerja, dan status akses. Role menentukan menu dan tindakan yang tersedia bagi setiap pengguna.</p>
  </div>
  <div>
    <button type="button" class="btn btn-primary" onclick="openUserModal()"><i class="fa-solid fa-user-plus" aria-hidden="true"></i> Tambah Pengguna</button>
  </div>
</div>

<div class="panel">
  <div class="users-toolbar">
    <form method="GET" action="users.php" class="users-filters" aria-label="Filter pengguna">
      <label>Cari pengguna
        <input type="search" name="search" class="form-input-sm" placeholder="Nama atau email" value="<?= Response::e($search) ?>">
      </label>
      <label>Role
        <select name="role_id" class="form-input-sm">
          <option value="">Semua role</option>
          <?php foreach ($roles as $r): ?>
            <option value="<?= (int) $r['id'] ?>" <?= $roleFilter === (int) $r['id'] ? 'selected' : '' ?>><?= Response::e($r['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <div style="display:flex; gap:6px;">
        <button type="submit" class="btn btn-white btn-sm"><i class="fa-solid fa-filter" aria-hidden="true"></i> Filter</button>
        <?php if ($search !== '' || $roleFilter !== null): ?><a class="btn btn-white btn-sm" href="users.php">Reset</a><?php endif; ?>
      </div>
    </form>
    <div class="users-total"><strong><?= number_format($usersData['total'], 0, ',', '.') ?></strong> akun</div>
  </div>
  <div class="table-responsive">
    <table class="table-compact">
      <thead>
        <tr>
          <th>Pengguna</th>
          <th>Role</th>
          <th>Terakhir Login</th>
          <th>Status Akun</th>
          <th class="col-right">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($usersData['data'] as $u): ?>
          <tr>
            <td>
              <div class="user-identity">
                <span class="user-name"><?= Response::e($u['name']) ?></span>
                <span class="user-email"><?= Response::e($u['email']) ?></span>
              </div>
            </td>
            <td>
              <span class="role-badge"><?= Response::e($u['role_name']) ?></span>
            </td>
            <td><?= !empty($u['last_login_at']) ? App\Helpers\tgl_indo($u['last_login_at'], true, true) : 'Belum pernah' ?></td>
            <td>
              <span class="account-status <?= $u['is_active'] ? 'is-active' : 'is-inactive' ?>"><?= $u['is_active'] ? 'Aktif' : 'Nonaktif' ?></span>
            </td>
            <td class="col-right"><button type="button" class="btn btn-white btn-sm" onclick="editUser(<?= htmlspecialchars(json_encode($u, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG), ENT_QUOTES, 'UTF-8') ?>)"><i class="fa-solid fa-pen" aria-hidden="true"></i> Edit</button></td>
          </tr>
        <?php endforeach; ?>
        <?php if ($usersData['data'] === []): ?>
          <tr><td colspan="5" class="users-empty">Tidak ada akun yang cocok dengan pencarian ini.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php if ($usersData['total_pages'] > 1): ?>
    <div class="users-pagination">
      <span>Halaman <?= $page ?> dari <?= $usersData['total_pages'] ?></span>
      <nav aria-label="Halaman daftar pengguna">
        <?php if ($page > 1): ?><a class="btn btn-white btn-sm" href="<?= Response::e($paginationUrl($page - 1)) ?>" rel="prev">Sebelumnya</a><?php endif; ?>
        <span class="is-current" aria-current="page"><?= $page ?></span>
        <?php if ($page < $usersData['total_pages']): ?><a class="btn btn-white btn-sm" href="<?= Response::e($paginationUrl($page + 1)) ?>" rel="next">Berikutnya</a><?php endif; ?>
      </nav>
    </div>
  <?php endif; ?>
</div>

<!-- Modal Tambah User -->
<div class="modal-overlay" id="userModal">
  <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="userModalTitle">
    <div class="modal-header">
      <h3 id="userModalTitle">Buat Akun Pengguna Baru</h3>
      <button type="button" class="modal-close" aria-label="Tutup" onclick="closeUserModal()"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <form method="POST" action="users.php">
      <?= App\Core\Csrf::field() ?>
      <input type="hidden" name="action" value="create">
      <input type="hidden" name="id" value="">

      <div class="modal-body">
        <div class="user-modal-grid">
        <div class="user-field">
          <label for="userName">Nama lengkap</label>
          <input id="userName" type="text" name="name" class="form-input-sm" maxlength="150" autocomplete="name" required>
        </div>
        <div class="user-field">
          <label for="userEmail">Email login</label>
          <input id="userEmail" type="email" name="email" class="form-input-sm" maxlength="190" autocomplete="email" required>
        </div>
        <div class="user-field">
          <label for="userRole">Role akses</label>
          <select id="userRole" name="role_id" class="form-input-sm" required>
            <?php foreach ($roles as $r): ?>
              <option value="<?= $r['id'] ?>"><?= Response::e($r['name']) ?> — <?= Response::e($r['description']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="user-field">
          <label for="userPassword">Password <span class="password-help">minimal 12 karakter</span></label>
          <input id="userPassword" type="password" name="password" class="form-input-sm" minlength="12" autocomplete="new-password">
        </div>
        <div class="user-field">
          <label for="userPasswordConfirmation">Konfirmasi password</label>
          <input id="userPasswordConfirmation" type="password" name="password_confirmation" class="form-input-sm" minlength="12" autocomplete="new-password">
        </div>
        </div>
        <label class="user-active-toggle"><input type="checkbox" name="is_active" value="1" checked> Akun aktif</label>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-white btn-sm" onclick="closeUserModal()">Batal</button>
        <button type="submit" class="btn btn-primary btn-sm" id="userSubmitLabel"><i class="fa-solid fa-save"></i> Buat Akun</button>
      </div>
    </form>
  </div>
</div>
</div>

<script>
  function openUserModal() {
    const form = document.querySelector('#userModal form');
    form.reset();
    form.querySelector('[name="action"]').value = 'create';
    form.elements.id.value = '';
    form.elements.password.required = true;
    form.elements.password_confirmation.required = true;
    document.getElementById('userModalTitle').textContent = 'Buat Akun Pengguna Baru';
    document.getElementById('userSubmitLabel').innerHTML = '<i class="fa-solid fa-save" aria-hidden="true"></i> Buat Akun';
    document.getElementById('userModal').classList.add('open');
    form.elements.name.focus();
  }
  function editUser(user) {
    const form = document.querySelector('#userModal form');
    form.reset();
    form.querySelector('[name="action"]').value = 'update';
    form.elements.id.value = user.id;
    form.elements.name.value = user.name || '';
    form.elements.email.value = user.email || '';
    form.elements.role_id.value = user.role_id;
    form.elements.is_active.checked = Number(user.is_active) === 1;
    form.elements.password.required = false;
    form.elements.password_confirmation.required = false;
    document.getElementById('userModalTitle').textContent = 'Edit Pengguna';
    document.getElementById('userSubmitLabel').innerHTML = '<i class="fa-solid fa-save" aria-hidden="true"></i> Simpan Perubahan';
    document.getElementById('userModal').classList.add('open');
    form.elements.name.focus();
  }
  function closeUserModal() { document.getElementById('userModal').classList.remove('open'); }
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && document.getElementById('userModal').classList.contains('open')) closeUserModal();
  });
</script>
<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
