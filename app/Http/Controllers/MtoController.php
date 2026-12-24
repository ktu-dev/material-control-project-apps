<?php

namespace App\Http\Controllers;

use App\Models\JenisMto;
use App\Models\Lokasi;
use App\Models\Material;
use App\Models\MtoItem;
use App\Models\MtoRevision;
use App\Models\MtoRevisionEdit;
use App\Models\Panel;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MtoController extends Controller
{
    // Item per halaman di tabel MTO
    private const PER_HALAMAN = 100;

    // false = total Breakdown > Actual (per jenis + material) hanya diberi peringatan merah (masih bisa disimpan)
    // true  = total Breakdown > Actual ditolak (UI dan server)
    private const BLOKIR_MELEBIHI = false;

    public function index(Request $request): View
    {
        [$lokasiId, $lokasis, $projects, $project] = $this->pilihanHalaman($request);

        [$revisions, $revision] = $this->daftarRevisi($request, $project, MtoRevision::BREAKDOWN);

        $jenisMtos = JenisMto::orderBy('nama_jenis_mto')->get(['id', 'nama_jenis_mto']);
        $panels = Panel::orderBy('nama_panel')->get(['id', 'nama_panel']);

        // Tab jenis: kosong = semua jenis
        $jenisId = (int) $request->jenis ?: null;
        if ($jenisId && ! $jenisMtos->contains('id', $jenisId)) {
            $jenisId = null;
        }

        $items = collect();

        if ($revision) {
            $items = $this->cariItem($revision, $request)
                ->with(['material:id,item_code,deskripsi', 'jenisMto:id,nama_jenis_mto', 'panel:id,nama_panel'])
                ->when($jenisId, fn ($query) => $query->where('jenis_mto_id', $jenisId))
                ->orderBy('jenis_mto_id')
                ->orderBy('id')
                ->paginate(self::PER_HALAMAN)
                ->withQueryString();
        }

        // Nomor Rev MTO Actual yang aktif (dipakai sebagai acuan Breakdown)
        $actualAktifRev = $project ? $this->actualAktifRev($project->id) : null;

        $materialOptions = $this->materialOptions();
        $projectOptions = $this->projectOptions();
        $blokirMelebihi = self::BLOKIR_MELEBIHI;

        // Peringatan permanen: jenis + material yang total Breakdown-nya belum sama dengan Qty Plan (Actual aktif)
        [$selisihMto, $selisihTotal] = $revision && $actualAktifRev !== null
            ? $this->selisihTerhadapActual($revision)
            : [[], 0];

        return view('mto.index', compact(
            'lokasis', 'lokasiId',
            'projects', 'project', 'revisions', 'revision',
            'jenisMtos', 'jenisId', 'items',
            'materialOptions', 'panels',
            'projectOptions', 'blokirMelebihi', 'actualAktifRev',
            'selisihMto', 'selisihTotal'
        ) + $this->approvalData(MtoRevision::BREAKDOWN));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validasi($request, true);

        $this->periksaDobelBreakdown($data);
        $this->periksaTerhadapActual($data);

        $revision = $this->simpanRevisi($data, MtoRevision::BREAKDOWN);

        return $this->kembali($revision);
    }

    /* ================= MTO Actual ================= */

    public function actual(Request $request): View
    {
        [$lokasiId, $lokasis, $projects, $project] = $this->pilihanHalaman($request);

        [$revisions, $revision] = $this->daftarRevisi($request, $project, MtoRevision::ACTUAL);

        $jenisMtos = JenisMto::orderBy('nama_jenis_mto')->get(['id', 'nama_jenis_mto']);

        // Tab jenis: kosong = semua jenis
        $jenisId = (int) $request->jenis ?: null;
        if ($jenisId && ! $jenisMtos->contains('id', $jenisId)) {
            $jenisId = null;
        }

        $items = collect();

        if ($revision) {
            $items = $this->cariItem($revision, $request)
                ->with(['material:id,item_code,deskripsi', 'jenisMto:id,nama_jenis_mto'])
                ->when($jenisId, fn ($query) => $query->where('jenis_mto_id', $jenisId))
                ->orderBy('jenis_mto_id')
                ->orderBy('id')
                ->paginate(self::PER_HALAMAN)
                ->withQueryString();
        }

        $materialOptions = $this->materialOptions();
        $projectOptions = $this->projectOptions();

        return view('mto.actual', compact(
            'lokasis', 'lokasiId',
            'projects', 'project', 'revisions', 'revision',
            'jenisMtos', 'jenisId',
            'items', 'materialOptions', 'projectOptions'
        ) + $this->approvalData(MtoRevision::ACTUAL));
    }

    public function storeActual(Request $request): RedirectResponse
    {
        $data = $this->validasi($request, false);

        $revision = $this->simpanRevisi($data, MtoRevision::ACTUAL);

        return $this->kembali($revision);
    }

    /* ================= Edit (hanya role project, butuh approval superadmin) ================= */

    public function edit(MtoRevision $revision): View
    {
        $this->authorizeEdit();

        $revision->load('project:id,hull_no,ukuran_kapal,jenis_kapal_id');

        $breakdown = $revision->tipe === MtoRevision::BREAKDOWN;
        $actual = $breakdown ? $this->actualAktif($revision->project_id) : null;

        $items = $this->itemsOf($revision);

        // Panel untuk jenis kapal hull ini; panel yang sudah dipakai di revisi tetap tampil
        // (validasi akan menolaknya saat disimpan, jadi pengguna tahu harus menggantinya)
        $panelIds = collect($items)->pluck('panel_id')->filter()->map(fn ($v) => (int) $v)->unique()->all();

        $panels = Panel::where(fn ($q) => $q
            ->untukJenisKapal($revision->project?->jenis_kapal_id)
            ->orWhereIn('id', $panelIds))
            ->orderBy('nama_panel')
            ->get(['id', 'nama_panel']);

        return view('mto.edit', [
            'revision' => $revision,
            'project' => $revision->project,
            'items' => $items,
            'materialOptions' => $this->materialOptions(),
            'panels' => $panels,
            'jenisMtos' => JenisMto::orderBy('nama_jenis_mto')->get(['id', 'nama_jenis_mto']),
            // {jenis_id: {material_id: qty}}; (object) supaya {} tetap jadi JSON object, bukan array kosong
            'actual' => $actual === null ? null : $this->asObjects($actual),
            'actualRev' => $breakdown ? $this->actualAktifRev($revision->project_id) : null,
            'blokirMelebihi' => self::BLOKIR_MELEBIHI,
            'pending' => $this->hasPending($revision),
        ]);
    }

    public function update(Request $request, MtoRevision $revision): RedirectResponse
    {
        $this->authorizeEdit();

        $breakdown = $revision->tipe === MtoRevision::BREAKDOWN;

        $request->merge(['project_id' => $revision->project_id]);
        $data = $this->validasi($request, $breakdown);

        if ($breakdown) {
            $this->periksaDobelBreakdown($data);
            $this->periksaTerhadapActual($data);
        }

        // Perubahan selalu jadi pengajuan pending, diterapkan setelah superadmin approve
        if ($this->hasPending($revision)) {
            return back()->withInput()->withErrors([
                'items' => 'Revisi ini masih punya pengajuan perubahan yang menunggu approval.',
            ]);
        }

        MtoRevisionEdit::create([
            'mto_revision_id' => $revision->id,
            'requested_by' => Auth::id(),
            'old_items' => $this->itemsOf($revision),
            'items' => collect($data['items'])->map(fn ($i) => [
                'material_id' => (int) $i['material_id'],
                'panel_id' => isset($i['panel_id']) ? (int) $i['panel_id'] : null,
                'jenis_mto_id' => isset($i['jenis_mto_id']) ? (int) $i['jenis_mto_id'] : null,
                'qty_mto' => (int) $i['qty_mto'],
            ])->all(),
        ]);

        return redirect('/mto/'.$revision->tipe.'?'.http_build_query([
            'project' => $revision->project_id,
            'revision' => $revision->id,
        ]))->with('success', 'Perubahan Rev '.$revision->revisi.' diajukan, menunggu approval superadmin.');
    }

    /* ================= Approval superadmin (lewat pop up di halaman MTO) ================= */

    public function approve(MtoRevisionEdit $edit): RedirectResponse
    {
        abort_unless(Auth::user()->role === 'superadmin', 403);

        DB::transaction(function () use ($edit) {
            $edit = MtoRevisionEdit::lockForUpdate()->findOrFail($edit->id);

            if ($edit->status !== 'pending') {
                return;
            }

            MtoItem::where('mto_revision_id', $edit->mto_revision_id)->delete();

            $now = now();
            $rows = collect($edit->items)->map(fn ($i) => [
                'mto_revision_id' => $edit->mto_revision_id,
                'material_id' => (int) $i['material_id'],
                'panel_id' => $i['panel_id'] ?? null,
                'jenis_mto_id' => $i['jenis_mto_id'] ?? null,
                'qty_mto' => (int) $i['qty_mto'],
                'created_at' => $now,
                'updated_at' => $now,
            ])->all();

            foreach (array_chunk($rows, 500) as $chunk) {
                MtoItem::insert($chunk);
            }

            $edit->update([
                'status' => 'approved',
                'reviewed_by' => Auth::id(),
                'reviewed_at' => now(),
            ]);
        });

        return back()->with('success', 'Perubahan disetujui dan diterapkan.')->with('open_approval', true);
    }

    public function reject(Request $request, MtoRevisionEdit $edit): RedirectResponse
    {
        abort_unless(Auth::user()->role === 'superadmin', 403);

        $note = $request->validate(['review_note' => 'nullable|string|max:255'])['review_note'] ?? null;

        if ($edit->status === 'pending') {
            $edit->update([
                'status' => 'rejected',
                'reviewed_by' => Auth::id(),
                'reviewed_at' => now(),
                'review_note' => $note,
            ]);
        }

        return back()->with('success', 'Pengajuan ditolak.')->with('open_approval', true);
    }

    /* ================= Data untuk modal (JSON) ================= */

    // Daftar revisi satu hull + nomor berikutnya (+ Actual aktif dan nomor Rev-nya untuk Breakdown)
    public function modalData(Project $project, string $tipe): JsonResponse
    {
        abort_unless(in_array($tipe, [MtoRevision::ACTUAL, MtoRevision::BREAKDOWN], true), 404);

        $revs = $project->mtoRevisions()
            ->tipe($tipe)
            ->withCount('items')
            ->orderByDesc('revisi')
            ->get();

        $data = [
            'revisions' => $revs->map(fn ($r) => [
                'id' => (string) $r->id,
                'revisi' => $r->revisi,
                'items_count' => $r->items_count,
                'aktif' => (bool) $r->is_active,
            ])->values(),
            'next_rev' => $revs->isNotEmpty() ? $revs->max('revisi') + 1 : 0,
        ];

        if ($tipe === MtoRevision::BREAKDOWN) {
            $actual = $this->actualAktif($project->id);

            // null = hull belum punya Actual aktif; selain itu {jenis_id: {material_id: qty}}
            // Dari sini form Breakdown menentukan jenis dan material yang boleh dipilih
            $data['actual'] = $actual === null ? null : $this->asObjects($actual);

            // Nomor Rev Actual aktif yang diikuti Breakdown
            $data['actual_rev'] = $this->actualAktifRev($project->id);

            // Panel yang boleh dipilih = panel untuk jenis kapal hull ini
            $data['panel_ids'] = Panel::untukJenisKapal($project->jenis_kapal_id)
                ->pluck('id')
                ->map(fn ($id) => (string) $id)
                ->values();

            // Material yang ada di Actual aktif hull ini (semua jenis)
            $materialIds = $actual === null
                ? []
                : collect($actual)->flatMap(fn ($m) => array_keys($m))->unique()->values()->all();

            $data['materials'] = $materialIds === [] ? [] : Material::whereIn('id', $materialIds)
                ->orderBy('item_code')
                ->get(['id', 'item_code', 'deskripsi'])
                ->map(fn ($m) => [
                    'id' => (string) $m->id,
                    'code' => $m->item_code,
                    'desc' => $m->deskripsi,
                ])->values();
        }

        return response()->json($data);
    }

    // Item satu revisi, untuk "Salin item dari"
    public function items(MtoRevision $revision): JsonResponse
    {
        return response()->json($this->itemsOf($revision));
    }

    /* ================= Aktifkan & Print ================= */

    public function activate(MtoRevision $revision): RedirectResponse
    {
        $revision->activate();

        return back()->with('success', 'Revisi '.$revision->revisi.' sekarang aktif.');
    }

    public function print(Request $request, MtoRevision $revision): View
    {
        $revision->load('project.jenisKapal');

        $jenisId = (int) $request->jenis ?: null;

        $items = $revision->items()
            ->with(['material', 'jenisMto'])
            ->when($jenisId, fn ($q) => $q->where('jenis_mto_id', $jenisId))
            ->orderBy('jenis_mto_id')
            ->orderBy('id')
            ->get()
            // Per jenis + material; material yang sama di beberapa panel (Breakdown) dijumlahkan jadi satu baris
            ->groupBy(fn ($i) => (int) $i->jenis_mto_id.'-'.$i->material_id)
            ->map(function ($group) {
                $first = $group->first();
                $first->qty_mto = $group->sum(fn ($i) => (float) $i->qty_mto);

                return $first;
            })
            ->values();

        return view('mto.print', [
            'revision' => $revision,
            'project' => $revision->project,
            'items' => $items,
            'jenis' => $jenisId ? JenisMto::find($jenisId) : null,
        ]);
    }

    /* ================= Helper ================= */

    // Hanya role project yang boleh mengedit revisi (superadmin hanya approve)
    private function authorizeEdit(): void
    {
        abort_unless(Auth::user()->role === 'project', 403);
    }

    private function hasPending(MtoRevision $revision): bool
    {
        return MtoRevisionEdit::where('mto_revision_id', $revision->id)
            ->where('status', 'pending')
            ->exists();
    }

    // {jenis_id: {material_id: qty}} -> object bersarang, supaya {} tetap jadi JSON object
    private function asObjects(array $actual): object
    {
        return (object) array_map(fn ($m) => (object) $m, $actual);
    }

    // Item revisi: dipakai untuk halaman edit, kolom old_items, dan JSON "Salin item dari"
    private function itemsOf(MtoRevision $revision): array
    {
        return $revision->items()
            ->orderBy('id')
            ->get(['material_id', 'panel_id', 'jenis_mto_id', 'qty_mto'])
            ->map(fn ($i) => [
                'material_id' => (string) $i->material_id,
                'panel_id' => (string) ($i->panel_id ?? ''),
                'jenis_mto_id' => (string) ($i->jenis_mto_id ?? ''),
                'qty_mto' => (int) round((float) $i->qty_mto),
            ])
            ->values()
            ->all();
    }

    // Data pop up approval + penanda "pending" untuk satu tipe MTO
    private function approvalData(string $tipe): array
    {
        $pendingEdits = MtoRevisionEdit::with([
            'revision:id,project_id,tipe,revisi',
            'revision.project:id,hull_no',
            'requester:id,username',
        ])
            ->whereHas('revision', fn ($q) => $q->where('tipe', $tipe))
            ->where('status', 'pending')
            ->oldest()
            ->get();

        $mids = $pendingEdits
            ->flatMap(fn ($e) => collect($e->items)->merge($e->old_items)->pluck('material_id'))
            ->unique();

        return [
            'pendingEdits' => $pendingEdits,
            'pendingRevIds' => $pendingEdits->pluck('mto_revision_id')->all(),
            'pendingCount' => Auth::user()->role === 'superadmin' ? $pendingEdits->count() : 0,
            'editMaterials' => Material::whereIn('id', $mids)->get(['id', 'item_code', 'deskripsi'])->keyBy('id'),
            'editPanels' => Panel::pluck('nama_panel', 'id'),
            'editJenis' => JenisMto::pluck('nama_jenis_mto', 'id'),
        ];
    }

    // Filter halaman: lokasi dan hull. Belum dipilih -> hull terbaru (id terbesar).
    private function pilihanHalaman(Request $request): array
    {
        $lokasiId = (int) $request->lokasi ?: null;
        $projectId = (int) $request->project ?: null;

        // Link yang hanya membawa hull (mis. dari redirect setelah simpan): lokasi diambil dari hull itu
        if (! $lokasiId && $projectId) {
            $lokasiId = (int) Project::whereKey($projectId)->value('lokasi_id') ?: null;
        }

        // Buka pertama kali (tanpa lokasi dan hull): pakai hull terbaru beserta lokasinya
        if (! $lokasiId && ! $projectId) {
            $terbaru = Project::orderByDesc('id')->first(['id', 'lokasi_id']);

            if ($terbaru) {
                $projectId = $terbaru->id;
                $lokasiId = (int) $terbaru->lokasi_id ?: null;
            }
        }

        $lokasis = Lokasi::orderBy('nama_lokasi')->get(['id', 'nama_lokasi']);

        $projects = $lokasiId
            ? Project::where('lokasi_id', $lokasiId)->orderBy('hull_no')->get()
            : collect();

        // Ganti lokasi (hull dikosongkan oleh filter) -> hull terbaru di lokasi itu
        $project = $projectId
            ? $projects->firstWhere('id', $projectId)
            : $projects->sortByDesc('id')->first();

        return [$lokasiId, $lokasis, $projects, $project];
    }

    private function daftarRevisi(Request $request, ?Project $project, string $tipe): array
    {
        if (! $project) {
            return [collect(), null];
        }

        $revisions = $project->mtoRevisions()
            ->tipe($tipe)
            ->withCount('items')
            ->orderByDesc('revisi')
            ->get();

        // Prioritas: yang dipilih, lalu yang aktif, lalu yang terbaru
        $revision = $revisions->firstWhere('id', (int) $request->revision)
            ?? $revisions->firstWhere('is_active', true)
            ?? $revisions->first();

        return [$revisions, $revision];
    }

    private function cariItem(MtoRevision $revision, Request $request)
    {
        $q = trim((string) $request->q);

        return $revision->items()
            ->when($q !== '', function ($query) use ($q) {
                $like = addcslashes($q, '\\%_');

                $query->whereHas('material', fn ($m) => $m
                    ->where('deskripsi', 'like', "%{$like}%")
                    ->orWhere('item_code', 'like', "%{$like}%"));
            });
    }

    private function materialOptions(): Collection
    {
        return Material::orderBy('item_code')->get(['id', 'item_code', 'deskripsi']);
    }

    // Semua hull untuk pilihan di modal (jumlahnya kecil)
    private function projectOptions(): Collection
    {
        return Project::orderBy('hull_no')
            ->get(['id', 'hull_no', 'ukuran_kapal', 'lokasi_id'])
            ->map(fn ($p) => [
                'id' => (string) $p->id,
                'lokasi_id' => (string) $p->lokasi_id,
                'label' => 'Hull '.$p->hull_no.' ('.$p->ukuran_kapal.' Ft)',
            ])->values();
    }

    // Nomor Rev MTO Actual yang aktif untuk satu hull, atau null kalau belum ada
    private function actualAktifRev(int $projectId): ?int
    {
        $rev = MtoRevision::tipe(MtoRevision::ACTUAL)
            ->where('project_id', $projectId)
            ->where('is_active', true)
            ->value('revisi');

        return $rev === null ? null : (int) $rev;
    }

    // Qty MTO Actual aktif satu hull per jenis: [jenis_id => [material_id => qty]], atau null kalau belum ada
    private function actualAktif(int $projectId): ?array
    {
        $revId = MtoRevision::tipe(MtoRevision::ACTUAL)
            ->where('project_id', $projectId)
            ->where('is_active', true)
            ->value('id');

        if (! $revId) {
            return null;
        }

        return MtoItem::where('mto_revision_id', $revId)
            ->get(['material_id', 'jenis_mto_id', 'qty_mto'])
            ->groupBy(fn ($i) => (int) $i->jenis_mto_id)
            ->map(fn ($group) => $group
                ->pluck('qty_mto', 'material_id')
                ->map(fn ($q) => (int) $q)
                ->all())
            ->all();
    }

    // Selisih satu revisi Breakdown terhadap MTO Actual aktif, per jenis + material (semua panel dijumlahkan).
    // Mengembalikan [daftar (maks. 10), jumlah baris yang belum sesuai]; kosong = sudah sesuai semua
    private function selisihTerhadapActual(MtoRevision $revision): array
    {
        $actual = $this->actualAktif($revision->project_id);

        if ($actual === null) {
            return [[], 0];
        }

        // Kunci: "jenis_id-material_id". Item lama tanpa jenis memakai jenis 0, jadi ikut tertandai tidak sesuai
        $plan = [];
        foreach ($actual as $jenisId => $perMaterial) {
            foreach ($perMaterial as $materialId => $qty) {
                $plan[$jenisId.'-'.$materialId] = (int) $qty;
            }
        }

        $breakdown = MtoItem::where('mto_revision_id', $revision->id)
            ->selectRaw('jenis_mto_id, material_id, SUM(qty_mto) as total')
            ->groupBy('jenis_mto_id', 'material_id')
            ->get()
            ->mapWithKeys(fn ($r) => [
                (int) $r->jenis_mto_id.'-'.(int) $r->material_id => (int) round((float) $r->total),
            ])
            ->all();

        $beda = [];
        foreach ($plan + $breakdown as $key => $_) {
            $p = $plan[$key] ?? 0;
            $b = $breakdown[$key] ?? 0;

            if ($p !== $b) {
                $beda[$key] = ['plan' => $p, 'breakdown' => $b];
            }
        }

        $total = count($beda);
        $sepuluh = array_slice($beda, 0, 10, true);

        $materialIds = collect(array_keys($sepuluh))
            ->map(fn ($key) => (int) explode('-', (string) $key)[1])
            ->unique()
            ->all();

        $materials = Material::whereIn('id', $materialIds)
            ->get(['id', 'item_code', 'deskripsi'])
            ->keyBy('id');

        $jenisNama = JenisMto::pluck('nama_jenis_mto', 'id');

        $daftar = [];
        foreach ($sepuluh as $key => $v) {
            [$jid, $mid] = array_map('intval', explode('-', (string) $key));

            $daftar[] = [
                'code' => $materials[$mid]->item_code ?? (string) $mid,
                'desc' => $materials[$mid]->deskripsi ?? (string) $mid,
                'jenis' => $jid ? ($jenisNama[$jid] ?? '-') : 'Tanpa jenis',
                'plan' => $v['plan'],
                'breakdown' => $v['breakdown'],
            ];
        }

        return [$daftar, $total];
    }

    // Breakdown: satu kombinasi material + jenis + panel hanya boleh sekali dalam satu revisi
    private function periksaDobelBreakdown(array $data): void
    {
        $keys = collect($data['items'])
            ->map(fn ($i) => $i['material_id'].'-'.$i['jenis_mto_id'].'-'.$i['panel_id']);

        if ($keys->count() !== $keys->unique()->count()) {
            throw ValidationException::withMessages([
                'items' => 'Satu material hanya boleh satu baris per jenis dan panel dalam satu revisi.',
            ]);
        }
    }

    // Breakdown: material harus ada di Actual aktif pada jenis yang sama;
    // total per jenis + material (semua panel) dibandingkan dengan Qty Actual jenis + material itu
    private function periksaTerhadapActual(array $data): void
    {
        $actual = $this->actualAktif((int) $data['project_id']);

        if ($actual === null) {
            throw ValidationException::withMessages([
                'project_id' => 'Hull ini belum punya MTO Actual aktif. Isi MTO Actual dulu.',
            ]);
        }

        $rev = $this->actualAktifRev((int) $data['project_id']);
        $jenisNama = JenisMto::pluck('nama_jenis_mto', 'id');

        // Kombinasi jenis + material Breakdown harus ada di MTO Actual aktif hull ini
        $diLuar = collect($data['items'])
            ->filter(fn ($i) => ! isset($actual[(int) $i['jenis_mto_id']][(int) $i['material_id']]))
            ->unique(fn ($i) => $i['jenis_mto_id'].'-'.$i['material_id'])
            ->values();

        if ($diLuar->isNotEmpty()) {
            $contoh = $diLuar->take(5);
            $kodeMap = Material::whereIn('id', $contoh->pluck('material_id')->map(fn ($v) => (int) $v))
                ->pluck('item_code', 'id');

            $daftar = $contoh->map(fn ($i) => ($kodeMap[(int) $i['material_id']] ?? $i['material_id'])
                .' ('.($jenisNama[(int) $i['jenis_mto_id']] ?? '-').')')
                ->implode(', ');

            throw ValidationException::withMessages([
                'items' => 'Material tidak ada di MTO Actual Rev '.$rev.' (aktif) pada jenis yang dipilih: '
                    .$daftar.($diLuar->count() > 5 ? ' dan lainnya.' : '.'),
            ]);
        }

        if (! self::BLOKIR_MELEBIHI) {
            return;
        }

        // Total Breakdown per jenis + material (semua panel dijumlahkan)
        $totals = [];
        foreach ($data['items'] as $i) {
            $key = (int) $i['jenis_mto_id'].'-'.(int) $i['material_id'];
            $totals[$key] = ($totals[$key] ?? 0) + (int) $i['qty_mto'];
        }

        $lebih = [];
        foreach ($totals as $key => $total) {
            [$jid, $mid] = array_map('intval', explode('-', (string) $key));

            if ($total > ($actual[$jid][$mid] ?? 0)) {
                $lebih[$key] = ['jenis' => $jid, 'material' => $mid, 'plan' => $actual[$jid][$mid] ?? 0, 'total' => $total];
            }
        }

        if ($lebih) {
            $lima = array_slice($lebih, 0, 5, true);
            $kodeMap = Material::whereIn('id', collect($lima)->pluck('material')->all())->pluck('item_code', 'id');

            $pesan = [];
            foreach ($lima as $v) {
                $pesan[] = ($kodeMap[$v['material']] ?? $v['material']).' ('.($jenisNama[$v['jenis']] ?? '-').')'
                    .' melebihi Qty Plan: plan '.$v['plan'].', breakdown '.$v['total'];
            }

            throw ValidationException::withMessages([
                'items' => implode('; ', $pesan).(count($lebih) > 5 ? '; dan '.(count($lebih) - 5).' lainnya.' : '.'),
            ]);
        }
    }

    // Breakdown: panel harus panel untuk jenis kapal hull itu
    private function periksaPanelSesuai(array $data): void
    {
        $jenisKapalId = Project::whereKey((int) $data['project_id'])->value('jenis_kapal_id');
        $boleh = Panel::untukJenisKapal($jenisKapalId)->pluck('id')->flip();

        $salah = collect($data['items'])
            ->pluck('panel_id')
            ->map(fn ($v) => (int) $v)
            ->unique()
            ->reject(fn ($id) => $boleh->has($id))
            ->values();

        if ($salah->isNotEmpty()) {
            $nama = Panel::whereIn('id', $salah->take(5))->orderBy('nama_panel')->pluck('nama_panel')->implode(', ');

            throw ValidationException::withMessages([
                'items' => 'Panel tidak sesuai dengan jenis kapal hull ini: '
                    .$nama.($salah->count() > 5 ? ' dan lainnya.' : '.'),
            ]);
        }
    }

    private function validasi(Request $request, bool $breakdown): array
    {
        // Item dikirim sebagai satu string JSON supaya tidak kena batas max_input_vars
        $request->merge([
            'items' => json_decode((string) $request->items_json, true) ?: [],
        ]);

        $aturan = [
            'project_id' => ['required', 'exists:projects,id'],
            'items' => ['required', 'array', 'min:1', 'max:5000'],
            'items.*.material_id' => ['required', 'integer'],
            'items.*.qty_mto' => ['required', 'integer', 'min:0', 'max:99999999'],
            // Actual dan Breakdown sama-sama wajib punya jenis MTO (tabel kecil, aman pakai Rule::in)
            'items.*.jenis_mto_id' => ['required', Rule::in(JenisMto::pluck('id')->all())],
        ];

        if ($breakdown) {
            // Breakdown: panel juga wajib
            $aturan['items.*.panel_id'] = ['required', Rule::in(Panel::pluck('id')->all())];
        }

        $data = $request->validate($aturan, [
            'project_id.required' => 'Pilih hull terlebih dahulu.',
            'project_id.exists' => 'Hull tidak valid.',
            'items.required' => 'Tambahkan minimal satu item sebelum menyimpan.',
            'items.min' => 'Tambahkan minimal satu item sebelum menyimpan.',
            'items.max' => 'Maksimal 5000 item per revisi.',
            'items.*.jenis_mto_id.required' => 'Ada item yang jenis MTO-nya belum dipilih.',
            'items.*.jenis_mto_id.in' => 'Ada item dengan jenis MTO yang tidak valid.',
            'items.*.material_id.required' => 'Ada item yang materialnya belum dipilih.',
            'items.*.material_id.integer' => 'Ada item dengan material yang tidak valid.',
            'items.*.panel_id.required' => 'Ada item yang panelnya belum dipilih.',
            'items.*.panel_id.in' => 'Ada item dengan panel yang tidak valid.',
            'items.*.qty_mto.required' => 'Ada item yang qty-nya kosong.',
            'items.*.qty_mto.integer' => 'Ada item dengan qty yang bukan bilangan bulat.',
        ]);

        // Material dicek dengan satu query (Rule::in dengan ribuan id terlalu lambat)
        $materialIds = collect($data['items'])->pluck('material_id')->map(fn ($v) => (int) $v);
        $unik = $materialIds->unique()->values();

        if (Material::whereIn('id', $unik)->count() !== $unik->count()) {
            throw ValidationException::withMessages([
                'items' => 'Ada item dengan material yang tidak valid.',
            ]);
        }

        // Breakdown: panel harus sesuai jenis kapal hull
        if ($breakdown) {
            $this->periksaPanelSesuai($data);
        }

        // Actual tidak punya panel, jadi material tidak boleh dobel dalam satu jenis
        if (! $breakdown) {
            $kunci = collect($data['items'])->map(fn ($i) => $i['jenis_mto_id'].'-'.$i['material_id']);

            if ($kunci->count() !== $kunci->unique()->count()) {
                throw ValidationException::withMessages([
                    'items' => 'Ada material yang dipakai lebih dari sekali pada jenis yang sama.',
                ]);
            }
        }

        return $data;
    }

    private function simpanRevisi(array $data, string $tipe): MtoRevision
    {
        return DB::transaction(function () use ($data, $tipe) {
            // Nomor revisi dihitung per project DAN tipe
            $max = MtoRevision::where('project_id', $data['project_id'])
                ->tipe($tipe)
                ->max('revisi');

            $revision = MtoRevision::create([
                'project_id' => $data['project_id'],
                'tipe' => $tipe,
                'revisi' => $max === null ? 0 : $max + 1,
                'tanggal_revisi' => now()->toDateString(),
                'is_active' => false,
            ]);

            $now = now();
            $rows = collect($data['items'])->map(fn ($i) => [
                'mto_revision_id' => $revision->id,
                'material_id' => (int) $i['material_id'],
                'panel_id' => isset($i['panel_id']) ? (int) $i['panel_id'] : null,
                'jenis_mto_id' => isset($i['jenis_mto_id']) ? (int) $i['jenis_mto_id'] : null,
                'qty_mto' => (int) $i['qty_mto'],
                'created_at' => $now,
                'updated_at' => $now,
            ])->all();

            foreach (array_chunk($rows, 500) as $chunk) {
                MtoItem::insert($chunk);
            }

            // Revisi pertama per tipe otomatis aktif
            if ($max === null) {
                $revision->activate();
            }

            return $revision;
        });
    }

    private function kembali(MtoRevision $revision): RedirectResponse
    {
        return redirect('/mto/'.$revision->tipe.'?'.http_build_query([
            'project' => $revision->project_id,
            'revision' => $revision->id,
        ]))->with('success', 'Revisi '.$revision->revisi.' berhasil disimpan.');
    }
}
