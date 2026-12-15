<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Helpers\Money;
use App\Helpers\Validator;
use InvalidArgumentException;
use RuntimeException;

class ShippingService
{
    public static function supportsPublicFeedback(): bool
    {
        $db = Database::getInstance();
        return $db->fetchColumn("SHOW COLUMNS FROM shippings LIKE 'feedback_token'") !== false
            && $db->fetchColumn("SHOW TABLES LIKE 'shipping_feedback'") !== false;
    }

    public static function supportsFeedbackImages(): bool
    {
        return Database::getInstance()->fetchColumn("SHOW TABLES LIKE 'shipping_feedback_images'") !== false;
    }

    public static function create(array $data): int
    {
        $v = Validator::make($data)->validate([
            'order_id'                => ['required', 'numeric'],
            'courier_name'            => ['required', 'max:190'],
        ]);
        if ($v->fails()) {
            throw new InvalidArgumentException($v->firstError() ?? 'Validasi pengiriman gagal.');
        }

        $courierName = trim((string) ($data['courier_name'] ?? ''));
        if ($courierName === '' || mb_strlen($courierName) > 190) {
            throw new InvalidArgumentException('Nama pengirim atau ekspedisi wajib diisi (maksimal 190 karakter).');
        }

        $db = Database::getInstance();
        return $db->transaction(function (Database $db) use ($data, $courierName): int {
            $orderId = (int) $data['order_id'];
            $order = $db->lockForUpdate('orders', $orderId);
            if ($order === null) {
                throw new RuntimeException('Pesanan tidak ditemukan.');
            }
            if (!in_array($order['status'], ['Barang Ready', 'Pick Up', 'Siap Kirim'], true)) {
                throw new RuntimeException('Catatan pengiriman hanya dapat dibuat setelah barang berstatus Ready.');
            }
            $isWoodenBooth = ($order['fulfillment_type'] ?? '') === 'Booth Kayu';
            if (!$isWoodenBooth && $order['vendor_id'] === null && $order['container_id'] === null) {
                throw new RuntimeException('Purchasing perlu memilih vendor sebelum pengiriman dibuat.');
            }
            if (!$isWoodenBooth && $order['container_id'] === null && $order['container_size_id'] === null && trim((string) ($order['custom_size'] ?? '')) === '') {
                throw new RuntimeException('Ukuran kontainer perlu diisi sebelum pengiriman dibuat.');
            }
            if ($order['container_id'] !== null) {
                $container = $db->lockForUpdate('containers', (int) $order['container_id']);
                if ($container === null || $container['status'] !== StockService::STATUS_RESERVED) {
                    throw new RuntimeException('Kontainer harus berstatus Reserved sebelum catatan pengiriman dibuat.');
                }
            }
            $lead = $db->fetch('SELECT name, address, domisili FROM leads WHERE id = :id', ['id' => $order['lead_id']]);
            $orderDetails = $db->fetch('SELECT google_maps_url, estimated_shipping_cost FROM package_order_details WHERE order_id = :id', ['id' => $orderId]);
            $recipientName = trim((string) ($data['recipient_name'] ?? '')) ?: trim((string) ($lead['name'] ?? ''));
            $destinationAddress = trim((string) ($data['destination_address'] ?? '')) ?: trim((string) ($lead['address'] ?? ''));
            if ($recipientName === '' || $destinationAddress === '') {
                throw new InvalidArgumentException('Nama penerima dan alamat tujuan belum tersedia pada data order.');
            }
            $mapsInput = trim((string) ($data['google_maps_url'] ?? '')) ?: (string) ($orderDetails['google_maps_url'] ?? '');
            $mapsUrl = self::validatedGoogleMapsUrl($mapsInput);
            if ($mapsUrl === null && !$isWoodenBooth) {
                throw new InvalidArgumentException('Link Google Maps wajib tersedia sebelum surat jalan dibuat.');
            }
            $estimatedInput = trim((string) ($data['estimated_shipping_cost'] ?? ''));
            $estCost = $estimatedInput !== ''
                ? self::validatedCost($estimatedInput, 'Estimasi ongkir')
                : (float) ($orderDetails['estimated_shipping_cost'] ?? -1);
            if (!is_finite($estCost) || $estCost < 0) {
                throw new InvalidArgumentException('Estimasi ongkir belum diisi pada order.');
            }
            if ((int) $db->fetchColumn('SELECT COUNT(*) FROM shippings WHERE order_id = :id AND deleted_at IS NULL', ['id' => $orderId]) > 0) {
                throw new RuntimeException('Pesanan ini sudah memiliki faktur pengiriman aktif.');
            }

            $invoiceNo = 'INV-' . date('Ymd') . '-' . str_pad((string) $orderId, 4, '0', STR_PAD_LEFT);
            $actCost = Money::parse($data['actual_shipping_cost'] ?? null, 'Ongkir aktual', true);

            $hasFeedback = self::supportsPublicFeedback();
            $feedbackToken = $hasFeedback ? bin2hex(random_bytes(32)) : null;
            $columns = 'order_id, invoice_number, recipient_name, destination_address, domisili, courier_name, google_maps_url, estimated_shipping_cost, actual_shipping_cost, status, created_by';
            $values = ':oid, :inv, :rname, :addr, :domisili, :courier, :maps, :est, :act, :st, :uid';
            $params = [
                    'oid'   => $orderId,
                    'inv'   => $invoiceNo,
                    'rname' => $recipientName,
                    'addr'  => $destinationAddress,
                    'domisili' => trim((string) ($lead['domisili'] ?? '')) ?: null,
                    'courier' => $courierName,
                    'maps'  => $mapsUrl,
                    'est'   => $estCost,
                    'act'   => $actCost,
                    'st'    => 'Prepared',
                    'uid'   => Auth::id(),
                ];
            if ($hasFeedback) {
                $columns .= ', feedback_token';
                $values .= ', :feedback_token';
                $params['feedback_token'] = $feedbackToken;
            }
            $db->execute("INSERT INTO shippings ({$columns}) VALUES ({$values})", $params);
            $shipId = $db->lastInsertId();

            AuditService::log('shipping.create', 'shipping', $shipId, "Faktur pengiriman {$invoiceNo} dibuat");
            OrderService::recordOperationLog($orderId, 'shipping_created', 'Catatan pengiriman dibuat: ' . $invoiceNo);
            return $shipId;
        });
    }

