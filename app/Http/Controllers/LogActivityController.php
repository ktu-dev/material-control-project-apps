<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LogActivityController extends Controller
{
    private const PER_MUAT = 20;

    // Menu yang log-nya boleh dibuka lewat popup (ditambah satu per satu)
    // [nama menu di tombol => nama modul di tabel log]
    private const MODUL = [
        'Berita Acara' => 'Berita Acara',
        'Request Material' => 'Request Material',
        'MTO Plan' => 'MTO Actual',
        'MTO Breakdown' => 'MTO Breakdown',
        'Project' => 'Hull',
    ];

    // Isi popup Log Activity, terbaru di atas
    public function index(Request $request): JsonResponse
    {
        $modul = self::MODUL[(string) $request->modul] ?? abort(404);

        // Tombol "Muat lagi": ambil yang lebih lama dari log terakhir yang sudah tampil
        $sebelum = (int) $request->sebelum;

        $logs = ActivityLog::where('modul', $modul)
            ->when($sebelum, fn ($q) => $q->where('id', '<', $sebelum))
            ->orderByDesc('id')
            ->limit(self::PER_MUAT + 1)
            ->get();

        return response()->json([
            'lagi' => $logs->count() > self::PER_MUAT,
            'data' => $logs->take(self::PER_MUAT)->map(fn ($l) => [
                'id' => $l->id,
                'oleh' => $l->username,
                ...$this->kalimat($l),
                'tanggal' => $l->created_at->format('d M Y H:i'),
                'rincian' => $l->rincian ?? [],
            ])->values(),
        ]);
    }

    // Log lama kalimatnya sudah lengkap ("Membuat request REQ-..."): kata kerjanya dipisah
    // supaya tidak terbaca "menambah Membuat request REQ-..."
    private function kalimat(ActivityLog $l): array
    {
        // Log lama status hull: "Hull 2027: Open → Closed"
        if ($l->aksi === 'Ubah Status') {
            return ['aksi' => 'mengubah status', 'keterangan' => $l->keterangan];
        }

        // Nama lama "MTO Actual" = menu MTO Plan
        $teks = str_replace('MTO Actual', 'MTO Plan', $l->keterangan);
        [$awal, $sisa] = array_pad(explode(' ', $teks, 2), 2, '');

        $kata = [
            'Membuat' => 'membuat',
            'Mengajukan' => 'mengajukan',
            'Mengaktifkan' => 'mengaktifkan',
            'Menghapus' => 'menghapus',
            'Setujui' => 'menyetujui',
            'Tolak' => 'menolak',
        ][$awal] ?? null;

        return $kata
            ? ['aksi' => $kata, 'keterangan' => $sisa]
            : ['aksi' => $l->aksi, 'keterangan' => $teks];
    }
}
