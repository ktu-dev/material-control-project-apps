<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mto_items', function (Blueprint $table) {
            // Hapus unique lama (satu material per revisi)
            $table->dropUnique('mto_items_rev_material_unique');
        });

        Schema::table('mto_items', function (Blueprint $table) {
            // Nullable di level DB karena SQLite tidak bisa tambah kolom NOT NULL
            // tanpa default pada tabel yang sudah berisi. Wajib diisi lewat validasi.
            $table->foreignId('panel_id')->nullable()->after('material_id')
                ->constrained('panels');

            // Unique baru: satu material hanya sekali per panel per revisi
            $table->unique(['mto_revision_id', 'material_id', 'panel_id'], 'mto_items_rev_material_panel_unique');
        });
    }

    public function down(): void
    {
        Schema::table('mto_items', function (Blueprint $table) {
            $table->dropUnique('mto_items_rev_material_panel_unique');
            $table->dropConstrainedForeignId('panel_id');
        });

        Schema::table('mto_items', function (Blueprint $table) {
            $table->unique(['mto_revision_id', 'material_id'], 'mto_items_rev_material_unique');
        });
    }
};
