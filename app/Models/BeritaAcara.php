<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Storage;

class BeritaAcara extends Model
{
    public const STATUSES = ['BOROS', 'KURANG REQ'];

    protected $fillable = [
        'project_id',
        'panel_id',
        'status',
        'nomor_ba',
        'keterangan',
        'file_path',
        'file_name',
        'created_by',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function panel(): BelongsTo
    {
        return $this->belongsTo(Panel::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function materials(): BelongsToMany
    {
        return $this->belongsToMany(Material::class, 'berita_acara_items')->withTimestamps();
    }

    public function fileUrl(): string
    {
        return Storage::disk('public')->url($this->file_path);
    }
}
