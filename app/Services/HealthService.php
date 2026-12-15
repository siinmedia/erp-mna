<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use Throwable;

class HealthService
{
    /**
     * Memeriksa seluruh indikator kesehatan sistem ERP MNA.
     */
    public static function checkAll(): array
    {
        return [
            'database'    => self::checkDatabase(),
            'sse'         => self::checkSse(),
            'storage'     => self::checkStorage(),
            'environment' => self::checkEnvironment(),
            'brevo'       => self::checkBrevoConfig(),
            'lead_sync'   => self::checkLeadSyncConfig(),
        ];
    }

    public static function checkDatabase(): array
    {
        return Database::testConnection();
    }

    public static function checkSse(): array
    {
        try {
            $available = Database::getInstance()->fetchColumn("SHOW TABLES LIKE 'realtime_events'") !== false;

            return [
                'ok' => $available,
                'message' => $available
                    ? 'Antrean notifikasi real-time tersedia.'
                    : 'Tabel antrean notifikasi belum tersedia.',
            ];
        } catch (Throwable $e) {
            Logger::error('Pemeriksaan antrean notifikasi gagal: ' . $e->getMessage());

            return [
                'ok' => false,
                'message' => 'Antrean notifikasi tidak dapat diperiksa.',
            ];
        }
    }

    public static function checkStorage(): array
    {
        $logDir = BASE_PATH . '/storage/logs';
        $configDir = BASE_PATH . '/config';

        $isLogsWritable = is_dir($logDir) && is_writable($logDir);
        $isConfigWritable = is_dir($configDir) && is_writable($configDir);

        $freeBytes = @disk_free_space(BASE_PATH);
        $freeMb = $freeBytes !== false ? round($freeBytes / 1024 / 1024, 2) : 0;

        return [
            'ok'                 => $isLogsWritable && $isConfigWritable,
            'logs_writable'      => $isLogsWritable,
            'config_writable'    => $isConfigWritable,
            'free_disk_space_mb' => $freeMb,
            'message'            => ($isLogsWritable && $isConfigWritable)
                ? 'Direktori storage dan config memiliki izin tulis yang aman.'
                : 'Peringatan: Direktori storage/logs atau config tidak dapat ditulis oleh web server.',
        ];
    }

    public static function checkEnvironment(): array
    {
        $requiredExtensions = ['pdo', 'pdo_mysql', 'openssl', 'mbstring', 'json', 'curl'];
        $missing = [];

        foreach ($requiredExtensions as $ext) {
            if (!extension_loaded($ext)) {
                $missing[] = $ext;
            }
        }

        $phpVersion = PHP_VERSION;
        $isPhpOk = version_compare($phpVersion, '8.1.0', '>=');

        return [
            'ok'          => $isPhpOk && empty($missing),
            'php_version' => $phpVersion,
            'missing_ext' => $missing,
            'message'     => empty($missing)
                ? "PHP {$phpVersion} memenuhi seluruh dependensi ekstensi."
                : 'Ekstensi PHP berikut belum terpasang: ' . implode(', ', $missing),
        ];
    }

    public static function checkBrevoConfig(): array
    {
        $apiKey = SettingsService::get('brevo_api_key');
        $sender = SettingsService::get('brevo_sender_email');

        $isConfigured = !empty($apiKey) && !empty($sender) && filter_var($sender, FILTER_VALIDATE_EMAIL);

        return [
            'ok'           => (bool) $isConfigured,
            'configured'   => (bool) $isConfigured,
            'sender_email' => $sender ?: '(belum diatur)',
            'message'      => $isConfigured
                ? 'Konfigurasi Brevo siap digunakan untuk kirim email reset password.'
                : 'Brevo API Key atau Email Pengirim belum lengkap diisi.',
        ];
    }

    public static function checkLeadSyncConfig(): array
    {
        $url = SettingsService::get('lead_endpoint_url');
        $token = SettingsService::get('lead_endpoint_token');
        $lastSync = SettingsService::get('lead_last_sync_at');

        $isConfigured = !empty($url) && filter_var($url, FILTER_VALIDATE_URL);

        return [
            'ok'           => (bool) $isConfigured,
            'endpoint_url' => $url ?: '(belum diatur)',
            'has_token'    => !empty($token),
            'last_sync_at' => $lastSync ?: 'Belum pernah sinkronisasi',
            'message'      => $isConfigured
                ? 'Endpoint sinkronisasi data lead terkonfigurasi.'
                : 'URL Endpoint lead eksternal belum diatur.',
        ];
    }

    public static function getLatestLogs(string $channel = 'error', int $lines = 80): array
    {
        return Logger::tail($channel, $lines);
    }
}
