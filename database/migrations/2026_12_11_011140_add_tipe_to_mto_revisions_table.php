<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mto_revisions', function (Blueprint $table) {
            // Data lama otomatis jadi breakdown
            $table->string('tipe', 20)->default('breakdown')->after('project_id');
            $table->unique(['project_id', 'tipe', 'revisi']);
        });

        Schema::table('mto_revisions', function (Blueprint $table) {
            $table->dropUnique(['project_id', 'revisi']);
        });
    }

    public function down(): void
    {
        // Gagal kalau sudah ada Actual dan Breakdown dengan nomor revisi sama
        Schema::table('mto_revisions', function (Blueprint $table) {
            $table->unique(['project_id', 'revisi']);
        });

        Schema::table('mto_revisions', function (Blueprint $table) {
            $table->dropUnique(['project_id', 'tipe', 'revisi']);
            $table->dropColumn('tipe');
        });
    }
};
