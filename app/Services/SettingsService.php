<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Crypto;
use App\Core\Database;
use App\Core\Logger;
use Throwable;

class SettingsService
{
    private static array $cache = [];

    /**
     * Mengambil seluruh setting, dikelompokkan berdasarkan setting_group.
     */
    public static function getAll(): array
    {
        $db = Database::getInstance();
        $rows = $db->fetchAll('SELECT setting_group, setting_key, setting_value, is_encrypted, description FROM system_settings ORDER BY setting_group, id ASC');

        $grouped = [];
        foreach ($rows as $row) {
            $val = (string) ($row['setting_value'] ?? '');
            if ((int) $row['is_encrypted'] === 1 && $val !== '') {
                $val = Crypto::decrypt($val);
            }

            $grouped[$row['setting_group']][$row['setting_key']] = [
                'value'        => $val,
                'is_encrypted' => (bool) $row['is_encrypted'],
                'description'  => $row['description'],
            ];
            self::$cache[$row['setting_key']] = $val;
        }

        return $grouped;
    }

    /**
     * Mengambil 1 nilai setting berdasarkan kuncinya.
     */
    public static function get(string $key, ?string $default = null): ?string
    {
        if (array_key_exists($key, self::$cache)) {
            return self::$cache[$key] ?? $default;
        }

        try {
            $db = Database::getInstance();
            $row = $db->fetch('SELECT setting_value, is_encrypted FROM system_settings WHERE setting_key = :k LIMIT 1', ['k' => $key]);

            if ($row === null) {
                return $default;
            }

            $val = (string) ($row['setting_value'] ?? '');
            if ((int) $row['is_encrypted'] === 1 && $val !== '') {
                $val = Crypto::decrypt($val);
            }

            self::$cache[$key] = $val;
            return $val !== '' ? $val : $default;
        } catch (Throwable $e) {
            Logger::warning('Gagal membaca setting ' . $key . ': ' . $e->getMessage());
            return $default;
        }
    }

    /**
     * Menyimpan / memperbarui nilai setting.
     */
    public static function set(string $key, ?string $value, ?string $group = null, ?bool $isEncrypted = null, ?string $description = null): void
    {
        $db = Database::getInstance();
        $current = $db->fetch('SELECT id, setting_group, is_encrypted FROM system_settings WHERE setting_key = :k LIMIT 1', ['k' => $key]);

        $finalGroup = $group ?? ($current['setting_group'] ?? 'general');
        $finalEncrypted = $isEncrypted !== null ? (int) $isEncrypted : (int) ($current['is_encrypted'] ?? 0);

        $storedValue = $value ?? '';
        if ($finalEncrypted === 1 && $storedValue !== '') {
            $storedValue = Crypto::encrypt($storedValue);
        }

        $userId = Auth::id();

        if ($current) {
            $db->execute(
                'UPDATE system_settings SET setting_value = :val, updated_by = :uid, updated_at = NOW() WHERE setting_key = :k',
                [
                    'val' => $storedValue,
                    'uid' => $userId,
                    'k'   => $key,
                ]
            );
        } else {
            $db->execute(
                'INSERT INTO system_settings (setting_group, setting_key, setting_value, is_encrypted, description, updated_by)
                 VALUES (:grp, :k, :val, :enc, :desc, :uid)',
                [
                    'grp'  => $finalGroup,
                    'k'    => $key,
                    'val'  => $storedValue,
                    'enc'  => $finalEncrypted,
                    'desc' => $description,
                    'uid'  => $userId,
                ]
            );
        }

        self::$cache[$key] = $value;
    }

    /**
     * Update konfigurasi batch dari formulir /developer.php.
     */
    public static function updateMany(array $settings): void
    {
        foreach ($settings as $key => $val) {
            // Jangan timpa secret jika input dikirim bertanda masking '••••'
            if (is_string($val) && str_starts_with($val, '••••')) {
                continue;
            }
            self::set((string) $key, is_scalar($val) ? (string) $val : null);
        }
    }
}