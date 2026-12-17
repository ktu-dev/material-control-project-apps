<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('request_items', function (Blueprint $table) {
            $table->foreignId('jenis_mto_id')
                ->nullable()
                ->after('panel_id')
                ->constrained('jenis_mtos')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('request_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('jenis_mto_id');
        });
    }
};
