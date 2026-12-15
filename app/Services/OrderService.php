<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Helpers\Money;
use App\Services\MasterService;
use App\Helpers\Validator;
use DateTimeImmutable;
use InvalidArgumentException;
use PDOException;
use RuntimeException;

class OrderService
{
    private const STATUSES = ['Draft', 'Diproses', 'Request', 'Menunggu Dikirim', 'Barang Ready', 'Pick Up', 'Dalam Perjalanan', 'Sampai', 'Complete', 'Cancelled'];

    public static function isLeaderOnlyPackage(string $packageName): bool
    {
        return in_array(mb_strtolower(trim($packageName)), ['paket hemat', 'paket superhemat'], true);
    }

    public static function recordOperationLog(int $orderId, string $action, ?string $note): void
    {
        $db = Database::getInstance();
        if (!$db->fetchColumn("SHOW TABLES LIKE 'order_operation_logs'")) {
            return;
        }
        $db->execute(
            'INSERT INTO order_operation_logs (order_id, action, note, actor_id) VALUES (:order_id, :action, :note, :actor_id)',
            ['order_id' => $orderId, 'action' => $action, 'note' => $note, 'actor_id' => Auth::id() ?: null]
        );
    }

    private static function validatedDate(mixed $value, string $label, bool $required = false): ?string
    {
        $date = trim((string) ($value ?? ''));
        if ($date === '') {
            if ($required) throw new InvalidArgumentException($label . ' wajib diisi.');
            return null;
        }
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            throw new InvalidArgumentException($label . ' tidak valid.');
        }
        return $date;
    }

    private static function validatedDimension(mixed $value, string $label): ?float
    {
        $dimension = trim((string) ($value ?? ''));
        if ($dimension === '') return null;
        if (!is_numeric($dimension) || (float) $dimension <= 0 || (float) $dimension > 50) {
            throw new InvalidArgumentException($label . ' harus angka lebih dari 0 dan maksimal 50 meter.');
        }
        return round((float) $dimension, 2);
    }

    public static function allowedManualTransitions(string $status, string $fulfillmentType = 'Kontainer', string $packageName = '', bool $packageMaterialsReady = false): array
    {
        $transitions = [
            'Draft' => ['Diproses', 'Request', 'Cancelled'],
            'Diproses' => ['Request', 'Menunggu Dikirim', 'Barang Ready', 'Cancelled'],
            'Request' => ['Menunggu Dikirim', 'Barang Ready', 'Cancelled'],
            'Menunggu Dikirim' => ['Barang Ready', 'Pick Up', 'Cancelled'],
            'Barang Ready' => ['Pick Up', 'Dalam Perjalanan', 'Cancelled'],
            'Pick Up' => ['Dalam Perjalanan', 'Sampai', 'Cancelled'],
            'Dalam Perjalanan' => ['Sampai', 'Cancelled'],
            'Sampai' => ['Complete'],
            'Complete' => [],
            'Menunggu Kontainer' => ['Diproses', 'Request', 'Barang Ready', 'Cancelled'],
            'Siap Kirim' => ['Barang Ready', 'Pick Up', 'Dalam Perjalanan', 'Cancelled'],
            'Shipped' => ['Sampai', 'Complete'],
            'Completed' => [],
            'Cancelled' => [],
        ];
        if (
            $status === 'Pick Up'
            && ($fulfillmentType === 'Booth Kayu' || ($packageMaterialsReady && !self::isLeaderOnlyPackage($packageName)))
        ) {
            $transitions['Pick Up'][] = 'Complete';
        }
        if ($status === 'Barang Ready' && self::isLeaderOnlyPackage($packageName)) {
            $transitions['Barang Ready'][] = 'Complete';
        }
        return array_values(array_diff($transitions[$status] ?? [], ['Shipped', 'Completed']));
    }

    public static function generateOrderNumber(): string
    {
        $prefix = 'ORD-' . date('Ym') . '-';
        $db = Database::getInstance();
        $sequenceKey = 'order-' . date('Ym');
        try {
            $db->execute(
                'INSERT INTO document_sequences (sequence_key, sequence_value) VALUES (:key, 1)
                 ON DUPLICATE KEY UPDATE sequence_value = sequence_value + 1',
                ['key' => $sequenceKey]
            );
            $nextSeq = (int) $db->fetchColumn('SELECT sequence_value FROM document_sequences WHERE sequence_key = :key FOR UPDATE', ['key' => $sequenceKey]);
        } catch (PDOException $error) {
            if (($error->errorInfo[1] ?? null) !== 1146) {
                throw $error;
            }
            $last = $db->fetchColumn('SELECT order_number FROM orders WHERE order_number LIKE :pfx ORDER BY id DESC LIMIT 1', ['pfx' => $prefix . '%']);
            $nextSeq = $last ? (int) substr((string) $last, strlen($prefix)) + 1 : 1;
        }

        return $prefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
    }

    public static function createFromLead(array $data): int
    {
        $v = Validator::make($data)->validate([
            'lead_id' => ['required', 'numeric'],
        ]);
        if ($v->fails()) {
            throw new InvalidArgumentException($v->firstError() ?? 'Data Lead tidak valid.');
        }

        $hasEstimatedCost = array_key_exists('estimated_shipping_cost', $data);
        $estimatedCost = self::validatedOptionalCost($data['estimated_shipping_cost'] ?? null, 'Estimasi ongkir');
        $fulfillmentType = trim((string) ($data['fulfillment_type'] ?? 'Kontainer')) ?: 'Kontainer';
        if (!in_array($fulfillmentType, ['Kontainer', 'Booth Kayu'], true)) {
            throw new InvalidArgumentException('Jenis booth harus Booth Kontainer atau Booth Kayu.');
        }
        $googleMapsUrl = self::validatedGoogleMapsUrl($data['google_maps_url'] ?? null);
        $mapsRequired = mb_strtolower($fulfillmentType) !== 'booth kayu';
        if (!$hasEstimatedCost || $estimatedCost === null || ($mapsRequired && $googleMapsUrl === null)) {
            throw new InvalidArgumentException($mapsRequired
                ? 'Link Google Maps dan estimasi ongkir wajib diisi saat order dibuat.'
                : 'Estimasi ongkir wajib diisi saat order dibuat.');
        }
        $customizationType = trim((string) ($data['customization_type'] ?? 'standard')) ?: 'standard';
        if (!in_array($customizationType, ['standard', 'custom'], true)) {
            throw new InvalidArgumentException('Jenis desain harus Standard atau Custom.');
        }
        $driveUrl = trim((string) ($data['custom_design_drive_url'] ?? '')) ?: null;
        if ($driveUrl !== null) {
            $host = strtolower((string) parse_url($driveUrl, PHP_URL_HOST));
            if (!filter_var($driveUrl, FILTER_VALIDATE_URL) || !in_array($host, ['drive.google.com', 'docs.google.com'], true)) {
                throw new InvalidArgumentException('Link desain harus berupa tautan Google Drive yang valid.');
            }
        }
        if ($customizationType === 'custom' && $driveUrl === null) {
            throw new InvalidArgumentException('Link Google Drive wajib diisi untuk desain Custom.');
        }
        $isContainer = $fulfillmentType === 'Kontainer';
        $containerHeight = $isContainer ? self::validatedDimension($data['container_height_m'] ?? null, 'Tinggi kontainer') : null;
        $containerLength = $isContainer ? self::validatedDimension($data['container_length_m'] ?? null, 'Panjang kontainer') : null;
        $containerWidth = $isContainer ? self::validatedDimension($data['container_width_m'] ?? null, 'Lebar kontainer') : null;
        $packageSource = trim((string) ($data['package_source'] ?? '')) ?: null;
        if ($packageSource === 'Ekspedisi') $packageSource = 'Mobil Towing';
        if ($isContainer && !in_array($packageSource, ['Jepara', 'Mobil Towing'], true)) {
            throw new InvalidArgumentException('Pilih sumber paket Jepara atau Mobil Towing.');
        }
        if (!$isContainer) $packageSource = null;
        $packageDate = $isContainer && $packageSource === 'Jepara'
            ? self::validatedDate($data['package_date'] ?? null, 'Tanggal paket', true)
            : null;
        $deliveryDate = $isContainer ? self::validatedDate($data['delivery_date'] ?? null, 'Tanggal pengiriman', true) : null;
        $towingArrivalTime = $isContainer && $packageSource === 'Mobil Towing'
            ? (trim((string) ($data['towing_arrival_time'] ?? '')) ?: null)
            : null;
        $brandId = !empty($data['brand_id']) ? filter_var($data['brand_id'], FILTER_VALIDATE_INT) : null;
        $packageName = trim((string) ($data['package_name_override'] ?? ''));
        if ($brandId === false || ($brandId !== null && $brandId < 1)) {
            throw new InvalidArgumentException('Brand yang dipilih tidak valid.');
        }
        if (MasterService::supportsBrandPackageTypes() && ($brandId === null || $packageName === '')) {
            throw new InvalidArgumentException('Pilih brand dan jenis paket sebelum membuat order.');
        }

        $db = Database::getInstance();
        return $db->transaction(function (Database $db) use ($data, $hasEstimatedCost, $estimatedCost, $googleMapsUrl, $brandId, $packageName, $fulfillmentType, $customizationType, $driveUrl, $packageSource, $packageDate, $deliveryDate, $towingArrivalTime, $containerHeight, $containerLength, $containerWidth): int {
            $leadId = (int) $data['lead_id'];
            $lead = $db->lockForUpdate('leads', $leadId);
            if ($lead === null) {
                throw new RuntimeException('Data Lead tidak ditemukan.');
            }
            if ($db->fetchColumn('SELECT COUNT(*) FROM orders WHERE lead_id = :id AND deleted_at IS NULL', ['id' => $leadId]) > 0) {
                throw new RuntimeException('Lead ini sudah memiliki pesanan aktif.');
            }

            $brand = null;
            if ($brandId !== null) {
                $brand = $db->fetch('SELECT id, name FROM brands WHERE id = :id AND deleted_at IS NULL AND is_active = 1', ['id' => $brandId]);
                if ($brand === null) {
                    throw new InvalidArgumentException('Brand yang dipilih tidak tersedia.');
                }
                if ($packageName !== '' && MasterService::supportsBrandPackageTypes() && $db->fetchColumn(
                    'SELECT COUNT(*) FROM brand_package_types WHERE brand_id = :brand_id AND package_name = :package_name AND is_active = 1',
                    ['brand_id' => $brandId, 'package_name' => $packageName]
                ) < 1) {
                    throw new InvalidArgumentException('Jenis paket tidak tersedia untuk brand yang dipilih.');
                }
            }

            $orderStatus = 'Diproses';

            $orderNumber = self::generateOrderNumber();
            $userId = Auth::id();

            $db->execute(
                'INSERT INTO orders (order_number, lead_id, fulfillment_type, customization_type, custom_design_file, custom_design_storage_path, custom_design_drive_url, custom_menu, custom_booth, custom_color, custom_color_detail, container_height_m, container_length_m, container_width_m, design_version_date, package_source, package_date, delivery_date, towing_arrival_time, logistics_note, brand_id, status, notes, created_by)
                 VALUES (:num, :lid, :fulfillment_type, :customization_type, :custom_design_file, :design_path, :custom_design_drive_url, :custom_menu, :custom_booth, :custom_color, :custom_color_detail, :container_height_m, :container_length_m, :container_width_m, :design_version_date, :package_source, :package_date, :delivery_date, :towing_arrival_time, :logistics_note, :brand_id, :st, :notes, :uid)',
                [
                    'num'   => $orderNumber,
                    'lid'   => $leadId,
                    'fulfillment_type' => $fulfillmentType,
                    'customization_type' => $customizationType,
                    'custom_design_file' => null,
                    'design_path' => null,
                    'custom_design_drive_url' => $driveUrl,
                    'custom_menu' => trim((string) ($data['custom_menu'] ?? '')) ?: null,
                    'custom_booth' => trim((string) ($data['custom_booth'] ?? '')) ?: null,
                    'custom_color' => trim((string) ($data['custom_color'] ?? '')) ?: null,
                    'custom_color_detail' => trim((string) ($data['custom_color_detail'] ?? '')) ?: null,
                    'container_height_m' => $containerHeight,
                    'container_length_m' => $containerLength,
                    'container_width_m' => $containerWidth,
                    'design_version_date' => trim((string) ($data['design_version_date'] ?? '')) ?: null,
                    'package_source' => $packageSource,
                    'package_date' => $packageDate,
                    'delivery_date' => $deliveryDate,
                    'towing_arrival_time' => $towingArrivalTime,
                    'logistics_note' => trim((string) ($data['logistics_note'] ?? '')) ?: null,
                    'brand_id' => $brandId,
                    'st'    => $orderStatus,
                    'notes' => !empty($data['notes']) ? trim((string) $data['notes']) : null,
                    'uid'   => $userId,
                ]
            );
            $orderId = $db->lastInsertId();

            if ($hasEstimatedCost || $googleMapsUrl !== null) {
                $db->execute(
                    'INSERT INTO package_order_details (order_id, product_name_override, package_name_override, google_maps_url, estimated_shipping_cost)
                     VALUES (:order_id, :product_name, :package_name, :maps_url, :estimated_cost)
                     ON DUPLICATE KEY UPDATE product_name_override = VALUES(product_name_override), package_name_override = VALUES(package_name_override),
                       google_maps_url = VALUES(google_maps_url), estimated_shipping_cost = VALUES(estimated_shipping_cost)',
                    [
                        'order_id' => $orderId,
                        'product_name' => $brand['name'] ?? null,
                        'package_name' => $packageName !== '' ? $packageName : null,
                        'maps_url' => $googleMapsUrl,
                        'estimated_cost' => $estimatedCost,
                    ]
                );
            }

            // Catat history status pesanan
            self::recordStatusHistory($orderId, null, $orderStatus, 'Pesanan dibuat dari Lead #' . $lead['external_lead_id'] . '. DM mengisi data unit; Purchasing memeriksa spesifikasi dan vendor.');

            SseService::publish('order_updated', 'orders.view', 'Pesanan Baru', "Pesanan {$orderNumber} berhasil dibuat.");
            return $orderId;
        });
    }

    public static function updateDetails(int $orderId, array $data): void
    {
        if ($orderId < 1) {
            throw new InvalidArgumentException('ID pesanan tidak valid.');
        }

        $productName = trim((string) ($data['product_name_override'] ?? ''));
        $packageName = trim((string) ($data['package_name_override'] ?? ''));
        $hasBrand = array_key_exists('brand_id', $data);
        $brandId = !empty($data['brand_id']) ? filter_var($data['brand_id'], FILTER_VALIDATE_INT) : null;
        if ($hasBrand && $brandId === false) {
            throw new InvalidArgumentException('Brand yang dipilih tidak valid.');
        }
        if (strlen($productName) > 190 || strlen($packageName) > 190) {
            throw new InvalidArgumentException('Nama produk dan paket maksimal 190 karakter.');
        }

        $containerSelectionProvided = array_key_exists('container_id', $data);
        $hasContainerSelection = $containerSelectionProvided;
        $containerId = $hasContainerSelection && !empty($data['container_id']) ? (int) $data['container_id'] : null;
        $containerSizeId = !empty($data['container_size_id']) ? (int) $data['container_size_id'] : null;
        $customSize = trim((string) ($data['custom_size'] ?? '')) ?: null;
        if ($customSize !== null && mb_strlen($customSize) > 150) {
            throw new InvalidArgumentException('Ukuran maksimal 150 karakter.');
        }
        $containerHeight = self::validatedDimension($data['container_height_m'] ?? null, 'Tinggi kontainer');
        $containerLength = self::validatedDimension($data['container_length_m'] ?? null, 'Panjang kontainer');
        $containerWidth = self::validatedDimension($data['container_width_m'] ?? null, 'Lebar kontainer');
        $notes = trim((string) ($data['notes'] ?? '')) ?: null;
        $fulfillmentType = trim((string) ($data['fulfillment_type'] ?? '')) ?: null;
        $customizationType = trim((string) ($data['customization_type'] ?? '')) ?: null;
        $customDesignDriveUrl = trim((string) ($data['custom_design_drive_url'] ?? '')) ?: null;
        $customMenu = trim((string) ($data['custom_menu'] ?? '')) ?: null;
        $customBooth = trim((string) ($data['custom_booth'] ?? '')) ?: null;
        $customColor = trim((string) ($data['custom_color'] ?? '')) ?: null;
        $customColorDetail = trim((string) ($data['custom_color_detail'] ?? '')) ?: null;
        $designVersionDate = trim((string) ($data['design_version_date'] ?? '')) ?: null;
        $packageSource = trim((string) ($data['package_source'] ?? '')) ?: null;
        if ($packageSource === 'Ekspedisi') $packageSource = 'Mobil Towing';
        if ($packageSource !== null && !in_array($packageSource, ['Jepara', 'Mobil Towing'], true)) {
            throw new InvalidArgumentException('Sumber paket harus Jepara atau Mobil Towing.');
        }
        $packageDate = self::validatedDate($data['package_date'] ?? null, 'Tanggal paket', $packageSource === 'Jepara');
        $deliveryDate = self::validatedDate(
            $data['delivery_date'] ?? null,
            'Tanggal pengiriman',
            array_key_exists('delivery_date', $data) && ($fulfillmentType ?? '') !== 'Booth Kayu'
        );
        $towingArrivalTime = trim((string) ($data['towing_arrival_time'] ?? '')) ?: null;
        $containerCondition = trim((string) ($data['container_condition'] ?? '')) ?: null;
        if ($containerCondition !== null && !in_array($containerCondition, ['Layak', 'Perlu Perbaikan'], true)) {
            throw new InvalidArgumentException('Kondisi kontainer harus Layak atau Perlu Perbaikan.');
        }
        $vendorPickupLocation = trim((string) ($data['vendor_pickup_location'] ?? '')) ?: null;
        $vendorNotes = trim((string) ($data['vendor_notes'] ?? '')) ?: null;
        $logisticsNote = trim((string) ($data['logistics_note'] ?? '')) ?: null;
        $finishedDate = trim((string) ($data['finished_date'] ?? '')) ?: null;
        $complaint = trim((string) ($data['complaint'] ?? '')) ?: null;
        $complaintSolution = trim((string) ($data['complaint_solution'] ?? '')) ?: null;
        $complaintResolvedDate = trim((string) ($data['complaint_resolved_date'] ?? '')) ?: null;
        $goodsChangeType = trim((string) ($data['goods_change_type'] ?? '')) ?: null;
        $goodsChangeNote = trim((string) ($data['goods_change_note'] ?? '')) ?: null;
        $logisticsHandlerId = !empty($data['logistics_handler_id']) ? filter_var($data['logistics_handler_id'], FILTER_VALIDATE_INT) : null;
        if ($logisticsHandlerId === false || ($logisticsHandlerId !== null && $logisticsHandlerId < 1)) {
            throw new InvalidArgumentException('PIC logistik tidak valid.');
        }
        $packageMaterialStatus = trim((string) ($data['package_material_status'] ?? '')) ?: null;
        if ($packageMaterialStatus !== null && !in_array($packageMaterialStatus, ['Belum Disiapkan', 'Sedang Disiapkan', 'Siap'], true)) {
            throw new InvalidArgumentException('Status bahan baku paket tidak valid.');
        }
        $packageMaterialHandlerId = !empty($data['package_material_handler_id']) ? filter_var($data['package_material_handler_id'], FILTER_VALIDATE_INT) : null;
        if ($packageMaterialHandlerId === false || ($packageMaterialHandlerId !== null && $packageMaterialHandlerId < 1)) {
            throw new InvalidArgumentException('Petugas bahan baku tidak valid.');
        }
        $packageMaterialNote = trim((string) ($data['package_material_note'] ?? '')) ?: null;
        if ($customDesignDriveUrl !== null) {
            $driveHost = strtolower((string) parse_url($customDesignDriveUrl, PHP_URL_HOST));
            if (!filter_var($customDesignDriveUrl, FILTER_VALIDATE_URL) || !in_array($driveHost, ['drive.google.com', 'docs.google.com'], true)) {
                throw new InvalidArgumentException('Link desain harus berupa tautan Google Drive yang valid.');
            }
        }
        if (($customizationType ?? '') === 'custom' && $customDesignDriveUrl === null) {
            throw new InvalidArgumentException('Link Google Drive wajib diisi untuk desain Custom.');
        }
        $hasVendor = array_key_exists('vendor_id', $data);
        $vendorId = !empty($data['vendor_id']) ? filter_var($data['vendor_id'], FILTER_VALIDATE_INT) : null;
        if (!empty($data['vendor_id']) && ($vendorId === false || $vendorId < 1)) {
            throw new InvalidArgumentException('Vendor yang dipilih tidak valid.');
        }
        $hasMapsUrl = array_key_exists('google_maps_url', $data);
        $designWasSubmitted = array_key_exists('customization_type', $data) || array_key_exists('custom_design_drive_url', $data);
        $googleMapsUrl = $hasMapsUrl ? self::validatedGoogleMapsUrl($data['google_maps_url']) : null;
        $hasEstimatedCost = array_key_exists('estimated_shipping_cost', $data);
        $hasActualCost = array_key_exists('actual_shipping_cost', $data);
        $estimatedCost = self::validatedOptionalCost($data['estimated_shipping_cost'] ?? null, 'Estimasi ongkir');
        $actualCost = self::validatedOptionalCost($data['actual_shipping_cost'] ?? null, 'Ongkir aktual');

        $db = Database::getInstance();
        $db->transaction(function (Database $db) use (
            $orderId,
            $productName,
            $packageName,
            $hasBrand,
            $brandId,
            $containerId,
            $hasContainerSelection,
            $containerSelectionProvided,
            $containerSizeId,
            $customSize,
            $containerHeight,
            $containerLength,
            $containerWidth,
            $notes,
            $hasVendor,
            $vendorId,
            $hasMapsUrl,
            $designWasSubmitted,
            $googleMapsUrl,
            $hasEstimatedCost,
            $hasActualCost,
            $estimatedCost,
            $actualCost,
            $data,
            $fulfillmentType,
            $customizationType,
            $customDesignDriveUrl,
            $customMenu,
            $customBooth,
            $customColor,
            $customColorDetail,
            $containerCondition,
            $designVersionDate,
            $packageSource,
            $packageDate,
            $deliveryDate,
            $towingArrivalTime,
            $vendorPickupLocation,
            $vendorNotes,
            $logisticsNote,
            $finishedDate,
            $complaint,
            $complaintSolution,
            $complaintResolvedDate,
            $goodsChangeType,
            $goodsChangeNote,
            $logisticsHandlerId,
            $packageMaterialStatus,
            $packageMaterialHandlerId,
            $packageMaterialNote
        ): void {
            $order = $db->lockForUpdate('orders', $orderId);
            if ($order === null || $order['deleted_at'] !== null) {
                throw new RuntimeException('Pesanan tidak ditemukan.');
            }
            if (!array_key_exists('customization_type', $data)) $customizationType = (string) ($order['customization_type'] ?? 'standard');
            if (!array_key_exists('custom_design_drive_url', $data)) $customDesignDriveUrl = trim((string) ($order['custom_design_drive_url'] ?? '')) ?: null;
            if (!array_key_exists('custom_menu', $data)) $customMenu = $order['custom_menu'] ?? null;
            if (!array_key_exists('custom_booth', $data)) $customBooth = $order['custom_booth'] ?? null;
            if (!array_key_exists('custom_color', $data)) $customColor = $order['custom_color'] ?? null;
            if (!array_key_exists('custom_color_detail', $data)) $customColorDetail = $order['custom_color_detail'] ?? null;
            if (!array_key_exists('container_condition', $data)) $containerCondition = $order['container_condition'] ?? null;
            if (!array_key_exists('design_version_date', $data)) $designVersionDate = $order['design_version_date'] ?? null;
            if (!array_key_exists('package_source', $data)) $packageSource = $order['package_source'] ?? null;
            if (!array_key_exists('package_date', $data)) $packageDate = $order['package_date'] ?? null;
            if (!array_key_exists('delivery_date', $data)) $deliveryDate = $order['delivery_date'] ?? null;
            if (!array_key_exists('towing_arrival_time', $data)) $towingArrivalTime = $order['towing_arrival_time'] ?? null;
            if (!array_key_exists('vendor_pickup_location', $data)) $vendorPickupLocation = $order['vendor_pickup_location'] ?? null;
            if (!array_key_exists('vendor_notes', $data)) $vendorNotes = $order['vendor_notes'] ?? null;
            if (!array_key_exists('logistics_note', $data)) $logisticsNote = $order['logistics_note'] ?? null;
            if (!array_key_exists('notes', $data)) $notes = $order['notes'] ?? null;
            if (!array_key_exists('finished_date', $data)) $finishedDate = $order['finished_date'] ?? null;
            if (!array_key_exists('complaint', $data)) $complaint = $order['complaint'] ?? null;
            if (!array_key_exists('complaint_solution', $data)) $complaintSolution = $order['complaint_solution'] ?? null;
            if (!array_key_exists('complaint_resolved_date', $data)) $complaintResolvedDate = $order['complaint_resolved_date'] ?? null;
            if (!array_key_exists('goods_change_type', $data)) $goodsChangeType = $order['goods_change_type'] ?? null;
            if (!array_key_exists('goods_change_note', $data)) $goodsChangeNote = $order['goods_change_note'] ?? null;
            if (!array_key_exists('logistics_handler_id', $data)) $logisticsHandlerId = $order['logistics_handler_id'] ?? null;
            if (!array_key_exists('package_material_status', $data)) $packageMaterialStatus = $order['package_material_status'] ?? 'Belum Disiapkan';
            if (!array_key_exists('package_material_handler_id', $data)) $packageMaterialHandlerId = $order['package_material_handler_id'] ?? null;
            if (!array_key_exists('package_material_note', $data)) $packageMaterialNote = $order['package_material_note'] ?? null;
            if (($order['status'] ?? '') === 'Complete' && $packageMaterialStatus !== 'Siap') {
                throw new InvalidArgumentException('Progres bahan baku tidak dapat dikembalikan sebelum order yang sudah selesai.');
            }
            if (!$hasContainerSelection) {
                $containerId = $order['container_id'] !== null ? (int) $order['container_id'] : null;
            }
            if (!array_key_exists('container_size_id', $data)) {
                $containerSizeId = $order['container_size_id'] !== null ? (int) $order['container_size_id'] : null;
            }
            if (!array_key_exists('custom_size', $data)) {
                $customSize = trim((string) ($order['custom_size'] ?? '')) ?: null;
            }
            if (!array_key_exists('container_height_m', $data)) $containerHeight = $order['container_height_m'] !== null ? (float) $order['container_height_m'] : null;
            if (!array_key_exists('container_length_m', $data)) $containerLength = $order['container_length_m'] !== null ? (float) $order['container_length_m'] : null;
            if (!array_key_exists('container_width_m', $data)) $containerWidth = $order['container_width_m'] !== null ? (float) $order['container_width_m'] : null;
            $nextFulfillmentType = $fulfillmentType ?? (string) ($order['fulfillment_type'] ?? 'Kontainer');
            if ($packageSource === 'Ekspedisi') $packageSource = 'Mobil Towing';
            if (array_key_exists('package_source', $data) && $packageSource !== 'Mobil Towing') {
                $towingArrivalTime = null;
            }
            if (!in_array($nextFulfillmentType, ['Kontainer', 'Booth Kayu'], true)) {
                throw new InvalidArgumentException('Jenis booth harus Booth Kontainer atau Booth Kayu.');
            }
            if ($nextFulfillmentType === 'Booth Kayu') {
                $packageSource = null;
                $packageDate = null;
                $deliveryDate = null;
                $towingArrivalTime = null;
                $hasContainerSelection = $hasContainerSelection || $order['container_id'] !== null;
                $containerId = null;
                $containerSizeId = null;
                $containerCondition = null;
                $containerHeight = $containerLength = $containerWidth = null;
            } elseif ($packageSource === 'Mobil Towing') {
                $packageDate = null;
            } elseif ($containerSizeId !== null) {
                $customSize = null;
            } elseif ($customSize !== null) {
                $containerSizeId = null;
            }

            $nextDesignType = $customizationType ?? (string) ($order['customization_type'] ?? 'standard');
            if (!in_array($nextDesignType, ['standard', 'custom'], true)) {
                throw new InvalidArgumentException('Jenis desain harus Standar atau Custom.');
            }
            if ($nextDesignType === 'custom' && $designWasSubmitted && $customDesignDriveUrl === null) {
                throw new InvalidArgumentException('Link Google Drive wajib diisi untuk desain Custom.');
            }
            if ($logisticsHandlerId !== null && $db->fetchColumn(
                'SELECT COUNT(*) FROM logistics_handlers WHERE id = :id AND is_active = 1',
                ['id' => $logisticsHandlerId]
            ) < 1) {
                throw new InvalidArgumentException('PIC logistik tidak tersedia.');
            }

            if ($hasBrand && $brandId !== null && $db->fetchColumn(
                'SELECT COUNT(*) FROM brands WHERE id = :id AND deleted_at IS NULL AND (is_active = 1 OR id = :current_id)',
                ['id' => $brandId, 'current_id' => (int) ($order['brand_id'] ?? 0)]
            ) < 1) {
                throw new InvalidArgumentException('Brand yang dipilih tidak tersedia.');
            }

            $currentDetails = $db->fetch('SELECT * FROM package_order_details WHERE order_id = :id FOR UPDATE', ['id' => $orderId]);
        $currentPackageName = trim((string) ($currentDetails['package_name_override'] ?? ''));
            if ($currentPackageName === '') {
                $currentPackage = $db->fetch(
                    'SELECT l.package_name, p.variant_name FROM orders o
                     LEFT JOIN leads l ON l.id = o.lead_id
                     LEFT JOIN packages p ON p.id = o.package_id
                     WHERE o.id = :id LIMIT 1',
                    ['id' => $orderId]
                );
                $currentPackageName = trim((string) ($currentPackage['package_name'] ?? $currentPackage['variant_name'] ?? ''));
            }
            if (!array_key_exists('product_name_override', $data)) {
                $productName = trim((string) ($currentDetails['product_name_override'] ?? ''));
            }
            if (!array_key_exists('package_name_override', $data)) {
                $packageName = $currentPackageName;
            }
            if ($hasBrand && $packageName !== '' && MasterService::supportsBrandPackageTypes()) {
                $brandChanged = (int) ($order['brand_id'] ?? 0) !== (int) ($brandId ?? 0);
                $isLinkedPackage = $brandId !== null && $db->fetchColumn(
                    'SELECT COUNT(*) FROM brand_package_types
                     WHERE brand_id = :brand_id AND package_name = :package_name AND is_active = 1',
                    ['brand_id' => $brandId, 'package_name' => $packageName]
                ) > 0;
                if (!$isLinkedPackage && ($brandChanged || $packageName !== $currentPackageName)) {
                    throw new InvalidArgumentException('Jenis paket harus terdaftar pada brand yang dipilih.');
                }
            }

            if ($hasVendor && $vendorId !== null && $db->fetchColumn(
                'SELECT COUNT(*) FROM vendors WHERE id = :id AND deleted_at IS NULL AND is_active = 1',
                ['id' => $vendorId]
            ) < 1) {
                throw new InvalidArgumentException('Vendor yang dipilih tidak tersedia.');
            }

            $oldContainerId = $order['container_id'] !== null ? (int) $order['container_id'] : null;
            if ($containerSelectionProvided && $containerId !== $oldContainerId) {
                throw new InvalidArgumentException('Unit stok tidak dipilih dari detail order. Purchasing mengisi vendor dan ukuran; stok unit dikelola terpisah.');
            }
            $containerChanged = $hasContainerSelection && $containerId !== $oldContainerId;
            if ($containerSizeId !== null && $db->fetchColumn(
                'SELECT COUNT(*) FROM container_sizes WHERE id = :id AND deleted_at IS NULL AND is_active = 1',
                ['id' => $containerSizeId]
            ) < 1) {
                throw new InvalidArgumentException('Ukuran kontainer tidak tersedia.');
            }
            $sizeChanged = $containerSizeId !== ($order['container_size_id'] !== null ? (int) $order['container_size_id'] : null)
                || $customSize !== ($order['custom_size'] ?: null);
            if (($containerChanged || $sizeChanged) && in_array($order['status'], ['Shipped', 'Completed', 'Cancelled'], true)) {
                throw new InvalidArgumentException('Kontainer atau ukuran tidak dapat diubah setelah pesanan dikirim, selesai, atau dibatalkan.');
            }
            if ($containerChanged && (int) $db->fetchColumn(
                'SELECT COUNT(*) FROM shippings WHERE order_id = :id AND deleted_at IS NULL',
                ['id' => $orderId]
            ) > 0) {
                throw new InvalidArgumentException('Kontainer tidak dapat diganti setelah surat jalan dibuat.');
            }

            $resolvedVendorId = $hasVendor
                ? $vendorId
                : ($order['vendor_id'] !== null ? (int) $order['vendor_id'] : null);

            if ($containerChanged && $oldContainerId !== null) {
                $oldContainer = $db->lockForUpdate('containers', $oldContainerId);
                if ($oldContainer !== null && $oldContainer['status'] === StockService::STATUS_RESERVED) {
                    $db->execute('UPDATE containers SET status = :status, updated_by = :user_id WHERE id = :id', [
                        'status' => StockService::STATUS_AVAILABLE,
                        'user_id' => Auth::id(),
                        'id' => $oldContainerId,
                    ]);
                    StockService::recordMovement(
                        $oldContainerId,
                        StockService::STATUS_RESERVED,
                        StockService::STATUS_AVAILABLE,
                        $oldContainer['location'],
                        $oldContainer['location'],
                        'order',
                        $orderId,
                        'Kontainer dilepas melalui perubahan detail pesanan'
                    );
                }
            }

            $nextStatus = (string) $order['status'];
            if ($containerChanged && $containerId === null && $nextStatus === 'Menunggu Kontainer') {
                $nextStatus = 'Diproses';
            }

            $resolvedBrandId = $hasBrand ? $brandId : ($order['brand_id'] !== null ? (int) $order['brand_id'] : null);
            $db->execute(
                'UPDATE orders SET fulfillment_type = COALESCE(:fulfillment_type, fulfillment_type), customization_type = :customization_type, custom_design_drive_url = :custom_design_drive_url, custom_menu = :custom_menu, custom_booth = :custom_booth, custom_color = :custom_color, custom_color_detail = :custom_color_detail, container_condition = :container_condition, container_height_m = :container_height_m, container_length_m = :container_length_m, container_width_m = :container_width_m, design_version_date = :design_version_date, package_source = :package_source, package_date = :package_date, delivery_date = :delivery_date, towing_arrival_time = :towing_arrival_time, vendor_pickup_location = :vendor_pickup_location, vendor_notes = :vendor_notes, logistics_note = :logistics_note, finished_date = :finished_date, complaint = :complaint, complaint_solution = :complaint_solution, complaint_resolved_date = :complaint_resolved_date, goods_change_type = :goods_change_type, goods_change_note = :goods_change_note, logistics_handler_id = :logistics_handler_id, package_material_status = :package_material_status, package_material_handler_id = :package_material_handler_id, package_material_note = :package_material_note, brand_id = :brand_id, vendor_id = :vendor_id, container_id = :container_id, container_size_id = :size_id, custom_size = :custom_size,
                 notes = :notes, status = :status, updated_by = :user_id WHERE id = :id',
                [
                    'finished_date' => $finishedDate,
                    'complaint' => $complaint,
                    'complaint_solution' => $complaintSolution,
                    'complaint_resolved_date' => $complaintResolvedDate,
                    'goods_change_type' => $goodsChangeType,
                    'goods_change_note' => $goodsChangeNote,
                    'fulfillment_type' => $fulfillmentType,
                    'customization_type' => $customizationType,
                    'custom_design_drive_url' => $nextDesignType === 'standard' ? null : $customDesignDriveUrl,
                    'custom_menu' => $customMenu,
                    'custom_booth' => $customBooth,
                    'custom_color' => $customColor,
                    'custom_color_detail' => $customColorDetail,
                    'container_condition' => $containerCondition,
                    'container_height_m' => $containerHeight,
                    'container_length_m' => $containerLength,
                    'container_width_m' => $containerWidth,
                    'design_version_date' => $designVersionDate,
                    'package_source' => $packageSource,
                    'package_date' => $packageDate,
                    'delivery_date' => $deliveryDate,
                    'towing_arrival_time' => $towingArrivalTime,
                    'vendor_pickup_location' => $vendorPickupLocation,
                    'vendor_notes' => $vendorNotes,
                    'logistics_note' => $logisticsNote,
                    'logistics_handler_id' => $logisticsHandlerId,
                    'package_material_status' => $packageMaterialStatus ?? 'Belum Disiapkan',
                    'package_material_handler_id' => $packageMaterialHandlerId,
                    'package_material_note' => $packageMaterialNote,
                    'brand_id' => $resolvedBrandId,
                    'vendor_id' => $resolvedVendorId,
                    'container_id' => $containerId,
                    'size_id' => $containerSizeId,
                    'custom_size' => $customSize,
                    'notes' => $notes,
                    'status' => $nextStatus,
                    'user_id' => Auth::id(),
                    'id' => $orderId,
                ]
            );

            if ($nextStatus !== $order['status']) {
                self::recordStatusHistory($orderId, (string) $order['status'], $nextStatus, 'Status berubah mengikuti detail order.');
            }

            $shipping = $db->fetch('SELECT * FROM shippings WHERE order_id = :id AND deleted_at IS NULL LIMIT 1 FOR UPDATE', ['id' => $orderId]);
            $nextMapsUrl = $hasMapsUrl
                ? $googleMapsUrl
                : ($currentDetails['google_maps_url'] ?? $shipping['google_maps_url'] ?? null);
            $nextEstimatedCost = $hasEstimatedCost
                ? $estimatedCost
                : ($shipping['estimated_shipping_cost'] ?? $currentDetails['estimated_shipping_cost'] ?? null);
            $nextActualCost = $hasActualCost
                ? $actualCost
                : ($shipping['actual_shipping_cost'] ?? $currentDetails['actual_shipping_cost'] ?? null);

            $db->execute(
                'INSERT INTO package_order_details (order_id, product_name_override, package_name_override, google_maps_url, estimated_shipping_cost, actual_shipping_cost)
                 VALUES (:order_id, :product_name, :package_name, :maps_url, :estimated_cost, :actual_cost)
                 ON DUPLICATE KEY UPDATE product_name_override = VALUES(product_name_override),
                   package_name_override = VALUES(package_name_override), google_maps_url = VALUES(google_maps_url), estimated_shipping_cost = VALUES(estimated_shipping_cost),
                   actual_shipping_cost = VALUES(actual_shipping_cost)',
                [
                    'order_id' => $orderId,
                    'product_name' => $productName !== '' ? $productName : null,
                    'package_name' => $packageName !== '' ? $packageName : null,
                    'maps_url' => $nextMapsUrl,
                    'estimated_cost' => $nextEstimatedCost,
                    'actual_cost' => $nextActualCost,
                ]
            );

            if ($shipping !== null && ($hasEstimatedCost || $hasActualCost || isset($data['recipient_name']) || isset($data['destination_address']) || isset($data['google_maps_url']) || isset($data['shipped_at']))) {
                $recipientName = trim((string) ($data['recipient_name'] ?? $shipping['recipient_name']));
                $destinationAddress = trim((string) ($data['destination_address'] ?? $shipping['destination_address']));
                if ($recipientName === '' || $destinationAddress === '') {
                    throw new InvalidArgumentException('Nama penerima dan alamat tujuan wajib diisi.');
                }
                $db->execute(
                    'UPDATE shippings SET estimated_shipping_cost = :estimated_cost, actual_shipping_cost = :actual_cost,
                     recipient_name = :recipient_name, destination_address = :destination_address, google_maps_url = :maps_url, shipped_at = :shipped_at,
                     updated_by = :user_id WHERE id = :id',
                    [
                        'estimated_cost' => $nextEstimatedCost ?? $shipping['estimated_shipping_cost'],
                        'actual_cost' => $nextActualCost,
                        'recipient_name' => $recipientName,
                        'destination_address' => $destinationAddress,
                        'maps_url' => trim((string) ($data['google_maps_url'] ?? $shipping['google_maps_url'] ?? '')) ?: null,
                        'shipped_at' => isset($data['shipped_at']) && trim((string) $data['shipped_at']) !== ''
                            ? str_replace('T', ' ', trim((string) $data['shipped_at'])) . (strlen(trim((string) $data['shipped_at'])) === 16 ? ':00' : '')
                            : ($shipping['shipped_at'] ?? null),
                        'user_id' => Auth::id(),
                        'id' => $shipping['id'],
                    ]
                );
            }
        });

        $operationNote = array_key_exists('package_material_status', $data)
            ? 'Progres bahan baku paket: ' . ($packageMaterialStatus ?? 'Belum Disiapkan') . ($packageMaterialNote ? '. ' . $packageMaterialNote : '')
            : ($goodsChangeNote ?: 'Detail operasional pesanan diperbarui.');
        self::recordOperationLog($orderId, 'details_updated', $operationNote);
        AuditService::log('order.update_details', 'order', $orderId, 'Memperbarui detail operasional pesanan');
        SseService::publish('order_updated', 'orders.view', 'Detail Pesanan Diperbarui', "Detail pesanan #{$orderId} diperbarui.");
    }

    private static function validatedGoogleMapsUrl(mixed $value): ?string
    {
        $url = trim((string) ($value ?? ''));
        if ($url === '') {
            return null;
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $allowedHosts = ['maps.app.goo.gl', 'goo.gl', 'google.com', 'www.google.com', 'maps.google.com', 'maps.google.co.id', 'www.google.co.id'];
        if (strlen($url) > 2048 || filter_var($url, FILTER_VALIDATE_URL) === false || !in_array($host, $allowedHosts, true) || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new InvalidArgumentException('Masukkan tautan Google Maps HTTPS yang valid.');
        }

        return $url;
    }

    private static function validatedOptionalCost(mixed $value, string $label): ?float
    {
        return Money::parse($value, $label, true);
    }

    public static function updateStatus(int $orderId, string $newStatus, ?string $notes = null, bool $fromShipping = false): void
    {
        if (!in_array($newStatus, self::STATUSES, true)) {
            throw new InvalidArgumentException('Status pesanan tidak dikenal.');
        }

        $db = Database::getInstance();
        $db->transaction(function (Database $db) use ($orderId, $newStatus, $notes, $fromShipping): void {
            $order = $db->lockForUpdate('orders', $orderId);
            if ($order === null) {
                throw new RuntimeException('Pesanan tidak ditemukan.');
            }

            $oldStatus = $order['status'];
            if ($oldStatus === $newStatus) {
                return;
            }
            $packageName = trim((string) $db->fetchColumn(
                'SELECT COALESCE(NULLIF(pod.package_name_override, ""), NULLIF(l.package_name, ""), p.variant_name, "")
                 FROM orders o LEFT JOIN package_order_details pod ON pod.order_id = o.id
                 LEFT JOIN leads l ON l.id = o.lead_id LEFT JOIN packages p ON p.id = o.package_id
                 WHERE o.id = :id LIMIT 1',
                ['id' => $orderId]
            ));
            $transitions = [
                'Draft' => ['Diproses', 'Request', 'Cancelled'],
                'Diproses' => ['Request', 'Menunggu Dikirim', 'Barang Ready', 'Cancelled'],
                'Request' => ['Menunggu Dikirim', 'Barang Ready', 'Cancelled'],
                'Menunggu Dikirim' => ['Barang Ready', 'Pick Up', 'Cancelled'],
                'Barang Ready' => ['Pick Up', 'Dalam Perjalanan', 'Cancelled'],
                'Pick Up' => ['Dalam Perjalanan', 'Sampai', 'Cancelled'],
                'Dalam Perjalanan' => ['Sampai', 'Cancelled'],
                'Sampai' => ['Complete'],
                'Complete' => [],
                'Menunggu Kontainer' => ['Diproses', 'Request', 'Barang Ready', 'Cancelled'],
                'Siap Kirim' => ['Barang Ready', 'Pick Up', 'Dalam Perjalanan', 'Cancelled'],
                'Shipped' => ['Sampai', 'Complete'],
                'Completed' => [],
                'Cancelled' => [],
            ];
            if (self::isLeaderOnlyPackage($packageName) && $oldStatus === 'Barang Ready') {
                $transitions['Barang Ready'][] = 'Complete';
            }
            if (
                $oldStatus === 'Pick Up'
                && (
                    ($order['fulfillment_type'] ?? '') === 'Booth Kayu'
                    || (($order['package_material_status'] ?? '') === 'Siap' && !self::isLeaderOnlyPackage($packageName))
                )
            ) {
                $transitions['Pick Up'][] = 'Complete';
            }
            if (!in_array($newStatus, $transitions[$oldStatus] ?? [], true)) {
                throw new InvalidArgumentException('Perubahan status pesanan tidak diizinkan dari status saat ini.');
            }
            if ($newStatus === 'Complete' && ($order['package_material_status'] ?? 'Belum Disiapkan') !== 'Siap') {
                throw new InvalidArgumentException('Pesanan belum dapat diselesaikan. Leader Logistik harus menandai bahan baku paket sebagai Siap terlebih dahulu.');
            }
            if (in_array($newStatus, ['Shipped', 'Completed'], true) && !$fromShipping) {
                throw new InvalidArgumentException('Status Shipped dan Completed hanya diperbarui dari alur Pengiriman.');
            }
            if ($newStatus === 'Siap Kirim') {
                if ($order['container_id'] === null) {
                    throw new InvalidArgumentException('Alokasikan kontainer sebelum mengubah status menjadi Siap Kirim.');
                }
                $container = $db->lockForUpdate('containers', (int) $order['container_id']);
                if ($container === null || $container['status'] !== StockService::STATUS_RESERVED) {
                    throw new InvalidArgumentException('Kontainer pesanan harus berstatus Reserved sebelum siap dikirim.');
                }
            }

            $db->execute('UPDATE orders SET status = :st, updated_by = :uid WHERE id = :id', [
                'st'  => $newStatus,
                'uid' => Auth::id(),
                'id'  => $orderId,
            ]);

            self::recordStatusHistory($orderId, $oldStatus, $newStatus, $notes);
            self::recordOperationLog($orderId, 'status_updated', $notes ?: ($oldStatus . ' → ' . $newStatus));

            // Jika pesanan Dibatalkan, lepaskan kembali kontainer ke Available
            if ($newStatus === 'Cancelled' && $order['container_id'] !== null) {
                $container = $db->lockForUpdate('containers', (int) $order['container_id']);
                if ($container !== null && $container['status'] === StockService::STATUS_RESERVED) {
                    $db->execute('UPDATE containers SET status = :st WHERE id = :id', [
                        'st' => StockService::STATUS_AVAILABLE,
                        'id' => (int) $order['container_id'],
                    ]);
                    StockService::recordMovement(
                        (int) $order['container_id'],
                        StockService::STATUS_RESERVED,
                        StockService::STATUS_AVAILABLE,
                        null,
                        null,
                        'order',
                        $orderId,
                        "Pelepasan kontainer karena Pesanan {$order['order_number']} dibatalkan"
                    );
                }
            }

            SseService::publish('order_updated', 'orders.view', 'Update Status Pesanan', "Pesanan {$order['order_number']} berubah menjadi {$newStatus}.");
        });
    }

    public static function recordStatusHistory(int $orderId, ?string $from, string $to, ?string $notes = null): void
    {
        Database::getInstance()->execute(
            'INSERT INTO order_status_histories (order_id, from_status, to_status, notes, actor_id)
             VALUES (:oid, :f, :t, :notes, :uid)',
            [
                'oid'   => $orderId,
                'f'     => $from,
                't'     => $to,
                'notes' => $notes,
                'uid'   => Auth::id() ?: 1,
            ]
        );
    }
}
