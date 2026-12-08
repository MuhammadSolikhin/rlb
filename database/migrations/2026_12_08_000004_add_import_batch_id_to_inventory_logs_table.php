<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_logs', function (Blueprint $table) {
            $table->foreignId('import_batch_id')->nullable()->after('notes')
                ->constrained('import_batches')->nullOnDelete();
            $table->index(['material_id', 'type', 'date']);
        });
    }

    public function down(): void
    {
        Schema::table('inventory_logs', function (Blueprint $table) {
            $table->dropIndex(['material_id', 'type', 'date']);
            $table->dropConstrainedForeignId('import_batch_id');
        });
    }
};
