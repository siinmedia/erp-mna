<?php

declare(strict_types=1);

namespace App\Core;

class Session
{
    private const FLASH_KEY = '_erp_flash';
    private const OLD_INPUT_KEY = '_erp_old_input';
    private const ERRORS_KEY = '_erp_errors';

    public static function start(?int $lifetimeMinutes = null): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $secPath = BASE_PATH . '/config/security.php';
        $sec = is_file($secPath) ? require $secPath : [];
        $sessionCfg = $sec['session'] ?? [];

        $minutes = $lifetimeMinutes ?? (int) ($sessionCfg['default_lifetime'] ?? 480);
        $lifetimeSeconds = max(300, $minutes * 60);

        ini_set('session.gc_maxlifetime', (string) $lifetimeSeconds);
        ini_set('session.use_strict_mode', ($sessionCfg['use_strict_mode'] ?? true) ? '1' : '0');

        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['SERVER_PORT'] ?? null) == 443);

        session_name((string) ($sessionCfg['name'] ?? 'ERP_MNA_SESSID'));
        session_set_cookie_params([
            'lifetime' => $lifetimeSeconds,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $isHttps,
            'httponly' => (bool) ($sessionCfg['cookie_httponly'] ?? true),
            'samesite' => (string) ($sessionCfg['cookie_samesite'] ?? 'Lax'),
        ]);

        session_start();
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function has(string $key): bool
    {
        return array_key_exists($key, $_SESSION);
    }

    public static function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public static function regenerate(bool $deleteOldSession = true): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id($deleteOldSession);
        }
    }

    public static function destroy(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }

        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }

        session_destroy();
    }

    public static function flash(string $type, string $message): void
    {
        $flashes = $_SESSION[self::FLASH_KEY] ?? [];
        $flashes[] = [
            'type'    => $type, // 'success', 'error', 'warning', 'info'
            'message' => $message,
        ];
        $_SESSION[self::FLASH_KEY] = $flashes;
    }

    public static function pullFlashes(): array
    {
        $flashes = $_SESSION[self::FLASH_KEY] ?? [];
        unset($_SESSION[self::FLASH_KEY]);
        return is_array($flashes) ? $flashes : [];
    }

    public static function flashOldInput(array $input): void
    {
        unset($input['password'], $input['password_confirmation'], $input['_csrf_token']);
        $_SESSION[self::OLD_INPUT_KEY] = $input;
    }

    public static function old(string $key, mixed $default = ''): mixed
    {
        return $_SESSION[self::OLD_INPUT_KEY][$key] ?? $default;
    }

    public static function clearOldInput(): void
    {
        unset($_SESSION[self::OLD_INPUT_KEY]);
    }

    public static function flashErrors(array $errors): void
    {
        $_SESSION[self::ERRORS_KEY] = $errors;
    }

    public static function getErrors(): array
    {
        return $_SESSION[self::ERRORS_KEY] ?? [];
    }

    public static function error(string $field): ?string
    {
        return $_SESSION[self::ERRORS_KEY][$field] ?? null;
    }

    public static function clearErrors(): void
    {
        unset($_SESSION[self::ERRORS_KEY]);
    }
}