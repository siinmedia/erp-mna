<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Gate;
use App\Core\Response;
use App\Services\HealthService;

Auth::requireAuth();
Gate::authorize('developer.setup');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    Response::json(['ok' => false, 'message' => 'Method tidak diizinkan.'], 405);
}
Response::json(['ok' => true, 'checks' => HealthService::checkAll()]);
