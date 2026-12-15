<?php

declare(strict_types=1);

namespace App\Helpers;

use App\Core\Database;

class Validator
{
    private array $data;
    private array $errors = [];

    public function __construct(array $data)
    {
        $this->data = $data;
    }

    public static function make(array $data): self
    {
        return new self($data);
    }

    /**
     * Memvalidasi aturan dalam format array:
     * [
     *    'email'    => ['required', 'email'],
     *    'password' => ['required', 'min:12'],
     * ]
     */
    public function validate(array $rules): self
    {
        foreach ($rules as $field => $fieldRules) {
            $value = $this->data[$field] ?? null;

            foreach ($fieldRules as $rule) {
                $params = [];
                if (str_contains($rule, ':')) {
                    [$ruleName, $paramStr] = explode(':', $rule, 2);
                    $params = explode(',', $paramStr);
                } else {
                    $ruleName = $rule;
                }

                $this->applyRule($field, $value, $ruleName, $params);
            }
        }

        return $this;
    }

    public function passes(): bool
    {
        return empty($this->errors);
    }

    public function fails(): bool
    {
        return !$this->passes();
    }

    public function errors(): array
    {
        return $this->errors;
    }

    public function firstError(): ?string
    {
        if (empty($this->errors)) {
            return null;
        }

        $firstField = array_key_first($this->errors);
        return $this->errors[$firstField][0] ?? null;
    }

    public function addError(string $field, string $message): void
    {
        $this->errors[$field][] = $message;
    }

    private function applyRule(string $field, mixed $value, string $rule, array $params): void
    {
        $label = $this->prettifyLabel($field);

        switch ($rule) {
            case 'required':
                if ($value === null || (is_string($value) && trim($value) === '') || (is_array($value) && empty($value))) {
                    $this->addError($field, "Kolom {$label} wajib diisi.");
                }
                break;

            case 'email':
                if ($value !== null && $value !== '' && !filter_var((string) $value, FILTER_VALIDATE_EMAIL)) {
                    $this->addError($field, "Format {$label} tidak valid.");
                }
                break;

            case 'min':
                $min = (int) ($params[0] ?? 0);
                if (is_string($value) && mb_strlen($value) < $min) {
                    $this->addError($field, "{$label} minimal harus terdiri dari {$min} karakter.");
                } elseif (is_numeric($value) && (float) $value < $min) {
                    $this->addError($field, "Nilai {$label} minimal {$min}.");
                }
                break;

            case 'max':
                $max = (int) ($params[0] ?? 0);
                if (is_string($value) && mb_strlen($value) > $max) {
                    $this->addError($field, "{$label} maksimal {$max} karakter.");
                } elseif (is_numeric($value) && (float) $value > $max) {
                    $this->addError($field, "Nilai {$label} maksimal {$max}.");
                }
                break;

            case 'numeric':
                if ($value !== null && $value !== '' && !is_numeric($value)) {
                    $this->addError($field, "{$label} harus berupa angka.");
                }
                break;

            case 'url':
                if ($value !== null && $value !== '' && !filter_var((string) $value, FILTER_VALIDATE_URL)) {
                    $this->addError($field, "Tautan {$label} tidak valid.");
                }
                break;

            case 'maps_url':
                if ($value !== null && $value !== '') {
                    $str = (string) $value;
                    $isGoogleMaps = str_contains($str, 'google.com/maps')
                        || str_contains($str, 'maps.google.com')
                        || str_contains($str, 'maps.app.goo.gl')
                        || str_contains($str, 'goo.gl/maps');

                    if (!filter_var($str, FILTER_VALIDATE_URL) || !$isGoogleMaps) {
                        $this->addError($field, "Tautan harus berupa link Google Maps yang valid (contoh: https://maps.app.goo.gl/...).");
                    }
                }
                break;

            case 'confirmed':
                $confirmationField = $field . '_confirmation';
                $confirmationValue = $this->data[$confirmationField] ?? null;
                if ($value !== $confirmationValue) {
                    $this->addError($field, "Konfirmasi {$label} tidak cocok.");
                }
                break;

            case 'unique':
                // Format: unique:table,column[,ignore_id]
                $table = $params[0] ?? '';
                $column = $params[1] ?? $field;
                $ignoreId = $params[2] ?? null;

                if ($value !== null && $value !== '' && $table !== '') {
                    $sql = "SELECT COUNT(*) FROM `{$table}` WHERE `{$column}` = :val AND deleted_at IS NULL";
                    $bindings = ['val' => $value];

                    if ($ignoreId !== null && (int) $ignoreId > 0) {
                        $sql .= ' AND id != :ignore_id';
                        $bindings['ignore_id'] = (int) $ignoreId;
                    }

                    $count = (int) Database::getInstance()->fetchColumn($sql, $bindings);
                    if ($count > 0) {
                        $this->addError($field, "{$label} tersebut sudah digunakan. Silakan gunakan yang lain.");
                    }
                }
                break;
        }
    }

    private function prettifyLabel(string $field): string
    {
        $replacements = [
            'name'                     => 'Nama',
            'email'                    => 'Email',
            'password'                 => 'Password',
            'password_confirmation'    => 'Konfirmasi Password',
            'phone'                    => 'Nomor Telepon',
            'code'                     => 'Kode',
            'container_code'           => 'Kode Kontainer',
            'location'                 => 'Lokasi',
            'recipient_name'           => 'Nama Penerima',
            'destination_address'      => 'Alamat Tujuan',
            'google_maps_url'          => 'Tautan Google Maps',
            'estimated_shipping_cost'  => 'Estimasi Ongkir',
            'actual_shipping_cost'     => 'Ongkir Aktual',
            'invoice_number'           => 'Nomor Faktur',
            'quantity'                 => 'Jumlah',
            'po_number'                => 'Nomor PO',
        ];

        if (isset($replacements[$field])) {
            return $replacements[$field];
        }

        return ucwords(str_replace(['_', '-'], ' ', $field));
    }
}