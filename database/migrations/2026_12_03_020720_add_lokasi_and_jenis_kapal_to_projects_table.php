<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->foreignId('lokasi_id')
                ->nullable()
                ->after('ukuran_kapal')
                ->constrained('lokasis')
                ->restrictOnDelete();

            $table->foreignId('jenis_kapal_id')
                ->nullable()
                ->after('lokasi_id')
                ->constrained('jenis_kapals')
                ->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('lokasi_id');
            $table->dropConstrainedForeignId('jenis_kapal_id');
        });
    }
};
