<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Panel extends Model
{
    protected $fillable = ['nama_panel'];

    // Jenis kapal yang memakai panel ini
    public function jenisKapals(): BelongsToMany
    {
        return $this->belongsToMany(JenisKapal::class);
    }

    public function mtoItems(): HasMany
    {
        return $this->hasMany(MtoItem::class);
    }

    public function requestItems(): HasMany
    {
        return $this->hasMany(RequestItem::class);
    }

    // Ambil panel untuk satu jenis kapal saja
    public function scopeUntukJenisKapal(Builder $query, ?int $jenisKapalId): void
    {
        $query->whereHas('jenisKapals', fn ($q) => $q->whereKey((int) $jenisKapalId));
    }
}
