<?php

namespace App\Services\Regression;

use RuntimeException;

/**
 * Kesalahan umum saat perhitungan regresi (data tidak memenuhi syarat).
 */
class RegressionException extends RuntimeException {}