    public static function getOrCreateFeedbackToken(int $shippingId): ?string
    {
        if (!self::supportsPublicFeedback()) {
            return null;
        }
        $db = Database::getInstance();
        return $db->transaction(function (Database $db) use ($shippingId): ?string {
            $shipping = $db->lockForUpdate('shippings', $shippingId);
            if ($shipping === null || $shipping['deleted_at'] !== null) {
                return null;
            }
            $token = (string) ($shipping['feedback_token'] ?? '');
            if (preg_match('/\A[a-f0-9]{64}\z/', $token) === 1) {
                return $token;
            }
            $token = bin2hex(random_bytes(32));
            $db->execute('UPDATE shippings SET feedback_token = :token WHERE id = :id', ['token' => $token, 'id' => $shippingId]);
            return $token;
        });
    }

    public static function getPublicFeedback(string $token): ?array
    {
        if (!self::supportsPublicFeedback() || preg_match('/\A[a-f0-9]{64}\z/', $token) !== 1) {
            return null;
        }
        return Database::getInstance()->fetch(
            'SELECT s.id, s.invoice_number, s.recipient_name, s.status, sf.condition_status, sf.reporter_name, sf.complaint, sf.submitted_at
             FROM shippings s
             LEFT JOIN shipping_feedback sf ON sf.shipping_id = s.id
             WHERE s.feedback_token = :token AND s.deleted_at IS NULL LIMIT 1',
            ['token' => $token]
        );
    }

