<?php

declare(strict_types=1);

namespace App\Helpers;

use App\Core\Response;

if (!function_exists('App\Helpers\rupiah')) {
    /**
     * Format angka ke format mata uang Rupiah (contoh: Rp 1.500.000).
     */
    function rupiah(float|int|string|null $amount, bool $withPrefix = true): string
    {
        if ($amount === null || $amount === '') {
            return $withPrefix ? 'Rp 0' : '0';
        }

        $numeric = (float) $amount;
        $formatted = number_format($numeric, 0, ',', '.');

        return $withPrefix ? 'Rp ' . $formatted : $formatted;
    }
}

if (!function_exists('App\Helpers\tgl_indo')) {
    /**
     * Format tanggal ke standar Indonesia (contoh: 24 November 2026 atau 24 Nov 2026, 09:30 WIB).
     */
    function tgl_indo(?string $datetime, bool $withTime = false, bool $shortMonth = false): string
    {
        if ($datetime === null || trim($datetime) === '' || $datetime === '0000-00-00 00:00:00' || $datetime === '0000-00-00') {
            return '-';
        }

        $timestamp = strtotime($datetime);
        if ($timestamp === false) {
            return '-';
        }

        $bulanFull = [
            1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
        ];

        $bulanShort = [
            1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
            'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
        ];

        $day = date('j', $timestamp);
        $monthNum = (int) date('n', $timestamp);
        $year = date('Y', $timestamp);

        $monthName = $shortMonth ? ($bulanShort[$monthNum] ?? '') : ($bulanFull[$monthNum] ?? '');
        $dateStr = sprintf('%02d %s %s', $day, $monthName, $year);

        if ($withTime) {
            $dateStr .= ' ' . date('H:i', $timestamp) . ' WIB';
        }

        return $dateStr;
    }
}

if (!function_exists('App\Helpers\tgl_relative')) {
    /**
     * Format waktu relatif (contoh: "5 menit yang lalu", "2 jam yang lalu").
     */
    function tgl_relative(?string $datetime): string
    {
        if ($datetime === null || trim($datetime) === '') {
            return '-';
        }

        $timestamp = strtotime($datetime);
        if ($timestamp === false) {
            return '-';
        }

        $diff = time() - $timestamp;

        if ($diff < 60) {
            return 'Baru saja';
        }

        $intervals = [
            31536000 => 'tahun',
            2592000  => 'bulan',
            604800   => 'minggu',
            86400    => 'hari',
            3600     => 'jam',
            60       => 'menit',
        ];

        foreach ($intervals as $secs => $unit) {
            $div = $diff / $secs;
            if ($div >= 1) {
                return floor($div) . ' ' . $unit . ' yang lalu';
            }
        }

        return tgl_indo($datetime, true, true);
    }
}

if (!function_exists('App\Helpers\badge_status')) {
    /**
     * Merender badge HTML status operasional dengan palet warna terstandar.
     */
    function badge_status(string $status, string $module = 'order'): string
    {
        $statusKey = strtolower(trim($status));

        // Mapping warna & kelas (bg, border, text)
        $badgeStyles = [
            // Order
            'draft'               => ['bg' => '#f1f5f9', 'text' => '#475569', 'border' => '#cbd5e1'],
            'diproses'            => ['bg' => '#eff6ff', 'text' => '#1d4ed8', 'border' => '#bfdbfe'],
            'menunggu kontainer'  => ['bg' => '#fffbeb', 'text' => '#b45309', 'border' => '#fde68a'],
            'siap kirim'          => ['bg' => '#f5f3ff', 'text' => '#6d28d9', 'border' => '#ddd6fe'],
            'shipped'             => ['bg' => '#e0f2fe', 'text' => '#0369a1', 'border' => '#bae6fd'],
            'completed'           => ['bg' => '#f0fdf4', 'text' => '#15803d', 'border' => '#bbf7d0'],
            'cancelled'           => ['bg' => '#fef2f2', 'text' => '#b91c1c', 'border' => '#fecaca'],

            // Purchase Order (PO)
            'disetujui'          => ['bg' => '#f0fdf4', 'text' => '#15803d', 'border' => '#bbf7d0'],
            'dikirim ke vendor'   => ['bg' => '#eff6ff', 'text' => '#1d4ed8', 'border' => '#bfdbfe'],
            'dikonfirmasi'        => ['bg' => '#f5f3ff', 'text' => '#6d28d9', 'border' => '#ddd6fe'],
            'dalam produksi'      => ['bg' => '#fffbeb', 'text' => '#b45309', 'border' => '#fde68a'],
            'siap diserahkan'     => ['bg' => '#e0f2fe', 'text' => '#0369a1', 'border' => '#bae6fd'],
            'diterima'            => ['bg' => '#f0fdf4', 'text' => '#15803d', 'border' => '#bbf7d0'],
            'dibatalkan'          => ['bg' => '#fef2f2', 'text' => '#b91c1c', 'border' => '#fecaca'],

            // Stok Kontainer
            'available'           => ['bg' => '#f0fdf4', 'text' => '#15803d', 'border' => '#bbf7d0'],
            'reserved'            => ['bg' => '#fffbeb', 'text' => '#b45309', 'border' => '#fde68a'],
            'ready to ship'       => ['bg' => '#f5f3ff', 'text' => '#6d28d9', 'border' => '#ddd6fe'],
            'returned'            => ['bg' => '#fef3c7', 'text' => '#92400e', 'border' => '#fde68a'],
            'damaged'             => ['bg' => '#fef2f2', 'text' => '#b91c1c', 'border' => '#fecaca'],

            // Shipping
            'pending'             => ['bg' => '#f8fafc', 'text' => '#475569', 'border' => '#e2e8f0'],
            'prepared'            => ['bg' => '#eff6ff', 'text' => '#1d4ed8', 'border' => '#bfdbfe'],
            'delivered'           => ['bg' => '#f0fdf4', 'text' => '#15803d', 'border' => '#bbf7d0'],
        ];

        $style = $badgeStyles[$statusKey] ?? ['bg' => '#f8fafc', 'text' => '#334155', 'border' => '#e2e8f0'];

        return sprintf(
            '<span class="erp-badge" style="background-color:%s; color:%s; border:1px solid %s; padding:2px 8px; border-radius:999px; font-size:12px; font-weight:600; display:inline-flex; align-items:center; gap:4px; line-height:1.4;">%s</span>',
            $style['bg'],
            $style['text'],
            $style['border'],
            Response::e($status)
        );
    }
}

