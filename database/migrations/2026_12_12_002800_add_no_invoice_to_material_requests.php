<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('material_requests', function (Blueprint $table) {
            $table->string('no_invoice', 30)->nullable()->unique()->after('id');
        });

        // Isi nomor untuk data lama, urut per bulan berdasarkan created_at
        $counters = [];

        DB::table('material_requests')->orderBy('id')->get(['id', 'created_at'])
            ->each(function ($r) use (&$counters) {
                $ym = Carbon::parse($r->created_at ?? now())->format('Ym');
                $counters[$ym] = ($counters[$ym] ?? 0) + 1;

                DB::table('material_requests')->where('id', $r->id)->update([
                    'no_invoice' => sprintf('REQ-%s-%04d', $ym, $counters[$ym]),
                ]);
            });
    }

    public function down(): void
    {
        Schema::table('material_requests', function (Blueprint $table) {
            $table->dropUnique(['no_invoice']);
            $table->dropColumn('no_invoice');
        });
    }
};
