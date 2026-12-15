<?php

declare(strict_types=1);

namespace App\Core;

class Logger
{
    public static function log(string $channel, string $level, string $message, array $context = []): void
    {
        $logDir = BASE_PATH . '/storage/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0775, true);
        }

        $safeChannel = preg_replace('/[^a-zA-Z0-9_-]/', '', $channel) ?: 'error';
        $file = $logDir . '/' . $safeChannel . '.log';

        $timestamp = date('Y-m-d H:i:s');
        $levelUpper = strtoupper($level);
        $contextJson = $context !== []
            ? ' | ' . json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : '';

        $line = sprintf("[%s] [%s] %s%s\n", $timestamp, $levelUpper, $message, $contextJson);
        @file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
    }

    public static function error(string $message, array $context = []): void
    {
        self::log('error', 'ERROR', $message, $context);
    }

    public static function warning(string $message, array $context = []): void
    {
        self::log('error', 'WARNING', $message, $context);
    }

    public static function info(string $message, array $context = []): void
    {
        self::log('error', 'INFO', $message, $context);
    }

    public static function sync(string $level, string $message, array $context = []): void
    {
        self::log('sync', $level, $message, $context);
    }

    public static function brevo(string $level, string $message, array $context = []): void
    {
        self::log('brevo', $level, $message, $context);
    }

    /**
     * Membaca N baris terakhir dari file log (untuk halaman Developer Setup).
     */
    public static function tail(string $channel = 'error', int $lines = 100): array
    {
        $safeChannel = preg_replace('/[^a-zA-Z0-9_-]/', '', $channel) ?: 'error';
        $file = BASE_PATH . '/storage/logs/' . $safeChannel . '.log';

        if (!is_file($file) || !is_readable($file)) {
            return [];
        }

        $content = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($content) || $content === []) {
            return [];
        }

        return array_slice($content, -max(1, $lines));
    }
}