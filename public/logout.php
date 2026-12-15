<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Response;
use App\Core\Session;

// Hanya izinkan logout via request POST dengan token CSRF yang valid
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::verifyOrFail();
}

Auth::logout();

Session::start();
Session::flash('success', 'Anda telah berhasil keluar dari sistem ERP MNA.');
Response::redirect('/login.php');
