<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Helpers\Validator;
use InvalidArgumentException;
use PDOException;
use RuntimeException;

class PurchaseOrderService
{
    private const STATUSES = ['Draft', 'Disetujui', 'Dikirim ke Vendor', 'Dikonfirmasi', 'Dalam Produksi', 'Siap Diserahkan', 'Diterima', 'Dibatalkan'];

    public static function generatePoNumber(): string
    {
        $prefix = 'PO-' . date('Ym') . '-';
        $db = Database::getInstance();
        $sequenceKey = 'po-' . date('Ym');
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
            $last = $db->fetchColumn('SELECT po_number FROM purchase_orders WHERE po_number LIKE :pfx ORDER BY id DESC LIMIT 1', ['pfx' => $prefix . '%']);
            $nextSeq = $last ? (int) substr((string) $last, strlen($prefix)) + 1 : 1;
        }

        return $prefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
    }

    public static function create(array $data): int
    {
        $v = Validator::make($data)->validate([
            'vendor_id'       => ['required', 'numeric'],
            'package_id'      => ['required', 'numeric'],
            'quantity'        => ['required', 'numeric', 'min:1'],
        ]);
        if ($v->fails()) {
            throw new InvalidArgumentException($v->firstError() ?? 'Validasi PO gagal.');
        }

        $rawSizeId = trim((string) ($data['container_size_id'] ?? ''));
        $sizeId = $rawSizeId !== '' ? filter_var($rawSizeId, FILTER_VALIDATE_INT) : null;
        $customSize = trim((string) ($data['custom_size'] ?? '')) ?: null;
        if ($sizeId === false || ($sizeId !== null && $sizeId < 1)) {
            throw new InvalidArgumentException('Ukuran standar yang dipilih tidak valid.');
        }
        if ($customSize !== null && mb_strlen($customSize) > 150) {
            throw new InvalidArgumentException('Ukuran manual maksimal 150 karakter.');
        }

        $db = Database::getInstance();
        return $db->transaction(function (Database $db) use ($data, $sizeId, $customSize): int {
            $poNum = self::generatePoNumber();
            $package = $db->fetch(
                'SELECT p.id, p.brand_id, p.package_type_id, p.container_size_id, p.custom_size, pt.name AS category_name
                 FROM packages p
                 INNER JOIN brands b ON b.id = p.brand_id AND b.deleted_at IS NULL AND b.is_active = 1
                 INNER JOIN package_types pt ON pt.id = p.package_type_id AND pt.is_active = 1
                 WHERE p.id = :id AND p.deleted_at IS NULL AND p.is_active = 1 LIMIT 1',
                ['id' => (int) $data['package_id']]
            );
            if ($package === null) {
                throw new InvalidArgumentException('Paket katalog tidak tersedia. Pilih paket aktif.');
            }
            $vendorId = filter_var($data['vendor_id'], FILTER_VALIDATE_INT);
            if ($vendorId === false || $vendorId < 1 || $db->fetchColumn(
                'SELECT COUNT(*) FROM vendors WHERE id = :id AND deleted_at IS NULL AND is_active = 1',
                ['id' => $vendorId]
            ) < 1) {
                throw new InvalidArgumentException('Vendor supplier tidak tersedia.');
            }
            if ($package['category_name'] === 'Kontainer' && $sizeId === null && $customSize === null) {
                $sizeId = $package['container_size_id'] !== null ? (int) $package['container_size_id'] : null;
                $customSize = trim((string) ($package['custom_size'] ?? '')) ?: null;
            }
            if ($package['category_name'] !== 'Kontainer') {
                $sizeId = null;
                $customSize = null;
            } elseif ($customSize !== null) {
                $sizeId = null;
            }
            if ($package['category_name'] === 'Kontainer' && $sizeId === null && $customSize === null) {
                throw new InvalidArgumentException('Paket ini belum memiliki ukuran. Pilih ukuran standar atau isi ukuran manual.');
            }
            if ($sizeId !== null && $db->fetchColumn(
                'SELECT COUNT(*) FROM container_sizes WHERE id = :id AND deleted_at IS NULL AND is_active = 1',
                ['id' => $sizeId]
            ) < 1) {
                throw new InvalidArgumentException('Ukuran standar sudah tidak aktif.');
            }
            $status = 'Disetujui';

            $db->execute(
                'INSERT INTO purchase_orders (po_number, vendor_id, brand_id, package_type_id, package_id, container_size_id, custom_size, quantity, status, notes, created_by)
                 VALUES (:num, :vid, :bid, :ptid, :pid, :sid, :csize, :qty, :st, :notes, :uid)',
                [
                    'num'   => $poNum,
                    'vid'   => $vendorId,
                    'bid'   => (int) $package['brand_id'],
                    'ptid'  => (int) $package['package_type_id'],
                    'pid'   => (int) $package['id'],
                    'sid'   => $sizeId,
                    'csize' => $customSize,
                    'qty'   => (int) $data['quantity'],
                    'st'    => $status,
                    'notes' => !empty($data['notes']) ? trim((string) $data['notes']) : null,
                    'uid'   => Auth::id(),
                ]
            );
            $poId = $db->lastInsertId();

            self::recordTimeline($poId, null, $status, 'Disetujui otomatis saat PO dibuat oleh Purchasing.');
            SseService::publish('po_updated', 'po.view', 'Purchase Order Baru', "PO {$poNum} berhasil dibuat.");

            return $poId;
        });
    }

    public static function updateStatus(int $poId, string $newStatus, ?string $notes = null): void
    {
        if (!in_array($newStatus, self::STATUSES, true)) {
            throw new InvalidArgumentException('Status Purchase Order tidak dikenal.');
        }
        if ($newStatus === 'Diterima' && !StockService::supportsUnitInventory()) {
            throw new RuntimeException('Penerimaan PO belum siap mencatat brand dan vendor ke stok. Minta administrator menerapkan migrasi database 009_inventory_unit_vendor.sql.');
        }

        $db = Database::getInstance();
        $db->transaction(function (Database $db) use ($poId, $newStatus, $notes): void {
            $po = $db->lockForUpdate('purchase_orders', $poId);
            if ($po === null) {
                throw new RuntimeException('Purchase Order tidak ditemukan.');
            }

            $oldStatus = $po['status'];
            if ($oldStatus === $newStatus) {
                return;
            }
            $transitions = [
                'Draft' => ['Disetujui', 'Dikirim ke Vendor', 'Dibatalkan'],
                'Disetujui' => ['Dikirim ke Vendor', 'Dibatalkan'],
                'Dikirim ke Vendor' => ['Dikonfirmasi', 'Dibatalkan'],
                'Dikonfirmasi' => ['Dalam Produksi', 'Dibatalkan'],
                'Dalam Produksi' => ['Siap Diserahkan', 'Dibatalkan'],
                'Siap Diserahkan' => ['Diterima', 'Dibatalkan'],
                'Diterima' => [],
                'Dibatalkan' => [],
            ];
            if (!in_array($newStatus, $transitions[$oldStatus] ?? [], true)) {
                throw new InvalidArgumentException('Perubahan status PO tidak diizinkan dari status saat ini.');
            }

            if ($newStatus === 'Diterima') {
                $receivedCount = (int) $db->fetchColumn('SELECT COUNT(*) FROM containers WHERE po_id = :id', ['id' => $poId]);
                if ($receivedCount > 0) {
                    throw new RuntimeException('Kontainer untuk PO ini sudah pernah dibuat dari penerimaan sebelumnya.');
                }
            }

            $db->execute('UPDATE purchase_orders SET status = :st, updated_by = :uid WHERE id = :id', [
                'st'  => $newStatus,
                'uid' => Auth::id(),
                'id'  => $poId,
            ]);

            self::recordTimeline($poId, $oldStatus, $newStatus, $notes);

            // Jika status menjadi "Diterima", buat unit kontainer otomatis ke stok
            if ($newStatus === 'Diterima' && $oldStatus !== 'Diterima') {
                $unitDetails = $db->fetch(
                    'SELECT po.vendor_id, pt.name AS category_name, p.variant_name
                     FROM purchase_orders po
                     INNER JOIN package_types pt ON pt.id = po.package_type_id
                     LEFT JOIN packages p ON p.id = po.package_id
                     WHERE po.id = :id LIMIT 1',
                    ['id' => $poId]
                );
                if ($unitDetails === null) {
                    throw new RuntimeException('Rincian unit PO tidak ditemukan.');
                }
                $qty = (int) $po['quantity'];
                for ($i = 1; $i <= $qty; $i++) {
                    $code = 'UNIT-' . date('Ym') . '-' . sprintf('%04d-%02d', $poId, $i);
                    $modelName = trim((string) ($unitDetails['variant_name'] ?? '')) ?: (string) $unitDetails['category_name'];
                    $db->execute(
                        'INSERT INTO containers (container_code, container_type, unit_category, unit_model, brand_id, vendor_id, container_size_id, custom_size, location, production_date, status, po_id, created_by)
                         VALUES (:code, :type, :category, :model, :brand_id, :vendor_id, :sid, :csize, :loc, CURDATE(), :st, :poid, :uid)',
                        [
                            'code'  => $code,
                            'type'  => $modelName,
                            'category' => $unitDetails['category_name'],
                            'model' => $modelName,
                            'brand_id' => $po['brand_id'],
                            'vendor_id' => $unitDetails['vendor_id'],
                            'sid'   => $po['container_size_id'],
                            'csize' => $po['custom_size'],
                            'loc'   => 'Gudang Pusat',
                            'st'    => StockService::STATUS_AVAILABLE,
                            'poid'  => $poId,
                            'uid'   => Auth::id(),
                        ]
                    );
                    $cId = $db->lastInsertId();
                    StockService::recordMovement($cId, null, StockService::STATUS_AVAILABLE, null, 'Gudang Pusat', 'po', $poId, 'Diterima dari PO ' . $po['po_number']);
                }
            }

            SseService::publish('po_updated', 'po.view', 'Status PO Diperbarui', "PO {$po['po_number']} berubah menjadi {$newStatus}.");
        });
    }

    public static function recordTimeline(int $poId, ?string $from, string $to, ?string $notes = null): void
    {
        Database::getInstance()->execute(
            'INSERT INTO po_status_histories (po_id, from_status, to_status, notes, actor_id)
             VALUES (:poid, :f, :t, :notes, :uid)',
            [
                'poid'  => $poId,
                'f'     => $from,
                't'     => $to,
                'notes' => $notes,
                'uid'   => Auth::id() ?: 1,
            ]
        );
    }
}
