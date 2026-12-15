<?php

declare(strict_types=1);

$flashes = $flashes ?? (class_exists('App\\Core\\Session') ? App\Core\Session::pullFlashes() : []);
foreach ($flashes as $flash):
    $type = in_array(($flash['type'] ?? 'info'), ['success', 'error', 'warning', 'info'], true) ? $flash['type'] : 'info';
?>
<div class="alert alert-<?= htmlspecialchars($type, ENT_QUOTES, 'UTF-8') ?>" role="alert">
    <?= htmlspecialchars((string) ($flash['message'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
</div>
<?php endforeach; ?>
