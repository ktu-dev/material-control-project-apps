<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MtoItem extends Model
{
    protected $fillable = [
        'mto_revision_id',
        'material_id',
        'panel_id',
        'jenis_mto_id',
        'qty_mto',
    ];

    protected $casts = [
        'qty_mto' => 'decimal:3',
    ];

    public function revision(): BelongsTo
    {
        return $this->belongsTo(MtoRevision::class, 'mto_revision_id');
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function panel(): BelongsTo
    {
        return $this->belongsTo(Panel::class);
    }

    public function jenisMto(): BelongsTo
    {
        return $this->belongsTo(JenisMto::class);
    }
}
