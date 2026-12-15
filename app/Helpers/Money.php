<?php

declare(strict_types=1);

namespace App\Helpers;

use InvalidArgumentException;

final class Money
{
    public static function parse(mixed $value, string $label = 'Nominal', bool $nullable = false): ?float
    {
        $raw = trim((string) ($value ?? ''));
        if ($raw === '') {
            if ($nullable) {
                return null;
            }
            throw new InvalidArgumentException($label . ' wajib diisi.');
        }

        if (!preg_match('/^(?:[0-9]+|[0-9]{1,3}(?:\.[0-9]{3})+)$/D', $raw)) {
            throw new InvalidArgumentException($label . ' harus berupa angka rupiah, contoh 4.000.000.');
        }

        $amount = (float) str_replace('.', '', $raw);
        if (!is_finite($amount) || $amount < 0) {
            throw new InvalidArgumentException($label . ' harus bernilai nol atau lebih.');
        }
        return $amount;
    }

    public static function formatInput(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        return number_format((float) $value, 0, ',', '.');
    }
}
