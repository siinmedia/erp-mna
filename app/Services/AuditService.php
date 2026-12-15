<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Logger;
use Throwable;

class AuditService
{
    /**
     * Mencatat aksi user ke tabel activity_logs.
     */
    public static function log(
        string $action,
        string $entityType,
        ?int $entityId,
        string $description,
        ?array $oldValues = null,
        ?array $newValues = null
    ): void {
        try {
            $db = Database::getInstance();
            $userId = Auth::id();

            // Sanitasi password dari payload log
            if ($oldValues !== null) {
                unset($oldValues['password'], $oldValues['password_hash'], $oldValues['password_confirmation']);
            }
            if ($newValues !== null) {
                unset($newValues['password'], $newValues['password_hash'], $newValues['password_confirmation'], $newValues['hash']);
            }

            $ip = $_SERVER['REMOTE_ADDR'] ?? null;
            $ua = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);

            $db->execute(
                'INSERT INTO activity_logs (user_id, action, entity_type, entity_id, description, old_values, new_values, ip_address, user_agent)
                 VALUES (:uid, :action, :type, :eid, :desc, :old, :new, :ip, :ua)',
                [
                    'uid'    => $userId,
                    'action' => $action,
                    'type'   => $entityType,
                    'eid'    => $entityId,
                    'desc'   => $description,
                    'old'    => $oldValues !== null ? json_encode($oldValues, JSON_UNESCAPED_UNICODE) : null,
                    'new'    => $newValues !== null ? json_encode($newValues, JSON_UNESCAPED_UNICODE) : null,
                    'ip'     => $ip,
                    'ua'     => $ua,
                ]
            );
        } catch (Throwable $e) {
            Logger::error('Gagal menulis activity_logs: ' . $e->getMessage(), [
                'action' => $action,
                'entity' => $entityType,
            ]);
        }
    }

    /**
     * Helper soft delete universal dengan pencatatan deleted_at, deleted_by, dan activity log.
     */
    public static function softDelete(string $table, int $id, string $reason = ''): bool
    {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
            return false;
        }

        $db = Database::getInstance();
        $userId = Auth::id();

        $oldData = $db->fetch("SELECT * FROM `{$table}` WHERE id = :id AND deleted_at IS NULL LIMIT 1", ['id' => $id]);
        if ($oldData === null) {
            return false;
        }

        $affected = $db->execute(
            "UPDATE `{$table}` SET deleted_at = NOW(), deleted_by = :uid WHERE id = :id AND deleted_at IS NULL",
            ['uid' => $userId, 'id' => $id]
        );

        if ($affected > 0) {
            self::log($table . '.delete', $table, $id, $reason !== '' ? $reason : "Soft delete {$table} ID #{$id}", $oldData, ['deleted_at' => date('Y-m-d H:i:s'), 'deleted_by' => $userId]);
            return true;
        }

        return false;
    }

    /**
     * Mengambil daftar log aktivitas untuk laporan audit trail.
     */
    public static function getLogs(int $page = 1, int $perPage = 25, array $filters = []): array
    {
        $db = Database::getInstance();
        $page = max(1, $page);
        $offset = ($page - 1) * $perPage;

        $where = ['1=1'];
        $params = [];

        if (!empty($filters['user_id'])) {
            $where[] = 'l.user_id = :uid';
            $params['uid'] = (int) $filters['user_id'];
        }
        if (!empty($filters['entity_type'])) {
            $where[] = 'l.entity_type = :entity';
            $params['entity'] = $filters['entity_type'];
        }
        if (!empty($filters['search'])) {
            $where[] = '(l.description LIKE :q1 OR l.action LIKE :q2)';
            $like = '%' . $filters['search'] . '%';
            $params += ['q1' => $like, 'q2' => $like];
        }
        if (!empty($filters['date_from'])) {
            $where[] = 'l.created_at >= :dfrom';
            $params['dfrom'] = $filters['date_from'] . ' 00:00:00';
        }
        if (!empty($filters['date_to'])) {
            $where[] = 'l.created_at <= :dto';
            $params['dto'] = $filters['date_to'] . ' 23:59:59';
        }

        $whereSql = implode(' AND ', $where);

        $total = (int) $db->fetchColumn("SELECT COUNT(*) FROM activity_logs l WHERE {$whereSql}", $params);

        $sql = "SELECT l.*, u.name AS user_name, u.email AS user_email, r.name AS role_name
                FROM activity_logs l
                LEFT JOIN users u ON u.id = l.user_id
                LEFT JOIN roles r ON r.id = u.role_id
                WHERE {$whereSql}
                ORDER BY l.id DESC
                LIMIT :limit OFFSET :offset";

        $pdo = $db->pdo();
        $stmt = $pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue('limit', $perPage, \PDO::PARAM_INT);
        $stmt->bindValue('offset', $offset, \PDO::PARAM_INT);
        $stmt->execute();
        $data = $stmt->fetchAll();

        return [
            'data'        => $data,
            'total'       => $total,
            'page'        => $page,
            'per_page'    => $perPage,
            'total_pages' => (int) ceil($total / $perPage),
        ];
    }
}
