<?php

declare(strict_types=1);

namespace App\Core;

class Csrf
{
    private static function tokenKey(): string
    {
        $secPath = BASE_PATH . '/config/security.php';
        $sec = is_file($secPath) ? require $secPath : [];
        return (string) ($sec['csrf']['token_key'] ?? '_csrf_token');
    }

    public static function token(): string
    {
        $key = self::tokenKey();
        $existing = Session::get($key);

        if (!is_string($existing) || strlen($existing) < 32) {
            $existing = bin2hex(random_bytes(32));
            Session::set($key, $existing);
        }

        return $existing;
    }

    public static function rotate(): string
    {
        $key = self::tokenKey();
        $newToken = bin2hex(random_bytes(32));
        Session::set($key, $newToken);
        return $newToken;
    }

    public static function field(): string
    {
        $key = self::tokenKey();
        $token = self::token();

        return sprintf(
            '<input type="hidden" name="%s" value="%s">',
            htmlspecialchars($key, ENT_QUOTES, 'UTF-8'),
            htmlspecialchars($token, ENT_QUOTES, 'UTF-8')
        );
    }

    public static function verify(?string $submittedToken = null): bool
    {
        $key = self::tokenKey();
        $sessionToken = Session::get($key);

        if (!is_string($sessionToken) || $sessionToken === '') {
            return false;
        }

        if ($submittedToken === null) {
            $submittedToken = $_POST[$key]
                ?? $_SERVER['HTTP_X_CSRF_TOKEN']
                ?? null;
        }

        if (!is_string($submittedToken) || $submittedToken === '') {
            return false;
        }

        return hash_equals($sessionToken, $submittedToken);
    }

    public static function verifyOrFail(): void
    {
        if (!self::verify()) {
            Logger::warning('Validasi CSRF gagal.', [
                'uri' => $_SERVER['REQUEST_URI'] ?? '',
                'ip'  => $_SERVER['REMOTE_ADDR'] ?? '',
            ]);

            if (Response::isApiRequest()) {
                Response::json([
                    'ok'      => false,
                    'message' => 'Sesi keamanan (CSRF token) tidak valid atau telah kedaluwarsa. Muat ulang halaman dan coba lagi.',
                ], 419);
            }

            Response::abort(403, 'Permintaan ditolak: CSRF token tidak valid atau sesi kedaluwarsa. Silakan muat ulang halaman.');
        }
    }
}