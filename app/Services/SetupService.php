<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use PDO;
use RuntimeException;
use Throwable;

class SetupService
{
    public static function isInstalled(): bool
    {
        return is_file(BASE_PATH . '/storage/installed.lock')
            && is_file(BASE_PATH . '/config/database.php');
    }

    public static function testDatabase(array $config): array
    {
        return Database::testConnection($config);
    }

    /**
     * Menjalankan instalasi sistem secara menyeluruh.
     */
    public static function runInstall(array $dbParams, string $appUrl, array $devAccount): void
    {
        $dbHost = trim((string) ($dbParams['host'] ?? '127.0.0.1'));
        $dbPort = (int) ($dbParams['port'] ?? 3306);
        $dbName = trim((string) ($dbParams['database'] ?? 'erp-mna'));
        $dbUser = trim((string) ($dbParams['username'] ?? 'root'));
        $dbPass = (string) ($dbParams['password'] ?? '');

        // 1. Tes koneksi PDO
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $dbHost, $dbPort, $dbName);
        $pdo = new PDO($dsn, $dbUser, $dbPass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);

        // 2. Jalankan schema dan seeds jika tabel roles belum ada
        $checkTable = $pdo->query("SHOW TABLES LIKE 'roles'")->fetch();
        if (!$checkTable) {
            $schemaFile = BASE_PATH . '/database/migrations/001_schema.sql';
            $seedFile = BASE_PATH . '/database/seeds/001_initial_data.sql';

            if (is_file($schemaFile)) {
                $pdo->exec((string) file_get_contents($schemaFile));
            }
            if (is_file($seedFile)) {
                $pdo->exec((string) file_get_contents($seedFile));
            }
        }

        $materialOrdersMigration = BASE_PATH . '/database/migrations/002_material_orders.sql';
        if (is_file($materialOrdersMigration)) {
            $pdo->exec((string) file_get_contents($materialOrdersMigration));
        }

        $packageOrderDetailsMigration = BASE_PATH . '/database/migrations/003_package_order_details.sql';
        if (is_file($packageOrderDetailsMigration)) {
            $pdo->exec((string) file_get_contents($packageOrderDetailsMigration));
        }

        $orderVendorAndMapsMigration = BASE_PATH . '/database/migrations/004_order_vendor_and_maps.sql';
        if (is_file($orderVendorAndMapsMigration)) {
            $pdo->exec((string) file_get_contents($orderVendorAndMapsMigration));
        }

        // 3. Pastikan role Developer tersedia
        $roleId = $pdo->query("SELECT id FROM roles WHERE slug = 'developer' LIMIT 1")->fetchColumn();
        if (!$roleId) {
            $pdo->exec("INSERT INTO roles (slug, name, description) VALUES ('developer', 'Developer', 'Konfigurasi sistem & developer')");
            $roleId = (int) $pdo->lastInsertId();
        }

        // 4. Buat / Perbarui akun Developer utama
        $devEmail = strtolower(trim((string) ($devAccount['email'] ?? 'developer@erpmna.com')));
        $devName = trim((string) ($devAccount['name'] ?? 'Super Developer'));
        $devPass = (string) ($devAccount['password'] ?? '');
        $passwordHash = password_hash($devPass, PASSWORD_DEFAULT);

        $checkUser = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
        $checkUser->execute(['email' => $devEmail]);
        $existingId = $checkUser->fetchColumn();

        if ($existingId) {
            $upd = $pdo->prepare('UPDATE users SET role_id = :role_id, name = :name, password_hash = :hash, is_active = 1, deleted_at = NULL WHERE id = :id');
            $upd->execute([
                'role_id' => $roleId,
                'name'    => $devName,
                'hash'    => $passwordHash,
                'id'      => $existingId,
            ]);
        } else {
            $ins = $pdo->prepare('INSERT INTO users (role_id, name, email, password_hash, is_active) VALUES (:role_id, :name, :email, :hash, 1)');
            $ins->execute([
                'role_id' => $roleId,
                'name'    => $devName,
                'email'   => $devEmail,
                'hash'    => $passwordHash,
            ]);
        }

        // 5. Simpan App URL ke tabel system_settings
        $cleanUrl = rtrim(trim($appUrl), '/');
        $setAppUrl = $pdo->prepare("INSERT INTO system_settings (setting_group, setting_key, setting_value, is_encrypted, description)
                                    VALUES ('general', 'app_url', :val, 0, 'Base URL aplikasi')
                                    ON DUPLICATE KEY UPDATE setting_value = :val2");
        $setAppUrl->execute(['val' => $cleanUrl, 'val2' => $cleanUrl]);

        // 6. Tulis config/database.php
        $dbContent = sprintf(
            "<?php\n\ndeclare(strict_types=1);\n\nreturn [\n    'driver'    => 'mysql',\n    'host'      => '%s',\n    'port'      => %d,\n    'database'  => '%s',\n    'username'  => '%s',\n    'password'  => '%s',\n    'charset'   => 'utf8mb4',\n    'collation' => 'utf8mb4_unicode_ci',\n    'options'   => [\n        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,\n        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,\n        PDO::ATTR_EMULATE_PREPARES   => false,\n        PDO::ATTR_STRINGIFY_FETCHES  => false,\n    ],\n];\n",
            addslashes($dbHost),
            $dbPort,
            addslashes($dbName),
            addslashes($dbUser),
            addslashes($dbPass)
        );
        file_put_contents(BASE_PATH . '/config/database.php', $dbContent, LOCK_EX);

        // 7. Generate encryption key di config/security.php jika belum ada
        $secConfigFile = BASE_PATH . '/config/security.php';
        if (!is_file($secConfigFile)) {
            $key = 'base64:' . base64_encode(random_bytes(32));
            $secContent = sprintf(
                "<?php\n\ndeclare(strict_types=1);\n\nreturn [\n    'encryption_key' => '%s',\n    'cipher'         => 'aes-256-cbc',\n    'password' => [\n        'min_length' => 12,\n        'algo'       => PASSWORD_DEFAULT,\n    ],\n    'password_reset' => [\n        'ttl_minutes' => 30,\n    ],\n    'csrf' => [\n        'token_key'   => '_csrf_token',\n        'header_name' => 'X-CSRF-TOKEN',\n    ],\n    'session' => [\n        'name'             => 'ERP_MNA_SESSID',\n        'cookie_httponly'  => true,\n        'cookie_samesite'  => 'Lax',\n        'use_strict_mode'  => true,\n        'default_lifetime' => 480,\n    ],\n];\n",
                $key
            );
            file_put_contents($secConfigFile, $secContent, LOCK_EX);
        }

        // 8. Kunci installer
        $storageDir = BASE_PATH . '/storage';
        if (!is_dir($storageDir)) {
            @mkdir($storageDir, 0775, true);
        }
        file_put_contents($storageDir . '/installed.lock', 'INSTALLED_ON=' . date('Y-m-d H:i:s') . PHP_EOL . 'DEV_EMAIL=' . $devEmail . PHP_EOL, LOCK_EX);

        Logger::info('Instalasi ERP MNA berhasil diselesaikan untuk developer: ' . $devEmail);
    }
}
