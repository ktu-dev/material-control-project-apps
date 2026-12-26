<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

/**
 * BA yang dihapus atau diganti tidak hilang dari database, hanya diarsipkan (deleted_at terisi).
 * Query biasa otomatis hanya mengambil BA aktif, jadi tanda "sudah punya BA" di
 * Summary / Breakdown / Request ikut hilang. Arsipnya diambil dengan onlyTrashed() / withTrashed().
 */
class BeritaAcara extends Model
{
    use SoftDeletes;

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

    // User yang menghapus atau meng-update BA ini
    public function pengarsip(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    // BA baru yang menggantikan BA ini (kosong kalau BA dihapus biasa)
    public function pengganti(): BelongsTo
    {
        return $this->belongsTo(self::class, 'diganti_oleh_id')->withTrashed();
    }

    // BA lama yang digantikan oleh BA ini
    public function pendahulu(): HasOne
    {
        return $this->hasOne(self::class, 'diganti_oleh_id')->withTrashed();
    }

    public function materials(): BelongsToMany
    {
        return $this->belongsToMany(Material::class, 'berita_acara_items')->withTimestamps();
    }

    public function fileUrl(): string
    {
        return Storage::disk('public')->url($this->file_path);
    }

    /**
     * Pindahkan BA ke riwayat. Isi $penggantiId kalau BA ini diganti BA baru.
     */
    public function arsipkan(?int $userId, ?int $penggantiId = null): void
    {
        $this->forceFill([
            'deleted_by' => $userId,
            'diganti_oleh_id' => $penggantiId,
        ])->save();

        $this->delete();
    }

    // null = masih aktif
    public function labelArsip(): ?string
    {
        if (! $this->trashed()) {
            return null;
        }

        return $this->diganti_oleh_id ? 'DIGANTI' : 'DIHAPUS';
    }
}
