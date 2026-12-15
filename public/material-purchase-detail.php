<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Gate;
use App\Core\Response;
use App\Services\MaterialPurchaseService;

Auth::requireAuth();
Gate::authorize('material_purchases.view');

$number = trim((string)($_GET['no'] ?? ''));
$purchase = $number !== ''
    ? MaterialPurchaseService::findByNumber($number)
    : MaterialPurchaseService::find(max(0, (int)($_GET['id'] ?? 0)));

if (!$purchase) Response::abort(404, 'Data pembelian tidak ditemukan.');
Response::redirect('/purchase.php?no=' . rawurlencode((string)$purchase['purchase_number']), 301);
