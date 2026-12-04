<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Material extends Model
{
    protected $fillable = ['item_code', 'deskripsi'];

    protected static function booted(): void
    {
        // Item code dibuat otomatis kalau tidak diisi
        static::creating(function (Material $material) {
            if (empty($material->item_code)) {
                $material->item_code = static::generateItemCode();
            }
        });
    }

    public static function generateItemCode(): string
    {
        $prefix = '1808'; // sementara, sesuaikan kalau polanya beda

        $last = static::where('item_code', 'like', $prefix.'%')
            ->orderByDesc('item_code')
            ->value('item_code');

        $next = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad($next, 3, '0', STR_PAD_LEFT);
    }

    public function mtoItems(): HasMany
    {
        return $this->hasMany(MtoItem::class);
    }

    public function requestItems(): HasMany
    {
        return $this->hasMany(RequestItem::class);
    }
}
