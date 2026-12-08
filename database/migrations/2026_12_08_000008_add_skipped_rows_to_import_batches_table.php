<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jumlah baris valid yang dilewati karena tanggalnya sudah ada di database
 * (mode impor "lewati tanggal yang sudah ada").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('import_batches', function (Blueprint $table) {
            $table->unsignedInteger('skipped_rows')->default(0)->after('imported_rows');
            $table->string('mode', 20)->default('skip')->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('import_batches', function (Blueprint $table) {
            $table->dropColumn(['skipped_rows', 'mode']);
        });
    }
};
