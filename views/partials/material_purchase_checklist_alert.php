<?php if (!empty($pendingChecklistAlerts)): ?>
<dialog class="mp-checklist-dialog" id="mpChecklistDialog" aria-labelledby="mpChecklistTitle">
  <div class="mp-checklist-dialog__head">
    <span class="mp-checklist-dialog__icon" aria-hidden="true">!</span>
    <div><h2 id="mpChecklistTitle">Checklist pembelian perlu dilengkapi</h2><p><?= count($pendingChecklistAlerts) ?> checklist telah tertunda lebih dari 3 hari.</p></div>
    <button type="button" class="mp-checklist-dialog__close" data-close-checklist aria-label="Tutup">×</button>
  </div>
  <ul class="mp-checklist-dialog__list">
    <?php foreach ($pendingChecklistAlerts as $alert): ?>
      <li><a href="/material-purchase-detail.php?id=<?= (int)$alert['id'] ?>"><strong><?= $h($alert['purchase_number']) ?></strong><span><?= $h($alert['vendor_name']) ?> · <?= $alert['checklist_type']==='accurate'?'Belum dicentang input Accurate':'Belum dicentang pemeriksaan barang' ?></span></a><small><?= (int)$alert['days_pending'] ?> hari tertunda</small></li>
    <?php endforeach; ?>
  </ul>
  <div class="mp-checklist-dialog__actions"><a href="/material-purchases.php" class="mp-checklist-dialog__review">Tinjau transaksi</a><button type="button" data-close-checklist>Tutup</button></div>
</dialog>
<style>
.mp-checklist-dialog{width:min(620px,calc(100vw - 28px));max-height:min(80vh,760px);padding:0;border:1px solid #d9e1e9;border-radius:14px;color:#24364a;box-shadow:0 24px 70px #12233740}.mp-checklist-dialog::backdrop{background:#17253688;backdrop-filter:blur(2px)}.mp-checklist-dialog__head{display:flex;gap:13px;align-items:flex-start;padding:21px 22px 16px;border-bottom:1px solid #e8edf2}.mp-checklist-dialog__icon{display:grid;place-items:center;flex:0 0 34px;width:34px;height:34px;border-radius:50%;background:#fff2dc;color:#a95d00;font-size:20px;font-weight:800}.mp-checklist-dialog h2{margin:0 28px 5px 0;font-size:18px}.mp-checklist-dialog p{margin:0;color:#67798c;font-size:13px}.mp-checklist-dialog__close{margin-left:auto;border:0;background:none;color:#607287;font-size:24px;cursor:pointer}.mp-checklist-dialog__list{display:grid;gap:0;max-height:48vh;overflow:auto;margin:0;padding:4px 22px;list-style:none}.mp-checklist-dialog__list li{display:flex;justify-content:space-between;gap:14px;padding:13px 0;border-bottom:1px solid #edf1f5}.mp-checklist-dialog__list a{display:grid;gap:4px;color:#22384d;text-decoration:none}.mp-checklist-dialog__list a span,.mp-checklist-dialog__list small{color:#65788c;font-size:12px}.mp-checklist-dialog__list small{white-space:nowrap}.mp-checklist-dialog__actions{display:flex;justify-content:flex-end;gap:9px;padding:15px 22px 20px}.mp-checklist-dialog__actions button,.mp-checklist-dialog__review{display:inline-flex;align-items:center;min-height:38px;padding:8px 13px;border:1px solid #cbd6e0;border-radius:7px;background:white;color:#253c52;font-weight:650;text-decoration:none;cursor:pointer}.mp-checklist-dialog__review{border-color:#1d3348;background:#1d3348;color:#fff}@media(max-width:520px){.mp-checklist-dialog__head{padding:16px}.mp-checklist-dialog__list{padding:4px 16px}.mp-checklist-dialog__list li{flex-direction:column;gap:5px}.mp-checklist-dialog__actions{padding:12px 16px 16px}}
</style>
<script>
(()=>{const dialog=document.getElementById('mpChecklistDialog');if(!dialog)return;const key='mp-checklist-alert-'+new Date().toISOString().slice(0,10)+'-<?= sha1(implode("|",array_map(static fn($a)=>$a["checklist_type"].":".$a["id"],$pendingChecklistAlerts))) ?>';const remember=()=>{try{localStorage.setItem(key,'seen')}catch(e){}};dialog.addEventListener('close',remember);dialog.querySelectorAll('[data-close-checklist]').forEach(button=>button.addEventListener('click',()=>dialog.close()));dialog.addEventListener('click',event=>{if(event.target===dialog)dialog.close()});try{if(!localStorage.getItem(key))dialog.showModal()}catch(e){dialog.showModal()}})();
</script>
<?php endif; ?>
