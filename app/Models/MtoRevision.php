<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class MtoRevision extends Model
{
    public const ACTUAL = 'actual';

    public const BREAKDOWN = 'breakdown';

    protected $fillable = ['project_id', 'tipe', 'revisi', 'tanggal_revisi', 'is_active'];

    protected $casts = [
        'tanggal_revisi' => 'date',
        'is_active' => 'boolean',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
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

    // Aktifkan revisi ini, nonaktifkan semua revisi lain di hull + tipe yang sama
    public function activate(): void
    {
        DB::transaction(function () {
            static::where('project_id', $this->project_id)
                ->where('tipe', $this->tipe)
                ->where('id', '!=', $this->id)
                ->update(['is_active' => false]);

            $this->update(['is_active' => true]);
        });
    }
}
