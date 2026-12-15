<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

class Crypto
{
    private static ?array $securityConfig = null;

    private static function config(): array
    {
        if (self::$securityConfig === null) {
            $path = BASE_PATH . '/config/security.php';
            if (!is_file($path)) {
                throw new RuntimeException('File konfigurasi keamanan (config/security.php) tidak ditemukan.');
            }
            self::$securityConfig = require $path;
        }

        return self::$securityConfig;
    }

    private static function key(): string
    {
        $raw = (string) (self::config()['encryption_key'] ?? '');
        if (str_starts_with($raw, 'base64:')) {
            $decoded = base64_decode(substr($raw, 7), true);
            if ($decoded !== false && strlen($decoded) === 32) {
                return $decoded;
            }
        }

        if (strlen($raw) === 32) {
            return $raw;
        }

        throw new RuntimeException('Encryption key pada config/security.php tidak valid (harus 32 byte).');
    }

    public static function encrypt(?string $plainText): string
    {
        if ($plainText === null || $plainText === '') {
            return '';
        }

        $cipher = (string) (self::config()['cipher'] ?? 'aes-256-cbc');
        $key = self::key();
        $ivLength = openssl_cipher_iv_length($cipher);
        if ($ivLength === false || $ivLength <= 0) {
            throw new RuntimeException('Cipher enkripsi tidak didukung.');
        }

        $iv = random_bytes($ivLength);
        $encrypted = openssl_encrypt($plainText, $cipher, $key, OPENSSL_RAW_DATA, $iv);
        if ($encrypted === false) {
            throw new RuntimeException('Gagal mengenkripsi data.');
        }

        $ivB64 = base64_encode($iv);
        $valB64 = base64_encode($encrypted);
        $mac = hash_hmac('sha256', $ivB64 . '.' . $valB64, $key);

        $payload = json_encode([
            'iv'    => $ivB64,
            'value' => $valB64,
            'mac'   => $mac,
        ], JSON_UNESCAPED_SLASHES);

        return base64_encode((string) $payload);
    }

    public static function decrypt(?string $encodedPayload): string
    {
        if ($encodedPayload === null || $encodedPayload === '') {
            return '';
        }

        $json = base64_decode($encodedPayload, true);
        if ($json === false) {
            return '';
        }

        $data = json_decode($json, true);
        if (!is_array($data) || !isset($data['iv'], $data['value'], $data['mac'])) {
            return '';
        }

        $key = self::key();
        $expectedMac = hash_hmac('sha256', $data['iv'] . '.' . $data['value'], $key);
        if (!hash_equals($expectedMac, (string) $data['mac'])) {
            Logger::warning('Gagal verifikasi MAC saat dekripsi setting.');
            return '';
        }

        $iv = base64_decode((string) $data['iv'], true);
        $cipherText = base64_decode((string) $data['value'], true);
        if ($iv === false || $cipherText === false) {
            return '';
        }

        $cipher = (string) (self::config()['cipher'] ?? 'aes-256-cbc');
        $decrypted = openssl_decrypt($cipherText, $cipher, $key, OPENSSL_RAW_DATA, $iv);

        return $decrypted === false ? '' : $decrypted;
    }

    public static function mask(?string $secret, int $visibleEnd = 4): string
    {
        if ($secret === null || $secret === '') {
            return '';
        }

        $len = strlen($secret);
        if ($len <= $visibleEnd) {
            return str_repeat('•', $len);
        }

        return str_repeat('•', min(12, $len - $visibleEnd)) . substr($secret, -$visibleEnd);
    }
}