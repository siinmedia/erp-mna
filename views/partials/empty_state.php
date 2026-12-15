<?php

declare(strict_types=1);

$title = (string) ($title ?? 'Belum ada data');
$message = (string) ($message ?? 'Data belum tersedia.');
$icon = (string) ($icon ?? 'fa-inbox');
?>
<div class="empty-state" role="status">
    <i class="fa-solid <?= htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
    <h3><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></h3>
    <p><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p>
</div>