    public static function submitPublicFeedback(string $token, string $condition, string $reporterName, string $complaint, array $upload = []): void
    {
        if (!self::supportsPublicFeedback() || preg_match('/\A[a-f0-9]{64}\z/', $token) !== 1) {
            throw new RuntimeException('Tautan feedback tidak valid atau sudah tidak tersedia.');
        }
        if (!in_array($condition, ['received', 'damaged'], true)) {
            throw new InvalidArgumentException('Pilih kondisi barang yang diterima.');
        }
        $reporterName = trim($reporterName);
        $complaint = trim($complaint);
        if (mb_strlen($reporterName) > 190 || mb_strlen($complaint) > 5000) {
            throw new InvalidArgumentException('Nama maksimal 190 karakter dan keluhan maksimal 5.000 karakter.');
        }
        if ($condition === 'damaged' && mb_strlen($complaint) < 5) {
            throw new InvalidArgumentException('Jelaskan kerusakan minimal 5 karakter.');
        }
        $uploadedNames = is_array($upload['name'] ?? null) ? array_filter($upload['name'], static fn ($name): bool => (string) $name !== '') : [];
        if ($condition === 'received' && $uploadedNames !== []) {
            throw new InvalidArgumentException('Lampiran foto hanya digunakan untuk laporan kerusakan.');
        }

        $currentFeedback = self::getPublicFeedback($token);
        if ($currentFeedback === null) {
            throw new RuntimeException('Tautan feedback tidak valid atau sudah tidak tersedia.');
        }
        if ($currentFeedback['status'] !== 'Delivered') {
            throw new RuntimeException('Form feedback tersedia setelah status pengiriman ditandai Diterima.');
        }
        if ($currentFeedback['condition_status'] !== null) {
            throw new RuntimeException('Feedback untuk pengiriman ini sudah diterima.');
        }

        $images = $condition === 'damaged' ? self::storeUploadedFeedbackImages($upload) : [];
        $db = Database::getInstance();
        try {
            $db->transaction(function (Database $db) use ($token, $condition, $reporterName, $complaint, $images): void {
                $shipping = $db->fetch(
                    'SELECT id, status FROM shippings WHERE feedback_token = :token AND deleted_at IS NULL LIMIT 1 FOR UPDATE',
                    ['token' => $token]
                );
                if ($shipping === null || $shipping['status'] !== 'Delivered') {
                    throw new RuntimeException('Tautan feedback tidak valid atau form belum aktif.');
                }
                if ($db->fetchColumn('SELECT COUNT(*) FROM shipping_feedback WHERE shipping_id = :id', ['id' => $shipping['id']]) > 0) {
                    throw new RuntimeException('Feedback untuk pengiriman ini sudah diterima.');
                }
                $db->execute(
                    'INSERT INTO shipping_feedback (shipping_id, condition_status, reporter_name, complaint)
                     VALUES (:shipping_id, :condition, :reporter, :complaint)',
                    [
                        'shipping_id' => $shipping['id'],
                        'condition' => $condition,
                        'reporter' => $reporterName !== '' ? $reporterName : null,
                        'complaint' => $condition === 'damaged' ? $complaint : null,
                    ]
                );
                $feedbackId = $db->lastInsertId();
                foreach ($images as $image) {
                    $db->execute(
                        'INSERT INTO shipping_feedback_images (feedback_id, storage_name, mime_type, file_size)
                         VALUES (:feedback_id, :storage_name, :mime_type, :file_size)',
                        ['feedback_id' => $feedbackId, 'storage_name' => $image['name'], 'mime_type' => $image['mime'], 'file_size' => $image['size']]
                    );
                }
            });
        } catch (\Throwable $e) {
            self::removeStoredFeedbackImages($images);
            throw $e;
        }
    }

