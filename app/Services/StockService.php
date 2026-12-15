<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Helpers\Validator;
use InvalidArgumentException;
use RuntimeException;

class StockService
{
    private static ?bool $unitInventoryReady = null;
    public const STATUS_AVAILABLE     = 'Available';
    public const STATUS_RESERVED      = 'Reserved';
    public const STATUS_READY_TO_SHIP = 'Ready to Ship';
    public const STATUS_SHIPPED       = 'Shipped';
    public const STATUS_RETURNED      = 'Returned';
    public const STATUS_DAMAGED       = 'Damaged';
    public const UNIT_MODELS = [
        'Gerobak' => ['Portable A', 'Portable A Niceso', 'Portable Lama'],
        'Kontainer' => ['Neon Box', 'Premium Neon Box', 'Platinum Neon Box', 'Paten'],
        'Koper' => ['Koper Merah', 'Koper Desain Lama'],
    ];
    public const INVENTORY_CATEGORIES = ['Gerobak Kontainer', 'Gerobak Kayu'];
    private const PRODUCT_CATALOG_DEFAULTS = [
        ['Gerobak Kontainer', 'Kontainer Reguler', 'MNL-UNIT-KKN', 10],
        ['Gerobak Kontainer', 'Kontainer Platinum Neon Box', 'MNL-UNIT-NKI', 20],
        ['Gerobak Kontainer', 'Kontainer Premium Neon Box', 'MNL-UNIT-PBI', 30],
        ['Gerobak Kontainer', 'Kontainer Luxury Neon Box', 'MNL-UNIT-LKM', 40],
        ['Gerobak Kayu', 'Gerobak Kayu Reguler', 'MNL-UNIT-KKJ', 50],
        ['Gerobak Kayu', 'Gerobak Kayu Platinum', 'MNL-UNIT-KKJ', 60],
        ['Gerobak Kayu', 'Portable Reguler', 'MNL-UNIT-PNI', 70],
        ['Gerobak Kayu', 'Portable Platinum', 'MNL-UNIT-PNI', 80],
    ];
    public const CONTAINER_TYPES = self::UNIT_MODELS['Kontainer'];

    private static function isContainerCategory(string $category): bool
    {
        return in_array($category, ['Kontainer', 'Gerobak Kontainer'], true);
    }

    public static function supportsProductCatalog(): bool
    {
        return Database::getInstance()->fetchColumn("SHOW TABLES LIKE 'stock_product_catalog'") !== false;
    }

    public static function supportsUnitInventory(): bool
    {
        if (self::$unitInventoryReady === null) {
            $db = Database::getInstance();
            self::$unitInventoryReady = true;
            foreach (['unit_category', 'unit_model', 'brand_id', 'vendor_id'] as $column) {
                if ($db->fetchColumn("SHOW COLUMNS FROM containers LIKE '{$column}'") === false) {
                    self::$unitInventoryReady = false;
                    break;
                }
            }
        }
        return self::$unitInventoryReady;
    }

    public static function supportsUnitPackageType(): bool
    {
        return Database::getInstance()->fetchColumn("SHOW COLUMNS FROM containers LIKE 'brand_package_type_id'") !== false;
    }

