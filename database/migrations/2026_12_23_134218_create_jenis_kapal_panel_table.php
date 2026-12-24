<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ambil jenis kapal tiap panel dari request yang sudah ada
        $dariRequest = DB::table('request_items')
            ->join('panels', 'panels.id', '=', 'request_items.panel_id')
            ->join('material_requests', 'material_requests.id', '=', 'request_items.material_request_id')
            ->join('projects', 'projects.id', '=', 'material_requests.project_id')
            ->join('jenis_kapals', 'jenis_kapals.id', '=', 'projects.jenis_kapal_id')
            ->select('projects.jenis_kapal_id', 'request_items.panel_id');

        // Ambil juga dari MTO yang sudah ada
        $dariMto = DB::table('mto_items')
            ->join('panels', 'panels.id', '=', 'mto_items.panel_id')
            ->join('mto_revisions', 'mto_revisions.id', '=', 'mto_items.mto_revision_id')
            ->join('projects', 'projects.id', '=', 'mto_revisions.project_id')
            ->join('jenis_kapals', 'jenis_kapals.id', '=', 'projects.jenis_kapal_id')
            ->select('projects.jenis_kapal_id', 'mto_items.panel_id');

        $rows = $dariRequest->union($dariMto)->get()->map(fn ($r) => (array) $r)->all();

        // Buat tabel penghubung
        Schema::create('jenis_kapal_panel', function (Blueprint $table) {
            $table->foreignId('jenis_kapal_id')->constrained('jenis_kapals')->restrictOnDelete();
            $table->foreignId('panel_id')->constrained('panels')->cascadeOnDelete();
            $table->primary(['jenis_kapal_id', 'panel_id']);
        });

        // Isi dengan data lama
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('jenis_kapal_panel')->insert($chunk);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('jenis_kapal_panel');
    }
};
