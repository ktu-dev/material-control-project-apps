<?php

use App\Models\JenisMto;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Jenis MTO pindah dari tiap item ke revisi: satu revisi = satu jenis.
 * Revisi lama yang isinya campur dipecah per jenis dengan nomor revisi, tanggal, dan status aktif yang sama.
 * Tidak ada item yang dihapus. BACKUP DATABASE dulu sebelum menjalankan.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Pengajuan lama bisa berisi item campur jenis, jadi harus diselesaikan dulu
        if (DB::table('mto_revision_edits')->where('status', 'pending')->exists()) {
            throw new RuntimeException('Masih ada pengajuan perubahan MTO yang menunggu approval. Setujui atau tolak dulu, lalu jalankan migrate lagi.');
        }

        $unikLama = collect(Schema::getIndexes('mto_revisions'))
            ->filter(fn ($i) => $i['unique'] && ! $i['primary'] && in_array('revisi', $i['columns'], true));

        if (! Schema::hasColumn('mto_revisions', 'jenis_mto_id')) {
            Schema::table('mto_revisions', function (Blueprint $table) {
                $table->foreignId('jenis_mto_id')->nullable()->after('tipe')
                    ->constrained((new JenisMto)->getTable())->restrictOnDelete();
            });
        }

        // Nomor revisi sekarang boleh sama di jenis berbeda: kunci unik lama diganti.
        // Indeks baru dibuat dulu, karena indeks lama bisa dipakai foreign key project_id
        if ($unikLama->isNotEmpty() && ! Schema::hasIndex('mto_revisions', 'mto_rev_unik')) {
            Schema::table('mto_revisions', function (Blueprint $table) {
                $table->unique(['project_id', 'tipe', 'jenis_mto_id', 'revisi'], 'mto_rev_unik');
            });
        }

        foreach ($unikLama->where('name', '!=', 'mto_rev_unik') as $i) {
            Schema::table('mto_revisions', fn (Blueprint $table) => $table->dropUnique($i['name']));
        }

        DB::transaction(function () {
            $jumlahAwal = DB::table('mto_items')->count();

            foreach (DB::table('mto_revisions')->whereNull('jenis_mto_id')->orderBy('id')->get() as $rev) {
                $jenis = DB::table('mto_items')->where('mto_revision_id', $rev->id)
                    ->whereNotNull('jenis_mto_id')
                    ->distinct()->orderBy('jenis_mto_id')->pluck('jenis_mto_id');

                if ($jenis->isEmpty()) {
                    continue; // kosong, atau semua item tanpa jenis: dibiarkan sebagai "Tanpa jenis"
                }

                // Item tanpa jenis (data lama) tetap di revisi asal; kalau tidak ada, revisi asal dipakai jenis pertama
                $adaTanpaJenis = DB::table('mto_items')->where('mto_revision_id', $rev->id)
                    ->whereNull('jenis_mto_id')->exists();

                if (! $adaTanpaJenis) {
                    DB::table('mto_revisions')->where('id', $rev->id)->update(['jenis_mto_id' => $jenis->shift()]);
                }

                foreach ($jenis as $jid) {
                    $baru = (array) $rev;
                    unset($baru['id']);
                    $baru['jenis_mto_id'] = $jid;

                    $idBaru = DB::table('mto_revisions')->insertGetId($baru);

                    DB::table('mto_items')->where('mto_revision_id', $rev->id)
                        ->where('jenis_mto_id', $jid)
                        ->update(['mto_revision_id' => $idBaru]);
                }
            }

            if (DB::table('mto_items')->count() !== $jumlahAwal) {
                throw new RuntimeException('Jumlah item MTO berubah saat dipecah. Dibatalkan.');
            }
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Perubahan ini tidak bisa di-rollback otomatis. Pulihkan dari backup database.');
    }
};
