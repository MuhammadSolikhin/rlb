<?php

namespace App\Services\Regression;

/**
 * Matriks (X^T X) tidak memiliki invers (determinan = 0).
 *
 * Penyebab umum: multikolinearitas sempurna (misalnya X2 selalu = 2 * X1)
 * atau salah satu variabel X bernilai konstan di seluruh data.
 */
class SingularMatrixException extends RegressionException {}
