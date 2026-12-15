<?php
$roleInfo = [
    'eyebrow' => $currentRole === 'developer' ? 'Developer' : ($currentRole === 'manager' ? 'Manager' : 'Admin / DM'),
    'title' => 'Data pesanan & arahan mitra',
    'description' => 'Admin / DM melengkapi informasi mitra, brand, paket, desain, ukuran, jadwal, dan kebutuhan pesanan. Status perubahan tercatat di riwayat pesanan.',
    'icon' => 'fa-clipboard-list',
    'class' => 'admin',
    'note' => 'Tuliskan alasan atau perkembangan pesanan agar tim lain memahami perubahan.',
    'placeholder' => 'Contoh: Jadwal pengiriman dikonfirmasi bersama mitra...',
    'button' => 'Simpan perubahan status',
];
?>
<section class="orders-clean-section role-detail-panel role-detail-panel--<?= \App\Core\Response::e($roleInfo['class']) ?>" aria-labelledby="role-detail-title">
  <div class="role-detail-heading">
    <span class="role-detail-icon"><i class="fa-solid <?= \App\Core\Response::e($roleInfo['icon']) ?>"></i></span>
    <div>
      <p class="role-detail-eyebrow"><?= \App\Core\Response::e($roleInfo['eyebrow']) ?></p>
      <h2 id="role-detail-title"><?= \App\Core\Response::e($roleInfo['title']) ?></h2>
      <p class="role-detail-description"><?= \App\Core\Response::e($roleInfo['description']) ?></p>
    </div>
  </div>
  <?php if ($manualOrderTransitions !== []): ?>
    <form method="POST" action="orders.php" class="role-status-form">
      <?= App\Core\Csrf::field() ?>
      <input type="hidden" name="action" value="update_status">
      <input type="hidden" name="order_id" value="<?= (int) $orderDetail['id'] ?>">
      <input type="hidden" name="return_to_detail" value="1">
      <input type="hidden" name="back" value="<?= \App\Core\Response::e($detailBackUrl) ?>">
      <div class="role-detail-current">
        <span>Status sekarang</span>
        <strong><?= \App\Core\Response::e($orderDetail['status']) ?></strong>
      </div>
      <div class="role-status-field">
        <label for="detailOrderStatus">Perubahan yang Anda catat</label>
        <select id="detailOrderStatus" name="status" class="form-input-sm" required>
          <?php foreach ($manualOrderTransitions as $orderStatus): ?>
            <option value="<?= \App\Core\Response::e($orderStatus) ?>"><?= \App\Core\Response::e($orderStatus) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="role-status-field role-status-note">
        <label for="detailStatusNotes">Catatan progres <span>(opsional)</span></label>
        <textarea id="detailStatusNotes" name="notes" class="form-input-sm" rows="2" placeholder="<?= \App\Core\Response::e($roleInfo['placeholder']) ?>"></textarea>
        <small><?= \App\Core\Response::e($roleInfo['note']) ?> Perubahan dicatat dengan nama akun Anda.</small>
      </div>
      <div class="role-status-submit">
        <button type="submit" class="btn btn-primary btn-sm">
          <i class="fa-solid fa-check"></i> <?= \App\Core\Response::e($roleInfo['button']) ?>
        </button>
      </div>
    </form>
  <?php elseif ($currentRole === 'manager'): ?>
    <p class="role-detail-readonly">Anda dapat mengubah detail pesanan melalui tombol <strong>Edit Detail</strong>. Perubahan status tersedia sesuai kewenangan status akun Anda.</p>
  <?php endif; ?>
</section>
