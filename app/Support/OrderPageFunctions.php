<?php

declare(strict_types=1);

use App\Core\Database;
use App\Core\Gate;
use App\Services\OrderService;

function ordersSafeBackUrl(mixed $candidate): string
{
    if (!is_string($candidate) || $candidate === '') {
        return '/orders.php';
    }
    $parts = parse_url($candidate);
    if ($parts === false || isset($parts['scheme']) || isset($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
        return '/orders.php';
    }
    $path = ltrim((string) ($parts['path'] ?? ''), '/');
    if ($path === '') {
        $path = 'orders.php';
    }
    if (!in_array($path, ['orders.php', 'order-deliveries.php'], true)) {
        return '/orders.php';
    }
    parse_str((string) ($parts['query'] ?? ''), $query);
    $safe = [];
    if (isset($query['search']) && is_string($query['search'])) {
        $search = mb_substr(trim($query['search']), 0, 100);
        if ($search !== '') {
            $safe['search'] = $search;
        }
    }
    if (isset($query['status']) && is_string($query['status'])) {
        $status = mb_substr(trim($query['status']), 0, 50);
        if ($status !== '') {
            $safe['status'] = $status;
        }
    }
    if (isset($query['page']) && filter_var($query['page'], FILTER_VALIDATE_INT) !== false && (int) $query['page'] > 1) {
        $safe['page'] = (int) $query['page'];
    }
    if ($path === 'orders.php' && ($query['complaints'] ?? '') === '1') {
        $safe['complaints'] = 1;
    }
    if ($path === 'order-deliveries.php' && in_array(($query['filter'] ?? ''), ['in_transit', 'delivered', 'all'], true)) {
        $safe['filter'] = $query['filter'];
    }
    if ($path === 'order-deliveries.php') {
        unset($safe['status'], $safe['complaints']);
    }
    return '/' . $path . ($safe !== [] ? '?' . http_build_query($safe) : '');
}

function ordersTransitionsForCurrentUser(array $transitions, string $packageName = '', string $packageMaterialStatus = ''): array
{
    $role = \App\Core\Auth::roleSlug() ?? '';
    $leaderOnlyPackage = in_array(mb_strtolower(trim($packageName)), ['paket hemat', 'paket superhemat'], true);
    if (in_array($role, ['admin', 'developer'], true) && Gate::allows('orders.manage')) {
        return $transitions;
    }
    if ($role === 'purchasing' && Gate::allowsAny(['orders.operations', 'orders.manage'])) {
        if ($leaderOnlyPackage || $packageMaterialStatus !== 'Siap') {
            return [];
        }
        return array_values(array_intersect($transitions, ['Request', 'Menunggu Dikirim', 'Pick Up', 'Dalam Perjalanan', 'Sampai', 'Complete']));
    }
    if ($role === 'logistics_leader' && Gate::allows('logistics.ready')) {
        $leaderTransitions = ['Barang Ready', 'Pick Up'];
        if ($leaderOnlyPackage) {
            $leaderTransitions[] = 'Complete';
        }
        return array_values(array_intersect($transitions, $leaderTransitions));
    }
    return [];
}

function ordersDetailUrlById(int $orderId, bool $edit, string $backUrl = '/orders.php'): string
{
    $orderNumber = Database::getInstance()->fetchColumn(
        'SELECT order_number FROM orders WHERE id = :id AND deleted_at IS NULL LIMIT 1',
        ['id' => $orderId]
    );
    if (!is_string($orderNumber) || $orderNumber === '') {
        return ordersSafeBackUrl($backUrl);
    }
    $query = ['order' => $orderNumber, 'back' => ordersSafeBackUrl($backUrl)];
    if ($edit) {
        $query['edit'] = '1';
    }
    return '/order-detail.php?' . http_build_query($query);
}

