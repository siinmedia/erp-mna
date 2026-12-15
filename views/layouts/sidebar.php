<?php

declare(strict_types=1);

$currentPath  = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
$isComplaints = in_array($currentPath, ['orders.php', 'order-detail.php'], true) && (string) ($_GET['complaints'] ?? '') === '1';

$items = [
    [
        'section' => 'Operasional',
        'label'   => 'Dashboard',
        'href'    => '/dashboard.php',
        'icon'    => 'fa-chart-line',
        'active'  => $currentPath === 'dashboard.php',
    ],
    [
        'section' => 'Operasional',
        'label'   => 'Leads',
        'href'    => '/leads.php',
        'icon'    => 'fa-users',
        'active'  => $currentPath === 'leads.php',
    ],
    [
        'section' => 'Operasional',
        'label'   => 'Orders',
        'href'    => '/orders.php',
        'icon'    => 'fa-cart-shopping',
        'active'  => in_array($currentPath, ['orders.php', 'order-detail.php'], true) && !$isComplaints,
    ],
    [
        'section'    => 'Operasional',
        'label'      => 'Keluhan Order',
        'href'       => '/orders.php?complaints=1',
        'icon'       => 'fa-triangle-exclamation',
        'active'     => $isComplaints,
        'permission' => 'orders.complaints',
    ],
    [
        'section' => 'Inventaris & Laporan',
        'label'   => 'Stock',
        'href'    => '/stock.php',
        'icon'    => 'fa-boxes-stacked',
        'active'  => $currentPath === 'stock.php',
    ],
    [
        'section' => 'Inventaris & Laporan',
        'label'   => 'Reports',
        'href'    => '/reports.php',
        'icon'    => 'fa-chart-pie',
        'active'  => $currentPath === 'reports.php',
    ],
];

$visibleItems = array_values(array_filter(
    $items,
    static fn (array $item): bool => !isset($item['permission']) || \App\Core\Gate::allows($item['permission'])
));

$groupedItems = [];
foreach ($visibleItems as $item) {
    $groupedItems[$item['section']][] = $item;
}

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
?>

<style>
    .app-sidebar {
        width: 252px;
        flex-shrink: 0;
        min-height: 100%;
        padding: 20px 14px;
        background: linear-gradient(180deg, #0f172a 0%, #111c36 100%);
        border-right: 1px solid #1e293b;
        display: flex;
        flex-direction: column;
        gap: 20px;
        box-sizing: border-box;
        font-family: inherit;
        color: #e2e8f0;
    }

    .app-sidebar .sidebar-brand {
        display: flex;
        align-items: center;
        gap: 11px;
        padding: 4px 10px 16px;
        border-bottom: 1px solid rgba(255, 255, 255, 0.08);
    }

    .app-sidebar .sidebar-brand-icon {
        width: 34px;
        height: 34px;
        border-radius: 6px;
        background: rgba(59, 130, 246, 0.16);
        border: 1px solid rgba(96, 165, 250, 0.28);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        color: #60a5fa;
        font-size: 15px;
        flex-shrink: 0;
    }

    .app-sidebar .sidebar-brand-name {
        display: block;
        font-size: 14.5px;
        font-weight: 700;
        letter-spacing: 0.02em;
        color: #ffffff;
        line-height: 1.2;
    }

    .app-sidebar .sidebar-brand-sub {
        display: block;
        font-size: 10.5px;
        font-weight: 500;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: #94a3b8;
        margin-top: 2px;
    }

    .app-sidebar .sidebar-nav {
        display: flex;
        flex-direction: column;
        gap: 18px;
        flex: 1;
    }

    .app-sidebar .sidebar-group {
        display: flex;
        flex-direction: column;
        gap: 3px;
    }

    .app-sidebar .sidebar-title {
        display: block;
        padding: 0 12px 6px;
        font-size: 10.5px;
        font-weight: 700;
        letter-spacing: 0.09em;
        text-transform: uppercase;
        color: #64748b;
    }

    .app-sidebar .sidebar-link {
        position: relative;
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 9.5px 12px;
        border-radius: 6px;
        color: #cbd5e1;
        text-decoration: none;
        font-size: 13.5px;
        font-weight: 500;
        line-height: 1.4;
        border-left: 3px solid transparent;
        transition: background-color 0.16s ease, color 0.16s ease, border-color 0.16s ease;
    }

    .app-sidebar .sidebar-icon {
        width: 18px;
        flex-shrink: 0;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 14px;
        color: #94a3b8;
        transition: color 0.16s ease;
    }

    .app-sidebar .sidebar-label {
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .app-sidebar .sidebar-link:hover {
        background-color: rgba(255, 255, 255, 0.06);
        color: #ffffff;
    }

    .app-sidebar .sidebar-link:hover .sidebar-icon {
        color: #93c5fd;
    }

    .app-sidebar .sidebar-link.is-active {
        background: linear-gradient(90deg, rgba(37, 99, 235, 0.24) 0%, rgba(37, 99, 235, 0.08) 100%);
        border-left-color: #3b82f6;
        color: #ffffff;
        font-weight: 600;
    }

    .app-sidebar .sidebar-link.is-active .sidebar-icon {
        color: #60a5fa;
    }

    .app-sidebar .sidebar-link:focus-visible {
        outline: 2px solid #60a5fa;
        outline-offset: 2px;
    }

    .app-sidebar .sidebar-footer {
        margin-top: auto;
        padding: 12px 12px 4px;
        border-top: 1px solid rgba(255, 255, 255, 0.08);
        display: flex;
        align-items: center;
        justify-content: space-between;
        font-size: 11.5px;
        color: #94a3b8;
    }

    .app-sidebar .sidebar-status {
        display: inline-flex;
        align-items: center;
        gap: 7px;
    }

    .app-sidebar .sidebar-status-dot {
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background-color: #10b981;
        box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.18);
    }
</style>

<aside class="app-sidebar" data-sidebar>
    <div class="sidebar-brand">
        <span class="sidebar-brand-icon">
            <i class="fa-solid fa-cubes-stacked" aria-hidden="true"></i>
        </span>
        <div>
            <span class="sidebar-brand-name">ERP MNA</span>
            <span class="sidebar-brand-sub">Corporate System</span>
        </div>
    </div>

    <nav class="sidebar-nav" aria-label="Navigasi utama">
        <?php foreach ($groupedItems as $sectionTitle => $sectionItems): ?>
            <div class="sidebar-group">
                <span class="sidebar-title"><?= $escape($sectionTitle) ?></span>

                <?php foreach ($sectionItems as $item): ?>
                    <a
                        class="sidebar-link<?= $item['active'] ? ' is-active' : '' ?>"
                        href="<?= $escape($item['href']) ?>"
                        <?= $item['active'] ? 'aria-current="page"' : '' ?>
                    >
                        <span class="sidebar-icon">
                            <i class="fa-solid <?= $escape($item['icon']) ?>" aria-hidden="true"></i>
                        </span>
                        <span class="sidebar-label"><?= $escape($item['label']) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    </nav>

    <div class="sidebar-footer">
        <span class="sidebar-status">
            <span class="sidebar-status-dot" aria-hidden="true"></span>
            <span>Sistem Aktif</span>
        </span>
        <span>v1.0</span>
    </div>
</aside>
