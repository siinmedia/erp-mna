<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Helpers\Money;
use InvalidArgumentException;
use RuntimeException;

class MaterialOrderService
{
    private const STATUSES = ['Draft', 'Diajukan', 'Disetujui', 'Dipesan', 'Diterima', 'Dibatalkan'];

    public static function create(array $data): int
    {
        $supplierName = trim((string) ($data['supplier_name'] ?? ''));
        if ($supplierName === '' || mb_strlen($supplierName) > 190) {
            throw new InvalidArgumentException('Nama supplier wajib diisi dan maksimal 190 karakter.');
        }

        $expectedDelivery = self::validateDate((string) ($data['expected_delivery'] ?? ''), 'Tanggal perkiraan diterima');
        $estimatedShippingCost = self::validateMoney($data['estimated_shipping_cost'] ?? '0', 'Estimasi ongkir', false);
        $actualShippingCost = self::validateMoney($data['actual_shipping_cost'] ?? '', 'Biaya kirim aktual', true);
        $items = self::validatedItems($data['items'] ?? []);

        $db = Database::getInstance();
        return $db->transaction(function (Database $db) use ($supplierName, $expectedDelivery, $estimatedShippingCost, $actualShippingCost, $items, $data): int {
            $period = date('Ym');
            $sequenceKey = 'material-order-' . $period;
            $db->execute(
                'INSERT INTO document_sequences (sequence_key, sequence_value) VALUES (:key, 1)
                 ON DUPLICATE KEY UPDATE sequence_value = sequence_value + 1',
                ['key' => $sequenceKey]
            );
            $sequence = (int) $db->fetchColumn(
                'SELECT sequence_value FROM document_sequences WHERE sequence_key = :key FOR UPDATE',
                ['key' => $sequenceKey]
            );
            $orderNumber = 'MAT-' . $period . '-' . str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);

            $db->execute(
                'INSERT INTO raw_material_orders
                    (order_number, supplier_name, status, expected_delivery, estimated_shipping_cost, actual_shipping_cost, notes, created_by)
                 VALUES (:number, :supplier, :status, :delivery, :estimate, :actual, :notes, :user_id)',
                [
                    'number'   => $orderNumber,
                    'supplier' => $supplierName,
                    'status'   => 'Draft',
                    'delivery' => $expectedDelivery,
                    'estimate' => $estimatedShippingCost,
                    'actual'   => $actualShippingCost,
                    'notes'    => trim((string) ($data['notes'] ?? '')) ?: null,
                    'user_id'  => Auth::id(),
                ]
            );
            $orderId = $db->lastInsertId();

            foreach ($items as $item) {
                $db->execute(
                    'INSERT INTO raw_material_order_items (order_id, material_name, unit, quantity, unit_price, notes)
                     VALUES (:order_id, :material, :unit, :quantity, :price, :notes)',
                    [
                        'order_id' => $orderId,
                        'material' => $item['material_name'],
                        'unit'     => $item['unit'],
                        'quantity' => $item['quantity'],
                        'price'    => $item['unit_price'],
                        'notes'    => $item['notes'] ?: null,
                    ]
                );
            }

            AuditService::log('material_order.create', 'raw_material_order', $orderId, 'Membuat pemesanan bahan baku ' . $orderNumber);
            SseService::publish('raw_material_order_updated', 'materials.view', 'Pemesanan Bahan Baku', "Pemesanan {$orderNumber} dibuat.");
            return $orderId;
        });
    }

    public static function getAll(string $search = '', string $status = ''): array
    {
        $where = ['o.deleted_at IS NULL'];
        $params = [];

        if ($search !== '') {
            $where[] = '(o.order_number LIKE :number OR o.supplier_name LIKE :supplier OR EXISTS (
                SELECT 1 FROM raw_material_order_items si WHERE si.order_id = o.id AND si.material_name LIKE :material
            ))';
            $like = '%' . $search . '%';
            $params += ['number' => $like, 'supplier' => $like, 'material' => $like];
        }
        if ($status !== '') {
            $where[] = 'o.status = :status';
            $params['status'] = $status;
        }

        $whereSql = implode(' AND ', $where);
        return Database::getInstance()->fetchAll(
            "SELECT o.*,
                    (SELECT COUNT(*) FROM raw_material_order_items i WHERE i.order_id = o.id) AS item_count,
                    (SELECT GROUP_CONCAT(CONCAT(i.material_name, ' (', i.quantity, ' ', i.unit, ')') ORDER BY i.id SEPARATOR ', ')
                     FROM raw_material_order_items i WHERE i.order_id = o.id) AS items_summary,
                    (SELECT COALESCE(SUM(i.quantity * i.unit_price), 0)
                     FROM raw_material_order_items i WHERE i.order_id = o.id) AS items_total
             FROM raw_material_orders o
             WHERE {$whereSql}
             ORDER BY o.id DESC",
            $params
        );
    }

    public static function find(int $id): ?array
    {
        $db = Database::getInstance();
        $order = $db->fetch(
            'SELECT * FROM raw_material_orders WHERE id = :id AND deleted_at IS NULL LIMIT 1',
            ['id' => $id]
        );
        if ($order === null) {
            return null;
        }

        $order['items'] = $db->fetchAll(
            'SELECT material_name, unit, quantity, unit_price, notes
             FROM raw_material_order_items WHERE order_id = :id ORDER BY id ASC',
            ['id' => $id]
        );
        return $order;
    }

    public static function update(int $id, array $data): void
    {
        $current = self::find($id);
        if ($current === null) {
            throw new RuntimeException('Pemesanan bahan baku tidak ditemukan.');
        }

        $status = (string) ($data['status'] ?? '');
        if (!in_array($status, self::STATUSES, true)) {
            throw new InvalidArgumentException('Status pemesanan tidak valid.');
        }

        $actualShippingCost = self::validateMoney($data['actual_shipping_cost'] ?? '', 'Biaya kirim aktual', true);
        $expectedDelivery = self::validateDate((string) ($data['expected_delivery'] ?? ''), 'Tanggal perkiraan diterima');
        $notes = trim((string) ($data['notes'] ?? '')) ?: null;

        Database::getInstance()->execute(
            'UPDATE raw_material_orders
             SET status = :status, expected_delivery = :delivery, actual_shipping_cost = :actual,
                 notes = :notes, updated_by = :user_id
             WHERE id = :id AND deleted_at IS NULL',
            [
                'status'   => $status,
                'delivery' => $expectedDelivery,
                'actual'   => $actualShippingCost,
                'notes'    => $notes,
                'user_id'  => Auth::id(),
                'id'       => $id,
            ]
        );

        AuditService::log('material_order.update', 'raw_material_order', $id, 'Memperbarui pemesanan bahan baku ' . $current['order_number']);
        SseService::publish('raw_material_order_updated', 'materials.view', 'Pemesanan Bahan Baku', "Pemesanan {$current['order_number']} diperbarui.");
    }

    public static function statuses(): array
    {
        return self::STATUSES;
    }

    private static function validatedItems(mixed $rows): array
    {
        if (!is_array($rows)) {
            throw new InvalidArgumentException('Tambahkan minimal satu bahan baku.');
        }

        $items = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $name = trim((string) ($row['material_name'] ?? ''));
            if ($name === '') {
                continue;
            }
            if (mb_strlen($name) > 190) {
                throw new InvalidArgumentException('Nama bahan baku maksimal 190 karakter.');
            }
            if (count($items) >= 50) {
                throw new InvalidArgumentException('Maksimal 50 jenis bahan baku per pemesanan.');
            }

            $unit = trim((string) ($row['unit'] ?? ''));
            $quantity = $row['quantity'] ?? '';
            $unitPrice = $row['unit_price'] ?? '0';
            if ($unit === '' || mb_strlen($unit) > 50) {
                throw new InvalidArgumentException('Satuan bahan baku wajib diisi dan maksimal 50 karakter.');
            }
            if (!is_numeric($quantity) || (float) $quantity <= 0) {
                throw new InvalidArgumentException('Jumlah bahan baku harus lebih dari 0.');
            }
            $unitPrice = Money::parse($unitPrice, 'Harga satuan') ?? 0.0;

            $items[] = [
                'material_name' => $name,
                'unit'          => $unit,
                'quantity'      => (float) $quantity,
                'unit_price'    => $unitPrice,
                'notes'         => trim((string) ($row['notes'] ?? '')),
            ];
        }

        if ($items === []) {
            throw new InvalidArgumentException('Tambahkan minimal satu bahan baku.');
        }
        return $items;
    }

    private static function validateMoney(mixed $value, string $label, bool $nullable): ?float
    {
        return Money::parse($value, $label, $nullable);
    }

    private static function validateDate(string $value, string $label): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException($label . ' tidak valid.');
        }
        return $value;
    }
}
