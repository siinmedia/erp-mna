<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Helpers\Validator;
use InvalidArgumentException;
use RuntimeException;

class MasterService
{
    private const API_BRAND_REFERENCE_CODES = [
        'Raja Steak' => 'RSTE', 'Kopi Ibukota' => 'KIBK', 'MyBestea' => 'MBST',
        'Seblak Express' => 'SBEX', 'Mentoast' => 'MTOA', 'YouNeedMie' => 'YNM',
        'Esteh Ibukota' => 'ETBK', 'Kentang Gantenk' => 'KTGK', 'BeNice Coffee' => 'BNCC',
        'Chick Ichik' => 'CHIK', 'Merlumer' => 'MRLM', 'Chikuruyuk' => 'CHYK',
        'Tahu Nyonyor' => 'THNY', 'K-Mie' => 'KMIE', 'Chocopedia' => 'CHPD',
        'Republik Coklat' => 'RBCK', 'Matchachi' => 'MTCH', 'Nicepresso' => 'NCPR',
        'Ngopi CO' => 'NGCO', 'Boba Empire' => 'BBEM', 'Elchoco' => 'ELCH',
        'Nyemilin' => 'NYML', 'Xuancha' => 'XNCH', 'Puffelio' => 'PUFF',
        'Ubelio' => 'UBEL',
    ];

    private const BRAND_PACKAGE_OPTIONS = [
        'Paket Superhemat', 'Paket Hemat', 'Paket Portable', 'Paket Koper',
        'Paket Platinum', 'Paket Kontainer Reguler', 'Paket Kontainer Platinum Neon Box',
        'Paket Kontainer Premium Neon Box', 'Paket Kontainer Luxury Neon Box',
        'Paket Kontainer Custom', 'Paket Kontainer Full Branding', 'Paket Kontainer Custom Neon Box',
    ];

    // =========================================================================
    // 1. MASTER BRAND (25 BRANDS)
    // =========================================================================

    public static function getAllBrands(bool $activeOnly = false): array
    {
        $where = $activeOnly ? 'WHERE deleted_at IS NULL AND is_active = 1' : 'WHERE deleted_at IS NULL';
        return Database::getInstance()->fetchAll("SELECT * FROM brands {$where} ORDER BY code ASC");
    }

    public static function getBrandPackageOptions(): array
    {
        return self::BRAND_PACKAGE_OPTIONS;
    }

    public static function supportsBrandPackageTypes(): bool
    {
        return (int) Database::getInstance()->fetchColumn(
            "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'brand_package_types'"
        ) > 0;
    }

    public static function getBrandPackageNames(int $brandId): array
    {
        if ($brandId < 1 || !self::supportsBrandPackageTypes()) {
            return [];
        }

        return array_column(Database::getInstance()->fetchAll(
            'SELECT package_name FROM brand_package_types WHERE brand_id = :brand_id AND is_active = 1 ORDER BY sort_order, id',
            ['brand_id' => $brandId]
        ), 'package_name');
    }

    public static function getBrandPackageNamesByBrand(): array
    {
        if (!self::supportsBrandPackageTypes()) {
            return [];
        }

        $groups = [];
        foreach (Database::getInstance()->fetchAll(
            'SELECT bpt.brand_id, bpt.package_name
             FROM brand_package_types bpt
             INNER JOIN brands b ON b.id = bpt.brand_id AND b.deleted_at IS NULL AND b.is_active = 1
             WHERE bpt.is_active = 1 ORDER BY b.name, bpt.sort_order, bpt.id'
        ) as $row) {
            $groups[(int) $row['brand_id']][] = (string) $row['package_name'];
        }
        return $groups;
    }

