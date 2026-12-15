<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Helpers\Validator;
use InvalidArgumentException;
use RuntimeException;

class UserService
{
    public static function getPaginated(int $page = 1, int $perPage = 15, string $search = '', ?int $roleId = null): array
    {
        $db = Database::getInstance();
        $page = max(1, $page);
        $offset = ($page - 1) * $perPage;

        $where = ['u.deleted_at IS NULL'];
        $params = [];

        if ($search !== '') {
            $where[] = '(u.name LIKE :search_name OR u.email LIKE :search_email)';
            $like = '%' . $search . '%';
            $params += ['search_name' => $like, 'search_email' => $like];
        }

        if ($roleId !== null && $roleId > 0) {
            $where[] = 'u.role_id = :role_id';
            $params['role_id'] = $roleId;
        }

        $whereSql = implode(' AND ', $where);

        $total = (int) $db->fetchColumn(
            "SELECT COUNT(*) FROM users u WHERE {$whereSql}",
            $params
        );

        $sql = "SELECT u.id, u.role_id, u.name, u.email, u.is_active, u.last_login_at, u.created_at,
                       r.slug AS role_slug, r.name AS role_name
                FROM users u
                INNER JOIN roles r ON r.id = u.role_id
                WHERE {$whereSql}
                ORDER BY u.id DESC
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
            'data'         => $data,
            'total'        => $total,
            'page'         => $page,
            'per_page'     => $perPage,
            'total_pages'  => (int) ceil($total / $perPage),
        ];
    }

    public static function find(int $id): ?array
    {
        return Database::getInstance()->fetch(
            'SELECT u.id, u.role_id, u.name, u.email, u.is_active, u.created_at,
                    r.slug AS role_slug, r.name AS role_name
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             WHERE u.id = :id AND u.deleted_at IS NULL
             LIMIT 1',
            ['id' => $id]
        );
    }

    public static function create(array $data): int
    {
        $validator = Validator::make($data)->validate([
            'name'     => ['required', 'max:150'],
            'email'    => ['required', 'email', 'unique:users,email'],
            'role_id'  => ['required', 'numeric'],
            'password' => ['required', 'min:12', 'confirmed'],
        ]);

        if ($validator->fails()) {
            throw new InvalidArgumentException($validator->firstError() ?? 'Validasi user gagal.');
        }

        $db = Database::getInstance();
        $passwordHash = password_hash((string) $data['password'], PASSWORD_DEFAULT);
        $isActive = isset($data['is_active']) ? (int) (bool) $data['is_active'] : 1;

        $db->execute(
            'INSERT INTO users (role_id, name, email, password_hash, is_active)
             VALUES (:role_id, :name, :email, :password_hash, :is_active)',
            [
                'role_id'       => (int) $data['role_id'],
                'name'          => trim((string) $data['name']),
                'email'         => strtolower(trim((string) $data['email'])),
                'password_hash' => $passwordHash,
                'is_active'     => $isActive,
            ]
        );

        $newId = $db->lastInsertId();
        AuditService::log('user.create', 'user', $newId, 'Membuat pengguna baru: ' . $data['name'], null, [
            'name'    => $data['name'],
            'email'   => $data['email'],
            'role_id' => $data['role_id'],
        ]);

        return $newId;
    }

    public static function update(int $id, array $data): void
    {
        $current = self::find($id);
        if ($current === null) {
            throw new RuntimeException('User tidak ditemukan.');
        }

        $rules = [
            'name'    => ['required', 'max:150'],
            'email'   => ['required', 'email', "unique:users,email,{$id}"],
            'role_id' => ['required', 'numeric'],
        ];

        if (!empty($data['password'])) {
            $rules['password'] = ['min:12', 'confirmed'];
        }

        $validator = Validator::make($data)->validate($rules);
        if ($validator->fails()) {
            throw new InvalidArgumentException($validator->firstError() ?? 'Validasi edit user gagal.');
        }

        $db = Database::getInstance();
        $fields = [
            'name = :name',
            'email = :email',
            'role_id = :role_id',
            'is_active = :is_active',
        ];
        $bindings = [
            'name'      => trim((string) $data['name']),
            'email'     => strtolower(trim((string) $data['email'])),
            'role_id'   => (int) $data['role_id'],
            'is_active' => array_key_exists('is_active', $data) ? (int) (bool) $data['is_active'] : 0,
            'id'        => $id,
        ];

        if (!empty($data['password'])) {
            $fields[] = 'password_hash = :hash';
            $bindings['hash'] = password_hash((string) $data['password'], PASSWORD_DEFAULT);
        }

        $sql = 'UPDATE users SET ' . implode(', ', $fields) . ' WHERE id = :id';
        $db->execute($sql, $bindings);

        AuditService::log('user.update', 'user', $id, 'Memperbarui data pengguna: ' . $data['name'], $current, $bindings);
    }

    public static function softDelete(int $id): void
    {
        if ($id === Auth::id()) {
            throw new RuntimeException('Anda tidak dapat menghapus akun Anda sendiri.');
        }

        AuditService::softDelete('users', $id, 'Menghapus akun pengguna (ID: ' . $id . ')');
    }

    public static function getAllRoles(): array
    {
        return Database::getInstance()->fetchAll('SELECT id, slug, name, description FROM roles ORDER BY id ASC');
    }

    public static function getPermissionsGrouped(): array
    {
        $db = Database::getInstance();
        $perms = $db->fetchAll('SELECT id, slug, name, module FROM permissions ORDER BY module, id ASC');

        $grouped = [];
        foreach ($perms as $p) {
            $grouped[$p['module']][] = $p;
        }

        return $grouped;
    }

    public static function getRolePermissions(int $roleId): array
    {
        $rows = Database::getInstance()->fetchAll(
            'SELECT permission_id FROM role_permissions WHERE role_id = :role_id',
            ['role_id' => $roleId]
        );

        return array_map('intval', array_column($rows, 'permission_id'));
    }

    public static function syncRolePermissions(int $roleId, array $permissionIds): void
    {
        $db = Database::getInstance();
        $db->transaction(function (Database $db) use ($roleId, $permissionIds): void {
            $db->execute('DELETE FROM role_permissions WHERE role_id = :role_id', ['role_id' => $roleId]);

            $stmt = $db->pdo()->prepare('INSERT INTO role_permissions (role_id, permission_id) VALUES (:role_id, :permission_id)');
            foreach ($permissionIds as $pId) {
                if ((int) $pId > 0) {
                    $stmt->execute(['role_id' => $roleId, 'permission_id' => (int) $pId]);
                }
            }
        });

        AuditService::log('role.permissions_sync', 'role', $roleId, 'Memperbarui permission role ID: ' . $roleId);
    }
}
