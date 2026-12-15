<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Gate;
use App\Core\Response;
use App\Core\Session;
use App\Services\MaterialPurchaseService;

Auth::requireAuth(); Gate::authorize('material_purchases.view');
$canManage=Gate::allows('material_purchases.manage'); $h=static fn(mixed $v):string=>Response::e((string)$v); $error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    Gate::authorize('material_purchases.manage'); Csrf::verifyOrFail();
    try{
        $action=(string)($_POST['action']??'');
        if($action==='save'){
            $id=(int)($_POST['id']??0); MaterialPurchaseService::saveVendor($_POST,$id>0?$id:null);
            Session::flash('success',$id>0?'Data vendor pembelian diperbarui.':'Vendor pembelian ditambahkan.'); Response::redirect('/material-purchase-settings.php');
        }
        if($action==='toggle'){
            $id=(int)($_POST['id']??0); MaterialPurchaseService::setVendorActive($id,($_POST['active']??'0')==='1');
            Session::flash('success','Status vendor pembelian diperbarui.'); Response::redirect('/material-purchase-settings.php');
        }
        throw new RuntimeException('Aksi pengaturan vendor tidak dikenali.');
    }catch(Throwable $e){$error=$e->getMessage();}
}
$vendors=MaterialPurchaseService::purchaseVendors(false); $editId=max(0,(int)($_GET['edit']??0));
$editing=null;foreach($vendors as $vendor)if((int)$vendor['id']===$editId)$editing=$vendor;
$pageTitle='Vendor Pembelian';$activeMenu='material_purchase_settings';$pageClass='material-purchase-settings-page';
ob_start(); ?>
<style>
body.material-purchase-settings-page .app-content{max-width:none}.mps{display:grid;gap:16px;color:#203044}.mps-head{display:flex;justify-content:space-between;align-items:flex-start;gap:12px}.mps h1{margin:0 0 5px;font-size:25px}.mps p{margin:0;color:#66788c}.mps-panel{padding:18px;background:#fff;border:1px solid #dce4ec;border-radius:9px}.mps-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}.mps-field{display:grid;gap:6px}.mps-field label{font-size:12px;font-weight:650;color:#40536a}.mps-field input,.mps-field textarea{width:100%;min-height:40px;padding:8px 10px;border:1px solid #cad5e1;border-radius:6px}.mps-field textarea{min-height:72px}.mps-check{display:flex;align-items:center;gap:8px;font-size:13px}.mps-check input{width:17px;height:17px}.mps-table-wrap{overflow:auto}.mps-table{width:100%;border-collapse:collapse;min-width:720px}.mps-table th,.mps-table td{padding:11px 10px;border-bottom:1px solid #e8edf2;text-align:left;font-size:13px}.mps-table th{font-size:11px;color:#65768a;text-transform:uppercase}.mps-table td small{display:block;color:#68798c}.mps-actions{display:flex;gap:7px;align-items:center}.mps-actions form{margin:0}.mps-btn{display:inline-flex;align-items:center;justify-content:center;min-height:36px;padding:7px 11px;border:1px solid #c6d1dc;border-radius:6px;background:#fff;color:#24384e;text-decoration:none;font-weight:650;cursor:pointer}.mps-btn-primary{background:#1d3348;border-color:#1d3348;color:#fff}.mps-btn-sm{min-height:30px;padding:5px 8px;font-size:12px}.mps-status{font-size:11px;font-weight:700;color:#246143}.mps-status-off{color:#8b5c18}.mps-form-actions{display:flex;justify-content:flex-end;gap:8px;margin-top:14px}.mps-error{padding:11px 13px;background:#fff0ef;border:1px solid #efc2be;border-radius:7px;color:#8e312a}@media(max-width:780px){.mps-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:560px){.mps-head{flex-direction:column}.mps-grid{grid-template-columns:1fr}.mps-panel{padding:13px}}
</style>
<main class="mps"><header class="mps-head"><div><p><a href="/material-purchases.php">Pembelian Barang</a> / Pengaturan</p><h1>Vendor Pembelian Barang</h1><p>Daftar vendor khusus transaksi pembelian bahan dan barang logistik.</p></div><a class="mps-btn" href="/material-purchases.php">Kembali ke pembelian</a></header>
  <?php if($error): ?><div class="mps-error"><?= $h($error) ?></div><?php endif; ?>
  <?php if($canManage): ?><section class="mps-panel"><h2 style="margin:0 0 14px;font-size:16px"><?= $editing?'Ubah vendor':'Tambah vendor' ?></h2><form method="post"><?= Csrf::field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($editing['id']??0) ?>"><div class="mps-grid">
    <div class="mps-field"><label for="vendor-name">Nama vendor *</label><input id="vendor-name" name="name" required maxlength="190" value="<?= $h($editing['name']??'') ?>" placeholder="Nama vendor barang"></div>
    <div class="mps-field"><label for="contact-person">Nama kontak</label><input id="contact-person" name="contact_person" value="<?= $h($editing['contact_person']??'') ?>"></div>
    <div class="mps-field"><label for="phone">Nomor telepon</label><input id="phone" name="phone" value="<?= $h($editing['phone']??'') ?>"></div>
    <div class="mps-field"><label for="address">Alamat</label><textarea id="address" name="address"><?= $h($editing['address']??'') ?></textarea></div>
    <div class="mps-field"><label for="notes">Catatan</label><textarea id="notes" name="notes"><?= $h($editing['notes']??'') ?></textarea></div>
    <label class="mps-check"><input type="checkbox" name="is_active" value="1" <?= !isset($editing['is_active'])||(int)$editing['is_active']===1?'checked':'' ?>>Vendor aktif dan tersedia di dropdown</label>
  </div><div class="mps-form-actions"><?php if($editing): ?><a class="mps-btn" href="/material-purchase-settings.php">Batal ubah</a><?php endif; ?><button class="mps-btn mps-btn-primary" type="submit"><?= $editing?'Simpan perubahan':'Simpan vendor' ?></button></div></form></section><?php endif; ?>
  <section class="mps-panel"><h2 style="margin:0 0 13px;font-size:16px">Daftar vendor</h2><div class="mps-table-wrap"><table class="mps-table"><thead><tr><th>Vendor</th><th>Kontak</th><th>Telepon</th><th>Alamat</th><th>Status</th><?php if($canManage): ?><th>Aksi</th><?php endif; ?></tr></thead><tbody><?php foreach($vendors as $v): ?><tr><td><strong><?= $h($v['name']) ?></strong><?php if($v['notes']): ?><small><?= $h($v['notes']) ?></small><?php endif; ?></td><td><?= $h($v['contact_person']??'—') ?></td><td><?= $h($v['phone']??'—') ?></td><td><?= $h($v['address']??'—') ?></td><td><span class="<?= $v['is_active']?'mps-status':'mps-status-off' ?>"><?= $v['is_active']?'Aktif':'Nonaktif' ?></span></td><?php if($canManage): ?><td><div class="mps-actions"><a class="mps-btn mps-btn-sm" href="/material-purchase-settings.php?edit=<?= (int)$v['id'] ?>">Ubah</a><form method="post"><?= Csrf::field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$v['id'] ?>"><input type="hidden" name="active" value="<?= $v['is_active']?'0':'1' ?>"><button class="mps-btn mps-btn-sm" type="submit"><?= $v['is_active']?'Nonaktifkan':'Aktifkan' ?></button></form></div></td><?php endif; ?></tr><?php endforeach; ?><?php if(!$vendors): ?><tr><td class="mps-empty" colspan="<?= $canManage?6:5 ?>">Belum ada vendor pembelian. Tambahkan vendor agar dapat dipilih saat mencatat transaksi.</td></tr><?php endif; ?></tbody></table></div></section>
</main><?php $content=ob_get_clean();require BASE_PATH.'/views/layouts/app.php';
