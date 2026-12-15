<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Logger;
use Throwable;

class LeadSyncService
{
    /**
     * Menjalankan proses penarikan data closing dari endpoint eksternal.
     */
    public static function sync(): array
    {
        $db = Database::getInstance();
        $endpointUrl = SettingsService::get('lead_endpoint_url');
        $endpointToken = SettingsService::get('lead_endpoint_token');
        $userId = Auth::id();

        if (empty($endpointUrl) || !filter_var($endpointUrl, FILTER_VALIDATE_URL)) {
            return ['ok' => false, 'message' => 'URL Endpoint Lead belum diatur atau tidak valid. Atur di menu Developer Setup.'];
        }

        // Catat awal sync ke sync_logs
        $db->execute(
            'INSERT INTO sync_logs (sync_type, status, started_at, triggered_by) VALUES (:type, :status, NOW(), :uid)',
            ['type' => 'leads', 'status' => 'running', 'uid' => $userId]
        );
        $syncLogId = $db->lastInsertId();

        try {
            $requestUrl = $endpointUrl;
            if (!empty($endpointToken)) {
                $requestUrl .= (str_contains($requestUrl, '?') ? '&' : '?') . http_build_query(['api_key' => $endpointToken]);
            }
            $ch = curl_init($requestUrl);
            $headers = ['Accept: application/json'];

            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER     => $headers,
                CURLOPT_TIMEOUT        => 30,
                CURLOPT_SSL_VERIFYPEER => true,
            ]);

            $response = curl_exec($ch);
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlError = curl_error($ch);
            unset($ch);

            if ($curlError !== '') {
                throw new \RuntimeException('Gagal koneksi ke endpoint lead: ' . $curlError);
            }
            if ($httpCode < 200 || $httpCode >= 300) {
                throw new \RuntimeException('Endpoint mengembalikan status HTTP ' . $httpCode . '. Isi respons tidak dicatat untuk menjaga kredensial tetap privat.');
            }

            $json = json_decode((string) $response, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new \RuntimeException('Endpoint mengembalikan JSON tidak valid.');
            }
            if (!is_array($json)) {
                throw new \RuntimeException('Format respon endpoint lead tidak valid.');
            }
            if (isset($json['status']) && $json['status'] !== 'success') {
                throw new \RuntimeException((string) ($json['message'] ?? 'Endpoint menolak sinkronisasi data closing.'));
            }
            if (array_key_exists('data', $json)) {
                $leadsData = $json['data'];
            } elseif (array_key_exists('leads', $json)) {
                $leadsData = $json['leads'];
            } elseif (array_is_list($json)) {
                $leadsData = $json;
            } else {
                throw new \RuntimeException('Respons endpoint lead tidak berisi data lead.');
            }

            if (!is_array($leadsData)) {
                throw new \RuntimeException('Format respon endpoint lead tidak valid.');
            }
            if (!array_is_list($leadsData)) {
                if (isset($leadsData['lead_id']) || isset($leadsData['external_lead_id']) || isset($leadsData['id'])) {
                    $leadsData = [$leadsData];
                } else {
                    throw new \RuntimeException('Format respon endpoint lead tidak valid (data bukan daftar atau satu lead).');
                }
            }

            $leadsData = array_values(array_filter($leadsData, 'is_array'));

            $totalFetched = count($leadsData);
            $inserted = 0;
            $updated = 0;

            $stmtFind = $db->pdo()->prepare('SELECT id, closing_date, domisili FROM leads WHERE external_lead_id = :ext_id LIMIT 1');
            $stmtInsert = $db->pdo()->prepare(
                'INSERT INTO leads (external_lead_id, mitra_id, name, phone, email, product_name, package_name, address, domisili, closing_date, raw_payload, last_synced_at)
                 VALUES (:ext_id, :mitra_id, :name, :phone, :email, :prod, :pkg, :addr, :domisili, :closing, :raw, NOW())'
            );
            $stmtUpdate = $db->pdo()->prepare(
                'UPDATE leads 
                 SET mitra_id = :mitra_id, name = :name, phone = :phone, email = :email, product_name = :prod, package_name = :pkg, address = :addr, domisili = :domisili, closing_date = :closing, raw_payload = :raw, last_synced_at = NOW()
                 WHERE id = :id'
            );

