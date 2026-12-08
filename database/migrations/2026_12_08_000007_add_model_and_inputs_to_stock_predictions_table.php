<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_predictions', function (Blueprint $table) {
            $table->foreignId('regression_model_id')->nullable()->after('material_id')
                ->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->after('regression_model_id')
                ->constrained()->nullOnDelete();
            // Nilai X yang dipakai saat prediksi, contoh: [120, 95]
            $table->json('input_values')->nullable()->after('target_date');
            $table->decimal('current_stock', 10, 2)->nullable()->after('predicted_quantity');
            $table->decimal('recommended_order', 10, 2)->nullable()->after('current_stock');
        });
    }

    public function down(): void
    {
        Schema::table('stock_predictions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('regression_model_id');
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn(['input_values', 'current_stock', 'recommended_order']);
        });
    }
};
