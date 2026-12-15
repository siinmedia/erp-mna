<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Gate;
use App\Core\Response;
use App\Services\ShippingService;

Auth::requireAuth();
Gate::authorize('shipping.manage');

$image = ShippingService::getFeedbackImage((int) ($_GET['id'] ?? 0));
$allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
if ($image === null || !in_array($image['mime_type'], $allowedMimes, true)
    || preg_match('/\A[a-f0-9]{48}\.(jpg|png|webp)\z/', (string) $image['storage_name']) !== 1) {
    Response::abort(404, 'Foto feedback tidak ditemukan.');
}

$path = BASE_PATH . '/storage/private/shipping-feedback/' . $image['storage_name'];
if (!is_file($path) || filesize($path) !== (int) $image['file_size']) {
    Response::abort(404, 'Foto feedback tidak ditemukan.');
}

header('Content-Type: ' . $image['mime_type']);
header('Content-Length: ' . (string) filesize($path));
header('Content-Disposition: inline; filename="feedback-image"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=300');
readfile($path);
