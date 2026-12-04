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
        // Hapus kolom location (tidak dipakai di MTO)
        if (Schema::hasColumn('mto_items', 'location')) {
            Schema::table('mto_items', function (Blueprint $table) {
                $table->dropColumn('location');
            });
        }

        // Relasi ke master Jenis MTO
        Schema::table('mto_items', function (Blueprint $table) {
            $table->foreignId('jenis_mto_id')->nullable()->after('panel_id')
                ->constrained('jenis_mtos');
            $table->index(['mto_revision_id', 'jenis_mto_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('mto_items', function (Blueprint $table) {
            $table->dropIndex(['mto_revision_id', 'jenis_mto_id']);
            $table->dropConstrainedForeignId('jenis_mto_id');
            $table->string('location')->nullable();
        });
    }
};
