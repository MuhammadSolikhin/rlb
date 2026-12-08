<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hasil training Regresi Linear Berganda per bahan baku:
 * Y = b0 + b1*X1 + b2*X2 + ... + bn*Xn beserta metrik evaluasinya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('regression_models', function (Blueprint $table) {
            $table->id();
            $table->foreignId('material_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();

            // Nama variabel independen, contoh: ["Jumlah Porsi", "Jumlah Pelanggan"]
            $table->json('feature_names');
            $table->double('intercept');                 // b0
            $table->json('coefficients');                // [b1, b2, ..., bn]
            $table->json('standard_errors')->nullable(); // [SE(b0), SE(b1), ...]
            $table->json('t_statistics')->nullable();    // [t(b0), t(b1), ...]
            $table->double('f_statistic')->nullable();

            $table->unsignedInteger('sample_size');
            $table->date('data_start_date')->nullable();
            $table->date('data_end_date')->nullable();

            $table->double('r_squared')->nullable();
            $table->double('adjusted_r_squared')->nullable();
            $table->double('mae');
            $table->double('mse');
            $table->double('rmse');
            $table->double('mape')->nullable();

            $table->boolean('is_active')->default(false);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['material_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('regression_models');
    }
};
