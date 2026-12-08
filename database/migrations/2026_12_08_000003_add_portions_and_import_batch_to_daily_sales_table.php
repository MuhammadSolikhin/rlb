<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * X1 = jumlah porsi terjual per hari (variabel independen utama).
 * total_sales (Rp) tetap disimpan sebagai informasi, tetapi kini opsional.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('daily_sales', function (Blueprint $table) {
            $table->unsignedInteger('total_portions')->default(0)->after('date');
            $table->decimal('total_sales', 15, 2)->nullable()->change();
            $table->foreignId('import_batch_id')->nullable()->after('total_customers')
                ->constrained('import_batches')->nullOnDelete();
            $table->unique('date');
        });
    }

    public function down(): void
    {
        Schema::table('daily_sales', function (Blueprint $table) {
            $table->dropUnique(['date']);
            $table->dropConstrainedForeignId('import_batch_id');
            $table->dropColumn('total_portions');
            $table->decimal('total_sales', 15, 2)->nullable(false)->change();
        });
    }
};
