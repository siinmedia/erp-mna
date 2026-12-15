<?php

declare(strict_types=1);

return [
    // Format 'base64:...' dengan panjang decoded tepat 32 byte (256 bit)
    'encryption_key' => 'base64:M0p6YlQ4eVJ3SzJxVm45UFRwN1h3UjV6WTJLbU40UWY=',
    'cipher'         => 'aes-256-cbc',

    // Kebijakan Password (sesuai dokumen: minimal 12 karakter)
    'password' => [
        'min_length' => 12,
        'algo'       => PASSWORD_DEFAULT,
    ],

    // Token Reset Password (Forgot Password via Brevo)
    'password_reset' => [
        'ttl_minutes' => 30,
    ],

    // Proteksi CSRF
    'csrf' => [
        'token_key'   => '_csrf_token',
        'header_name' => 'X-CSRF-TOKEN',
    ],

    // Konfigurasi Session Persisten & Aman
    'session' => [
        'name'             => 'ERP_MNA_SESSID',
        'cookie_httponly'  => true,
        'cookie_samesite'  => 'Lax',
        'use_strict_mode'  => true,
        'default_lifetime' => 480, // menit (fallback jika setting DB belum terbaca)
    ],
];
