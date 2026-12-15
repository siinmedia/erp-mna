<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Gate;
use App\Core\Response;
use App\Services\ShippingService;

Auth::requireAuth();
Gate::authorize('shipping.manage');

$feedbackReady = ShippingService::supportsPublicFeedback();
$imagesReady = ShippingService::supportsFeedbackImages();
$feedbackRows = $feedbackReady ? ShippingService::getAdminFeedback() : [];
$pageTitle = 'Feedback Pengiriman';
$activeMenu = 'shipping_feedback';
$pageClass = 'shipping-feedback-admin-page';

ob_start();
?>
<div class="page-header">
  <div class="page-title">
    <h1>Feedback Pengiriman</h1>
    <p>Periksa kondisi unit yang dilaporkan penerima dan tindak lanjuti jika ada kerusakan.</p>
  </div>
</div>

<?php if (!$feedbackReady): ?>
  <div class="stock-schema-notice" role="status">Data feedback memerlukan migrasi <code>016_shipping_public_feedback.sql</code>.</div>
<?php elseif (!$imagesReady): ?>
  <div class="stock-schema-notice" role="status">Penyimpanan foto memerlukan migrasi <code>017_shipping_feedback_images.sql</code>. Feedback teks tetap dapat dilihat.</div>
<?php endif; ?>

<div class="table-responsive">
  <table class="table-compact">
    <thead>
      <tr><th>Faktur / Pesanan</th><th>Penerima</th><th>Kondisi</th><th>Keterangan</th><th>Pelapor & Waktu</th><th>Foto</th></tr>
    </thead>
    <tbody>
      <?php foreach ($feedbackRows as $row): ?>
        <tr>
          <td><strong><?= Response::e($row['invoice_number']) ?></strong><small class="stock-cell-secondary"><?= Response::e($row['order_number']) ?></small></td>
          <td><?= Response::e($row['recipient_name']) ?></td>
          <td><?= $row['condition_status'] === 'damaged' ? '<strong style="color:#b91c1c;">Ada kerusakan</strong>' : 'Diterima baik' ?></td>
          <td style="white-space:normal; min-width:240px;"><?= $row['condition_status'] === 'damaged' ? nl2br(Response::e($row['complaint'] ?? '')) : '-' ?></td>
          <td><?= Response::e($row['reporter_name'] ?: 'Tanpa nama') ?><small class="stock-cell-secondary"><?= Response::e($row['submitted_at']) ?></small></td>
          <td>
            <?php if ($row['images'] !== []): ?>
              <div style="display:flex; gap:6px; flex-wrap:wrap;">
                <?php foreach ($row['images'] as $image): ?>
                  <a href="<?= Response::e(Response::url('/shipping-feedback-image.php?id=' . (int) $image['id'])) ?>" target="_blank" rel="noopener" aria-label="Buka foto laporan kerusakan">
                    <img src="<?= Response::e(Response::url('/shipping-feedback-image.php?id=' . (int) $image['id'])) ?>" alt="Foto kerusakan unit" width="72" height="56" loading="lazy" style="display:block; width:72px; height:56px; object-fit:cover; border:1px solid var(--border); border-radius:4px;">
                  </a>
                <?php endforeach; ?>
              </div>
            <?php else: ?>- <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$feedbackRows && $feedbackReady): ?><tr><td colspan="6" class="stock-empty">Belum ada feedback pengiriman yang masuk.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
