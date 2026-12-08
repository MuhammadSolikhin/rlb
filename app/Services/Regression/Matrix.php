<?php

namespace App\Services\Regression;

use InvalidArgumentException;

/**
 * Operasi matriks dasar untuk Regresi Linear Berganda (PHP murni, tanpa library).
 *
 * Matriks direpresentasikan sebagai array 2 dimensi berindeks 0: $m[baris][kolom].
 * Vektor direpresentasikan sebagai array 1 dimensi.
 */
final class Matrix
{
    /**
     * Toleransi relatif untuk mendeteksi pivot nol (matriks singular).
     * Pivot dibandingkan dengan nilai absolut terbesar pada kolomnya,
     * sehingga variabel berskala besar (mis. rupiah) dan kecil (mis. 0/1)
     * tetap dinilai secara adil.
     */
    public const EPSILON = 1e-10;

    /**
     * Transpose: A^T[j][i] = A[i][j].
     *
     * @param  list<list<float>>  $matrix
     * @return list<list<float>>
     */
    public static function transpose(array $matrix): array
    {
        self::assertMatrix($matrix);

        $rows = count($matrix);
        $cols = count($matrix[0]);
        $result = [];

        for ($j = 0; $j < $cols; $j++) {
            for ($i = 0; $i < $rows; $i++) {
                $result[$j][$i] = $matrix[$i][$j];
            }
        }

        return $result;
    }

    /**
     * Perkalian matriks: C = A x B, dengan A berukuran (r x n) dan B (n x c).
     *
     * @param  list<list<float>>  $a
     * @param  list<list<float>>  $b
     * @return list<list<float>>
     */
    public static function multiply(array $a, array $b): array
    {
        self::assertMatrix($a);
        self::assertMatrix($b);

        $rows = count($a);
        $inner = count($a[0]);
        $cols = count($b[0]);

        if ($inner !== count($b)) {
            throw new InvalidArgumentException(sprintf(
                'Ukuran matriks tidak cocok untuk perkalian: (%dx%d) x (%dx%d).',
                $rows, $inner, count($b), $cols,
            ));
        }

        $result = [];
        for ($i = 0; $i < $rows; $i++) {
            for ($j = 0; $j < $cols; $j++) {
                $sum = 0.0;
                for ($k = 0; $k < $inner; $k++) {
                    $sum += $a[$i][$k] * $b[$k][$j];
                }
                $result[$i][$j] = $sum;
            }
        }

        return $result;
    }

    /**
     * Perkalian matriks dengan vektor: v' = A x v.
     *
     * @param  list<list<float>>  $matrix
     * @param  list<float>  $vector
     * @return list<float>
     */
    public static function multiplyVector(array $matrix, array $vector): array
    {
        self::assertMatrix($matrix);

        $cols = count($matrix[0]);
        if ($cols !== count($vector)) {
            throw new InvalidArgumentException(sprintf(
                'Ukuran tidak cocok: matriks %d kolom, vektor %d elemen.',
                $cols, count($vector),
            ));
        }

        $vector = array_values($vector);
        $result = [];
        foreach ($matrix as $i => $row) {
            $sum = 0.0;
            for ($k = 0; $k < $cols; $k++) {
                $sum += $row[$k] * $vector[$k];
            }
            $result[$i] = $sum;
        }

        return $result;
    }

    /**
     * Matriks identitas berukuran n x n.
     *
     * @return list<list<float>>
     */
    public static function identity(int $size): array
    {
        $result = [];
        for ($i = 0; $i < $size; $i++) {
            for ($j = 0; $j < $size; $j++) {
                $result[$i][$j] = $i === $j ? 1.0 : 0.0;
            }
        }

        return $result;
    }

