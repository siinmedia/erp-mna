<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/bootstrap.php';
require_once dirname(__DIR__, 2) . '/app/Support/OrderPageFunctions.php';

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Gate;
use App\Core\Response;
use App\Services\OrderService;

Auth::requireAuth();
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    Response::json(['ok' => false, 'message' => 'Method tidak diizinkan.'], 405);
}
Csrf::verifyOrFail();

try {
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'create_from_lead') {
        Gate::authorize('orders.manage');
        Gate::authorize('orders.create_from_lead');
        $id = OrderService::createFromLead($_POST);
        Response::json(['ok' => true, 'id' => $id]);
    }
    if ($action === 'update_status') {
        $actorRole = Auth::roleSlug() ?? '';
        if (in_array($actorRole, ['admin', 'developer'], true)) {
            Gate::authorize('orders.manage');
        } elseif ($actorRole === 'purchasing') {
            Gate::authorizeAny(['orders.operations', 'orders.manage']);
        } elseif ($actorRole === 'logistics_leader') {
            Gate::authorize('logistics.ready');
        } else {
            Response::json(['ok' => false, 'message' => 'Akun ini tidak memiliki tugas untuk memperbarui status pesanan.'], 403);
        }

        if (!in_array($actorRole, ['admin', 'developer'], true)) {
            $orderId = (int) ($_POST['order_id'] ?? 0);
            $order = Database::getInstance()->fetch(
                'SELECT o.status, o.fulfillment_type, o.package_material_status,
                        COALESCE(NULLIF(pod.package_name_override, ""), NULLIF(l.package_name, ""), p.variant_name, "") AS package_name
                 FROM orders o LEFT JOIN package_order_details pod ON pod.order_id = o.id
                 LEFT JOIN leads l ON l.id = o.lead_id LEFT JOIN packages p ON p.id = o.package_id
                 WHERE o.id = :id AND o.deleted_at IS NULL LIMIT 1',
                ['id' => $orderId]
            );
            $requestedStatus = (string) ($_POST['status'] ?? '');
            $allowedTransitions = $order === null
                ? []
                : ordersTransitionsForCurrentUser(OrderService::allowedManualTransitions(
                    (string) $order['status'],
                    (string) ($order['fulfillment_type'] ?? 'Kontainer'),
                    (string) ($order['package_name'] ?? ''),
                    ($order['package_material_status'] ?? '') === 'Siap'
                ), (string) ($order['package_name'] ?? ''), (string) ($order['package_material_status'] ?? ''));
            if (!in_array($requestedStatus, $allowedTransitions, true)) {
                Response::json(['ok' => false, 'message' => 'Status pesanan tidak tersedia untuk peran atau tahapan saat ini.'], 403);
            }
        }
        OrderService::updateStatus((int) ($_POST['order_id'] ?? 0), (string) ($_POST['status'] ?? ''), isset($_POST['notes']) ? (string) $_POST['notes'] : null);
        Response::json(['ok' => true]);
    }
    Response::json(['ok' => false, 'message' => 'Aksi tidak dikenal.'], 400);
} catch (Throwable $error) {
    Response::json(['ok' => false, 'message' => $error->getMessage()], 422);
}
