<?php

declare(strict_types=1);

/**
 * ERP MNA - Entry Point Dispatcher
 * Mengarahkan pengunjung ke halaman yang sesuai berdasarkan status instalasi dan autentikasi.
 */

define('BASE_PATH', dirname(__DIR__));

// Cek apakah sistem sudah terinstal
$isInstalled = is_file(BASE_PATH . '/storage/installed.lock')
    && is_file(BASE_PATH . '/config/database.php');

if (!$isInstalled) {
    header('Location: setup.php', true, 302);
    exit;
}

// Muat bootstrap sistem
require_once BASE_PATH . '/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Response;

if (Auth::check()) {
    Response::redirect('/dashboard.php');
} else {
    Response::redirect('/login.php');
}