    private static function storeUploadedFeedbackImages(array $upload): array
    {
        if (empty($upload['name'])) {
            return [];
        }
        if (!self::supportsFeedbackImages()) {
            throw new RuntimeException('Unggah foto belum aktif. Administrator perlu menjalankan migrasi 017_shipping_feedback_images.sql.');
        }
        if (!is_array($upload['name']) || !is_array($upload['tmp_name'] ?? null) || !is_array($upload['error'] ?? null) || !is_array($upload['size'] ?? null)) {
            throw new InvalidArgumentException('Data unggahan foto tidak valid.');
        }

        $valid = [];
        $totalSize = 0;
        $mimeExtensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        foreach ($upload['name'] as $index => $_originalName) {
            $error = (int) ($upload['error'][$index] ?? UPLOAD_ERR_NO_FILE);
            if ($error === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if ($error !== UPLOAD_ERR_OK) {
                throw new InvalidArgumentException('Salah satu foto gagal diunggah. Ukuran maksimal 2 MB per foto.');
            }
            $size = (int) ($upload['size'][$index] ?? 0);
            $tmpName = (string) ($upload['tmp_name'][$index] ?? '');
            if ($size < 1 || $size > 2 * 1024 * 1024 || !is_uploaded_file($tmpName)) {
                throw new InvalidArgumentException('Setiap foto harus berukuran maksimal 2 MB.');
            }
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmpName);
            $imageInfo = @getimagesize($tmpName);
            if (!isset($mimeExtensions[$mime]) || $imageInfo === false || ($imageInfo['mime'] ?? '') !== $mime) {
                throw new InvalidArgumentException('Format foto harus JPG, PNG, atau WebP yang valid.');
            }
            if ($imageInfo[0] > 6000 || $imageInfo[1] > 6000 || ($imageInfo[0] * $imageInfo[1]) > 20000000) {
                throw new InvalidArgumentException('Dimensi foto maksimal 6.000 piksel per sisi dan 20 megapiksel.');
            }
            $valid[] = ['tmp' => $tmpName, 'size' => $size, 'mime' => $mime, 'ext' => $mimeExtensions[$mime]];
            $totalSize += $size;
        }
        if (count($valid) > 3) {
            throw new InvalidArgumentException('Maksimal tiga foto untuk satu laporan.');
        }
        if ($totalSize > 6 * 1024 * 1024) {
            throw new InvalidArgumentException('Total ukuran foto maksimal 6 MB.');
        }

        $directory = BASE_PATH . '/storage/private/shipping-feedback';
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Folder penyimpanan foto feedback tidak dapat dibuat.');
        }
        @chmod($directory, 0700);

