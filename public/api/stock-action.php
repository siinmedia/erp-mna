<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Gate;
use App\Core\Response;
use App\Services\StockService;

Auth::requireAuth();
Gate::authorize('stock.manage');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    Response::json(['ok' => false, 'message' => 'Method tidak diizinkan.'], 405);
}
Csrf::verifyOrFail();

try {
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'create') {
        $id = StockService::create($_POST);
        Response::json(['ok' => true, 'id' => $id]);
    }
    if ($action === 'update') {
        StockService::update((int) ($_POST['container_id'] ?? 0), $_POST);
        Response::json(['ok' => true]);
    }
    Response::json(['ok' => false, 'message' => 'Aksi tidak dikenal.'], 400);
} catch (Throwable $error) {
    Response::json(['ok' => false, 'message' => $error->getMessage()], 422);
}
