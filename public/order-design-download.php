<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Database;
use App\Core\Gate;
use App\Core\Response;

Auth::requireAuth();
Gate::authorize('orders.view');

$orderNumber = trim((string) ($_GET['order'] ?? ''));
if ($orderNumber === '' || strlen($orderNumber) > 80) {
    Response::abort(404, 'File desain tidak ditemukan.');
}

$design = Database::getInstance()->fetch(
    'SELECT custom_design_storage_path, custom_design_file FROM orders WHERE order_number = :number AND deleted_at IS NULL LIMIT 1',
    ['number' => $orderNumber]
);
$relativePath = (string) ($design['custom_design_storage_path'] ?? '');
$storageRoot = realpath(BASE_PATH . '/storage/uploads/order-designs');
$filePath = $relativePath !== '' ? realpath(BASE_PATH . '/' . $relativePath) : false;
if ($design === null || $storageRoot === false || $filePath === false || !str_starts_with($filePath, $storageRoot . DIRECTORY_SEPARATOR) || !is_file($filePath)) {
    Response::abort(404, 'File desain tidak ditemukan.');
}

$filename = preg_replace('/[^A-Za-z0-9._ -]/', '_', (string) ($design['custom_design_file'] ?? 'desain-order')) ?: 'desain-order';
header('Content-Type: application/octet-stream');
header('Content-Length: ' . (string) filesize($filePath));
header('Content-Disposition: attachment; filename="' . str_replace('"', '', $filename) . '"');
header('X-Content-Type-Options: nosniff');
readfile($filePath);
exit;
