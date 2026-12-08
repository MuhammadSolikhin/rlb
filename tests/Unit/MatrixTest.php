<?php

use App\Services\Regression\Matrix;
use App\Services\Regression\SingularMatrixException;

it('menghitung transpose', function () {
    expect(Matrix::transpose([[1, 2, 3], [4, 5, 6]]))->toBe([[1, 4], [2, 5], [3, 6]]);
});

it('mengalikan dua matriks', function () {
    $result = Matrix::multiply([[1, 2], [3, 4]], [[5, 6], [7, 8]]);

    expect($result)->toEqual([[19.0, 22.0], [43.0, 50.0]]);
});

it('mengalikan matriks dengan vektor', function () {
    expect(Matrix::multiplyVector([[1, 2], [3, 4]], [5, 6]))->toEqual([17.0, 39.0]);
});

it('menolak perkalian matriks dengan ukuran tidak cocok', function () {
    Matrix::multiply([[1, 2, 3]], [[1, 2]]);
})->throws(InvalidArgumentException::class);

it('menghitung invers dengan Gauss-Jordan sehingga A x A^-1 = I', function () {
    // Pivot pertama bernilai 0 untuk memastikan partial pivoting bekerja.
    $a = [
        [0, 2, 1],
        [1, 1, 0],
        [3, 0, 4],
    ];

    $product = Matrix::multiply($a, Matrix::inverse($a));
    $identity = Matrix::identity(3);

    foreach ($identity as $i => $row) {
        foreach ($row as $j => $value) {
            expect($product[$i][$j])->toEqualWithDelta($value, 1e-12);
        }
    }
});

it('menghitung invers matriks 2x2 yang diketahui', function () {
    // [[4, 7], [2, 6]]^-1 = 1/10 * [[6, -7], [-2, 4]]
    $inverse = Matrix::inverse([[4, 7], [2, 6]]);

    expect($inverse[0][0])->toEqualWithDelta(0.6, 1e-12)
        ->and($inverse[0][1])->toEqualWithDelta(-0.7, 1e-12)
        ->and($inverse[1][0])->toEqualWithDelta(-0.2, 1e-12)
        ->and($inverse[1][1])->toEqualWithDelta(0.4, 1e-12);
});

it('menolak invers matriks singular', function () {
    Matrix::inverse([[1, 2], [2, 4]]);
})->throws(SingularMatrixException::class);

it('menolak invers matriks bukan persegi', function () {
    Matrix::inverse([[1, 2, 3], [4, 5, 6]]);
})->throws(InvalidArgumentException::class);

it('tidak salah menganggap singular bila skala variabel sangat berbeda', function () {
    // Kolom rupiah (jutaan) bersama kolom 0/1: tetap dapat diinvers.
    $xtx = [
        [10, 52_000_000, 3],
        [52_000_000, 2.8e14, 15_000_000],
        [3, 15_000_000, 3],
    ];

    $product = Matrix::multiply($xtx, Matrix::inverse($xtx));

    expect($product[2][2])->toEqualWithDelta(1.0, 1e-6)
        ->and($product[0][0])->toEqualWithDelta(1.0, 1e-6);
});