    public static function getPaginated(int $page = 1, int $perPage = 15, array $filters = []): array
    {
        $db = Database::getInstance();
        $offset = (max(1, $page) - 1) * $perPage;
        $hasMetadata = self::supportsUnitInventory();
        $hasPackageType = self::supportsUnitPackageType();
        $packageTypeSelect = $hasPackageType ? "COALESCE(bpt.package_name, 'Belum dipilih')" : "'Belum dipilih'";
        $packageTypeJoin = $hasPackageType ? 'LEFT JOIN brand_package_types bpt ON bpt.id = c.brand_package_type_id' : '';
        $vendorExpr = $hasMetadata ? 'COALESCE(c.vendor_id, po.vendor_id)' : 'po.vendor_id';
        $brandExpr = $hasMetadata ? 'COALESCE(c.brand_id, po.brand_id)' : 'po.brand_id';
        $categoryExpr = $hasMetadata ? "COALESCE(c.unit_category, pt.name, 'Kontainer')" : "COALESCE(pt.name, 'Kontainer')";
        $modelExpr = $hasMetadata ? 'COALESCE(c.unit_model, p.variant_name, c.container_type)' : 'COALESCE(p.variant_name, c.container_type)';

        $where = ['c.deleted_at IS NULL'];
        $params = [];

        if (!empty($filters['status'])) {
            $where[] = 'c.status = :st';
            $params['st'] = $filters['status'];
        }
        if (!empty($filters['vendor_id'])) {
            $where[] = $vendorExpr . ' = :vendor_id';
            $params['vendor_id'] = (int) $filters['vendor_id'];
        }
        if (!empty($filters['brand_id'])) {
            $where[] = $brandExpr . ' = :brand_id';
            $params['brand_id'] = (int) $filters['brand_id'];
        }
        if (!empty($filters['category'])) {
            $where[] = $categoryExpr . ' = :category';
            $params['category'] = (string) $filters['category'];
        }
        if (!empty($filters['search'])) {
            $where[] = '(c.container_code LIKE :q1 OR c.location LIKE :q2 OR c.custom_size LIKE :q3 OR cs.name LIKE :q4 OR ' . $modelExpr . ' LIKE :q5 OR c.container_type LIKE :q6 OR v.name LIKE :q7 OR b.name LIKE :q8)';
            $like = '%' . $filters['search'] . '%';
            $params += ['q1' => $like, 'q2' => $like, 'q3' => $like, 'q4' => $like, 'q5' => $like, 'q6' => $like, 'q7' => $like, 'q8' => $like];
        }

        $whereSql = implode(' AND ', $where);
        $total = (int) $db->fetchColumn(
            "SELECT COUNT(*) FROM containers c
             LEFT JOIN container_sizes cs ON cs.id = c.container_size_id
             LEFT JOIN purchase_orders po ON po.id = c.po_id
             LEFT JOIN vendors v ON v.id = {$vendorExpr}
             LEFT JOIN packages p ON p.id = po.package_id
             LEFT JOIN brands b ON b.id = {$brandExpr}
             LEFT JOIN package_types pt ON pt.id = COALESCE(po.package_type_id, p.package_type_id)
             WHERE {$whereSql}",
            $params
        );

        $sql = "SELECT c.*, COALESCE(c.custom_size, cs.name) AS size_name,
                       {$categoryExpr} AS category_name,
                       {$modelExpr} AS model_name,
                       {$packageTypeSelect} AS package_name,
                       COALESCE(b.name, 'Brand belum dicatat') AS brand_name,
                       COALESCE(v.name, 'Vendor belum dicatat') AS vendor_name
                FROM containers c
                LEFT JOIN container_sizes cs ON cs.id = c.container_size_id
                LEFT JOIN purchase_orders po ON po.id = c.po_id
                LEFT JOIN vendors v ON v.id = {$vendorExpr}
                LEFT JOIN packages p ON p.id = po.package_id
                LEFT JOIN brands b ON b.id = {$brandExpr}
                LEFT JOIN package_types pt ON pt.id = COALESCE(po.package_type_id, p.package_type_id)
                {$packageTypeJoin}
                WHERE {$whereSql}
                ORDER BY c.id DESC
                LIMIT :lim OFFSET :off";

        $stmt = $db->pdo()->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue('lim', $perPage, \PDO::PARAM_INT);
        $stmt->bindValue('off', $offset, \PDO::PARAM_INT);
        $stmt->execute();

        return [
            'data'        => $stmt->fetchAll(),
            'total'       => $total,
            'page'        => $page,
            'per_page'    => $perPage,
            'total_pages' => (int) ceil($total / $perPage),
        ];
    }

