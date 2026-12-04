<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JenisMto extends Model
{
    protected $fillable = ['nama_jenis_mto'];

    public function items(): HasMany
    {
        return $this->hasMany(MtoItem::class);
    }
}
