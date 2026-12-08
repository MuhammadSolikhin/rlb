<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel aktual vs prediksi per baris data latih (untuk Bab 4).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('regression_model_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('regression_model_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->json('features');          // [X1, X2, ...]
            $table->double('actual');          // Y
            $table->double('predicted');       // Y topi
            $table->double('residual');        // Y - Y topi
            $table->double('ape')->nullable(); // |Y - Y topi| / Y * 100 (null bila Y = 0)

            $table->index(['regression_model_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('regression_model_details');
    }
};
