<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('materials', function (Blueprint $table) {
            $table->string('code', 20)->nullable()->unique()->after('id');
            $table->decimal('min_stock', 10, 2)->default(0)->after('unit');
        });
    }

    public function down(): void
    {
        Schema::table('materials', function (Blueprint $table) {
            $table->dropUnique(['code']);
            $table->dropColumn(['code', 'min_stock']);
        });
    }
};
