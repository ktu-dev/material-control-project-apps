<?php

namespace App\Http\Controllers;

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
            ? BeritaAcara::with(self::RELASI)->find($openId)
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

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        // Jenis BA tidak dikirim dari form (diambil dari status material); No. BA tidak dipakai
        $data = $request->validate([
            'project_id' => ['required', 'exists:projects,id'],
            'panel_id' => ['nullable', 'exists:panels,id'],
            'keterangan' => ['required', 'string', 'max:2000'],
            'material_ids' => ['required', 'array', 'min:1', 'max:200'],
            'material_ids.*' => ['integer', 'exists:materials,id'],
            'file' => ['required', 'file', 'mimes:pdf', 'max:10240'],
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

        $data['status'] = $this->statusDariMaterial(
            (int) $data['project_id'],
            isset($data['panel_id']) ? (int) $data['panel_id'] : null,
            array_map('intval', array_unique($data['material_ids']))
        );

        $file = $request->file('file');
        $path = $file->store('berita-acara', 'public');

        try {
            $ba = DB::transaction(function () use ($data, $file, $path) {
                $ba = BeritaAcara::create([
                    'project_id' => $data['project_id'],
                    'panel_id' => $data['panel_id'] ?? null,
                    'status' => $data['status'],
                    'keterangan' => $data['keterangan'],
                    'file_path' => $path,
                    'file_name' => $file->getClientOriginalName(),
                    'created_by' => Auth::id(),
                ]);

                $ba->materials()->sync(array_unique($data['material_ids']));

                return $ba;
            });
        } catch (\Throwable $e) {
            // Simpan gagal: file yang sudah terunggah dibersihkan
            Storage::disk('public')->delete($path);

            throw $e;
        }

        $pesan = 'Berita Acara ('.$ba->status.') berhasil disimpan.';
        $url = url('/berita-acara?ba='.$ba->id);

        // Dari modal (fetch): balas JSON, halaman yang membuka modal yang reload / buka detail
        if ($request->expectsJson()) {
            session()->flash('success', $pesan);

            return response()->json(['id' => $ba->id, 'status' => $ba->status, 'url' => $url]);
        }

        return redirect($url)->with('success', $pesan);
    }

    /* ---------- Detail (popup) ---------- */

    // Link lama /berita-acara/{id} diarahkan ke daftar dengan popup terbuka
    public function show(BeritaAcara $beritaAcara): RedirectResponse
    {
        return redirect('/berita-acara?ba='.$beritaAcara->id);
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

    /* ---------- Hapus (superadmin) ---------- */

    public function destroy(BeritaAcara $beritaAcara): RedirectResponse
    {
        Storage::disk('public')->delete($beritaAcara->file_path);
        $beritaAcara->delete();

        return redirect('/berita-acara')->with('success', 'Berita Acara dihapus.');
    }

    /* ---------- JSON ---------- */

    // Material yang bisa dibuatkan BA untuk satu hull, beserta statusnya.
    // Material Sesuai MTO tidak dikirim karena tidak perlu BA.
    public function materials(Request $request, Project $project): JsonResponse
    {
        $panelId = (int) $request->panel ?: null;

        $statusMap = collect($this->hitungStatus($project->id, $panelId))
            ->filter(fn ($s) => in_array($s['status'], self::BUTUH_BA, true));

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
        ];
    }

    private function queryDaftar(array $f): Builder
    {
        return BeritaAcara::query()
            ->with(self::RELASI)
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
            ->get(['id', 'revisi', 'is_active']);

        $revision = $revisions->firstWhere('is_active', true) ?? $revisions->last();

        if (! $revision) {
            return [];
        }

        $mto = MtoItem::where('mto_revision_id', $revision->id)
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
