<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Satu material hanya boleh sekali per revisi. Cek data lama dulu.
        $dups = DB::table('mto_items')
            ->select('mto_revision_id', 'material_id', DB::raw('COUNT(*) as n'))
            ->groupBy('mto_revision_id', 'material_id')
            ->having('n', '>', 1)
            ->get();

        if ($dups->isNotEmpty()) {
            throw new RuntimeException(
                'Ada '.$dups->count().' kombinasi revisi + material yang dobel di mto_items. '.
                'Rapikan dulu (gabungkan atau hapus), lalu jalankan ulang migrasi.'
            );
        }

        // 1. Kunci unik baru
        Schema::table('mto_items', function (Blueprint $table) {
            $table->unique(['mto_revision_id', 'material_id'], 'mto_items_rev_material_unique');
        });

        // 2. Buang foreign key panel
        Schema::table('mto_items', function (Blueprint $table) {
            $table->dropForeign(['panel_id']);
        });

        // 3. Buang index apa pun yang masih memuat panel_id
        foreach (Schema::getIndexes('mto_items') as $index) {
            if (! $index['primary'] && in_array('panel_id', $index['columns'])) {
                Schema::table('mto_items', function (Blueprint $table) use ($index) {
                    $table->dropIndex($index['name']);
                });
            }
        }

        // 4. Buang kolomnya
        Schema::table('mto_items', function (Blueprint $table) {
            $table->dropColumn('panel_id');
        });
    }

    public function down(): void
    {
        Schema::table('mto_items', function (Blueprint $table) {
            $table->dropUnique('mto_items_rev_material_unique');
            $table->foreignId('panel_id')->nullable()->constrained('panels');
        });
    }
};
