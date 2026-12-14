<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MaterialRequest extends Model
{
    protected $fillable = ['no_invoice', 'project_id', 'created_by', 'tanggal_request'];

    protected $casts = [
        'tanggal_request' => 'datetime',
    ];

    /**
     * Nomor berikutnya: REQ-YYYYMM-0001. Panggil di dalam DB::transaction.
     */
    public static function generateNumber(): string
    {
        $prefix = 'REQ-'.now()->format('Ym').'-';

        $last = static::where('no_invoice', 'like', $prefix.'%')
            ->lockForUpdate()
            ->orderByDesc('no_invoice')
            ->value('no_invoice');

        $next = $last ? ((int) substr($last, -4)) + 1 : 1;

        return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(RequestItem::class);
    }
}
