<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Lokasi extends Model
{
    private const CACHE_KEY = 'master:lokasi:options';

    protected $fillable = ['nama_lokasi'];

    /**
     * Daftar untuk dropdown (mis. form Project), format [id => nama].
     * Di-cache karena sering dibaca tapi jarang berubah.
     */
    public static function options(): array
    {
        return Cache::remember(
            self::CACHE_KEY,
            now()->addHours(6),
            fn () => static::query()->orderBy('nama_lokasi')->pluck('nama_lokasi', 'id')->all()
        );
    }

    protected static function booted(): void
    {
        $flush = fn () => Cache::forget(self::CACHE_KEY);

        static::saved($flush);
        static::deleted($flush);
    }
}
