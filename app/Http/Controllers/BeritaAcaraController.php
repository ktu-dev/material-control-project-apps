<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\BeritaAcara;
use App\Models\JenisKapal;
use App\Models\Lokasi;
use App\Models\Material;
use App\Models\MaterialRequest;
use App\Models\MtoItem;
use App\Models\MtoRevision;
use App\Models\Panel;
use App\Models\Project;
use App\Models\RequestItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BeritaAcaraController extends Controller
{
    private const PER_HALAMAN = 20;

    // Batas jumlah BA sekali print (supaya halaman print tidak terlalu berat)
    private const MAKS_PRINT = 300;

    // Status material yang boleh dibuatkan BA
    private const BUTUH_BA = ['BOROS', 'KURANG REQ'];

    // Relasi yang selalu dimuat untuk daftar, popup, dan print
    private const RELASI = [
        'project.jenisKapal',
        'panel:id,nama_panel',
        'creator:id,username',
        'materials:id,item_code,deskripsi',
        // Riwayat: siapa yang menghapus/mengganti, dan BA sebelum/sesudahnya
        'pengarsip:id,username',
        'pengganti',
        'pendahulu',
    ];

    /* ---------- Daftar (detail tampil sebagai popup di halaman ini) ---------- */

    public function index(Request $request): View
    {
        $f = $this->filterDari($request);

        $lokasis = Lokasi::orderBy('nama_lokasi')->get(['id', 'nama_lokasi']);
        $panels = Panel::orderBy('nama_panel')->get(['id', 'nama_panel']);
        $jenisKapals = JenisKapal::orderBy('nama_jenis_kapal')->get(['id', 'nama_jenis_kapal']);

        // Hull di dropdown mengikuti lokasi dan jenis kapal
        $projects = Project::query()
            ->when($f['lokasiId'], fn ($qq) => $qq->where('lokasi_id', $f['lokasiId']))
            ->when($f['jenisKapalId'], fn ($qq) => $qq->where('jenis_kapal_id', $f['jenisKapalId']))
            ->orderBy('hull_no')
            ->get();

        $list = $this->queryDaftar($f)
            ->paginate(self::PER_HALAMAN)
            ->withQueryString();

        // BA yang dibuka otomatis di popup (mis. setelah simpan atau dari link Summary/Breakdown)
        $openBa = ($openId = (int) $request->ba)
            ? BeritaAcara::withTrashed()->with(self::RELASI)->find($openId)
            : null;

        return view('berita-acara.index', [
            'lokasis' => $lokasis,
            'jenisKapals' => $jenisKapals,
            'projects' => $projects,
            'panels' => $panels,
            'statuses' => BeritaAcara::STATUSES,
            'list' => $list,
            'openBa' => $openBa,
        ] + $f);
    }

    /* ---------- Buat (form tampil sebagai modal pop up) ---------- */

    // Halaman create sudah tidak ada: link lama diarahkan ke daftar BA dengan modal terbuka
    public function create(Request $request): RedirectResponse
    {
        return redirect('/berita-acara?'.http_build_query(array_filter([
            'buat' => 1,
            'project' => (int) $request->project ?: null,
            'material' => (int) $request->material ?: null,
        ])));
    }

    /**
     * Data untuk modal Buat BA (dipanggil dari view berita-acara._modal).
     */
    public static function modalData(): array
    {
        $request = request();

        return [
            'lokasis' => Lokasi::orderBy('nama_lokasi')->get(['id', 'nama_lokasi']),
            // Jenis kapal ikut dari hull, jadi tidak dipilih sendiri
            'projects' => Project::with('jenisKapal')
                ->orderBy('hull_no')
                ->get()
                ->map(fn ($p) => [
                    'id' => (string) $p->id,
                    'lokasi_id' => (string) $p->lokasi_id,
                    'label' => 'Hull '.$p->hull_no.' ('.$p->ukuran_kapal.' Ft)',
                    'jenis_kapal' => $p->jenisKapal->nama_jenis_kapal ?? '-',
                ])
                ->values(),
            // Modal terbuka otomatis kalau alamat membawa ?buat=1
            'preset' => $request->boolean('buat') ? [
                'project' => (int) $request->project ?: null,
                'material' => (int) $request->material ?: null,
            ] : null,
        ];
    }

    // Dipakai untuk BA baru dan untuk Update BA (ganti_id terisi).
    // Update = BA baru dibuat, BA lama pindah ke Riwayat.
    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $lama = null;

        if ($request->filled('ganti_id')) {
            $lama = BeritaAcara::find((int) $request->ganti_id) ?? $this->gagalGanti();

            // Hull dan panel selalu ikut BA lama
            $request->merge(['project_id' => $lama->project_id, 'panel_id' => $lama->panel_id]);
        }

        // Jenis BA tidak dikirim dari form (diambil dari status material); No. BA tidak dipakai
        $data = $request->validate([
            'project_id' => ['required', 'exists:projects,id'],
            'panel_id' => ['nullable', 'exists:panels,id'],
            'keterangan' => ['required', 'string', 'max:2000'],
            'material_ids' => ['required', 'array', 'min:1', 'max:200'],
            'material_ids.*' => ['integer', 'exists:materials,id'],
            // Saat update, PDF boleh dikosongkan (PDF lama dipakai lagi)
            'file' => [$lama ? 'nullable' : 'required', 'file', 'mimes:pdf', 'max:10240'],
        ], [
            'project_id.required' => 'Pilih hull terlebih dahulu.',
            'project_id.exists' => 'Hull tidak valid.',
            'panel_id.exists' => 'Panel tidak valid.',
            'keterangan.required' => 'Keterangan wajib diisi.',
            'keterangan.max' => 'Keterangan maksimal 2000 karakter.',
            'material_ids.required' => 'Pilih minimal satu material.',
            'material_ids.min' => 'Pilih minimal satu material.',
            'material_ids.*.exists' => 'Ada material yang tidak valid.',
            'file.required' => 'File PDF wajib diunggah.',
            'file.mimes' => 'File harus berformat PDF.',
            'file.max' => 'Ukuran file maksimal 10 MB.',
        ]);

        $projectId = (int) $data['project_id'];
        $panelId = isset($data['panel_id']) ? (int) $data['panel_id'] : null;
        $materialIds = array_map('intval', array_unique($data['material_ids']));

        $this->tolakSudahBa($projectId, $panelId, $materialIds, $lama?->id);

        $data['status'] = $this->statusDariMaterial($projectId, $panelId, $materialIds);

        $file = $request->file('file');
        $pathBaru = $file?->store('berita-acara', 'public');

        try {
            $ba = DB::transaction(function () use ($data, $file, $pathBaru, $lama) {
                // Dikunci supaya BA yang sama tidak diganti dua orang sekaligus
                if ($lama && ! BeritaAcara::lockForUpdate()->find($lama->id)) {
                    $this->gagalGanti();
                }

                $ba = BeritaAcara::create([
                    'project_id' => $data['project_id'],
                    'panel_id' => $data['panel_id'] ?? null,
                    'status' => $data['status'],
                    'keterangan' => $data['keterangan'],
                    'file_path' => $pathBaru ?? $lama->file_path,
                    'file_name' => $file ? $file->getClientOriginalName() : $lama->file_name,
                    'created_by' => Auth::id(),
                ]);

                $ba->materials()->sync(array_unique($data['material_ids']));

                $lama?->arsipkan(Auth::id(), $ba->id);

                return $ba;
            });
        } catch (\Throwable $e) {
            // Simpan gagal: file yang sudah terunggah dibersihkan
            if ($pathBaru) {
                Storage::disk('public')->delete($pathBaru);
            }

            throw $e;
        }

        $this->catatLog($lama ? 'ubah' : 'tambah', $ba, $lama);

        $pesan = $lama
            ? 'Berita Acara berhasil di-update. BA lama ada di tab Riwayat.'
            : 'Berita Acara ('.$ba->status.') berhasil disimpan.';
        $url = url('/berita-acara?ba='.$ba->id);

        // Dari modal (fetch): balas JSON, halaman yang membuka modal yang reload / buka detail
        if ($request->expectsJson()) {
            session()->flash('success', $pesan);

            return response()->json(['id' => $ba->id, 'status' => $ba->status, 'url' => $url]);
        }

        return redirect($url)->with('success', $pesan);
    }

    private function gagalGanti(): never
    {
        throw ValidationException::withMessages([
            'ganti_id' => 'BA ini sudah dihapus atau sudah di-update orang lain. Muat ulang halaman.',
        ]);
    }

    /* ---------- Detail (popup) ---------- */

    // Link lama /berita-acara/{id} diarahkan ke daftar dengan popup terbuka
    // (parameter sengaja bukan model supaya BA di Riwayat juga bisa dibuka)
    public function show(string $beritaAcara): RedirectResponse
    {
        return redirect('/berita-acara?ba='.(int) $beritaAcara);
    }

    /* ---------- Print: semua BA sesuai filter, satu BA per halaman kertas ---------- */

    public function printBanyak(Request $request): View
    {
        $query = $this->queryDaftar($this->filterDari($request));

        $total = (clone $query)->count();
        $bas = $query->limit(self::MAKS_PRINT)->get();

        abort_if($bas->isEmpty(), 404, 'Tidak ada Berita Acara untuk di-print.');

        return view('berita-acara.print-banyak', [
            'bas' => $bas,
            'total' => $total,
            'maks' => self::MAKS_PRINT,
        ]);
    }

    /* ---------- Hapus (superadmin): BA pindah ke Riwayat, file PDF tetap disimpan ---------- */

    public function destroy(BeritaAcara $beritaAcara): RedirectResponse
    {
        DB::transaction(fn () => $beritaAcara->arsipkan(Auth::id()));

        $this->catatLog('hapus', $beritaAcara);

        return redirect('/berita-acara')->with('success', 'Berita Acara dihapus. BA lama ada di tab Riwayat.');
    }

    /* ---------- Log Activity ---------- */

    /**
     * Satu kali simpan / hapus = satu baris log.
     * tambah: isi BA baru, ubah: hanya yang berbeda dari BA lama, hapus: isi terakhir BA.
     */
    private function catatLog(string $aksi, BeritaAcara $ba, ?BeritaAcara $lama = null): void
    {
        // Gagal mencatat log tidak boleh menggagalkan simpan / hapus BA
        rescue(function () use ($aksi, $ba, $lama) {
            $isi = fn (BeritaAcara $b) => [
                'Jenis BA' => $b->status,
                'Material' => $b->materials()->orderBy('item_code')->pluck('item_code')->implode(', '),
                'Keterangan' => $b->keterangan,
                'File' => $b->file_name,
            ];

            $sebelum = match ($aksi) {
                'ubah' => $isi($lama),
                'hapus' => $isi($ba),
                default => [],
            };
            $sesudah = $aksi === 'hapus' ? [] : $isi($ba);

            // PDF diganti tapi nama filenya sama: tetap dicatat
            if ($lama && $lama->file_path !== $ba->file_path && $lama->file_name === $ba->file_name) {
                $sesudah['File'] .= ' (PDF baru)';
            }

            $rincian = [];
            foreach ($sebelum + $sesudah as $label => $_) {
                $a = $sebelum[$label] ?? null;
                $b = $sesudah[$label] ?? null;

                if ($a !== $b) {
                    $rincian[] = ['label' => $label, 'lama' => $a, 'baru' => $b];
                }
            }

            ActivityLog::catat(
                'Berita Acara',
                ucfirst($aksi), // Tambah / Ubah / Hapus, sama seperti log yang sudah ada
                'BA Hull '.($ba->project->hull_no ?? '-'),
                $ba->project_id,
                $rincian
            );
        });
    }

    /* ---------- JSON ---------- */

    // Material yang bisa dibuatkan BA untuk satu hull, beserta statusnya.
    // Material Sesuai MTO tidak dikirim karena tidak perlu BA, begitu juga yang sudah punya BA aktif.
    // ?ganti=ID (mode Update): material milik BA itu sendiri tetap dikirim.
    public function materials(Request $request, Project $project): JsonResponse
    {
        $panelId = (int) $request->panel ?: null;

        $statusMap = collect($this->hitungStatus($project->id, $panelId))
            ->filter(fn ($s) => in_array($s['status'], self::BUTUH_BA, true))
            ->except($this->materialSudahBa($project->id, $panelId, (int) $request->ganti ?: null));

        return response()->json(
            Material::whereIn('id', $statusMap->keys())
                ->orderBy('item_code')
                ->get(['id', 'item_code', 'deskripsi'])
                ->map(fn ($m) => [
                    'id' => (string) $m->id,
                    'code' => $m->item_code,
                    'desc' => $m->deskripsi,
                    'status' => $statusMap[$m->id]['status'],
                    'mto' => $statusMap[$m->id]['mto'],
                    'req' => $statusMap[$m->id]['req'],
                ])
                ->values()
        );
    }

    // Dipakai popup status di Summary dan Breakdown: BA apa saja yang mencakup hull + material (+ panel) ini
    public function lookup(Request $request): JsonResponse
    {
        $projectId = (int) $request->project;
        $materialId = (int) $request->material;
        $panelId = (int) $request->panel ?: null;

        $list = BeritaAcara::query()
            ->with(['creator:id,username', 'panel:id,nama_panel'])
            ->where('project_id', $projectId)
            ->whereHas('materials', fn ($m) => $m->where('materials.id', $materialId))
            // BA tanpa panel berlaku untuk semua panel
            ->when($panelId, fn ($q) => $q->where(fn ($w) => $w
                ->whereNull('panel_id')
                ->orWhere('panel_id', $panelId)))
            ->latest()
            ->get()
            ->map(fn ($ba) => [
                'id' => $ba->id,
                'nomor' => $ba->nomor_ba,
                'status' => $ba->status,
                'keterangan' => $ba->keterangan,
                'panel' => $ba->panel->nama_panel ?? null,
                'oleh' => $ba->creator->username ?? '-',
                'tanggal' => $ba->created_at->format('d M Y'),
                // Membuka daftar BA dengan popup detail BA ini
                'url' => url('/berita-acara?ba='.$ba->id),
            ])
            ->values();

        return response()->json($list);
    }

    /**
     * Material yang sudah punya BA, untuk penanda di MTO Breakdown, MTO Plan, dan Request:
     * [project_id => [material_id => ['code', 'desc', 'status', 'jumlah', 'url']]].
     * Satu BA -> link membuka popup BA itu; lebih dari satu -> daftar BA hull + material itu.
     */
    public static function perMaterial(array $projectIds): array
    {
        if ($projectIds === []) {
            return [];
        }

        $hasil = [];

        $list = BeritaAcara::with('materials:id,item_code,deskripsi')
            ->whereIn('project_id', $projectIds)
            ->latest()
            ->get();

        foreach ($list as $ba) {
            foreach ($ba->materials as $m) {
                $lama = $hasil[$ba->project_id][$m->id] ?? null;
                $statuses = $lama ? explode(', ', $lama['status']) : [];

                $hasil[$ba->project_id][$m->id] = [
                    'code' => $m->item_code,
                    'desc' => $m->deskripsi,
                    'status' => implode(', ', array_unique([...$statuses, $ba->status])),
                    'jumlah' => ($lama['jumlah'] ?? 0) + 1,
                    'url' => $lama
                        ? url('/berita-acara?'.http_build_query(['project' => $ba->project_id, 'q' => $m->item_code]))
                        : url('/berita-acara?ba='.$ba->id),
                ];
            }
        }

        return $hasil;
    }

    /* ---------- Filter daftar (dipakai halaman daftar dan Print) ---------- */

    private function filterDari(Request $request): array
    {
        return [
            'lokasiId' => (int) $request->lokasi ?: null,
            'jenisKapalId' => (int) $request->jenis_kapal ?: null,
            'projectId' => (int) $request->project ?: null,
            'panelId' => (int) $request->panel ?: null,
            'status' => in_array($request->status, BeritaAcara::STATUSES, true) ? $request->status : null,
            'q' => trim((string) $request->q),
            // Tab Riwayat: BA yang sudah dihapus / diganti
            'riwayat' => $request->tampil === 'riwayat',
        ];
    }

    private function queryDaftar(array $f): Builder
    {
        return BeritaAcara::query()
            ->with(self::RELASI)
            ->when($f['riwayat'], fn ($qq) => $qq->onlyTrashed()->latest('deleted_at'))
            ->when($f['lokasiId'], fn ($qq) => $qq->whereHas('project', fn ($p) => $p->where('lokasi_id', $f['lokasiId'])))
            ->when($f['jenisKapalId'], fn ($qq) => $qq->whereHas('project', fn ($p) => $p->where('jenis_kapal_id', $f['jenisKapalId'])))
            ->when($f['projectId'], fn ($qq) => $qq->where('project_id', $f['projectId']))
            ->when($f['panelId'], fn ($qq) => $qq->where('panel_id', $f['panelId']))
            ->when($f['status'], fn ($qq) => $qq->where('status', $f['status']))
            ->when($f['q'] !== '', function ($qq) use ($f) {
                $like = addcslashes($f['q'], '\\%_');

                $qq->where(function ($w) use ($like) {
                    $w->where('keterangan', 'like', "%{$like}%")
                        ->orWhereHas('materials', fn ($m) => $m
                            ->where('item_code', 'like', "%{$like}%")
                            ->orWhere('deskripsi', 'like', "%{$like}%"));
                });
            })
            ->latest();
    }

    /* ---------- Material yang sudah punya BA ---------- */

    /**
     * ID material satu hull yang sudah punya BA aktif (BA di Riwayat tidak dihitung).
     * $kecualiBaId: BA yang sedang di-update, materialnya tidak dianggap sudah punya BA.
     */
    private function materialSudahBa(int $projectId, ?int $panelId, ?int $kecualiBaId): array
    {
        return BeritaAcara::with('materials:id')
            ->where('project_id', $projectId)
            // BA tanpa panel berlaku untuk semua panel
            ->when($panelId, fn ($q) => $q->where(fn ($w) => $w
                ->whereNull('panel_id')
                ->orWhere('panel_id', $panelId)))
            ->when($kecualiBaId, fn ($q) => $q->whereKeyNot($kecualiBaId))
            ->get()
            ->flatMap(fn ($ba) => $ba->materials->pluck('id'))
            ->unique()
            ->values()
            ->all();
    }

    // Dicek lagi saat simpan, misalnya kalau orang lain baru saja membuat BA untuk material yang sama
    private function tolakSudahBa(int $projectId, ?int $panelId, array $materialIds, ?int $kecualiBaId): void
    {
        $dobel = array_intersect($materialIds, $this->materialSudahBa($projectId, $panelId, $kecualiBaId));

        if ($dobel !== []) {
            throw ValidationException::withMessages([
                'material_ids' => 'Material berikut sudah punya BA: '
                    .Material::whereIn('id', $dobel)->orderBy('item_code')->pluck('item_code')->implode(', ')
                    .'. Pakai Update BA kalau mau mengubahnya.',
            ]);
        }
    }

    /* ---------- Status material ---------- */

    /**
     * Status tiap material satu hull: [material_id => ['status', 'mto', 'req']].
     * - Tanpa panel  : seperti Summary   -> MTO Actual aktif, semua panel dijumlahkan.
     * - Dengan panel : seperti Breakdown -> MTO Breakdown aktif, hanya panel itu.
     * Request dari semua MR hull itu.
     */
    private function hitungStatus(int $projectId, ?int $panelId): array
    {
        $revisions = MtoRevision::where('project_id', $projectId)
            ->tipe($panelId ? MtoRevision::BREAKDOWN : MtoRevision::ACTUAL)
            ->orderBy('revisi')
            ->get(['id', 'jenis_mto_id', 'revisi', 'is_active']);

        // Satu revisi aktif per jenis MTO, semuanya dijumlahkan
        $berlaku = MtoRevision::berlaku($revisions);

        if ($berlaku->isEmpty()) {
            return [];
        }

        $mto = MtoItem::whereIn('mto_revision_id', $berlaku->pluck('id'))
            ->when($panelId, fn ($q) => $q->where('panel_id', $panelId))
            ->groupBy('material_id')
            ->selectRaw('material_id, SUM(qty_mto) as total')
            ->pluck('total', 'material_id');

        $req = RequestItem::query()
            ->whereIn('material_request_id', MaterialRequest::where('project_id', $projectId)->select('id'))
            ->when($panelId, fn ($q) => $q->where('panel_id', $panelId))
            ->groupBy('material_id')
            ->selectRaw('material_id, SUM(qty) as total')
            ->pluck('total', 'material_id');

        $hasil = [];

        foreach ($mto->keys()->merge($req->keys())->unique() as $mid) {
            $m = round((float) ($mto[$mid] ?? 0), 3);
            $r = round((float) ($req[$mid] ?? 0), 3);

            // MTO 0 dan belum ada request tidak dihitung (sama seperti Summary/Breakdown)
            if ($m == 0 && $r == 0) {
                continue;
            }

            $hasil[(int) $mid] = [
                'status' => match (true) {
                    $r > $m => 'BOROS',
                    $r == $m => 'SESUAI MTO',
                    default => 'KURANG REQ',
                },
                'mto' => $m,
                'req' => $r,
            ];
        }

        return $hasil;
    }

    /**
     * Jenis BA dari material yang dipilih: semua harus Boros, atau semua Kurang Req.
     * Dihitung ulang di server, jadi tidak bergantung pada data dari browser.
     */
    private function statusDariMaterial(int $projectId, ?int $panelId, array $materialIds): string
    {
        $statusMap = $this->hitungStatus($projectId, $panelId);

        $tidakValid = collect($materialIds)
            ->reject(fn ($id) => in_array($statusMap[$id]['status'] ?? null, self::BUTUH_BA, true));

        if ($tidakValid->isNotEmpty()) {
            $kode = Material::whereIn('id', $tidakValid->take(5))->pluck('item_code')->implode(', ');

            throw ValidationException::withMessages([
                'material_ids' => 'Material berikut statusnya bukan Boros / Kurang Req'
                    .($panelId ? ' di panel ini' : '').': '.$kode
                    .($tidakValid->count() > 5 ? ' dan lainnya.' : '.'),
            ]);
        }

        $statuses = collect($materialIds)->map(fn ($id) => $statusMap[$id]['status'])->unique()->values();

        if ($statuses->count() > 1) {
            throw ValidationException::withMessages([
                'material_ids' => 'Material yang dipilih statusnya campur (Boros dan Kurang Req). Satu BA hanya untuk satu status.',
            ]);
        }

        return $statuses->first();
    }
}
