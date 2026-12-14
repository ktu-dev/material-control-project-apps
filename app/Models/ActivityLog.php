<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class ActivityLog extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['created_at' => 'datetime'];

    // Catat satu aktivitas (user diambil dari yang sedang login)
    public static function catat(string $modul, string $aksi, string $keterangan, ?int $projectId = null): void
    {
        $user = Auth::user();

        static::create([
            'user_id' => $user?->id,
            'username' => $user?->username ?? 'system',
            'modul' => $modul,
            'aksi' => $aksi,
            'keterangan' => $keterangan,
            'hull_no' => $projectId ? Project::whereKey($projectId)->value('hull_no') : null,
            'created_at' => now(),
        ]);
    }
}
