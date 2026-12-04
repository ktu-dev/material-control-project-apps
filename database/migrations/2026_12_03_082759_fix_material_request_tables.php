<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // tanggal_request menyimpan tanggal dan jam
        Schema::table('material_requests', function (Blueprint $table) {
            $table->dateTime('tanggal_request')->change();
        });

        // Tambahkan panel_id hanya kalau belum ada
        if (! Schema::hasColumn('request_items', 'panel_id')) {
            Schema::table('request_items', function (Blueprint $table) {
                $table->foreignId('panel_id')->nullable()->after('material_request_id')->constrained();
            });
        }
    }

    public function down(): void
    {
        // Sengaja kosong supaya data tidak hilang
    }
};
