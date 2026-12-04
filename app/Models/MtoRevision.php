<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MtoRevision extends Model
{
    protected $fillable = ['project_id', 'revisi', 'tanggal_revisi', 'is_active'];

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

    // Jadikan revisi ini aktif, nonaktifkan revisi lain di project yang sama
    public function activate(): void
    {
        static::where('project_id', $this->project_id)
            ->where('id', '!=', $this->id)
            ->update(['is_active' => false]);

        $this->update(['is_active' => true]);
    }
}
