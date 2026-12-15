<?php

declare(strict_types=1);

use App\Core\Database;
use App\Core\Logger;
use App\Core\Response;
use App\Core\Session;

if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__));
}

// 1. Autoloader ringan untuk namespace App\ -> app/
spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relativeClass = substr($class, strlen($prefix));
    $file = BASE_PATH . '/app/' . str_replace('\\', '/', $relativeClass) . '.php';

    if (is_file($file)) {
        require_once $file;
    }
});

// 2. Muat file helper jika tersedia
foreach (['format.php', 'validator.php'] as $helperFile) {
    $helperPath = BASE_PATH . '/app/Helpers/' . $helperFile;
    if (is_file($helperPath)) {
        require_once $helperPath;
    }
}

// 3. Global Error & Exception Handler
error_reporting(E_ALL);
ini_set('display_errors', '0');

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

set_exception_handler(static function (Throwable $e): void {
    Logger::error($e->getMessage(), [
        'file' => $e->getFile(),
        'line' => $e->getLine(),
        'uri'  => $_SERVER['REQUEST_URI'] ?? 'CLI',
    ]);

    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, 'Error: ' . $e->getMessage() . PHP_EOL);
        exit(1);
    }

    Response::abort(500, 'Terjadi kesalahan sistem. Detail kesalahan telah dicatat ke error log.');
});

// 4. Cek status instalasi (/setup.php)
$isInstalled = is_file(BASE_PATH . '/storage/installed.lock')
    && is_file(BASE_PATH . '/config/database.php');

$currentScript = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));

if (!$isInstalled && PHP_SAPI !== 'cli' && $currentScript !== 'setup.php') {
    Response::redirect('/setup.php');
}

// 5. Terapkan Timezone & Session Lifetime dari Database (tabel system_settings)
$timezone = 'Asia/Jakarta';
$sessionLifetimeMinutes = 480;

if ($isInstalled) {
    try {
        $rows = Database::getInstance()->fetchAll(
            "SELECT setting_key, setting_value
             FROM system_settings
             WHERE setting_key IN ('timezone', 'session_lifetime_minutes')"
        );

        foreach ($rows as $row) {
            if ($row['setting_key'] === 'timezone' && !empty($row['setting_value'])) {
                $timezone = (string) $row['setting_value'];
            }
            if ($row['setting_key'] === 'session_lifetime_minutes' && is_numeric($row['setting_value'])) {
                $sessionLifetimeMinutes = max(15, (int) $row['setting_value']);
            }
        }
    } catch (Throwable $e) {
        // Fallback aman jika DB bermasalah agar halaman diagnosa/error tetap bisa berjalan
        Logger::warning('Gagal memuat system_settings saat bootstrap: ' . $e->getMessage());
    }
}

if (@date_default_timezone_set($timezone) === false) {
    date_default_timezone_set('Asia/Jakarta');
}

// 6. Mulai Session Persisten
if (PHP_SAPI !== 'cli') {
    Session::start($sessionLifetimeMinutes);
}