    public static function getBrandPackageTypeRowsByBrand(): array
    {
        if (!self::supportsBrandPackageTypes()) {
            return [];
        }

        $groups = [];
        foreach (Database::getInstance()->fetchAll(
            'SELECT bpt.id, bpt.brand_id, bpt.package_name
             FROM brand_package_types bpt
             INNER JOIN brands b ON b.id = bpt.brand_id AND b.deleted_at IS NULL AND b.is_active = 1
             WHERE bpt.is_active = 1 ORDER BY b.name, bpt.sort_order, bpt.id'
        ) as $row) {
            $groups[(int) $row['brand_id']][] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['package_name'],
            ];
        }
        return $groups;
    }

    private static function seedBrandPackageNames(Database $db, int $brandId): void
    {
        if ($brandId < 1 || !self::supportsBrandPackageTypes()) {
            return;
        }

        $insert = $db->pdo()->prepare(
            'INSERT INTO brand_package_types (brand_id, package_name, sort_order, is_active)
             VALUES (:brand_id, :package_name, :sort_order, 1)
             ON DUPLICATE KEY UPDATE sort_order = VALUES(sort_order), is_active = 1'
        );
        foreach (self::BRAND_PACKAGE_OPTIONS as $index => $name) {
            $insert->execute(['brand_id' => $brandId, 'package_name' => $name, 'sort_order' => $index + 1]);
        }
    }

    public static function saveBrandPackageNames(int $brandId, array $packageNames): int
    {
        $db = Database::getInstance();
        if ($brandId < 1 || $db->fetchColumn(
            'SELECT COUNT(*) FROM brands WHERE id = :id AND deleted_at IS NULL',
            ['id' => $brandId]
        ) < 1) {
            throw new InvalidArgumentException('Pilih brand yang masih aktif.');
        }

        if (!self::supportsBrandPackageTypes()) {
            throw new RuntimeException('Tabel relasi jenis paket belum tersedia. Terapkan migrasi 012_brand_package_types.sql.');
        }

        $allowed = [];
        foreach (self::BRAND_PACKAGE_OPTIONS as $option) {
            $allowed[self::normalizeBrandName($option)] = $option;
        }
        $selected = [];
        foreach ($packageNames as $name) {
            if (!is_string($name)) {
                throw new InvalidArgumentException('Pilihan jenis paket tidak valid.');
            }
            $key = self::normalizeBrandName($name);
            if (!isset($allowed[$key])) {
                throw new InvalidArgumentException('Ada jenis paket di luar daftar pilihan.');
            }
            $selected[$key] = $allowed[$key];
        }

        $db->transaction(function (Database $db) use ($brandId, $selected): void {
            $db->execute('UPDATE brand_package_types SET is_active = 0 WHERE brand_id = :brand_id', ['brand_id' => $brandId]);
            $insert = $db->pdo()->prepare(
                'INSERT INTO brand_package_types (brand_id, package_name, sort_order, is_active)
                 VALUES (:brand_id, :package_name, :sort_order, 1)
                 ON DUPLICATE KEY UPDATE sort_order = VALUES(sort_order), is_active = 1'
            );
            foreach ($selected as $name) {
                $insert->execute([
                    'brand_id' => $brandId,
                    'package_name' => $name,
                    'sort_order' => array_search($name, self::BRAND_PACKAGE_OPTIONS, true) + 1,
                ]);
            }
        });

        AuditService::log('brand.package_types.update', 'brand', $brandId, 'Memperbarui jenis paket untuk brand ID #' . $brandId);
        return count($selected);
    }

    public static function syncBrandsFromLeadProducts(): int
    {
        $db = Database::getInstance();
        $payloadRows = $db->fetchAll("SELECT raw_payload FROM leads WHERE raw_payload IS NOT NULL AND raw_payload <> ''");
        $names = [];

        foreach (self::API_BRAND_REFERENCE_CODES as $name => $_code) {
            $names[self::normalizeBrandName($name)] = $name;
        }

        foreach ($payloadRows as $row) {
            $payload = json_decode((string) $row['raw_payload'], true);
            if (!is_array($payload) || !array_key_exists('products', $payload)) {
                continue;
            }

            foreach (self::extractBrandNames($payload['products']) as $name) {
                $name = preg_replace('/\s+/u', ' ', trim($name)) ?? trim($name);
                $key = self::normalizeBrandName($name);
                if ($key !== '' && !isset($names[$key])) {
                    $names[$key] = $name;
                }
            }
        }

        if ($names === []) {
            return 0;
        }

        return $db->transaction(function (Database $db) use ($names): int {
            $existing = $db->fetchAll('SELECT id, name, code FROM brands FOR UPDATE');
            $existingNames = [];
            $existingBrands = [];
            $codeOwners = [];
            foreach ($existing as $brand) {
                $key = self::normalizeBrandName((string) $brand['name']);
                $existingNames[$key] = true;
                $existingBrands[$key] = $brand;
                $codeOwners[strtoupper((string) $brand['code'])] = $key;
            }

            $insert = $db->pdo()->prepare('INSERT INTO brands (code, name, is_active) VALUES (:code, :name, 1)');
            $update = $db->pdo()->prepare('UPDATE brands SET code = :code WHERE id = :id');
            $added = 0;

            foreach ($names as $key => $name) {
                if (mb_strlen($name, 'UTF-8') > 150) {
                    continue;
                }

                $code = self::preferredBrandCode($name);
                if (isset($existingBrands[$key])) {
                    $brand = $existingBrands[$key];
                    $oldCode = strtoupper((string) $brand['code']);
                    if ($oldCode !== $code) {
                        $code = self::uniqueBrandCode($code, $codeOwners, $key);
                        if ($oldCode !== $code) {
                            $update->execute(['code' => $code, 'id' => (int) $brand['id']]);
                            unset($codeOwners[$oldCode]);
                            $codeOwners[$code] = $key;
                        }
                    }
                    continue;
                }

                if (isset($existingNames[$key])) {
                    continue;
                }

                $code = self::uniqueBrandCode($code, $codeOwners, $key);
                $insert->execute(['code' => $code, 'name' => $name]);
                self::seedBrandPackageNames($db, (int) $db->lastInsertId());
                $existingNames[$key] = true;
                $codeOwners[$code] = $key;
                $added++;
            }

            return $added;
        });
    }

    private static function extractBrandNames(mixed $value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                return self::extractBrandNames($decoded);
            }

            return preg_split('/[,;|\r\n]+/u', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        }

        if (!is_array($value)) {
            return [];
        }

        foreach (['brand', 'brand_name', 'brandName', 'product', 'product_name', 'productName', 'name', 'nama', 'title'] as $key) {
            if (isset($value[$key]) && is_scalar($value[$key])) {
                return self::extractBrandNames((string) $value[$key]);
            }
        }

        $names = [];
        foreach ($value as $item) {
            array_push($names, ...self::extractBrandNames($item));
        }
        return $names;
    }

    private static function normalizeBrandName(string $name): string
    {
        $name = preg_replace('/\s+/u', ' ', trim($name)) ?? trim($name);
        return function_exists('mb_strtolower') ? mb_strtolower($name, 'UTF-8') : strtolower($name);
    }

    private static function preferredBrandCode(string $name): string
    {
        foreach (self::API_BRAND_REFERENCE_CODES as $brandName => $code) {
            if (self::normalizeBrandName($brandName) === self::normalizeBrandName($name)) {
                return $code;
            }
        }

        $asciiName = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name);
        $words = preg_split('/[^A-Za-z0-9]+/', strtoupper($asciiName !== false ? $asciiName : $name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $initials = implode('', array_map(static fn(string $word): string => $word[0], $words));
        if (strlen($initials) >= 2) {
            return substr($initials, 0, 4);
        }

        $slug = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $asciiName !== false ? $asciiName : $name));
        return substr($slug !== '' ? $slug : 'BRND', 0, 4);
    }

    private static function uniqueBrandCode(string $code, array $codeOwners, string $ownerKey): string
    {
        if (!isset($codeOwners[$code]) || $codeOwners[$code] === $ownerKey) {
            return $code;
        }

        for ($suffix = 2; ; $suffix++) {
            $suffixText = (string) $suffix;
            $candidate = substr($code, 0, max(1, 4 - strlen($suffixText))) . $suffixText;
            if (!isset($codeOwners[$candidate]) || $codeOwners[$candidate] === $ownerKey) {
                return $candidate;
            }
        }
    }

    public static function findBrand(int $id): ?array
    {
        return Database::getInstance()->fetch('SELECT * FROM brands WHERE id = :id AND deleted_at IS NULL LIMIT 1', ['id' => $id]);
    }

    public static function saveBrand(array $data, ?int $id = null): int
    {
        $rules = [
            'name' => ['required', 'max:150'],
            'code' => ['required', 'max:50', $id ? "unique:brands,code,{$id}" : 'unique:brands,code'],
        ];

        $v = Validator::make($data)->validate($rules);
        if ($v->fails()) {
            throw new InvalidArgumentException($v->firstError() ?? 'Validasi brand gagal.');
        }

        $db = Database::getInstance();
        $isActive = isset($data['is_active']) ? (int) (bool) $data['is_active'] : 1;

        if ($id !== null) {
            $db->execute(
                'UPDATE brands SET code = :code, name = :name, is_active = :active WHERE id = :id',
                ['code' => trim((string) $data['code']), 'name' => trim((string) $data['name']), 'active' => $isActive, 'id' => $id]
            );
            AuditService::log('brand.update', 'brand', $id, 'Memperbarui brand: ' . $data['name']);
            return $id;
        }

        $newId = $db->transaction(function (Database $db) use ($data, $isActive): int {
            $db->execute(
                'INSERT INTO brands (code, name, is_active) VALUES (:code, :name, :active)',
                ['code' => trim((string) $data['code']), 'name' => trim((string) $data['name']), 'active' => $isActive]
            );
            $brandId = $db->lastInsertId();
            self::seedBrandPackageNames($db, $brandId);
            return $brandId;
        });
        AuditService::log('brand.create', 'brand', $newId, 'Menambahkan brand baru: ' . $data['name']);
        return $newId;
    }

    public static function deleteBrand(int $id): void
    {
        AuditService::softDelete('brands', $id, 'Menghapus brand ID #' . $id);
    }

    // =========================================================================
    // 2. MASTER JENIS PAKET (PACKAGE TYPES)
    // =========================================================================

    public static function getAllPackageTypes(bool $activeOnly = false): array
    {
        $where = $activeOnly ? 'WHERE is_active = 1' : '';
        return Database::getInstance()->fetchAll("SELECT * FROM package_types {$where} ORDER BY id ASC");
    }

    // =========================================================================
    // 3. MASTER UKURAN KONTAINER (CONTAINER SIZES)
    // =========================================================================

    public static function getAllContainerSizes(bool $activeOnly = false): array
    {
        $where = $activeOnly ? 'WHERE deleted_at IS NULL AND is_active = 1' : 'WHERE deleted_at IS NULL';
        return Database::getInstance()->fetchAll("SELECT * FROM container_sizes {$where} ORDER BY is_default DESC, id ASC");
    }

    public static function findContainerSize(int $id): ?array
    {
        return Database::getInstance()->fetch('SELECT * FROM container_sizes WHERE id = :id AND deleted_at IS NULL LIMIT 1', ['id' => $id]);
    }

    public static function saveContainerSize(array $data, ?int $id = null): int
    {
        $rules = [
            'name' => ['required', 'max:100'],
            'code' => ['required', 'max:50', $id ? "unique:container_sizes,code,{$id}" : 'unique:container_sizes,code'],
        ];

        $v = Validator::make($data)->validate($rules);
        if ($v->fails()) {
            throw new InvalidArgumentException($v->firstError() ?? 'Validasi ukuran kontainer gagal.');
        }

        $db = Database::getInstance();
        $isDefault = isset($data['is_default']) ? (int) (bool) $data['is_default'] : 0;
        $isCustom = isset($data['is_custom']) ? (int) (bool) $data['is_custom'] : 0;
        $isActive = isset($data['is_active']) ? (int) (bool) $data['is_active'] : 1;

        if ($isDefault === 1) {
            $db->execute('UPDATE container_sizes SET is_default = 0 WHERE is_default = 1');
        }

        $bindings = [
            'code'     => trim((string) $data['code']),
            'name'     => trim((string) $data['name']),
            'length_m' => !empty($data['length_m']) ? (float) $data['length_m'] : null,
            'width_m'  => !empty($data['width_m']) ? (float) $data['width_m'] : null,
            'height_m' => !empty($data['height_m']) ? (float) $data['height_m'] : null,
            'is_def'   => $isDefault,
            'is_cust'  => $isCustom,
            'is_act'   => $isActive,
        ];

        if ($id !== null) {
            $bindings['id'] = $id;
            $db->execute(
                'UPDATE container_sizes 
                 SET code = :code, name = :name, length_m = :length_m, width_m = :width_m, height_m = :height_m, is_default = :is_def, is_custom = :is_cust, is_active = :is_act 
                 WHERE id = :id',
                $bindings
            );
            AuditService::log('container_size.update', 'container_size', $id, 'Memperbarui ukuran kontainer: ' . $data['name']);
            return $id;
        }

        $db->execute(
            'INSERT INTO container_sizes (code, name, length_m, width_m, height_m, is_default, is_custom, is_active)
             VALUES (:code, :name, :length_m, :width_m, :height_m, :is_def, :is_cust, :is_act)',
            $bindings
        );
        $newId = $db->lastInsertId();
        AuditService::log('container_size.create', 'container_size', $newId, 'Menambahkan ukuran kontainer: ' . $data['name']);
        return $newId;
    }

    public static function deleteContainerSize(int $id): void
    {
        $size = self::findContainerSize($id);
        if ($size && (int) $size['is_default'] === 1) {
            throw new RuntimeException('Ukuran kontainer default tidak boleh dihapus.');
        }
        AuditService::softDelete('container_sizes', $id, 'Menghapus ukuran kontainer ID #' . $id);
    }

    // =========================================================================
    // 4. MASTER PAKET (PACKAGES)
    // =========================================================================

    public static function getPackages(int $page = 1, int $perPage = 15, ?int $brandId = null): array
    {
        $db = Database::getInstance();
        $offset = ($page - 1) * $perPage;

        $where = ['p.deleted_at IS NULL'];
        $params = [];

        if ($brandId !== null && $brandId > 0) {
            $where[] = 'p.brand_id = :bid';
            $params['bid'] = $brandId;
        }

        $whereSql = implode(' AND ', $where);
        $total = (int) $db->fetchColumn("SELECT COUNT(*) FROM packages p WHERE {$whereSql}", $params);

        $sql = "SELECT p.*, b.name AS brand_name, pt.name AS package_type_name,
                       COALESCE(p.custom_size, cs.name) AS size_label
                FROM packages p
                INNER JOIN brands b ON b.id = p.brand_id
                INNER JOIN package_types pt ON pt.id = p.package_type_id
                LEFT JOIN container_sizes cs ON cs.id = p.container_size_id
                WHERE {$whereSql}
                ORDER BY b.name ASC, p.id DESC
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

    public static function savePackage(array $data, ?int $id = null): int
    {
        $v = Validator::make($data)->validate([
            'brand_id'        => ['required', 'numeric'],
            'package_type_id' => ['required', 'numeric'],
            'base_price'      => ['required', 'numeric'],
        ]);

        if ($v->fails()) {
            throw new InvalidArgumentException($v->firstError() ?? 'Validasi paket gagal.');
        }

        $db = Database::getInstance();
        $packageType = $db->fetch(
            'SELECT name FROM package_types WHERE id = :id AND is_active = 1 LIMIT 1',
            ['id' => (int) $data['package_type_id']]
        );
        if ($packageType === null) {
            throw new InvalidArgumentException('Pilih jenis unit yang aktif.');
        }

        $category = mb_strtolower(trim((string) $packageType['name']));
        $modelsByCategory = [
            'gerobak' => ['Portable A', 'Portable A Niceso', 'Portable Lama'],
            'kontainer' => ['Neon Box', 'Premium Neon Box', 'Platinum Neon Box', 'Paten'],
            'koper' => ['Koper Merah', 'Koper Desain Lama'],
        ];
        $featuresByCategory = [
            'gerobak' => ['Menu baru', 'Menu kustom', 'X-banner kayu', 'Desain lama', 'Gerobak kustom'],
            'kontainer' => ['Menu baru', 'Menu kustom', 'Standing menu', 'Pintu kustom', 'Jendela kustom', 'Kontainer kustom', 'Warna merah penuh'],
            'koper' => ['Desain lama', 'Banner kayu'],
        ];
        if (!isset($modelsByCategory[$category])) {
            throw new InvalidArgumentException('Jenis unit harus Gerobak, Kontainer, atau Koper.');
        }

        $model = trim((string) ($data['unit_model'] ?? ''));
        if (!in_array($model, $modelsByCategory[$category], true)) {
            throw new InvalidArgumentException('Pilih model yang sesuai dengan jenis unit.');
        }

        $features = $data['unit_features'] ?? [];
        if (!is_array($features)) {
            throw new InvalidArgumentException('Pilihan fitur tidak valid.');
        }
        $features = array_values(array_unique(array_map(static fn(mixed $feature): string => trim((string) $feature), $features)));
        foreach ($features as $feature) {
            if (!in_array($feature, $featuresByCategory[$category], true)) {
                throw new InvalidArgumentException('Ada fitur yang tidak sesuai dengan jenis unit.');
            }
        }

        $sizeValue = trim((string) ($data['container_size_id'] ?? ''));
        $sizeId = $sizeValue !== '' && $sizeValue !== 'custom' ? filter_var($sizeValue, FILTER_VALIDATE_INT) : null;
        if ($sizeId === false || ($sizeId !== null && $sizeId < 1)) {
            throw new InvalidArgumentException('Pilih ukuran kontainer yang valid.');
        }
        $customSize = trim((string) ($data['custom_size'] ?? '')) ?: null;
        if ($customSize !== null && mb_strlen($customSize) > 150) {
            throw new InvalidArgumentException('Ukuran kustom maksimal 150 karakter.');
        }

        if ($category === 'kontainer') {
            if ($sizeId !== null) {
                $sizeExists = $db->fetchColumn(
                    'SELECT name FROM container_sizes WHERE id = :id AND deleted_at IS NULL AND is_active = 1',
                    ['id' => $sizeId]
                );
                if ($sizeExists === false) {
                    throw new InvalidArgumentException('Ukuran kontainer yang dipilih tidak tersedia.');
                }
                $customSize = null;
            } elseif ($customSize === null) {
                throw new InvalidArgumentException('Pilih ukuran kontainer atau masukkan ukuran kustom.');
            }
        } else {
            $sizeId = null;
            $customSize = null;
        }

        $variantParts = [$model, ...$features];
        $variantName = implode(' · ', $variantParts);
        if (mb_strlen($variantName) > 150) {
            throw new InvalidArgumentException('Ringkasan model dan fitur terlalu panjang.');
        }
        $isActive = isset($data['is_active']) ? (int) (bool) $data['is_active'] : 1;

        $bindings = [
            'bid'   => (int) $data['brand_id'],
            'ptid'  => (int) $data['package_type_id'],
            'csid'  => $sizeId,
            'csize' => $customSize,
            'var'   => $variantName,
            'price' => (float) $data['base_price'],
            'act'   => $isActive,
        ];

        if ($id !== null) {
            $bindings['id'] = $id;
            $db->execute(
                'UPDATE packages 
                 SET brand_id = :bid, package_type_id = :ptid, container_size_id = :csid, custom_size = :csize, variant_name = :var, base_price = :price, is_active = :act
                 WHERE id = :id',
                $bindings
            );
            AuditService::log('package.update', 'package', $id, 'Memperbarui master paket ID #' . $id);
            return $id;
        }

        $db->execute(
            'INSERT INTO packages (brand_id, package_type_id, container_size_id, custom_size, variant_name, base_price, is_active)
             VALUES (:bid, :ptid, :csid, :csize, :var, :price, :act)',
            $bindings
        );
        $newId = $db->lastInsertId();
        AuditService::log('package.create', 'package', $newId, 'Membuat master paket baru');
        return $newId;
    }

    public static function deletePackage(int $id): void
    {
        AuditService::softDelete('packages', $id, 'Menghapus paket ID #' . $id);
    }

    // =========================================================================
    // 5. MASTER DATA VENDOR SUPPLIER (NON-LOGIN)
    // =========================================================================

    public static function getAllVendors(bool $activeOnly = false): array
    {
        $where = $activeOnly ? 'WHERE deleted_at IS NULL AND is_active = 1' : 'WHERE deleted_at IS NULL';
        return Database::getInstance()->fetchAll("SELECT * FROM vendors {$where} ORDER BY name ASC");
    }

    public static function findVendor(int $id): ?array
    {
        return Database::getInstance()->fetch('SELECT * FROM vendors WHERE id = :id AND deleted_at IS NULL LIMIT 1', ['id' => $id]);
    }

    public static function saveVendor(array $data, ?int $id = null): int
    {
        $rules = [
            'name' => ['required', 'max:150'],
            'code' => ['required', 'max:50', $id ? "unique:vendors,code,{$id}" : 'unique:vendors,code'],
        ];

        $v = Validator::make($data)->validate($rules);
        if ($v->fails()) {
            throw new InvalidArgumentException($v->firstError() ?? 'Validasi vendor supplier gagal.');
        }

        $db = Database::getInstance();
        $isActive = array_key_exists('is_active', $data) ? (int) (bool) $data['is_active'] : ($id !== null ? 0 : 1);

        $bindings = [
            'code'    => trim((string) $data['code']),
            'name'    => trim((string) $data['name']),
            'cp'      => !empty($data['contact_person']) ? trim((string) $data['contact_person']) : null,
            'phone'   => !empty($data['phone']) ? trim((string) $data['phone']) : null,
            'email'   => !empty($data['email']) ? trim((string) $data['email']) : null,
            'address' => !empty($data['address']) ? trim((string) $data['address']) : null,
            'notes'   => !empty($data['notes']) ? trim((string) $data['notes']) : null,
            'active'  => $isActive,
        ];

        if ($id !== null) {
            $bindings['id'] = $id;
            $db->execute(
                'UPDATE vendors 
                 SET code = :code, name = :name, contact_person = :cp, phone = :phone, email = :email, address = :address, notes = :notes, is_active = :active
                 WHERE id = :id',
                $bindings
            );
            AuditService::log('vendor.update', 'vendor', $id, 'Memperbarui master vendor supplier: ' . $data['name']);
            return $id;
        }

        $db->execute(
            'INSERT INTO vendors (code, name, contact_person, phone, email, address, notes, is_active)
             VALUES (:code, :name, :cp, :phone, :email, :address, :notes, :active)',
            $bindings
        );
        $newId = $db->lastInsertId();
        AuditService::log('vendor.create', 'vendor', $newId, 'Menambahkan vendor supplier: ' . $data['name']);
        return $newId;
    }

    public static function deleteVendor(int $id): void
    {
        AuditService::softDelete('vendors', $id, 'Menghapus vendor supplier ID #' . $id);
    }
}
