<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Database;
use App\Core\Gate;
use App\Core\Response;

Auth::requireAuth();
Gate::authorizeAny(['orders.view', 'leads.view', 'stock.view']);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    Response::json(['ok' => false, 'message' => 'Method tidak diizinkan.'], 405);
}

$query = trim((string) ($_GET['q'] ?? ''));
if (mb_strlen($query) < 2) {
    Response::json(['ok' => true, 'results' => []]);
}

$like = '%' . $query . '%';
$db = Database::getInstance();
$results = [];

if (Gate::allows('orders.view')) {
    foreach ($db->fetchAll(
        'SELECT o.id, o.order_number AS code, o.status, l.name AS label
         FROM orders o LEFT JOIN leads l ON l.id = o.lead_id
         WHERE o.deleted_at IS NULL AND (o.order_number LIKE :q1 OR l.name LIKE :q2)
         ORDER BY o.id DESC LIMIT 8', ['q1' => $like, 'q2' => $like]
    ) as $row) {
        $results[] = ['type' => 'Pesanan', 'label' => $row['label'] ?: $row['code'], 'detail' => $row['code'] . ' · ' . $row['status'], 'url' => Response::url('/orders.php?search=' . rawurlencode($row['code']))];
    }
}

if (Gate::allows('leads.view')) {
    foreach ($db->fetchAll(
        'SELECT id, external_lead_id, name, mitra_id FROM leads
         WHERE deleted_at IS NULL AND (name LIKE :q1 OR external_lead_id LIKE :q2 OR mitra_id LIKE :q3)
         ORDER BY id DESC LIMIT 8', ['q1' => $like, 'q2' => $like, 'q3' => $like]
    ) as $row) {
        $results[] = ['type' => 'Lead', 'label' => $row['name'], 'detail' => $row['external_lead_id'] . ' · ' . ($row['mitra_id'] ?: 'Tanpa Mitra ID'), 'url' => Response::url('/leads.php?search=' . rawurlencode($row['external_lead_id']))];
    }
}

if (Gate::allows('stock.view')) {
    foreach ($db->fetchAll(
        'SELECT id, container_code, status, location FROM containers
         WHERE deleted_at IS NULL AND (container_code LIKE :q1 OR location LIKE :q2)
         ORDER BY id DESC LIMIT 8', ['q1' => $like, 'q2' => $like]
    ) as $row) {
        $results[] = ['type' => 'Kontainer', 'label' => $row['container_code'], 'detail' => $row['status'] . ' · ' . $row['location'], 'url' => Response::url('/stock.php?search=' . rawurlencode($row['container_code']))];
    }
}

Response::json(['ok' => true, 'results' => array_slice($results, 0, 20)]);
