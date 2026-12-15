<?php
$roleInfo = [
    'eyebrow'     => 'Purchasing',
    'title'       => 'Booth & Vendor',
    'description' => 'Bagian Purchasing untuk memilih vendor Booth Kontainer atau Booth Kayu dan melengkapi data unit. Progres bahan baku dari Leader Logistik tampil terpisah di bawah.',
    'icon'        => 'fa-boxes-stacked',
    'class'       => 'purchasing',
    'note'        => 'Catat vendor, konfirmasi unit, atau alasan penyelesaian pesanan.',
    'placeholder' => 'Contoh: Unit diterima mitra dan tidak ada kendala...',
    'button'      => 'Simpan update Purchasing',
];
?>
<style>
  .role-detail-panel--purchasing {
    padding: 14px 18px !important;
    margin: 0 !important;
    border: 0 !important;
    border-left: 3px solid #d97706 !important;
    border-bottom: 1px solid #e2e8f0 !important;
    border-radius: 0 !important;
    background: #f8fafc !important;
    box-shadow: none !important;
  }

  .role-detail-panel--purchasing .role-detail-heading {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    margin-bottom: 12px;
  }

  .role-detail-panel--purchasing .role-detail-icon {
    width: 32px;
    height: 32px;
    flex: 0 0 32px;
    border-radius: 7px;
    background: #fef3c7;
    color: #b45309;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 13px;
  }

  .role-detail-panel--purchasing .role-detail-eyebrow {
    margin: 0 0 2px;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: #b45309;
  }

  .role-detail-panel--purchasing .role-detail-heading h2 {
    margin: 0;
    font-size: 14px;
    font-weight: 700;
    color: #0f172a;
    line-height: 1.3;
  }

  .role-detail-panel--purchasing .role-detail-description {
    margin: 3px 0 0;
    font-size: 12px;
    color: #64748b;
    line-height: 1.45;
  }

  .role-detail-panel--purchasing .role-status-form {
    display: grid;
    grid-template-columns: minmax(210px, 0.75fr) minmax(260px, 1.25fr);
    gap: 10px 14px;
    align-items: start;
  }

  .role-detail-panel--purchasing .role-status-field {
    display: grid;
    gap: 5px;
    min-width: 0;
  }

  .role-detail-panel--purchasing .role-status-field > label,
  .role-detail-panel--purchasing .role-status-field > .role-status-label {
    font-size: 11.5px;
    font-weight: 600;
    color: #334155;
    margin: 0;
  }

  .role-detail-panel--purchasing .role-status-field > label span {
    color: #64748b;
    font-weight: 400;
  }

  .role-detail-panel--purchasing .role-detail-current {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    min-height: 36px;
    padding: 6px 10px;
    border: 1px solid #cbd5e1;
    border-radius: 6px;
    background: #ffffff;
  }

  .role-detail-panel--purchasing .role-detail-current span {
    font-size: 11.5px;
    color: #64748b;
  }

  .role-detail-panel--purchasing .role-detail-current strong {
    font-size: 12.5px;
    font-weight: 700;
    color: #0f172a;
  }

  .role-detail-panel--purchasing .role-status-form select,
  .role-detail-panel--purchasing .role-status-form textarea {
    width: 100%;
    box-sizing: border-box;
    border: 1px solid #cbd5e1;
    border-radius: 6px;
    background: #ffffff;
    font-size: 12.5px;
    color: #0f172a;
  }

  .role-detail-panel--purchasing .role-status-form select {
    min-height: 36px;
    padding: 6px 10px;
  }

  .role-detail-panel--purchasing .role-status-form textarea {
    min-height: 60px;
    padding: 7px 10px;
    resize: vertical;
  }

  .role-detail-panel--purchasing .role-status-form :is(select, textarea):focus {
    outline: none;
    border-color: #2563eb;
    box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
  }

  .role-detail-panel--purchasing .role-status-note {
    grid-column: 1 / -1;
  }

  .role-detail-panel--purchasing .role-status-note small {
    font-size: 11px;
    color: #64748b;
    line-height: 1.4;
  }

  .role-detail-panel--purchasing .role-status-submit {
    grid-column: 1 / -1;
    display: flex;
    justify-content: flex-end;
    padding-top: 2px;
  }

  .role-detail-panel--purchasing .role-status-submit .btn {
    min-height: 36px;
    padding: 0 14px;
    font-size: 12.5px;
  }

  .role-detail-panel--purchasing .role-detail-readonly {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    padding: 8px 12px;
    border: 1px solid #e2e8f0;
    border-radius: 6px;
    background: #ffffff;
    font-size: 12px;
    color: #475569;
  }

  @media (max-width: 768px) {
    .role-detail-panel--purchasing {
      padding: 12px 14px !important;
    }

    .role-detail-panel--purchasing .role-status-form {
      grid-template-columns: 1fr;
    }

    .role-detail-panel--purchasing .role-status-submit .btn {
      width: 100%;
    }
  }
</style>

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

      <div class="role-status-field">
        <span class="role-status-label">Status Saat Ini</span>
        <div class="role-detail-current">
          <span>Status sekarang</span>
          <strong><?= \App\Core\Response::e($orderDetail['status']) ?></strong>
        </div>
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
  <?php else: ?>
    <div class="role-detail-readonly">
      <span>Status saat ini: <strong><?= \App\Core\Response::e($orderDetail['status']) ?></strong></span>
      <span>Tidak ada perubahan status yang perlu dicatat pada tahap ini.</span>
    </div>
  <?php endif; ?>
</section>