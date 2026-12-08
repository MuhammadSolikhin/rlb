<?php

namespace App\Services\Regression;

/**
 * Jumlah data latih (n) kurang dari jumlah parameter yang diestimasi (k + 1).
 */
class InsufficientDataException extends RegressionException {}