            foreach ($leadsData as $item) {
                $extId = trim((string) ($item['external_lead_id'] ?? $item['lead_id'] ?? $item['id'] ?? ''));
                if ($extId === '') {
                    continue;
                }

                $stmtFind->execute(['ext_id' => $extId]);
                $existing = $stmtFind->fetch();

                $closingDate = '';
                foreach (['closing_date', 'tanggal_closing'] as $dateKey) {
                    if (!empty($item[$dateKey])) {
                        $closingDate = trim((string) $item[$dateKey]);
                        break;
                    }
                }
                $closingTimestamp = $closingDate !== '' ? strtotime($closingDate) : false;
                $phoneNumber = '';
                foreach (['phone_number', 'phone', 'whatsapp'] as $phoneKey) {
                    if (!empty($item[$phoneKey])) {
                        $phoneNumber = trim((string) $item[$phoneKey]);
                        break;
                    }
                }
                $rawPayload = json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if ($rawPayload === false) {
                    throw new \RuntimeException('Data closing tidak bisa disimpan sebagai JSON.');
                }

                $params = [
                    'mitra_id' => trim((string) ($item['mitra_id'] ?? '')) ?: null,
                    'name'     => trim((string) ($item['name'] ?? $item['customer_name'] ?? $item['nama'] ?? 'Tanpa Nama')),
                    'phone'    => $phoneNumber !== '' ? $phoneNumber : null,
                    'email'    => trim((string) ($item['email'] ?? '')) ?: null,
                    'prod'     => trim((string) ($item['product_name'] ?? $item['product'] ?? $item['produk'] ?? $item['brand'] ?? '')) ?: null,
                    'pkg'      => trim((string) ($item['package_name'] ?? $item['package'] ?? $item['paket'] ?? '')) ?: null,
                    'addr'     => trim((string) ($item['address'] ?? $item['alamat'] ?? '')) ?: null,
                    'domisili' => trim((string) ($item['domisili'] ?? '')) ?: (($existing && !empty($existing['domisili'])) ? $existing['domisili'] : null),
                    'closing'  => $closingTimestamp !== false
                        ? date('Y-m-d H:i:s', $closingTimestamp)
                        : (($existing && !empty($existing['closing_date'])) ? $existing['closing_date'] : null),
                    'raw'      => $rawPayload,
                ];

                if ($existing) {
                    $params['id'] = $existing['id'];
                    $stmtUpdate->execute($params);
                    $updated++;
                } else {
                    $params['ext_id'] = $extId;
                    $stmtInsert->execute($params);
                    $inserted++;
                }
            }

            // Update status log
            $db->execute(
                'UPDATE sync_logs 
                 SET status = :st, total_fetched = :tot, inserted_count = :ins, updated_count = :upd, finished_at = NOW()
                 WHERE id = :id',
                [
                    'st'  => 'success',
                    'tot' => $totalFetched,
                    'ins' => $inserted,
                    'upd' => $updated,
                    'id'  => $syncLogId,
                ]
            );

            SettingsService::set('lead_last_sync_at', date('Y-m-d H:i:s'));
            Logger::sync('INFO', "Sinkronisasi Lead sukses. Total: {$totalFetched}, Baru: {$inserted}, Diperbarui: {$updated}");

            return [
                'ok'             => true,
                'total_fetched'  => $totalFetched,
                'inserted_count' => $inserted,
                'updated_count'  => $updated,
                'message'        => "Sinkronisasi berhasil! {$totalFetched} data diproses ({$inserted} baru, {$updated} diperbarui).",
            ];
        } catch (Throwable $e) {
            $db->execute(
                'UPDATE sync_logs SET status = :st, error_message = :err, finished_at = NOW() WHERE id = :id',
                ['st' => 'failed', 'err' => $e->getMessage(), 'id' => $syncLogId]
            );
            Logger::sync('ERROR', 'Sinkronisasi Lead gagal: ' . $e->getMessage());

            return ['ok' => false, 'message' => 'Gagal sinkronisasi data lead: ' . $e->getMessage()];
        }
    }

    /**
     * Mengambil daftar Lead dengan paginasi dan pencarian multi-kolom.
     */
    public static function getPaginated(int $page = 1, int $perPage = 15, string $search = ''): array
    {
        $db = Database::getInstance();
        $page = max(1, $page);
        $offset = ($page - 1) * $perPage;

        $where = ['l.deleted_at IS NULL'];
        $params = [];

        if ($search !== '') {
            $where[] = '(l.name LIKE :q1 OR l.product_name LIKE :q2 OR l.package_name LIKE :q3 OR l.address LIKE :q4 OR l.domisili LIKE :q5 OR l.external_lead_id LIKE :q6 OR l.mitra_id LIKE :q7)';
            $like = '%' . $search . '%';
            $params += ['q1' => $like, 'q2' => $like, 'q3' => $like, 'q4' => $like, 'q5' => $like, 'q6' => $like, 'q7' => $like];
        }

        $whereSql = implode(' AND ', $where);
        $total = (int) $db->fetchColumn("SELECT COUNT(*) FROM leads l WHERE {$whereSql}", $params);

        $sql = "SELECT l.*, 
                       (SELECT id FROM orders o WHERE o.lead_id = l.id AND o.deleted_at IS NULL LIMIT 1) AS existing_order_id
                FROM leads l
                WHERE {$whereSql}
                ORDER BY l.closing_date DESC, l.id DESC
                LIMIT :lim OFFSET :off";

        $stmt = $db->pdo()->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue('lim', $perPage, \PDO::PARAM_INT);
        $stmt->bindValue('off', $offset, \PDO::PARAM_INT);
        $stmt->execute();

        $data = $stmt->fetchAll();
        foreach ($data as &$lead) {
            $sourceData = json_decode((string) ($lead['raw_payload'] ?? ''), true);
            $sourceData = is_array($sourceData) ? $sourceData : [];
            $lead['invoice_number'] = $sourceData['nomor_faktur'] ?? null;
            $lead['admin_handle'] = $sourceData['admin_handle'] ?? null;
        }
        unset($lead);

        return [
            'data'        => $data,
            'total'       => $total,
            'page'        => $page,
            'per_page'    => $perPage,
            'total_pages' => (int) ceil($total / $perPage),
        ];
    }
}
