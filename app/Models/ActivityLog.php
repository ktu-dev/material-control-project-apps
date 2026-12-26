<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class ActivityLog extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'created_at' => 'datetime',
        'rincian' => 'array',
    ];

    /**
     * Catat satu aktivitas (user diambil dari yang sedang login).
     * $rincian: [['label' => 'Keterangan', 'lama' => 'a', 'baru' => 'b'], ...]
     */
    public static function catat(
        string $modul,
        string $aksi,
        string $keterangan,
        ?int $projectId = null,
        array $rincian = []
    ): void {
        $user = Auth::user();

        static::create([
            'user_id' => $user?->id,
            'username' => $user?->username ?? 'system',
            'modul' => $modul,
            'aksi' => $aksi,
            'keterangan' => Str::limit($keterangan, 490),
            'hull_no' => $projectId ? Project::whereKey($projectId)->value('hull_no') : null,
            'rincian' => $rincian ?: null,
            'created_at' => now(),
        ]);
    }
}
