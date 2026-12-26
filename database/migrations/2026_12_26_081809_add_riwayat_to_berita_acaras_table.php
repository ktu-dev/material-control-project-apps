<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('berita_acaras', function (Blueprint $table) {
            // Terisi = BA sudah dihapus / diganti (hanya tampil di Riwayat)
            $table->softDeletes();
            // Siapa yang menghapus / meng-update
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            // BA baru yang menggantikan; kosong = dihapus biasa
            $table->foreignId('diganti_oleh_id')->nullable()->constrained('berita_acaras')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('berita_acaras', function (Blueprint $table) {
            $table->dropConstrainedForeignId('diganti_oleh_id');
            $table->dropConstrainedForeignId('deleted_by');
            $table->dropSoftDeletes();
        });
    }
};
