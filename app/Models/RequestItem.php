<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RequestItem extends Model
{
    protected $fillable = [
        'material_request_id',
        'panel_id',
        'jenis_mto_id',
        'material_id',
        'qty',
        'remark',
    ];

    public function materialRequest(): BelongsTo
    {
        return $this->belongsTo(MaterialRequest::class);
    }

    public function panel(): BelongsTo
    {
        return $this->belongsTo(Panel::class);
    }

    public function jenisMto(): BelongsTo
    {
        return $this->belongsTo(JenisMto::class, 'jenis_mto_id');
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    /**
     * Filter daftar item. Kunci: project, panel (id), dari, sampai (format database).
     * Nilai kosong/null diabaikan.
     */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->select('request_items.*')
            ->join('material_requests', 'material_requests.id', '=', 'request_items.material_request_id')
            ->when($filters['project'] ?? null, fn ($q, $v) => $q->where('material_requests.project_id', $v))
            ->when($filters['panel'] ?? null, fn ($q, $v) => $q->where('request_items.panel_id', $v))
            ->when($filters['dari'] ?? null, fn ($q, $v) => $q->where('material_requests.tanggal_request', '>=', $v))
            ->when($filters['sampai'] ?? null, fn ($q, $v) => $q->where('material_requests.tanggal_request', '<=', $v));
    }
}
