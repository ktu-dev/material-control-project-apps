<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('berita_acaras', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            // Panel opsional: diisi kalau BA khusus untuk satu panel (dipakai di halaman Breakdown)
            $table->foreignId('panel_id')->nullable()->constrained('panels')->nullOnDelete();
            // BOROS atau KURANG REQ
            $table->string('status', 20);
            $table->string('nomor_ba', 100)->nullable();
            $table->text('keterangan');
            $table->string('file_path');
            $table->string('file_name');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['project_id', 'status']);
        });

        // Satu BA bisa untuk satu atau lebih material
        Schema::create('berita_acara_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('berita_acara_id')->constrained('berita_acaras')->cascadeOnDelete();
            $table->foreignId('material_id')->constrained('materials')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['berita_acara_id', 'material_id']);
            $table->index('material_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('berita_acara_items');
        Schema::dropIfExists('berita_acaras');
    }
};