if (!function_exists('App\Helpers\format_selisih_ongkir')) {
    /**
     * Memformat selisih ongkir (aktual - estimasi).
     * Jika aktual > estimasi: Lebih mahal (merah/warning)
     * Jika aktual < estimasi: Hemat/Lebih murah (hijau)
     * Jika aktual == estimasi: Pas/Nol (netral)
     */
    function format_selisih_ongkir(?float $diff): string
    {
        if ($diff === null) {
            return '<span class="text-muted">-</span>';
        }

        if ($diff > 0) {
            return sprintf(
                '<span style="color:#b91c1c; font-weight:700;">+ %s</span> <small style="color:#ef4444; font-size:11px;">(Lebih)</small>',
                rupiah($diff, true)
            );
        }

        if ($diff < 0) {
            return sprintf(
                '<span style="color:#15803d; font-weight:700;">- %s</span> <small style="color:#22c55e; font-size:11px;">(Hemat)</small>',
                rupiah(abs($diff), true)
            );
        }

        return '<span style="color:#475569; font-weight:600;">Rp 0 (Sesuai)</span>';
    }
}

if (!function_exists('App\Helpers\nama_ekspedisi')) {
    function nama_ekspedisi(?string $courier): string
    {
        $courier = trim((string) $courier);
        if ($courier === '' || $courier === '-') {
            return '-';
        }

        $key = mb_strtolower($courier, 'UTF-8');
        $key = preg_replace('/[^a-z0-9]+/u', '_', $key) ?? $key;
        $key = trim($key, '_');
        $knownNames = [
            'spx' => 'Shopee Express',
            'spx_express' => 'Shopee Express',
            'shopee_express' => 'Shopee Express',
            'pos' => 'Pos Indonesia',
            'pos_indonesia' => 'Pos Indonesia',
            'jnt_cargo' => 'J&T Cargo',
            'j_t_cargo' => 'J&T Cargo',
            'j_and_t_cargo' => 'J&T Cargo',
            'jnt' => 'J&T Express',
            'jnt_express' => 'J&T Express',
            'j_t' => 'J&T Express',
            'j_t_express' => 'J&T Express',
            'jne' => 'JNE',
            'jne_reg' => 'JNE',
            'jne_reguler' => 'JNE',
            'jet' => 'JET',
            'tiki' => 'TIKI',
            'sicepat' => 'SiCepat',
            'si_cepat' => 'SiCepat',
            'anteraja' => 'AnterAja',
            'ninja' => 'Ninja Xpress',
            'ninja_xpress' => 'Ninja Xpress',
            'lion_parcel' => 'Lion Parcel',
            'indah_cargo' => 'Indah Cargo',
            'wahana' => 'Wahana',
            'id_express' => 'ID Express',
            'ide' => 'ID Express',
            'lainnya' => 'Lainnya',
        ];

        if (isset($knownNames[$key])) {
            return $knownNames[$key];
        }

        return mb_convert_case(str_replace('_', ' ', $key), MB_CASE_TITLE, 'UTF-8');
    }
}

if (!function_exists('App\Helpers\maps_link')) {
    /**
     * Merender tautan Google Maps yang aman dan teruji.
     */
    function maps_link(?string $url, string $label = 'Buka Google Maps'): string
    {
        if ($url === null || trim($url) === '') {
            return '<span class="text-muted">-</span>';
        }

        $escapedUrl = Response::e($url);
        $escapedLabel = Response::e($label);

        return sprintf(
            '<a href="%s" target="_blank" rel="noopener noreferrer" class="maps-preview-btn" style="color:#2563eb; text-decoration:none; font-weight:600; display:inline-flex; align-items:center; gap:6px;"><i class="fa-solid fa-map-location-dot"></i> <span>%s</span></a>',
            $escapedUrl,
            $escapedLabel
        );
    }
}
