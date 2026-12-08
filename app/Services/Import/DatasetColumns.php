<?php

namespace App\Services\Import;

use App\Models\Material;

/**
 * Definisi kolom dataset historis (dipakai bersama oleh template dan proses impor).
 *
 * Format (satu baris = satu hari):
 *   Tanggal | Jumlah Porsi (X1) | Jumlah Pelanggan (X2) | Total Penjualan (Rp) | <Bahan 1> (satuan) | <Bahan 2> ...
 */
final class DatasetColumns
{
    public const SHEET_DATA = 'Data Historis';

    public const SHEET_GUIDE = 'Petunjuk';

    public const SHEET_MATERIALS = 'Daftar Bahan';

    public const DATE = 'date';

    public const PORTIONS = 'total_portions';

    public const CUSTOMERS = 'total_customers';

    public const SALES = 'total_sales';

    /** Judul kolom pada template. */
    public const HEADERS = [
        self::DATE => 'Tanggal',
        self::PORTIONS => 'Jumlah Porsi (X1)',
        self::CUSTOMERS => 'Jumlah Pelanggan (X2)',
        self::SALES => 'Total Penjualan (Rp)',
    ];

    /** Kolom wajib selain kolom bahan. */
    public const REQUIRED = [self::DATE, self::PORTIONS, self::CUSTOMERS];

    /** Variasi judul kolom yang diterima (setelah dinormalisasi). */
    private const ALIASES = [
        self::DATE => ['tanggal', 'tgl', 'date'],
        self::PORTIONS => ['jumlah porsi', 'porsi', 'total porsi', 'porsi terjual', 'x1', 'portions', 'total portions', 'portions sold'],
        self::CUSTOMERS => ['jumlah pelanggan', 'pelanggan', 'total pelanggan', 'x2', 'customers', 'total customers'],
        self::SALES => ['total penjualan', 'penjualan', 'omzet', 'total sales', 'sales'],
    ];

    /**
     * Judul kolom bahan pada template, contoh: "Baso Gepeng (butir)".
     */
    public static function materialHeader(Material $material): string
    {
        return "{$material->name} ({$material->unit})";
    }

    /**
     * Kenali kolom standar dari judulnya. Mengembalikan kunci kolom atau null.
     */
    public static function matchStandard(string $header): ?string
    {
        $normalized = self::normalize($header);

        foreach (self::ALIASES as $key => $aliases) {
            if (in_array($normalized, $aliases, true)) {
                return $key;
            }
        }

        return null;
    }

    /**
     * Normalisasi judul: huruf kecil, buang teks dalam kurung, buang tanda baca.
     * "Jumlah Porsi (X1)" -> "jumlah porsi", "Baso Gepeng (butir)" -> "baso gepeng".
     */
    public static function normalize(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $text = preg_replace('/\(.*?\)|\[.*?\]/u', ' ', $text);
        $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text);

        return trim(preg_replace('/\s+/', ' ', $text));
    }
}
