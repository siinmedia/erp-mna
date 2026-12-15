<?php

declare(strict_types=1);

/**
 * Definisi Role, Modul, dan Matriks Permission RBAC ERP MNA
 * Sinkron 1:1 dengan tabel `roles`, `permissions`, dan `role_permissions`.
 * Catatan: Role Vendor telah dihapus; Vendor dikelola sebagai Master Data Supplier.
 */
return [
    'roles' => [
        'manager' => [
            'name'        => 'Manager',
            'description' => 'Monitoring operasional, approval, dan laporan lengkap',
        ],
        'admin' => [
            'name'        => 'Admin',
            'description' => 'Operasional lead, pesanan, stok kontainer, dan pengiriman',
        ],
        'purchasing' => [
            'name'        => 'Purchasing',
            'description' => 'Pengelolaan jadwal pengiriman, vendor, Purchase Order, dan pembelian bahan baku',
        ],
        'logistics_leader' => [
            'name'        => 'Leader Logistik',
            'description' => 'Kontrol kesiapan barang, revisi unit, pickup, pengiriman, dan penyelesaian order',
        ],
        'logistics_admin' => [
            'name'        => 'Admin Logistik',
            'description' => 'Administrasi operasional logistik, data vendor, jadwal, dan feedback order',
        ],
        'developer' => [
            'name'        => 'Developer',
            'description' => 'Konfigurasi sistem, user/role/permission, health check, dan log',
        ],
    ],

    'modules' => [
        'dashboard'     => ['label' => 'Dashboard', 'icon' => 'fa-solid fa-gauge-high'],
        'leads'         => ['label' => 'Data Lead', 'icon' => 'fa-solid fa-users-viewfinder'],
        'master'        => ['label' => 'Master Data', 'icon' => 'fa-solid fa-boxes-stacked'],
        'stock'         => ['label' => 'Stok Kontainer', 'icon' => 'fa-solid fa-cubes'],
        'orders'        => ['label' => 'Pesanan (Order)', 'icon' => 'fa-solid fa-clipboard-list'],
        'materials'     => ['label' => 'Pemesanan Bahan Baku', 'icon' => 'fa-solid fa-screwdriver-wrench'],
        'po'            => ['label' => 'Purchase Order', 'icon' => 'fa-solid fa-file-invoice'],
        'shipping'      => ['label' => 'Logistik & Pengiriman', 'icon' => 'fa-solid fa-truck-fast'],
        'reports'       => ['label' => 'Laporan & Audit', 'icon' => 'fa-solid fa-chart-line'],
        'configuration' => ['label' => 'Konfigurasi & Developer', 'icon' => 'fa-solid fa-sliders'],
    ],

    'permissions' => [
        // Dashboard
        'dashboard.view' => [
            'name'   => 'Lihat Dashboard',
            'module' => 'dashboard',
        ],

        // Leads
        'leads.view' => [
            'name'   => 'Lihat Data Lead',
            'module' => 'leads',
        ],
        'leads.sync' => [
            'name'   => 'Sinkronisasi Data Lead',
            'module' => 'leads',
        ],

        // Master Data (Brand & Produk)
        'master.view' => [
            'name'   => 'Lihat Master Brand & Produk',
            'module' => 'master',
        ],
        'master.manage' => [
            'name'   => 'Kelola Master Brand & Produk',
            'module' => 'master',
        ],

        // Stok Kontainer
        'stock.view' => [
            'name'   => 'Lihat Stok Kontainer',
            'module' => 'stock',
        ],
        'stock.manage' => [
            'name'   => 'Kelola Stok & Movement Kontainer',
            'module' => 'stock',
        ],

        // Pesanan
        'orders.view' => [
            'name'   => 'Lihat Pesanan',
            'module' => 'orders',
        ],
        'orders.manage' => [
            'name'   => 'Buat & Ubah Pesanan',
            'module' => 'orders',
        ],
        'orders.create_from_lead' => [
            'name'   => 'Buat Pesanan dari Lead',
            'module' => 'orders',
        ],
        'orders.delete' => [
            'name'   => 'Soft Delete Pesanan',
            'module' => 'orders',
        ],

        'materials.view' => [
            'name'   => 'Lihat Pemesanan Bahan Baku',
            'module' => 'materials',
        ],
        'materials.manage' => [
            'name'   => 'Buat dan ubah Pemesanan Bahan Baku',
            'module' => 'materials',
        ],

        // Purchase Order
        'po.view' => [
            'name'   => 'Lihat Purchase Order',
            'module' => 'po',
        ],
        'po.manage' => [
            'name'   => 'Buat & Ubah Status Purchase Order',
            'module' => 'po',
        ],
        'po.delete' => [
            'name'   => 'Soft Delete Purchase Order',
            'module' => 'po',
        ],

        // Pengiriman
        'shipping.view' => [
            'name'   => 'Lihat Pengiriman',
            'module' => 'shipping',
        ],
        'shipping.manage' => [
            'name'   => 'Kelola Pengiriman & Ongkir',
            'module' => 'shipping',
        ],
        'orders.operations' => [ 'name' => 'Kelola Operasional dan Log Order', 'module' => 'orders' ],
        'orders.complaints' => [ 'name' => 'Kelola Complaint dan Penyelesaian', 'module' => 'orders' ],
        'orders.feedback' => [
            'name'   => 'Kelola Feedback & Complaint Order',
            'module' => 'orders',
        ],
        'logistics.manage' => [
            'name'   => 'Kelola Operasional Logistik',
            'module' => 'shipping',
        ],
        'logistics.ready' => [
            'name'   => 'Update Barang Ready dan Pickup',
            'module' => 'shipping',
        ],
        'logistics.assign' => [
            'name'   => 'Pilih Handler Logistik',
            'module' => 'shipping',
        ],

        // Laporan & Audit
        'reports.view' => [
            'name'   => 'Lihat Laporan & Audit Trail',
            'module' => 'reports',
        ],

        // Configuration & Developer
        'users.manage' => [
            'name'   => 'Kelola User, Role & Permission',
            'module' => 'configuration',
        ],
        'developer.setup' => [
            'name'   => 'Konfigurasi Sistem, Brevo, Endpoint Lead & Health Check',
            'module' => 'configuration',
        ],
    ],

    // Referensi mapping default (dipakai untuk fungsi "Reset ke Default" di /users.php)
    'default_role_permissions' => [
        'manager' => ['*'],
        'developer' => ['*'],
        'admin' => [
            'dashboard.view',
            'leads.view',
            'leads.sync',
            'master.view',
            'stock.view',
            'stock.manage',
            'orders.view',
            'orders.manage',
            'orders.create_from_lead',
            'orders.operations',
            'orders.complaints',
            'reports.view',
        ],
        'purchasing' => [
            'dashboard.view',
            'leads.view',
            'master.view',
            'master.manage',
            'stock.view',
            'orders.view',
            'orders.manage',
            'materials.view',
            'materials.manage',
            'po.view',
            'po.manage',
            'shipping.view',
            'shipping.manage',
            'reports.view',
            'orders.feedback', 'orders.operations', 'orders.complaints',
        ],
        'logistics_leader' => [
            'dashboard.view', 'orders.view', 'orders.manage', 'orders.feedback',
            'stock.view', 'stock.manage', 'shipping.view', 'shipping.manage',
            'logistics.manage', 'logistics.ready', 'logistics.assign', 'reports.view',
        ],
        'logistics_admin' => [
            'dashboard.view', 'orders.view', 'orders.manage', 'orders.feedback',
            'shipping.view', 'logistics.manage', 'logistics.ready', 'logistics.assign', 'reports.view',
        ],
    ],
];