    /**
     * Invers matriks persegi dengan eliminasi Gauss-Jordan (partial pivoting).
     *
     * Langkah:
     *  1. Bentuk matriks augmentasi [A | I].
     *  2. Untuk setiap kolom, pilih baris dengan nilai absolut terbesar sebagai pivot
     *     (partial pivoting, agar stabil secara numerik), lalu tukar baris.
     *  3. Bagi baris pivot dengan nilai pivot sehingga pivot = 1.
     *  4. Nol-kan elemen kolom tersebut pada semua baris lain.
     *  5. Setelah selesai, sisi kiri menjadi I dan sisi kanan menjadi A^-1.
     *
     * @param  list<list<float>>  $matrix
     * @return list<list<float>>
     *
     * @throws SingularMatrixException jika matriks tidak memiliki invers
     */
    public static function inverse(array $matrix): array
    {
        self::assertMatrix($matrix);

        $n = count($matrix);
        if (count($matrix[0]) !== $n) {
            throw new InvalidArgumentException('Invers hanya dapat dihitung untuk matriks persegi.');
        }

        // Skala tiap kolom untuk toleransi pivot relatif.
        $columnScale = [];
        for ($j = 0; $j < $n; $j++) {
            $max = 0.0;
            for ($i = 0; $i < $n; $i++) {
                $max = max($max, abs($matrix[$i][$j]));
            }
            $columnScale[$j] = $max;
        }

        // 1. Matriks augmentasi [A | I]
        $identity = self::identity($n);
        $aug = [];
        for ($i = 0; $i < $n; $i++) {
            $aug[$i] = array_merge(array_map('floatval', $matrix[$i]), $identity[$i]);
        }
        $width = 2 * $n;

        for ($col = 0; $col < $n; $col++) {
            // 2. Partial pivoting
            $pivotRow = $col;
            $pivotAbs = abs($aug[$col][$col]);
            for ($r = $col + 1; $r < $n; $r++) {
                if (abs($aug[$r][$col]) > $pivotAbs) {
                    $pivotAbs = abs($aug[$r][$col]);
                    $pivotRow = $r;
                }
            }

            if ($columnScale[$col] == 0.0 || $pivotAbs <= self::EPSILON * $columnScale[$col]) {
                throw new SingularMatrixException(sprintf(
                    'Matriks singular (tidak memiliki invers): pivot kolom ke-%d bernilai nol.',
                    $col + 1,
                ));
            }

            if ($pivotRow !== $col) {
                [$aug[$col], $aug[$pivotRow]] = [$aug[$pivotRow], $aug[$col]];
            }

            // 3. Normalisasi baris pivot
            $pivot = $aug[$col][$col];
            for ($k = 0; $k < $width; $k++) {
                $aug[$col][$k] /= $pivot;
            }

            // 4. Eliminasi kolom pada baris lain
            for ($r = 0; $r < $n; $r++) {
                if ($r === $col) {
                    continue;
                }
                $factor = $aug[$r][$col];
                if ($factor == 0.0) {
                    continue;
                }
                for ($k = 0; $k < $width; $k++) {
                    $aug[$r][$k] -= $factor * $aug[$col][$k];
                }
            }
        }

        // 5. Ambil sisi kanan sebagai A^-1
        $inverse = [];
        for ($i = 0; $i < $n; $i++) {
            $inverse[$i] = array_slice($aug[$i], $n, $n);
        }

        return $inverse;
    }

    /**
     * @param  array<mixed>  $matrix
     */
    private static function assertMatrix(array $matrix): void
    {
        if ($matrix === [] || ! is_array($matrix[0] ?? null) || $matrix[0] === []) {
            throw new InvalidArgumentException('Matriks tidak boleh kosong.');
        }

        $cols = count($matrix[0]);
        foreach ($matrix as $i => $row) {
            if (! is_array($row) || count($row) !== $cols) {
                throw new InvalidArgumentException(sprintf(
                    'Baris ke-%d memiliki jumlah kolom berbeda (seharusnya %d).',
                    $i + 1, $cols,
                ));
            }
        }
    }
}
