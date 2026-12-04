<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $groups = DB::table('mto_items')
                ->select('mto_revision_id', 'panel_id', 'material_id',
                    DB::raw('MIN(id) as keep_id'),
                    DB::raw('SUM(qty_mto) as total'),
                    DB::raw('COUNT(*) as n'))
                ->groupBy('mto_revision_id', 'panel_id', 'material_id')
                ->having('n', '>', 1)
                ->get();

            foreach ($groups as $g) {
                DB::table('mto_items')->where('id', $g->keep_id)->update(['qty_mto' => $g->total]);

                DB::table('mto_items')
                    ->where('mto_revision_id', $g->mto_revision_id)
                    ->where('panel_id', $g->panel_id)
                    ->where('material_id', $g->material_id)
                    ->where('id', '!=', $g->keep_id)
                    ->delete();
            }
        });

        Schema::table('mto_items', function (Blueprint $table) {
            $table->dropColumn('location');
            $table->unique(['mto_revision_id', 'panel_id', 'material_id'], 'mto_items_rev_panel_material_unique');
        });
    }

    public function down(): void
    {
        Schema::table('mto_items', function (Blueprint $table) {
            $table->dropUnique('mto_items_rev_panel_material_unique');
            $table->string('location')->default('');
        });
    }
};