        $stored = [];
        foreach ($valid as $file) {
            $name = bin2hex(random_bytes(24)) . '.' . $file['ext'];
            if (!move_uploaded_file($file['tmp'], $directory . '/' . $name)) {
                self::removeStoredFeedbackImages($stored);
                throw new RuntimeException('Foto gagal disimpan. Silakan coba lagi.');
            }
            $stored[] = ['name' => $name, 'mime' => $file['mime'], 'size' => $file['size']];
        }
        return $stored;
    }

    private static function removeStoredFeedbackImages(array $images): void
    {
        $directory = BASE_PATH . '/storage/private/shipping-feedback/';
        foreach ($images as $image) {
            $name = (string) ($image['name'] ?? '');
            if (preg_match('/\A[a-f0-9]{48}\.(jpg|png|webp)\z/', $name) === 1) {
                @unlink($directory . $name);
            }
        }
    }

    public static function getAdminFeedback(): array
    {
        if (!self::supportsPublicFeedback()) {
            return [];
        }
        $db = Database::getInstance();
        $rows = $db->fetchAll(
            'SELECT sf.id, sf.shipping_id, sf.condition_status, sf.reporter_name, sf.complaint, sf.submitted_at,
                    s.invoice_number, s.recipient_name, o.order_number
             FROM shipping_feedback sf
             INNER JOIN shippings s ON s.id = sf.shipping_id
             INNER JOIN orders o ON o.id = s.order_id
             WHERE s.deleted_at IS NULL
             ORDER BY sf.submitted_at DESC, sf.id DESC
             LIMIT 100'
        );
        if ($rows === [] || !self::supportsFeedbackImages()) {
            foreach ($rows as &$row) {
                $row['images'] = [];
            }
            unset($row);
            return $rows;
        }

        $ids = array_map(static fn (array $row): int => (int) $row['id'], $rows);
        $placeholders = [];
        $params = [];
        foreach ($ids as $index => $id) {
            $key = 'id' . $index;
            $placeholders[] = ':' . $key;
            $params[$key] = $id;
        }
        $images = $db->fetchAll(
            'SELECT id, feedback_id, mime_type, file_size FROM shipping_feedback_images WHERE feedback_id IN (' . implode(',', $placeholders) . ') ORDER BY id',
            $params
        );
        $imagesByFeedback = [];
        foreach ($images as $image) {
            $imagesByFeedback[(int) $image['feedback_id']][] = $image;
        }
        foreach ($rows as &$row) {
            $row['images'] = $imagesByFeedback[(int) $row['id']] ?? [];
        }
        unset($row);
        return $rows;
    }

    public static function getFeedbackImage(int $imageId): ?array
    {
        if ($imageId < 1 || !self::supportsFeedbackImages()) {
            return null;
        }
        return Database::getInstance()->fetch(
            'SELECT storage_name, mime_type, file_size FROM shipping_feedback_images WHERE id = :id LIMIT 1',
            ['id' => $imageId]
        );
    }

    public static function updateActualCost(int $shippingId, mixed $actualCost): void
    {
        $actualCost = Money::parse($actualCost, 'Ongkir aktual') ?? 0.0;
        $db = Database::getInstance();
        $db->transaction(function (Database $db) use ($shippingId, $actualCost): void {
            if ($db->lockForUpdate('shippings', $shippingId) === null) {
                throw new RuntimeException('Data pengiriman tidak ditemukan.');
            }
            $db->execute(
                'UPDATE shippings SET actual_shipping_cost = :act, updated_by = :uid WHERE id = :id',
                ['act' => $actualCost, 'uid' => Auth::id(), 'id' => $shippingId]
            );
        });
        AuditService::log('shipping.cost_update', 'shipping', $shippingId, 'Memperbarui ongkir aktual menjadi Rp ' . number_format($actualCost, 0, ',', '.'));
    }

    public static function updateStatus(int $shippingId, string $status): void
    {
        $allowedStatuses = ['Pending', 'Prepared', 'Shipped', 'Delivered', 'Cancelled'];
        if (!in_array($status, $allowedStatuses, true)) {
            throw new InvalidArgumentException('Status pengiriman tidak dikenal.');
        }

        $db = Database::getInstance();
        $db->transaction(function (Database $db) use ($shippingId, $status): void {
            $shipping = $db->lockForUpdate('shippings', $shippingId);
            if ($shipping === null) {
                throw new RuntimeException('Data pengiriman tidak ditemukan.');
            }
            if ($shipping['status'] === $status) {
                return;
            }
            $transitions = [
                'Pending' => ['Prepared', 'Cancelled'],
                'Prepared' => ['Shipped', 'Cancelled'],
                'Shipped' => ['Delivered'],
                'Delivered' => [],
                'Cancelled' => [],
            ];
            if ($shipping['status'] !== $status && !in_array($status, $transitions[$shipping['status']] ?? [], true)) {
                throw new InvalidArgumentException('Perubahan status pengiriman tidak diizinkan dari status saat ini.');
            }

            $fields = ['status = :st', 'updated_by = :uid'];
            $bindings = ['st' => $status, 'uid' => Auth::id(), 'id' => $shippingId];

            if ($status === 'Shipped') {
                $fields[] = 'shipped_at = NOW()';
                $order = $db->lockForUpdate('orders', (int) $shipping['order_id']);
                if ($order === null) {
                    throw new RuntimeException('Pesanan terkait tidak ditemukan.');
                }
                if ($order['container_id'] !== null) {
                    $containerId = (int) $order['container_id'];
                    $container = $db->lockForUpdate('containers', $containerId);
                    if ($container === null || $container['status'] !== StockService::STATUS_RESERVED) {
                        throw new RuntimeException('Kontainer pesanan tidak berada dalam status Reserved.');
                    }
                    $db->execute('UPDATE containers SET status = :status WHERE id = :id', ['status' => StockService::STATUS_SHIPPED, 'id' => $containerId]);
                    StockService::recordMovement($containerId, StockService::STATUS_RESERVED, StockService::STATUS_SHIPPED, $container['location'], $container['location'], 'shipping', $shippingId, 'Kontainer diberangkatkan bersama pesanan.');
                }
                OrderService::updateStatus((int) $shipping['order_id'], 'Dalam Perjalanan', 'Pesanan telah diberangkatkan: ' . $shipping['invoice_number'], true);
            } elseif ($status === 'Delivered') {
                $fields[] = 'delivered_at = NOW()';
                OrderService::updateStatus((int) $shipping['order_id'], 'Sampai', 'Pesanan telah diterima oleh tujuan', true);
            } elseif ($status === 'Cancelled') {
                OrderService::updateStatus((int) $shipping['order_id'], 'Cancelled', 'Faktur pengiriman dibatalkan', true);
            }

            $sql = 'UPDATE shippings SET ' . implode(', ', $fields) . ' WHERE id = :id';
            $db->execute($sql, $bindings);

            AuditService::log('shipping.status', 'shipping', $shippingId, "Status pengiriman diubah menjadi {$status}");
        });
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

    private static function validatedCost(mixed $value, string $label): float
    {
        return Money::parse($value, $label) ?? 0.0;
    }
}
