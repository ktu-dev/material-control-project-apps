<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Satu revisi = satu hull + satu tipe (Plan/Breakdown) + satu jenis MTO.
 * Nomor revisi dan status aktif berjalan sendiri-sendiri per jenis.
 * jenis_mto_id kosong hanya untuk data lama yang itemnya tidak punya jenis.
 */
class MtoRevision extends Model
{
    public const ACTUAL = 'actual';

    public const BREAKDOWN = 'breakdown';

    protected $fillable = ['project_id', 'tipe', 'jenis_mto_id', 'revisi', 'tanggal_revisi', 'is_active'];

    protected $casts = [
        'tanggal_revisi' => 'date',
        'is_active' => 'boolean',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function jenisMto(): BelongsTo
    {
        return $this->belongsTo(JenisMto::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(MtoItem::class);
    }

    public function edits(): HasMany
    {
        return $this->hasMany(MtoRevisionEdit::class);
    }

    public function scopeTipe(Builder $query, string $tipe): Builder
    {
        return $query->where('tipe', $tipe);
    }

    // Aktifkan revisi ini, nonaktifkan revisi lain di hull + tipe + jenis yang sama (jenis lain tidak terpengaruh)
    public function activate(): void
    {
        DB::transaction(function () {
            static::where('project_id', $this->project_id)
                ->where('tipe', $this->tipe)
                ->where('jenis_mto_id', $this->jenis_mto_id)
                ->where('id', '!=', $this->id)
                ->update(['is_active' => false]);

            $this->update(['is_active' => true]);
        });
    }

    /**
     * Revisi yang dipakai menghitung MTO satu hull + tipe: semua revisi aktif (satu per jenis).
     * Kalau tidak ada yang aktif sama sekali: revisi terakhir tiap jenis.
     *
     * @param  Collection<int, self>  $revisions  semua revisi satu hull + tipe
     */
    public static function berlaku(Collection $revisions): Collection
    {
        $aktif = $revisions->where('is_active', true);

        return $aktif->isNotEmpty()
            ? $aktif->values()
            : $revisions->sortBy('revisi')->groupBy('jenis_mto_id')->map(fn ($g) => $g->last())->values();
    }
}
