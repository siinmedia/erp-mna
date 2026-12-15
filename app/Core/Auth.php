<?php

declare(strict_types=1);

namespace App\Core;

use Throwable;

class Auth
{
    private const SESSION_USER_ID = '_auth_user_id';
    private static ?array $cachedUser = null;
    private static ?array $cachedPermissions = null;

    /**
     * Proses login menggunakan email & password. Role diambil otomatis dari database.
     */
    public static function attempt(string $email, string $password): array
    {
        $normalizedEmail = strtolower(trim($email));
        if ($normalizedEmail === '' || $password === '') {
            return ['ok' => false, 'message' => 'Email dan password wajib diisi.'];
        }

        $db = Database::getInstance();
        $user = $db->fetch(
            'SELECT u.id, u.role_id, u.name, u.email, u.password_hash, u.is_active, u.deleted_at,
                    r.slug AS role_slug, r.name AS role_name
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             WHERE u.email = :email
             LIMIT 1',
            ['email' => $normalizedEmail]
        );

        if ($user === null || $user['deleted_at'] !== null) {
            return ['ok' => false, 'message' => 'Email atau password tidak sesuai.'];
        }

        if ((int) $user['is_active'] !== 1) {
            return ['ok' => false, 'message' => 'Akun Anda sedang dinonaktifkan. Hubungi Manager atau Developer.'];
        }

        if (!password_verify($password, (string) $user['password_hash'])) {
            return ['ok' => false, 'message' => 'Email atau password tidak sesuai.'];
        }

        // Upgrade hash password otomatis jika algoritma PHP terbaru tersedia
        if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
            $newHash = password_hash($password, PASSWORD_DEFAULT);
            $db->execute('UPDATE users SET password_hash = :hash WHERE id = :id', [
                'hash' => $newHash,
                'id'   => (int) $user['id'],
            ]);
        }

        $db->execute('UPDATE users SET last_login_at = NOW() WHERE id = :id', [
            'id' => (int) $user['id'],
        ]);

        Session::regenerate(true);
        Csrf::rotate();
        Session::set(self::SESSION_USER_ID, (int) $user['id']);

        self::$cachedUser = null;
        self::$cachedPermissions = null;

        try {
            $db->execute(
                'INSERT INTO activity_logs (user_id, action, entity_type, entity_id, description, ip_address, user_agent)
                 VALUES (:user_id, :action, :entity_type, :entity_id, :description, :ip, :ua)',
                [
                    'user_id'     => (int) $user['id'],
                    'action'      => 'auth.login',
                    'entity_type' => 'user',
                    'entity_id'   => (int) $user['id'],
                    'description' => sprintf('User %s (%s) login ke sistem', $user['name'], $user['role_name']),
                    'ip'          => $_SERVER['REMOTE_ADDR'] ?? null,
                    'ua'          => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
                ]
            );
        } catch (Throwable $e) {
            Logger::warning('Gagal mencatat activity_logs saat login: ' . $e->getMessage());
        }

        return ['ok' => true, 'user' => self::user()];
    }

    public static function logout(): void
    {
        $user = self::user();
        if ($user !== null) {
            try {
                Database::getInstance()->execute(
                    'INSERT INTO activity_logs (user_id, action, entity_type, entity_id, description, ip_address, user_agent)
                     VALUES (:user_id, :action, :entity_type, :entity_id, :description, :ip, :ua)',
                    [
                        'user_id'     => (int) $user['id'],
                        'action'      => 'auth.logout',
                        'entity_type' => 'user',
                        'entity_id'   => (int) $user['id'],
                        'description' => sprintf('User %s logout dari sistem', $user['name']),
                        'ip'          => $_SERVER['REMOTE_ADDR'] ?? null,
                        'ua'          => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
                    ]
                );
            } catch (Throwable $e) {
                Logger::warning('Gagal mencatat activity_logs saat logout: ' . $e->getMessage());
            }
        }

        self::$cachedUser = null;
        self::$cachedPermissions = null;
        Session::destroy();
    }

    public static function id(): ?int
    {
        $id = Session::get(self::SESSION_USER_ID);
        return is_numeric($id) && (int) $id > 0 ? (int) $id : null;
    }

    public static function user(): ?array
    {
        if (self::$cachedUser !== null) {
            return self::$cachedUser;
        }

        $userId = self::id();
        if ($userId === null) {
            return null;
        }

        $user = Database::getInstance()->fetch(
            'SELECT u.id, u.role_id, u.name, u.email, u.is_active, u.last_login_at,
                    r.slug AS role_slug, r.name AS role_name
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             WHERE u.id = :id AND u.deleted_at IS NULL AND u.is_active = 1
             LIMIT 1',
            ['id' => $userId]
        );

        if ($user === null) {
            // User dinonaktifkan/dihapus saat session masih ada
            Session::forget(self::SESSION_USER_ID);
            return null;
        }

        self::$cachedUser = $user;
        return self::$cachedUser;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function roleSlug(): ?string
    {
        return self::user()['role_slug'] ?? null;
    }

    public static function permissions(): array
    {
        if (self::$cachedPermissions !== null) {
            return self::$cachedPermissions;
        }

        $user = self::user();
        if ($user === null) {
            self::$cachedPermissions = [];
            return [];
        }

        $rows = Database::getInstance()->fetchAll(
            'SELECT p.slug
             FROM role_permissions rp
             INNER JOIN permissions p ON p.id = rp.permission_id
             WHERE rp.role_id = :role_id',
            ['role_id' => (int) $user['role_id']]
        );

        self::$cachedPermissions = array_values(array_column($rows, 'slug'));
        return self::$cachedPermissions;
    }

    public static function hasPermission(string $permissionSlug): bool
    {
        return in_array($permissionSlug, self::permissions(), true);
    }

    public static function requireAuth(): void
    {
        if (self::check()) {
            return;
        }

        if (Response::isApiRequest()) {
            Response::json([
                'ok'      => false,
                'message' => 'Sesi Anda telah berakhir. Silakan login kembali.',
            ], 401);
        }

        Session::flash('warning', 'Silakan login terlebih dahulu untuk mengakses halaman tersebut.');
        Response::redirect('/login.php');
    }

    public static function requireGuest(): void
    {
        if (self::check()) {
            Response::redirect('/dashboard.php');
        }
    }
}