    public static function getInventorySummary(array $filters = []): array
    {
        $hasMetadata = self::supportsUnitInventory();
        $vendorExpr = $hasMetadata ? 'COALESCE(c.vendor_id, po.vendor_id)' : 'po.vendor_id';
        $brandExpr = $hasMetadata ? 'COALESCE(c.brand_id, po.brand_id)' : 'po.brand_id';
        $categoryExpr = $hasMetadata ? "COALESCE(c.unit_category, pt.name, 'Kontainer')" : "COALESCE(pt.name, 'Kontainer')";
        $modelExpr = $hasMetadata ? 'COALESCE(c.unit_model, p.variant_name, c.container_type)' : 'COALESCE(p.variant_name, c.container_type)';
        $where = ['c.deleted_at IS NULL'];
        $params = [];
        if (!empty($filters['vendor_id'])) {
            $where[] = $vendorExpr . ' = :vendor_id';
            $params['vendor_id'] = (int) $filters['vendor_id'];
        }
        if (!empty($filters['brand_id'])) {
            $where[] = $brandExpr . ' = :brand_id';
            $params['brand_id'] = (int) $filters['brand_id'];
        }
        if (!empty($filters['category'])) {
            $where[] = $categoryExpr . ' = :category';
            $params['category'] = (string) $filters['category'];
        }
        if (!empty($filters['status'])) {
            $where[] = 'c.status = :status';
            $params['status'] = (string) $filters['status'];
        }
        if (!empty($filters['search'])) {
            $where[] = '(c.container_code LIKE :q1 OR c.location LIKE :q2 OR ' . $modelExpr . ' LIKE :q3 OR c.container_type LIKE :q4 OR v.name LIKE :q5 OR cs.name LIKE :q6 OR c.custom_size LIKE :q7 OR b.name LIKE :q8)';
            $like = '%' . $filters['search'] . '%';
            $params += ['q1' => $like, 'q2' => $like, 'q3' => $like, 'q4' => $like, 'q5' => $like, 'q6' => $like, 'q7' => $like, 'q8' => $like];
        }
        return Database::getInstance()->fetchAll(
            'SELECT ' . $categoryExpr . ' AS category_name,
                    ' . $modelExpr . ' AS model_name,
                    COALESCE(b.name, \'Brand belum dicatat\') AS brand_name,
                    COALESCE(c.custom_size, cs.name, \'Tidak pakai ukuran\') AS size_name,
                    COALESCE(v.name, \'Vendor belum dicatat\') AS vendor_name,
                    COUNT(*) AS total_units,
                    SUM(c.status = \'Available\') AS available_units,
                    SUM(c.status = \'Reserved\') AS reserved_units,
                    SUM(c.status = \'Ready to Ship\') AS ready_units,
                    SUM(c.status = \'Shipped\') AS shipped_units,
                    SUM(c.status IN (\'Damaged\', \'Returned\')) AS other_units
             FROM containers c
             LEFT JOIN purchase_orders po ON po.id = c.po_id
             LEFT JOIN vendors v ON v.id = ' . $vendorExpr . '
             LEFT JOIN packages p ON p.id = po.package_id
             LEFT JOIN brands b ON b.id = ' . $brandExpr . '
             LEFT JOIN package_types pt ON pt.id = COALESCE(po.package_type_id, p.package_type_id)
             LEFT JOIN container_sizes cs ON cs.id = c.container_size_id
             WHERE ' . implode(' AND ', $where) . '
             GROUP BY category_name, model_name, brand_name, size_name, vendor_name
             ORDER BY category_name, model_name, vendor_name, size_name',
            $params
        );
    }

    public static function find(int $id): ?array
    {
        return Database::getInstance()->fetch(
            "SELECT c.*, COALESCE(c.custom_size, cs.name) AS size_name
             FROM containers c
             LEFT JOIN container_sizes cs ON cs.id = c.container_size_id
             WHERE c.id = :id AND c.deleted_at IS NULL LIMIT 1",
            ['id' => $id]
        );
    }

    public static function getProductCatalog(bool $activeOnly = false): array
    {
        if (!self::supportsProductCatalog()) {
            $db = Database::getInstance();
            $vendors = [];
            foreach ($db->fetchAll('SELECT id, code, name FROM vendors WHERE deleted_at IS NULL') as $vendor) {
                $vendors[(string) $vendor['code']] = $vendor;
            }
            $rows = [];
            foreach (self::PRODUCT_CATALOG_DEFAULTS as $index => [$category, $product, $vendorCode, $sortOrder]) {
                $vendor = $vendors[$vendorCode] ?? null;
                $rows[] = [
                    'id' => 0,
                    'category_name' => $category,
                    'product_name' => $product,
                    'vendor_id' => $vendor['id'] ?? null,
                    'sort_order' => $sortOrder,
                    'is_active' => 1,
                    'vendor_code' => $vendor['code'] ?? null,
                    'vendor_name' => $vendor['name'] ?? null,
                ];
            }
            return $rows;
        }
        $where = $activeOnly ? 'WHERE p.is_active = 1' : '';
        return Database::getInstance()->fetchAll(
            'SELECT p.*, v.code AS vendor_code, v.name AS vendor_name
             FROM stock_product_catalog p
             LEFT JOIN vendors v ON v.id = p.vendor_id AND v.deleted_at IS NULL
             ' . $where . '
             ORDER BY p.sort_order, p.category_name, p.product_name'
        );
    }

    public static function getManualUnitModels(): array
    {
        $models = [];
        foreach (self::getProductCatalog(true) as $product) {
            $category = (string) $product['category_name'];
            $models[$category] ??= [];
            $models[$category][] = (string) $product['product_name'];
        }
        return $models;
    }

    public static function getUnitModels(): array
    {
        return array_replace(self::UNIT_MODELS, self::getManualUnitModels());
    }

    public static function getProductVendorIds(): array
    {
        $result = [];
        foreach (self::getProductCatalog(true) as $product) {
            if ($product['vendor_id'] !== null) {
                $result[$product['category_name'] . '::' . $product['product_name']] = (int) $product['vendor_id'];
            }
        }
        return $result;
    }

    private static function rememberUnitModel(Database $db, string $category, string $model): void
    {
        if (!self::supportsProductCatalog()) {
            return;
        }
        $sortOrder = (int) $db->fetchColumn(
            'SELECT COALESCE(MAX(sort_order), 0) + 10 FROM stock_product_catalog WHERE category_name = :category',
            ['category' => $category]
        );
        $db->execute(
            'INSERT INTO stock_product_catalog (category_name, product_name, vendor_id, sort_order, is_active)
             VALUES (:category, :model, NULL, :sort_order, 1)
             ON DUPLICATE KEY UPDATE is_active = 1',
            ['category' => $category, 'model' => $model, 'sort_order' => $sortOrder]
        );
    }

    private static function validateBrandPackageType(Database $db, mixed $rawId, int $brandId): ?int
    {
        if (!self::supportsUnitPackageType()) {
            return null;
        }
        $rawId = trim((string) ($rawId ?? ''));
        $packageTypeId = $rawId === '' ? null : filter_var($rawId, FILTER_VALIDATE_INT);
        if ($packageTypeId === false || ($packageTypeId !== null && ($packageTypeId < 1 || $db->fetchColumn(
            'SELECT COUNT(*) FROM brand_package_types WHERE id = :id AND brand_id = :brand_id AND is_active = 1',
            ['id' => $packageTypeId, 'brand_id' => $brandId]
        ) < 1))) {
            throw new InvalidArgumentException('Pilih jenis paket yang aktif untuk brand ini.');
        }
        if ($packageTypeId === null && $db->fetchColumn(
            'SELECT COUNT(*) FROM brand_package_types WHERE brand_id = :brand_id AND is_active = 1',
            ['brand_id' => $brandId]
        ) > 0) {
            throw new InvalidArgumentException('Pilih jenis paket untuk brand ini.');
        }
        return $packageTypeId === null ? null : (int) $packageTypeId;
    }

    public static function saveStockProduct(array $data, ?int $id = null): int
    {
        if (!self::supportsProductCatalog()) {
            throw new RuntimeException('Katalog produk belum siap. Administrator perlu menerapkan migrasi database 011_stock_product_catalog.sql.');
        }
        $v = Validator::make($data)->validate([
            'category_name' => ['required', 'max:50'],
            'product_name' => ['required', 'max:150'],
            'vendor_id' => ['numeric'],
        ]);
        if ($v->fails()) {
            throw new InvalidArgumentException($v->firstError() ?? 'Data produk stok tidak valid.');
        }

        $db = Database::getInstance();
        $category = trim((string) $data['category_name']);
        $product = trim((string) $data['product_name']);
        $duplicateSql = 'SELECT COUNT(*) FROM stock_product_catalog WHERE category_name = :category AND product_name = :product';
        $duplicateParams = ['category' => $category, 'product' => $product];
        if ($id !== null) {
            $duplicateSql .= ' AND id <> :id';
            $duplicateParams['id'] = $id;
        }
        if ((int) $db->fetchColumn($duplicateSql, $duplicateParams) > 0) {
            throw new InvalidArgumentException('Nama produk sudah terdaftar pada kategori tersebut.');
        }

        $vendorRaw = trim((string) ($data['vendor_id'] ?? ''));
        $vendorId = $vendorRaw === '' ? null : filter_var($vendorRaw, FILTER_VALIDATE_INT);
        if ($vendorId === false || ($vendorId !== null && ($vendorId < 1 || (int) $db->fetchColumn(
            'SELECT COUNT(*) FROM vendors WHERE id = :id AND deleted_at IS NULL',
            ['id' => $vendorId]
        ) < 1))) {
            throw new InvalidArgumentException('Pilih vendor yang tersedia atau kosongkan vendor acuan.');
        }
        $isActive = array_key_exists('is_active', $data) ? (int) (bool) $data['is_active'] : 0;
        $sortOrder = min(65535, max(0, (int) ($data['sort_order'] ?? 0)));

        if ($id !== null) {
            $db->execute(
                'UPDATE stock_product_catalog SET category_name = :category, product_name = :product, vendor_id = :vendor, sort_order = :sort_order, is_active = :active WHERE id = :id',
                ['category' => $category, 'product' => $product, 'vendor' => $vendorId, 'sort_order' => $sortOrder, 'active' => $isActive, 'id' => $id]
            );
            AuditService::log('stock_product.update', 'stock_product', $id, 'Memperbarui produk stok: ' . $product);
            return $id;
        }

        $db->execute(
            'INSERT INTO stock_product_catalog (category_name, product_name, vendor_id, sort_order, is_active) VALUES (:category, :product, :vendor, :sort_order, :active)',
            ['category' => $category, 'product' => $product, 'vendor' => $vendorId, 'sort_order' => $sortOrder, 'active' => $isActive]
        );
        $newId = $db->lastInsertId();
        AuditService::log('stock_product.create', 'stock_product', $newId, 'Menambahkan produk stok: ' . $product);
        return $newId;
    }

    public static function create(array $data): int
    {
        if (!self::supportsUnitInventory()) {
            throw new RuntimeException('Stok unit belum siap. Minta administrator menerapkan migrasi database 009_inventory_unit_vendor.sql.');
        }
        $v = Validator::make($data)->validate([
            'container_code' => ['required', 'max:100', 'unique:containers,container_code'],
            'brand_id'       => ['required', 'numeric'],
            'unit_category' => ['required', 'max:50'],
            'unit_model'    => ['required', 'max:150'],
            'vendor_id'     => ['numeric'],
            'location'       => ['required', 'max:150'],
        ]);

        if ($v->fails()) {
            throw new InvalidArgumentException($v->firstError() ?? 'Validasi kontainer gagal.');
        }

        $db = Database::getInstance();
        $category = trim((string) ($data['unit_category'] ?? ''));
        $model = trim((string) ($data['unit_model'] ?? ''));
        if (!in_array($category, self::INVENTORY_CATEGORIES, true) || $model === '') {
            throw new InvalidArgumentException('Pilih jenis unit dan isi model unit.');
        }
        $vendorRaw = trim((string) ($data['vendor_id'] ?? ''));
        $vendorId = $vendorRaw === '' ? null : filter_var($vendorRaw, FILTER_VALIDATE_INT);
        if ($vendorId === false || ($vendorId !== null && ($vendorId < 1 || $db->fetchColumn(
            'SELECT COUNT(*) FROM vendors WHERE id = :id AND deleted_at IS NULL AND is_active = 1',
            ['id' => $vendorId]
        ) < 1))) {
            throw new InvalidArgumentException('Pilih vendor aktif dari daftar.');
        }
        $rawBrandId = trim((string) ($data['brand_id'] ?? ''));
        $brandId = $rawBrandId === '' ? null : filter_var($rawBrandId, FILTER_VALIDATE_INT);
        if ($brandId === false || $brandId === null || $brandId < 1 || $db->fetchColumn(
            'SELECT COUNT(*) FROM brands WHERE id = :id AND deleted_at IS NULL AND is_active = 1',
            ['id' => $brandId]
        ) < 1) {
            throw new InvalidArgumentException('Pilih brand aktif dari daftar.');
        }
        $brandPackageTypeId = self::validateBrandPackageType($db, $data['brand_package_type_id'] ?? null, (int) $brandId);
        $rawSizeId = trim((string) ($data['container_size_id'] ?? ''));
        $sizeId = $rawSizeId !== '' && $rawSizeId !== 'custom' ? filter_var($rawSizeId, FILTER_VALIDATE_INT) : null;
        if ($sizeId === false || ($sizeId !== null && $sizeId < 1)) {
            throw new InvalidArgumentException('Pilih ukuran kontainer yang valid.');
        }
        $customSize = $sizeId === null ? (trim((string) ($data['custom_size'] ?? '')) ?: null) : null;
        if (self::isContainerCategory($category) && $sizeId === null && $customSize === null) {
            throw new InvalidArgumentException('Pilih ukuran kontainer atau masukkan ukuran kustom.');
        }
        if (!self::isContainerCategory($category)) {
            $sizeId = null;
            $customSize = null;
        }
        if ($customSize !== null && mb_strlen($customSize) > 150) {
            throw new InvalidArgumentException('Ukuran kustom maksimal 150 karakter.');
        }
        if ($sizeId !== null && Database::getInstance()->fetchColumn(
            'SELECT COUNT(*) FROM container_sizes WHERE id = :id AND deleted_at IS NULL AND is_active = 1',
            ['id' => $sizeId]
        ) < 1) {
            throw new InvalidArgumentException('Ukuran kontainer yang dipilih tidak tersedia.');
        }
        $status = $data['status'] ?? self::STATUS_AVAILABLE;
        if (!in_array($status, [self::STATUS_AVAILABLE, self::STATUS_RESERVED, self::STATUS_READY_TO_SHIP, self::STATUS_SHIPPED, self::STATUS_RETURNED, self::STATUS_DAMAGED], true)) {
            throw new InvalidArgumentException('Status kontainer tidak dikenal.');
        }

        return $db->transaction(function (Database $db) use ($data, $sizeId, $customSize, $status, $category, $model, $vendorId, $brandId, $brandPackageTypeId): int {
            self::rememberUnitModel($db, $category, $model);
            $userId = Auth::id();
            $hasPackageType = self::supportsUnitPackageType();
            $columns = 'container_code, container_type, unit_category, unit_model, brand_id, vendor_id, container_size_id, custom_size, location, production_date, status, notes, created_by';
            $values = ':code, :type, :category, :model, :brand_id, :vendor_id, :sid, :csize, :loc, :pdate, :st, :notes, :uid';
            if ($hasPackageType) {
                $columns .= ', brand_package_type_id';
                $values .= ', :package_type_id';
            }
            $params = [
                    'code'  => trim((string) $data['container_code']),
                    'type'  => $model,
                    'category' => $category,
                    'model' => $model,
                    'brand_id' => $brandId,
                    'vendor_id' => $vendorId,
                    'sid'   => $sizeId,
                    'csize' => $customSize,
                    'loc'   => trim((string) $data['location']),
                    'pdate' => !empty($data['production_date']) ? $data['production_date'] : null,
                    'st'    => $status,
                    'notes' => !empty($data['notes']) ? trim((string) $data['notes']) : null,
                    'uid'   => $userId,
                ];
            if ($hasPackageType) {
                $params['package_type_id'] = $brandPackageTypeId;
            }
            $db->execute("INSERT INTO containers ({$columns}) VALUES ({$values})", $params);

            $id = $db->lastInsertId();

            // Catat pergerakan awal di stock_movements
            self::recordMovement($id, null, $status, null, trim((string) $data['location']), 'manual', $id, 'Input stok kontainer baru');
            SseService::publish('stock_updated', 'stock.view', 'Stok Kontainer Ditambahkan', "Kontainer {$data['container_code']} masuk ke sistem.");

            return $id;
        });
    }

    public static function update(int $id, array $data): void
    {
        if (!self::supportsUnitInventory()) {
            throw new RuntimeException('Stok unit belum siap. Minta administrator menerapkan migrasi database 009_inventory_unit_vendor.sql.');
        }
        $db = Database::getInstance();
        $db->transaction(function (Database $db) use ($id, $data): void {
            $current = $db->lockForUpdate('containers', $id);
            if ($current === null) {
                throw new RuntimeException('Kontainer tidak ditemukan.');
            }
            $statusNew = $data['status'] ?? $current['status'];
            $locNew = trim((string) ($data['location'] ?? $current['location']));
            $categoryNew = trim((string) ($data['unit_category'] ?? $current['unit_category'] ?? 'Kontainer'));
            $modelNew = trim((string) ($data['unit_model'] ?? $current['unit_model'] ?? $current['container_type']));
            $vendorRaw = trim((string) ($data['vendor_id'] ?? $current['vendor_id'] ?? ''));
            $vendorNew = $vendorRaw === '' ? null : filter_var($vendorRaw, FILTER_VALIDATE_INT);
            if ($vendorNew === false || ($vendorNew !== null && ($vendorNew < 1 || $db->fetchColumn(
                'SELECT COUNT(*) FROM vendors WHERE id = :id AND deleted_at IS NULL AND is_active = 1',
                ['id' => $vendorNew]
            ) < 1))) {
                throw new InvalidArgumentException('Pilih vendor aktif dari daftar.');
            }
            $brandRaw = trim((string) ($data['brand_id'] ?? $current['brand_id'] ?? ''));
            $brandNew = $brandRaw === '' ? null : filter_var($brandRaw, FILTER_VALIDATE_INT);
            if ($brandNew === false || $brandNew === null || $brandNew < 1 || $db->fetchColumn(
                'SELECT COUNT(*) FROM brands WHERE id = :id AND deleted_at IS NULL AND is_active = 1',
                ['id' => $brandNew]
            ) < 1) {
                throw new InvalidArgumentException('Pilih brand aktif dari daftar.');
            }
            $brandPackageTypeId = self::validateBrandPackageType($db, $data['brand_package_type_id'] ?? ($current['brand_package_type_id'] ?? null), (int) $brandNew);
            $rawSizeId = trim((string) ($data['container_size_id'] ?? ''));
            $sizeId = $rawSizeId !== '' && $rawSizeId !== 'custom' ? filter_var($rawSizeId, FILTER_VALIDATE_INT) : null;
            if ($sizeId === false || ($sizeId !== null && $sizeId < 1)) {
                throw new InvalidArgumentException('Pilih ukuran kontainer yang valid.');
            }
            $customSize = $sizeId === null ? (trim((string) ($data['custom_size'] ?? '')) ?: null) : null;
            $isUnchangedLegacyModel = $modelNew === (string) ($current['unit_model'] ?? '')
                && $categoryNew === (string) ($current['unit_category'] ?? '');
            $knownModels = self::getUnitModels();
            if (!isset($knownModels[$categoryNew]) || ($modelNew === '' && !$isUnchangedLegacyModel)) {
                throw new InvalidArgumentException('Pilih jenis unit dan isi model unit.');
            }
            if (self::isContainerCategory($categoryNew) && $sizeId === null && $customSize === null) {
                throw new InvalidArgumentException('Pilih ukuran kontainer atau masukkan ukuran kustom.');
            }
            if (!self::isContainerCategory($categoryNew)) {
                $sizeId = null;
                $customSize = null;
            }
            if ($customSize !== null && mb_strlen($customSize) > 150) {
                throw new InvalidArgumentException('Ukuran kustom maksimal 150 karakter.');
            }
            $productionDate = isset($data['production_date']) && $data['production_date'] !== '' ? (string) $data['production_date'] : null;
            if ($locNew === '' || strlen($locNew) > 450) {
                throw new InvalidArgumentException('Lokasi penyimpanan wajib diisi dengan panjang yang valid.');
            }
            if ($sizeId !== null && $db->fetchColumn(
                'SELECT COUNT(*) FROM container_sizes WHERE id = :id AND deleted_at IS NULL AND is_active = 1',
                ['id' => $sizeId]
            ) < 1) {
                throw new InvalidArgumentException('Ukuran kontainer yang dipilih tidak tersedia.');
            }
            if (!in_array($statusNew, [self::STATUS_AVAILABLE, self::STATUS_RESERVED, self::STATUS_READY_TO_SHIP, self::STATUS_SHIPPED, self::STATUS_RETURNED, self::STATUS_DAMAGED], true)) {
                throw new InvalidArgumentException('Status kontainer tidak dikenal.');
            }
            $statusTransitions = [
                self::STATUS_AVAILABLE => [self::STATUS_DAMAGED],
                self::STATUS_RESERVED => [],
                self::STATUS_READY_TO_SHIP => [self::STATUS_SHIPPED, self::STATUS_DAMAGED],
                self::STATUS_SHIPPED => [self::STATUS_RETURNED, self::STATUS_DAMAGED],
                self::STATUS_RETURNED => [self::STATUS_AVAILABLE, self::STATUS_DAMAGED],
                self::STATUS_DAMAGED => [self::STATUS_AVAILABLE],
            ];
            if ($statusNew !== $current['status'] && !in_array($statusNew, $statusTransitions[$current['status']] ?? [], true)) {
                throw new InvalidArgumentException('Perubahan status kontainer harus mengikuti alur order dan pengiriman.');
            }

            self::rememberUnitModel($db, $categoryNew, $modelNew);
            $hasPackageType = self::supportsUnitPackageType();
            $packageTypeUpdate = $hasPackageType ? ', brand_package_type_id = :package_type_id' : '';
            $params = [
                    'type'            => $modelNew,
                    'category'        => $categoryNew,
                    'model'           => $modelNew,
                    'brand_id'        => $brandNew,
                    'vendor_id'       => $vendorNew,
                    'size_id'         => $sizeId,
                    'custom_size'     => $customSize,
                    'production_date' => $productionDate,
                    'loc'             => $locNew,
                    'st'              => $statusNew,
                    'notes'           => !empty($data['notes']) ? trim((string) $data['notes']) : null,
                    'uid'             => Auth::id(),
                    'id'              => $id,
                ];
            if ($hasPackageType) {
                $params['package_type_id'] = $brandPackageTypeId;
            }
            $db->execute(
                'UPDATE containers
                 SET container_type = :type, unit_category = :category, unit_model = :model, brand_id = :brand_id, vendor_id = :vendor_id,
                     container_size_id = :size_id, custom_size = :custom_size, production_date = :production_date,
                     location = :loc, status = :st, notes = :notes, updated_by = :uid' . $packageTypeUpdate . '
                 WHERE id = :id',
                $params
            );

            if ($statusNew !== $current['status'] || $locNew !== $current['location']) {
                self::recordMovement(
                    $id,
                    $current['status'],
                    $statusNew,
                    $current['location'],
                    $locNew,
                    'manual',
                    $id,
                    'Perubahan manual status/lokasi kontainer'
                );
                SseService::publish('stock_updated', 'stock.view', 'Stok Kontainer Diperbarui', "Status kontainer {$current['container_code']} diubah menjadi {$statusNew}.");
            }
            AuditService::log('container.update', 'container', $id, 'Memperbarui data kontainer: ' . $current['container_code']);
        });
    }

    public static function recordMovement(
        int $containerId,
        ?string $fromStatus,
        string $toStatus,
        ?string $locFrom,
        ?string $locTo,
        string $refType = 'manual',
        ?int $refId = null,
        ?string $notes = null
    ): void {
        Database::getInstance()->execute(
            'INSERT INTO stock_movements (container_id, from_status, to_status, location_from, location_to, reference_type, reference_id, notes, actor_id)
             VALUES (:cid, :f_st, :t_st, :f_loc, :t_loc, :ref_type, :ref_id, :notes, :uid)',
            [
                'cid'      => $containerId,
                'f_st'     => $fromStatus,
                't_st'     => $toStatus,
                'f_loc'    => $locFrom,
                't_loc'    => $locTo,
                'ref_type' => $refType,
                'ref_id'   => $refId,
                'notes'    => $notes,
                'uid'      => Auth::id() ?: 1,
            ]
        );
    }
}
