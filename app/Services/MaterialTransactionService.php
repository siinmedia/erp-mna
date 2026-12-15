<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Logger;
use DateTimeImmutable;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class MaterialTransactionService
{
    private const PROCESS_STATUSES = [
        'Menunggu Diproses',
        'Sudah Disiapkan',
        'Sudah Dipacking',
        'Selesai',
        'Terkirim',
        'Complete',
    ];

    private const GOODS_CHECK_STATUSES = [
        'Belum Dicek',
        'Sesuai',
        'Barang Kurang',
        'Barang Diganti',
        'Kurang dan Diganti',
    ];

    public static function getPageData(bool $forceRefresh = false): array
    {
        $syncResult = null;
        if ($forceRefresh) {
            $syncResult = self::refreshSourceRecords();
            if (!$syncResult['ok']) {
                return [
                    'ok' => false,
                    'message' => $syncResult['message'],
                    'available' => self::getAvailableSourceRecords(),
                    'processed' => self::getProcessed(),
                    'fetched_at' => self::getSourceCacheTimestamp(),
                ];
            }
        }

        $processed = self::getProcessed();
        $available = self::getAvailableSourceRecords();

        return [
            'ok' => true,
            'message' => '',
            'available' => $available,
            'processed' => $processed,
            'fetched_at' => self::getSourceCacheTimestamp(),
            'sync_count' => $syncResult['count'] ?? null,
        ];
    }

    public static function getUnprocessedOverdueSummary(int $ageDays = 2): array
    {
        $ageDays = max(1, min(30, $ageDays));
        return Database::getInstance()->fetch(
            "SELECT COUNT(*) AS total, MIN(s.created_at) AS oldest_created_at
             FROM material_transaction_source_records s
             WHERE s.is_current = 1 AND LOWER(s.payment_status) = 'lunas'
               AND s.created_at < DATE_SUB(NOW(), INTERVAL {$ageDays} DAY)
               AND NOT EXISTS (
                   SELECT 1 FROM material_transactions mt
                   WHERE mt.external_transaction_id = s.external_transaction_id
               )"
        ) ?? ['total' => 0, 'oldest_created_at' => null];
    }

    private static function getAvailableSourceRecords(): array
    {
        return Database::getInstance()->fetchAll(
            "SELECT s.external_transaction_id AS transaksi_id, s.order_date AS tgl_order,
                    s.source_created_at AS created_at, s.buyer_type AS pembeli_type, s.buyer_id AS pembeli_id,
                    s.buyer_name AS nama_pembeli, s.recipient_name AS nama_penerima, s.phone_number,
                    s.domicile AS domisili, s.product_name AS produk, s.destination_address AS alamat,
                    s.quantity AS qty, s.nominal_price AS nominal_harga,
                    s.estimated_shipping AS estimasi_ongkir, s.actual_shipping AS ongkir_real,
                    s.transaction_type AS jenis_transaksi, s.payment_status AS status_pembayaran,
                    s.shopee_order_number AS no_pesanan_shopee, s.external_shipment_id AS pengiriman_id,
                    s.courier_name AS jasa_ekspedisi, s.tracking_number AS no_resi,
                    s.external_shipping_status AS status_pengiriman, s.last_tracked_at,
                    s.recorded_by_name AS admin_pencatat
             FROM material_transaction_source_records s
             WHERE s.is_current = 1 AND LOWER(s.payment_status) = 'lunas'
               AND NOT EXISTS (
                 SELECT 1 FROM material_transactions mt
                 WHERE mt.external_transaction_id = s.external_transaction_id
               )
             ORDER BY s.order_date DESC, s.external_transaction_id DESC"
        );
    }

    public static function getProcessed(string $search = ''): array
    {
        $where = [];
        $params = [];
        if ($search !== '') {
            $where[] = '(external_transaction_id LIKE :id OR buyer_name LIKE :buyer OR product_name LIKE :product OR tracking_number LIKE :tracking)';
            $like = '%' . $search . '%';
            $params = ['id' => $like, 'buyer' => $like, 'product' => $like, 'tracking' => $like];
        }
        $whereSql = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);
        return Database::getInstance()->fetchAll(
            'SELECT * FROM material_transactions' . $whereSql . ' ORDER BY created_at DESC, id DESC',
            $params
        );
    }

    public static function getShipmentStatuses(): array
    {
        return array_column(Database::getInstance()->fetchAll(
            "SELECT DISTINCT external_shipping_status
             FROM material_transactions
             WHERE external_shipping_status IS NOT NULL AND external_shipping_status <> ''
             ORDER BY external_shipping_status"
        ), 'external_shipping_status');
    }

    public static function countShipments(array $filters): int
    {
        [$where, $params] = self::shipmentWhere($filters);
        return (int) Database::getInstance()->fetchColumn(
            'SELECT COUNT(*) FROM material_transactions mt' . $where,
            $params
        );
    }

    public static function getShipmentRows(array $filters, int $limit, int $offset): array
    {
        [$where, $params] = self::shipmentWhere($filters);
        $limit = max(1, min(100, $limit));
        $offset = max(0, $offset);
        return Database::getInstance()->fetchAll(
            'SELECT mt.*, updater.name AS updated_by_name, creator.name AS added_by_name,
                    handler.name AS logistics_handler_name
             FROM material_transactions mt
             LEFT JOIN users updater ON updater.id = mt.updated_by
             LEFT JOIN users creator ON creator.id = mt.created_by
             LEFT JOIN material_transaction_assignments assignment ON assignment.material_transaction_id = mt.id
             LEFT JOIN logistics_handlers handler ON handler.id = assignment.logistics_handler_id
             ' . $where . '
             ORDER BY mt.order_date DESC, mt.id DESC
             LIMIT ' . $limit . ' OFFSET ' . $offset,
            $params
        );
    }

    public static function countShippingDifferencePeople(array $filters): int
    {
        [$where, $params] = self::shippingDifferenceWhere($filters);
        return (int) Database::getInstance()->fetchColumn(
            'SELECT COUNT(*) FROM (
                SELECT COALESCE(NULLIF(TRIM(mt.phone_number), \'\'), NULLIF(TRIM(mt.buyer_name), \'\'), mt.external_transaction_id) AS person_key
                FROM material_transactions mt ' . $where . '
                GROUP BY person_key
                HAVING SUM(mt.actual_shipping <> mt.estimated_shipping) > 0
            ) people_with_difference',
            $params
        );
    }

    public static function getShippingDifferencePeople(array $filters, int $limit, int $offset): array
    {
        [$where, $params] = self::shippingDifferenceWhere($filters);
        $limit = max(1, min(100, $limit));
        $offset = max(0, $offset);
        return Database::getInstance()->fetchAll(
            'SELECT COALESCE(NULLIF(TRIM(mt.phone_number), \'\'), NULLIF(TRIM(mt.buyer_name), \'\'), mt.external_transaction_id) AS person_key,
                    MAX(mt.buyer_name) AS buyer_name, MAX(mt.phone_number) AS phone_number,
                    COUNT(*) AS compared_transactions,
                    SUM(mt.actual_shipping <> mt.estimated_shipping) AS transactions_with_difference,
                    SUM(mt.estimated_shipping) AS estimated_shipping_total,
                    SUM(mt.actual_shipping) AS actual_shipping_total,
                    SUM(mt.actual_shipping - mt.estimated_shipping) AS shipping_difference_total,
                    MAX(mt.order_date) AS latest_order_date
             FROM material_transactions mt ' . $where . '
             GROUP BY person_key
             HAVING SUM(mt.actual_shipping <> mt.estimated_shipping) > 0
             ORDER BY ABS(shipping_difference_total) DESC, buyer_name ASC
             LIMIT ' . $limit . ' OFFSET ' . $offset,
            $params
        );
    }

    public static function getShippingDifferencePeopleSummary(array $filters): array
    {
        [$where, $params] = self::shippingDifferenceWhere($filters);
        return Database::getInstance()->fetch(
            'SELECT COUNT(*) AS people_count,
                    COALESCE(SUM(people.transactions_with_difference), 0) AS transaction_count,
                    COALESCE(SUM(people.shipping_difference_total), 0) AS difference_total
             FROM (
                SELECT COALESCE(NULLIF(TRIM(mt.phone_number), \'\'), NULLIF(TRIM(mt.buyer_name), \'\'), mt.external_transaction_id) AS person_key,
                       SUM(mt.actual_shipping <> mt.estimated_shipping) AS transactions_with_difference,
                       SUM(mt.actual_shipping - mt.estimated_shipping) AS shipping_difference_total
                FROM material_transactions mt ' . $where . '
                GROUP BY person_key
                HAVING SUM(mt.actual_shipping <> mt.estimated_shipping) > 0
             ) people',
            $params
        ) ?? ['people_count' => 0, 'transaction_count' => 0, 'difference_total' => 0];
    }

    private static function shippingDifferenceWhere(array $filters): array
    {
        $conditions = ['mt.actual_shipping IS NOT NULL', 'mt.estimated_shipping IS NOT NULL'];
        $params = [];
        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $conditions[] = '(mt.buyer_name LIKE :buyer_name OR mt.phone_number LIKE :phone_number)';
            $like = '%' . $search . '%';
            $params['buyer_name'] = $like;
            $params['phone_number'] = $like;
        }
        foreach (['date_from' => '>=', 'date_to' => '<='] as $key => $operator) {
            $value = trim((string) ($filters[$key] ?? ''));
            if ($value !== '') {
                $conditions[] = 'mt.order_date ' . $operator . ' :' . $key;
                $params[$key] = $value;
            }
        }
        return ['WHERE ' . implode(' AND ', $conditions), $params];
    }

    public static function getShipmentDashboardStats(array $filters): array
    {
        [$where, $params] = self::shipmentWhere($filters);
        $db = Database::getInstance();
        $summary = $db->fetch(
            "SELECT COUNT(*) AS total,
                    COALESCE(SUM(mt.process_status = 'Complete'), 0) AS complete,
                    COALESCE(SUM(mt.process_status <> 'Complete'), 0) AS not_complete,
                    COALESCE(SUM(mt.goods_check_status = 'Belum Dicek'), 0) AS unchecked,
                    COALESCE(SUM(mt.goods_check_status IN ('Barang Kurang', 'Barang Diganti', 'Kurang dan Diganti')), 0) AS needs_attention,
                    COALESCE(SUM(mt.nominal_price), 0) AS nominal_total
             FROM material_transactions mt" . $where,
            $params
        ) ?? [];
        $byStatus = $db->fetchAll(
            'SELECT mt.process_status, COUNT(*) AS total
             FROM material_transactions mt' . $where . '
             GROUP BY mt.process_status
             ORDER BY FIELD(mt.process_status, ' . implode(', ', array_map(static fn (string $status): string => "'" . str_replace("'", "''", $status) . "'", self::PROCESS_STATUSES)) . ')',
            $params
        );
        $byHandler = $db->fetchAll(
            "SELECT COALESCE(handler.name, 'Belum ditentukan') AS handler_name,
                    COUNT(*) AS handled_count,
                    COALESCE(SUM(mt.process_status = 'Complete'), 0) AS complete_count,
                    COALESCE(SUM(mt.nominal_price), 0) AS nominal_handled,
                    MAX(mt.updated_at) AS last_activity
             FROM material_transactions mt
             LEFT JOIN material_transaction_assignments assignment ON assignment.material_transaction_id = mt.id
             LEFT JOIN logistics_handlers handler ON handler.id = assignment.logistics_handler_id
             " . $where . '
             GROUP BY assignment.logistics_handler_id, handler.name
             ORDER BY handled_count DESC, handler_name',
            $params
        );
        return ['summary' => $summary, 'by_status' => $byStatus, 'by_handler' => $byHandler];
    }

    public static function find(int $id): ?array
    {
        return Database::getInstance()->fetch(
            'SELECT mt.*, a.logistics_handler_id, lh.name AS logistics_handler_name
             FROM material_transactions mt
             LEFT JOIN material_transaction_assignments a ON a.material_transaction_id = mt.id
             LEFT JOIN logistics_handlers lh ON lh.id = a.logistics_handler_id
             WHERE mt.id = :id LIMIT 1',
            ['id' => $id]
        );
    }

    public static function getLogisticsHandlers(): array
    {
        return Database::getInstance()->fetchAll(
            'SELECT id, name FROM logistics_handlers WHERE is_active = 1 ORDER BY name'
        );
    }

    public static function getSourceCacheTimestamp(): ?string
    {
        $row = Database::getInstance()->fetch(
            'SELECT MAX(source_synced_at) AS fetched_at
             FROM material_transaction_source_records WHERE is_current = 1'
        );
        return $row['fetched_at'] ?? null;
    }

    public static function getLogs(int $id): array
    {
        return Database::getInstance()->fetchAll(
            'SELECT l.*, u.name AS actor_name
             FROM material_transaction_logs l
             LEFT JOIN users u ON u.id = l.actor_id
             WHERE l.material_transaction_id = :id
             ORDER BY l.id DESC',
            ['id' => $id]
        );
    }

    public static function addToProcess(string $externalId): int
    {
        $externalId = trim($externalId);
        if ($externalId === '' || mb_strlen($externalId) > 80) {
            throw new InvalidArgumentException('ID transaksi dari sumber tidak valid.');
        }

        $sourceRecord = Database::getInstance()->fetch(
            "SELECT source_payload FROM material_transaction_source_records
             WHERE external_transaction_id = :external_id AND is_current = 1
               AND LOWER(payment_status) = 'lunas' LIMIT 1",
            ['external_id' => $externalId]
        );
        $transaction = $sourceRecord !== null ? json_decode((string) $sourceRecord['source_payload'], true) : null;
        if (!is_array($transaction) || trim((string) ($transaction['transaksi_id'] ?? '')) !== $externalId) {
            throw new RuntimeException('Transaksi lunas tidak ditemukan di database. Perbarui data API lalu coba lagi.');
        }

        $db = Database::getInstance();
        $existing = $db->fetch(
            'SELECT id FROM material_transactions WHERE external_transaction_id = :external_id LIMIT 1',
            ['external_id' => $externalId]
        );
        if ($existing !== null) {
            throw new RuntimeException('Transaksi ini sudah masuk ke proses Leader Logistik.');
        }

        $values = self::mapSourceData($transaction);
        $sourcePayload = json_encode($values['_source'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        unset($values['_source']);
        $id = $db->transaction(function (Database $db) use ($values, $externalId, $sourcePayload): int {
            $db->execute(
                'INSERT INTO material_transactions
                    (external_transaction_id, order_date, source_created_at, buyer_type, buyer_id, buyer_name,
                     recipient_name, phone_number, domicile, product_name, destination_address, quantity,
                     nominal_price, estimated_shipping, actual_shipping, transaction_type, payment_status,
                     shopee_order_number, external_shipment_id, courier_name, tracking_number,
                     external_shipping_status, last_tracked_at, recorded_by_name, source_payload,
                     source_synced_at, process_status, goods_check_status, created_by)
                 VALUES
                    (:external_id, :order_date, :source_created_at, :buyer_type, :buyer_id, :buyer_name,
                     :recipient_name, :phone_number, :domicile, :product_name, :destination_address, :quantity,
                     :nominal_price, :estimated_shipping, :actual_shipping, :transaction_type, :payment_status,
                     :shopee_order_number, :external_shipment_id, :courier_name, :tracking_number,
                     :external_shipping_status, :last_tracked_at, :recorded_by_name, :source_payload,
                     NOW(), :process_status, :goods_check_status, :created_by)',
                $values + [
                    'external_id' => $externalId,
                    'source_payload' => $sourcePayload,
                    'process_status' => self::PROCESS_STATUSES[0],
                    'goods_check_status' => self::GOODS_CHECK_STATUSES[0],
                    'created_by' => Auth::id(),
                ]
            );
            $id = $db->lastInsertId();
            unset($values['_source']);
            $db->execute(
                'INSERT INTO material_transaction_logs
                    (material_transaction_id, action, from_status, to_status, note, actor_id)
                 VALUES (:transaction_id, :action, :from_status, :to_status, :note, :actor_id)',
                [
                    'transaction_id' => $id,
                    'action' => 'added_to_process',
                    'from_status' => null,
                    'to_status' => self::PROCESS_STATUSES[0],
                    'note' => 'Transaksi lunas ditambahkan ke proses bahan baku.',
                    'actor_id' => Auth::id(),
                ]
            );
            return $id;
        });

        AuditService::log('material_transaction.add', 'material_transaction', $id, 'Menambahkan transaksi bahan baku ' . $externalId . ' ke proses.');
        return $id;
    }

    public static function updateProcess(int $id, array $data): void
    {
        $current = self::find($id);
        if ($current === null) {
            throw new RuntimeException('Transaksi bahan baku tidak ditemukan.');
        }

        $nextStatus = trim((string) ($data['process_status'] ?? ''));
        if (!in_array($nextStatus, self::PROCESS_STATUSES, true)) {
            throw new InvalidArgumentException('Status proses tidak valid.');
        }
        $checkStatus = trim((string) ($data['goods_check_status'] ?? ''));
        if (!in_array($checkStatus, self::GOODS_CHECK_STATUSES, true)) {
            throw new InvalidArgumentException('Hasil pengecekan barang tidak valid.');
        }
        $checkNote = trim((string) ($data['goods_check_note'] ?? ''));
        if (mb_strlen($checkNote) > 5000) {
            throw new InvalidArgumentException('Catatan pengecekan maksimal 5.000 karakter.');
        }
        if (in_array($checkStatus, ['Barang Kurang', 'Barang Diganti', 'Kurang dan Diganti'], true) && $checkNote === '') {
            throw new InvalidArgumentException('Tuliskan barang yang kurang atau penggantinya.');
        }

        $handlerProvided = array_key_exists('logistics_handler_id', $data);
        $handlerId = isset($current['logistics_handler_id']) ? (int) $current['logistics_handler_id'] : null;
        $handlerName = $current['logistics_handler_name'] ?? null;
        if ($handlerProvided) {
            $rawHandlerId = trim((string) $data['logistics_handler_id']);
            $handlerId = $rawHandlerId === '' ? null : filter_var($rawHandlerId, FILTER_VALIDATE_INT);
            if ($rawHandlerId !== '' && ($handlerId === false || (int) $handlerId < 1)) {
                throw new InvalidArgumentException('Nama logistik yang dipilih tidak valid.');
            }
            if ($handlerId !== null) {
                $handler = Database::getInstance()->fetch(
                    'SELECT id, name FROM logistics_handlers WHERE id = :id AND is_active = 1 LIMIT 1',
                    ['id' => $handlerId]
                );
                if ($handler === null) {
                    throw new InvalidArgumentException('Nama logistik yang dipilih sudah tidak aktif.');
                }
                $handlerId = (int) $handler['id'];
                $handlerName = $handler['name'];
            } else {
                $handlerName = null;
            }
        }
        $currentHandlerId = isset($current['logistics_handler_id']) ? (int) $current['logistics_handler_id'] : null;

        $db = Database::getInstance();
        $db->transaction(function (Database $db) use ($id, $current, $nextStatus, $checkStatus, $checkNote, $handlerProvided, $handlerId, $handlerName, $currentHandlerId): void {
            $db->execute(
                'UPDATE material_transactions
                 SET process_status = :process_status, goods_check_status = :check_status,
                     goods_check_note = :check_note, updated_by = :user_id
                 WHERE id = :id',
                [
                    'process_status' => $nextStatus,
                    'check_status' => $checkStatus,
                    'check_note' => $checkNote !== '' ? $checkNote : null,
                    'user_id' => Auth::id(),
                    'id' => $id,
                ]
            );

            if ($nextStatus !== $current['process_status']) {
                $db->execute(
                    'INSERT INTO material_transaction_logs
                        (material_transaction_id, action, from_status, to_status, goods_check_status, note, actor_id)
                     VALUES (:transaction_id, :action, :from_status, :to_status, :check_status, :note, :actor_id)',
                    [
                        'transaction_id' => $id,
                        'action' => 'status_updated',
                        'from_status' => $current['process_status'],
                        'to_status' => $nextStatus,
                        'check_status' => $checkStatus,
                        'note' => $checkNote !== '' ? $checkNote : null,
                        'actor_id' => Auth::id(),
                    ]
                );
            } elseif ($checkStatus !== $current['goods_check_status'] || $checkNote !== (string) ($current['goods_check_note'] ?? '')) {
                $db->execute(
                    'INSERT INTO material_transaction_logs
                        (material_transaction_id, action, from_status, to_status, goods_check_status, note, actor_id)
                     VALUES (:transaction_id, :action, :from_status, :to_status, :check_status, :note, :actor_id)',
                    [
                        'transaction_id' => $id,
                        'action' => 'goods_check_updated',
                        'from_status' => $current['process_status'],
                        'to_status' => $nextStatus,
                        'check_status' => $checkStatus,
                        'note' => $checkNote !== '' ? $checkNote : null,
                        'actor_id' => Auth::id(),
                    ]
                );
            }
            if ($handlerProvided && $handlerId !== $currentHandlerId) {
                $db->execute(
                    'INSERT INTO material_transaction_assignments
                        (material_transaction_id, logistics_handler_id, assigned_by)
                     VALUES (:transaction_id, :handler_id, :actor_id)
                     ON DUPLICATE KEY UPDATE logistics_handler_id = :updated_handler_id,
                        assigned_by = :updated_actor_id, assigned_at = NOW()',
                    [
                        'transaction_id' => $id,
                        'handler_id' => $handlerId,
                        'actor_id' => Auth::id(),
                        'updated_handler_id' => $handlerId,
                        'updated_actor_id' => Auth::id(),
                    ]
                );
                $db->execute(
                    'INSERT INTO material_transaction_logs
                        (material_transaction_id, action, from_status, to_status, note, actor_id)
                     VALUES (:transaction_id, :action, :from_status, :to_status, :note, :actor_id)',
                    [
                        'transaction_id' => $id,
                        'action' => 'handler_assigned',
                        'from_status' => $current['process_status'],
                        'to_status' => $nextStatus,
                        'note' => $handlerId === null ? 'PIC logistik dihapus.' : 'PIC logistik ditetapkan: ' . $handlerName,
                        'actor_id' => Auth::id(),
                    ]
                );
            }
        });

        AuditService::log(
            'material_transaction.update',
            'material_transaction',
            $id,
            'Memperbarui proses transaksi bahan baku ' . $current['external_transaction_id'] . '.',
            [
                'process_status' => $current['process_status'],
                'goods_check_status' => $current['goods_check_status'],
                'logistics_handler_id' => $currentHandlerId,
            ],
            [
                'process_status' => $nextStatus,
                'goods_check_status' => $checkStatus,
                'logistics_handler_id' => $handlerId,
            ]
        );
    }

    public static function processStatuses(): array
    {
        return self::PROCESS_STATUSES;
    }

    public static function goodsCheckStatuses(): array
    {
        return self::GOODS_CHECK_STATUSES;
    }

    private static function refreshSourceRecords(): array
    {
        $source = self::fetchSourceTransactions();
        if (!$source['ok']) {
            return $source;
        }

        $rows = $source['data'];
        $fetchedAt = time();
        $syncedAt = date('Y-m-d H:i:s', $fetchedAt);
        $db = Database::getInstance();
        try {
            $db->transaction(function (Database $db) use ($rows, $syncedAt): void {
                $db->execute('UPDATE material_transaction_source_records SET is_current = 0 WHERE is_current = 1');
                $sourceFields = array_keys(self::mapSourceData($rows[0] ?? []));
                $sourceFields = array_values(array_filter($sourceFields, static fn (string $field): bool => $field !== '_source'));
                $columns = array_merge(['external_transaction_id'], $sourceFields, ['source_payload', 'is_current', 'source_synced_at']);
                $placeholders = array_map(static fn (string $column): string => ':' . $column, $columns);
                $updateFields = array_merge($sourceFields, ['source_payload', 'is_current', 'source_synced_at']);
                $updates = array_map(static fn (string $field): string => $field . ' = VALUES(' . $field . ')', $updateFields);
                $sql = 'INSERT INTO material_transaction_source_records (' . implode(', ', $columns) . ')
                        VALUES (' . implode(', ', $placeholders) . ')
                        ON DUPLICATE KEY UPDATE ' . implode(', ', $updates);
                $statement = $db->pdo()->prepare($sql);

                foreach ($rows as $item) {
                    $externalId = trim((string) ($item['transaksi_id'] ?? ''));
                    if ($externalId === '') {
                        continue;
                    }
                    $values = self::mapSourceData($item);
                    unset($values['_source']);
                    $values = ['external_transaction_id' => $externalId]
                        + $values
                        + [
                            'source_payload' => json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
                            'is_current' => 1,
                            'source_synced_at' => $syncedAt,
                        ];
                    $statement->execute($values);
                }
                if ($db->fetchColumn("SHOW TABLES LIKE 'material_transaction_api_cache'") !== false) {
                    $db->execute(
                        'DELETE FROM material_transaction_api_cache WHERE cache_key = :cache_key',
                        ['cache_key' => 'bahanbaku_source']
                    );
                }
            });
        } catch (Throwable $e) {
            Logger::error('Sinkronisasi transaksi bahan baku gagal: ' . $e->getMessage());
            return ['ok' => false, 'message' => 'Data dari API gagal disimpan ke database. Periksa log sistem.', 'data' => []];
        }

        self::refreshExternalFields($rows, self::getProcessed());
        return ['ok' => true, 'message' => '', 'data' => $rows, 'fetched_at' => $syncedAt, 'count' => count($rows)];
    }

    private static function fetchSourceTransactions(): array
    {
        $apiKey = SettingsService::get('material_transactions_api_key');
        $leadEndpoint = SettingsService::get('lead_endpoint_url');
        if ($apiKey === null || trim($apiKey) === '') {
            return ['ok' => false, 'message' => 'Kunci API transaksi bahan baku belum diatur pada Developer Setup.', 'data' => []];
        }

        $endpoint = self::sourceEndpoint($leadEndpoint);
        if ($endpoint === null) {
            return ['ok' => false, 'message' => 'Endpoint Lead belum valid untuk menentukan alamat API bahan baku.', 'data' => []];
        }

        $url = $endpoint . '?' . http_build_query(['api_key' => $apiKey]);
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        $response = curl_exec($curl);
        $httpCode = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $failed = $response === false;
        unset($curl);

        if ($failed) {
            return ['ok' => false, 'message' => 'Koneksi ke endpoint transaksi bahan baku gagal.', 'data' => []];
        }
        if ($httpCode < 200 || $httpCode >= 300) {
            return ['ok' => false, 'message' => 'Endpoint transaksi bahan baku merespons HTTP ' . $httpCode . '.', 'data' => []];
        }

        $json = json_decode((string) $response, true);
        if (!is_array($json) || json_last_error() !== JSON_ERROR_NONE) {
            return ['ok' => false, 'message' => 'Respons endpoint transaksi bahan baku bukan JSON yang valid.', 'data' => []];
        }
        if (strtolower((string) ($json['status'] ?? '')) !== 'success' || !array_key_exists('data', $json)) {
            return ['ok' => false, 'message' => 'Endpoint tidak mengembalikan daftar transaksi yang berhasil.', 'data' => []];
        }

        $rows = $json['data'];
        if (is_array($rows) && isset($rows['transaksi_id'])) {
            $rows = [$rows];
        }
        if (!is_array($rows) || !array_is_list($rows)) {
            return ['ok' => false, 'message' => 'Format daftar transaksi dari endpoint tidak valid.', 'data' => []];
        }

        $rows = array_values(array_filter($rows, static fn ($row): bool => is_array($row)
            && trim((string) ($row['transaksi_id'] ?? '')) !== ''));

        return [
            'ok' => true,
            'message' => '',
            'data' => $rows,
        ];
    }

    private static function sourceEndpoint(?string $leadEndpoint): ?string
    {
        if ($leadEndpoint === null || !filter_var($leadEndpoint, FILTER_VALIDATE_URL)) {
            return null;
        }
        $parts = parse_url($leadEndpoint);
        if (!is_array($parts)
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || strtolower((string) ($parts['host'] ?? '')) !== 'paketkemitraan.biz.id'
        ) {
            return null;
        }

        $directory = trim(str_replace('\\', '/', dirname((string) ($parts['path'] ?? '/'))), '/.');
        $basePath = $directory !== '' ? '/' . $directory : '';
        return 'https://paketkemitraan.biz.id' . $basePath . '/get_bahanbaku.php';
    }

    private static function mapSourceData(array $item): array
    {
        return [
            'order_date' => self::dateValue($item['tgl_order'] ?? null),
            'source_created_at' => self::dateTimeValue($item['created_at'] ?? null),
            'buyer_type' => self::nullableText($item['pembeli_type'] ?? null, 40),
            'buyer_id' => self::nullableText($item['pembeli_id'] ?? null, 80),
            'buyer_name' => self::nullableText($item['nama_pembeli'] ?? null, 190),
            'recipient_name' => self::nullableText($item['nama_penerima'] ?? null, 190),
            'phone_number' => self::nullableText($item['phone_number'] ?? null, 60),
            'domicile' => self::nullableText($item['domisili'] ?? null, 190),
            'product_name' => self::nullableText($item['produk'] ?? null, 190),
            'destination_address' => self::nullableText($item['alamat'] ?? null),
            'quantity' => self::numberValue($item['qty'] ?? null),
            'nominal_price' => self::numberValue($item['nominal_harga'] ?? null),
            'estimated_shipping' => self::numberValue($item['estimasi_ongkir'] ?? null),
            'actual_shipping' => self::nullableNumber($item['ongkir_real'] ?? null),
            'transaction_type' => self::nullableText($item['jenis_transaksi'] ?? null, 50),
            'payment_status' => self::nullableText($item['status_pembayaran'] ?? null, 50),
            'shopee_order_number' => self::nullableText($item['no_pesanan_shopee'] ?? null, 120),
            'external_shipment_id' => self::nullableText($item['pengiriman_id'] ?? null, 80),
            'courier_name' => self::nullableText($item['jasa_ekspedisi'] ?? null, 100),
            'tracking_number' => self::nullableText($item['no_resi'] ?? null, 120),
            'external_shipping_status' => self::nullableText($item['status_pengiriman'] ?? null, 100),
            'last_tracked_at' => self::dateTimeValue($item['last_tracked_at'] ?? null),
            'recorded_by_name' => self::nullableText($item['admin_pencatat'] ?? null, 190),
            '_source' => $item,
        ];
    }

    private static function refreshExternalFields(array $sourceRows, array $processed): void
    {
        $sourceById = [];
        foreach ($sourceRows as $item) {
            $sourceById[(string) $item['transaksi_id']] = $item;
        }
        $db = Database::getInstance();
        foreach ($processed as $row) {
            $item = $sourceById[(string) $row['external_transaction_id']] ?? null;
            if (!is_array($item)) {
                continue;
            }
            $values = self::mapSourceData($item);
            $values['id'] = (int) $row['id'];
            $db->execute(
                'UPDATE material_transactions SET
                    order_date = :order_date, source_created_at = :source_created_at,
                    buyer_type = :buyer_type, buyer_id = :buyer_id, buyer_name = :buyer_name,
                    recipient_name = :recipient_name, phone_number = :phone_number,
                    domicile = :domicile, product_name = :product_name, destination_address = :destination_address,
                    quantity = :quantity, nominal_price = :nominal_price,
                    estimated_shipping = :estimated_shipping, actual_shipping = :actual_shipping,
                    transaction_type = :transaction_type, payment_status = :payment_status,
                    shopee_order_number = :shopee_order_number, external_shipment_id = :external_shipment_id,
                    courier_name = :courier_name, tracking_number = :tracking_number,
                    external_shipping_status = :external_shipping_status, last_tracked_at = :last_tracked_at,
                    recorded_by_name = :recorded_by_name, source_payload = :source_payload, source_synced_at = NOW()
                 WHERE id = :id',
                array_merge(
                    array_intersect_key($values, array_flip([
                        'order_date', 'source_created_at', 'buyer_type', 'buyer_id', 'buyer_name',
                        'recipient_name', 'phone_number', 'domicile', 'product_name', 'destination_address',
                        'quantity', 'nominal_price', 'estimated_shipping', 'actual_shipping', 'transaction_type',
                        'payment_status', 'shopee_order_number', 'external_shipment_id', 'courier_name',
                        'tracking_number', 'external_shipping_status', 'last_tracked_at', 'recorded_by_name',
                    ])),
                    [
                        'source_payload' => json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                        'id' => $values['id'],
                    ]
                )
            );
        }
    }

    private static function nullableText(mixed $value, ?int $maxLength = null): ?string
    {
        if ($value === null || !is_scalar($value)) {
            return null;
        }
        $text = trim((string) $value);
        if ($text === '' || $text === '-') {
            return null;
        }
        return $maxLength !== null ? mb_substr($text, 0, $maxLength) : $text;
    }

    private static function shipmentWhere(array $filters): array
    {
        $conditions = [];
        $params = [];
        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $like = '%' . $search . '%';
            $conditions[] = '(mt.external_transaction_id LIKE :search_id OR mt.buyer_name LIKE :search_buyer OR mt.recipient_name LIKE :search_recipient OR mt.product_name LIKE :search_product OR mt.tracking_number LIKE :search_tracking)';
            $params += [
                'search_id' => $like,
                'search_buyer' => $like,
                'search_recipient' => $like,
                'search_product' => $like,
                'search_tracking' => $like,
            ];
        }
        foreach (['process_status' => 'mt.process_status', 'shipping_status' => 'mt.external_shipping_status'] as $key => $column) {
            $value = trim((string) ($filters[$key] ?? ''));
            if ($value !== '') {
                $conditions[] = $column . ' = :' . $key;
                $params[$key] = $value;
            }
        }
        $handlerId = trim((string) ($filters['handler_id'] ?? ''));
        if ($handlerId !== '') {
            $conditions[] = 'EXISTS (SELECT 1 FROM material_transaction_assignments filter_assignment WHERE filter_assignment.material_transaction_id = mt.id AND filter_assignment.logistics_handler_id = :handler_id)';
            $params['handler_id'] = $handlerId;
        }
        foreach (['date_from' => '>=', 'date_to' => '<='] as $key => $operator) {
            $value = trim((string) ($filters[$key] ?? ''));
            if ($value !== '') {
                $conditions[] = 'mt.order_date ' . $operator . ' :' . $key;
                $params[$key] = $value;
            }
        }
        return [$conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions), $params];
    }

    private static function numberValue(mixed $value): float
    {
        return is_numeric($value) ? max(0, (float) $value) : 0.0;
    }

    private static function nullableNumber(mixed $value): ?float
    {
        return $value === null || $value === '' || !is_numeric($value) ? null : max(0, (float) $value);
    }

    private static function dateValue(mixed $value): ?string
    {
        if (!is_scalar($value) || trim((string) $value) === '') {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', trim((string) $value));
        return $date !== false && $date->format('Y-m-d') === trim((string) $value) ? $date->format('Y-m-d') : null;
    }

    private static function dateTimeValue(mixed $value): ?string
    {
        if (!is_scalar($value) || trim((string) $value) === '') {
            return null;
        }
        $timestamp = strtotime((string) $value);
        return $timestamp === false ? null : date('Y-m-d H:i:s', $timestamp);
    }
}
