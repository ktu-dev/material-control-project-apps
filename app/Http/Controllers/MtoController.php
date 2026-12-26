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

        $jenisMtos = JenisMto::orderBy('nama_jenis_mto')->get(['id', 'nama_jenis_mto']);
        $panels = Panel::orderBy('nama_panel')->get(['id', 'nama_panel']);

        // Satu MTO = satu jenis: $revisions hanya berisi revisi jenis yang sedang dibuka
        [$jenisTabs, $jenisId, $revisions, $revision] = $this->daftarRevisi($request, $project, MtoRevision::BREAKDOWN, $jenisMtos);

        $items = collect();

        if ($revision) {
            $items = $this->cariItem($revision, $request)
                ->with(['material:id,item_code,deskripsi', 'panel:id,nama_panel'])
                ->orderBy('id')
                ->paginate(self::PER_HALAMAN)
                ->withQueryString();
        }

        // Nomor Rev MTO Actual jenis ini yang aktif (dipakai sebagai acuan Breakdown)
        $actualAktifRev = $project && $jenisId ? ($this->actualAktifRev($project->id)[$jenisId] ?? null) : null;

        $materialOptions = $this->materialOptions();
        $projectOptions = $this->projectOptions();
        $blokirMelebihi = self::BLOKIR_MELEBIHI;

        // Peringatan permanen: material yang total Breakdown-nya belum sama dengan Qty Plan (Actual aktif)
        [$selisihMto, $selisihTotal] = $revision && $actualAktifRev !== null
            ? $this->selisihTerhadapActual($revision)
            : [[], 0];

        // Material jenis ini yang sudah punya BA. Yang sudah tampil di peringatan merah diberi link di sana,
        // sisanya tampil di kotak "sudah ada BA"
        $baMaterial = $revision ? $this->baMaterial($revision) : [];
        $baLainnya = array_diff_key($baMaterial, array_flip(array_column($selisihMto, 'material_id')));

        return view('mto.index', compact(
            'lokasis', 'lokasiId',
            'projects', 'project', 'revisions', 'revision',
            'jenisMtos', 'jenisTabs', 'jenisId', 'items',
            'materialOptions', 'panels',
            'projectOptions', 'blokirMelebihi', 'actualAktifRev',
            'selisihMto', 'selisihTotal', 'baMaterial', 'baLainnya'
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

        $jenisMtos = JenisMto::orderBy('nama_jenis_mto')->get(['id', 'nama_jenis_mto']);

        // Satu MTO = satu jenis: $revisions hanya berisi revisi jenis yang sedang dibuka
        [$jenisTabs, $jenisId, $revisions, $revision] = $this->daftarRevisi($request, $project, MtoRevision::ACTUAL, $jenisMtos);

        $items = collect();

        if ($revision) {
            $items = $this->cariItem($revision, $request)
                ->with(['material:id,item_code,deskripsi'])
                ->orderBy('id')
                ->paginate(self::PER_HALAMAN)
                ->withQueryString();
        }

        $materialOptions = $this->materialOptions();
        $projectOptions = $this->projectOptions();

        // Material jenis ini yang sudah punya BA
        $baMaterial = $revision ? $this->baMaterial($revision) : [];

        return view('mto.actual', compact(
            'lokasis', 'lokasiId',
            'projects', 'project', 'revisions', 'revision',
            'jenisMtos', 'jenisTabs', 'jenisId',
            'items', 'materialOptions', 'projectOptions', 'baMaterial'
        ) + $this->approvalData(MtoRevision::ACTUAL));
    }

    public function storeActual(Request $request): RedirectResponse
    {
        $data = $this->validasi($request, false);

        $revision = $this->simpanRevisi($data, MtoRevision::ACTUAL);

        return $this->kembali($revision);
    }

    /* ================= Edit (role project dan superadmin, langsung tersimpan di revisi yang sama) ================= */

    public function edit(MtoRevision $revision): View
    {
        $this->authorizeEdit($revision);

        $revision->load(['project:id,hull_no,ukuran_kapal,jenis_kapal_id', 'jenisMto:id,nama_jenis_mto']);

        $breakdown = $revision->tipe === MtoRevision::BREAKDOWN;

        // Breakdown: Qty Plan jenis ini saja, [material_id => qty], atau null kalau belum ada Plan aktif
        $actual = $breakdown ? ($this->actualAktif($revision->project_id)[$revision->jenis_mto_id] ?? null) : null;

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
            'jenisNama' => $revision->jenisMto->nama_jenis_mto,
            // {material_id: qty}; (object) supaya {} tetap jadi JSON object, bukan array kosong
            'actual' => $actual === null ? null : (object) $actual,
            'actualRev' => $breakdown ? ($this->actualAktifRev($revision->project_id)[$revision->jenis_mto_id] ?? null) : null,
            'blokirMelebihi' => self::BLOKIR_MELEBIHI,
            'pending' => $this->hasPending($revision),
            'versi' => $this->versiItem($items),
        ]);
    }

    public function update(Request $request, MtoRevision $revision): RedirectResponse
    {
        $this->authorizeEdit($revision);

        $breakdown = $revision->tipe === MtoRevision::BREAKDOWN;

        // Hull dan jenis mengikuti revisinya, tidak bisa diganti dari form edit
        $request->merge(['project_id' => $revision->project_id, 'jenis_mto_id' => $revision->jenis_mto_id]);
        $data = $this->validasi($request, $breakdown);

        if ($breakdown) {
            $this->periksaDobelBreakdown($data);
            $this->periksaTerhadapActual($data);
        }

        $baru = collect($data['items'])->map(fn ($i) => [
            'material_id' => (int) $i['material_id'],
            'panel_id' => isset($i['panel_id']) ? (int) $i['panel_id'] : null,
            'jenis_mto_id' => $revision->jenis_mto_id,
            'qty_mto' => (int) $i['qty_mto'],
        ])->all();

        // Langsung tersimpan di revisi yang sama (tanpa approval), jadi item bisa ditambah bertahap
        DB::transaction(function () use ($request, $revision, $baru) {
            MtoRevision::lockForUpdate()->findOrFail($revision->id);

            $lama = $this->itemsOf($revision);

            // Isi revisi berubah sejak halaman edit dibuka: jangan menimpa pekerjaan orang lain diam-diam
            if ($request->versi !== $this->versiItem($lama)) {
                throw ValidationException::withMessages([
                    'items' => 'Belum disimpan: Rev '.$revision->revisi.' sudah diubah sejak halaman ini dibuka. '
                        .'Kalau Anda klik simpan lagi, isi revisi diganti dengan baris di bawah ini.',
                ]);
            }

            $this->gantiItem($revision, $baru);

            // Pengajuan lama yang belum diproses ditutup, supaya tidak menimpa isi yang baru
            MtoRevisionEdit::where('mto_revision_id', $revision->id)
                ->where('status', 'pending')
                ->update([
                    'status' => 'rejected',
                    'reviewed_by' => Auth::id(),
                    'reviewed_at' => now(),
                    'review_note' => 'Ditutup karena revisi diedit langsung.',
                ]);

            // Riwayat perubahan (sebelum dan sesudah) tetap dicatat
            MtoRevisionEdit::create([
                'mto_revision_id' => $revision->id,
                'requested_by' => Auth::id(),
                'old_items' => $lama,
                'items' => $baru,
                'status' => 'approved',
                'reviewed_by' => Auth::id(),
                'reviewed_at' => now(),
                'review_note' => 'Diedit langsung, tanpa approval.',
            ]);
        });

        return redirect('/mto/'.$revision->tipe.'?'.http_build_query([
            'project' => $revision->project_id,
            'revision' => $revision->id,
        ]))->with('success', 'Rev '.$revision->revisi.' berhasil disimpan.');
    }

    /* ================= Approval superadmin (hanya untuk sisa pengajuan lama; edit baru tidak butuh approval) ================= */

    public function approve(MtoRevisionEdit $edit): RedirectResponse
    {
        abort_unless(Auth::user()->role === 'superadmin', 403);

        DB::transaction(function () use ($edit) {
            $edit = MtoRevisionEdit::lockForUpdate()->findOrFail($edit->id);

            if ($edit->status !== 'pending') {
                return;
            }

            $this->gantiItem($edit->revision, $edit->items);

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

    // Daftar revisi satu hull (semua jenis) + nomor berikutnya per jenis (+ Actual aktif per jenis untuk Breakdown)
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
                'jenis_id' => (string) ($r->jenis_mto_id ?? ''),
                'revisi' => $r->revisi,
                'items_count' => $r->items_count,
                'aktif' => (bool) $r->is_active,
            ])->values(),
            // {jenis_id: nomor berikutnya}; jenis yang belum ada = Rev 0
            'next_rev' => (object) $revs->whereNotNull('jenis_mto_id')
                ->groupBy('jenis_mto_id')->map(fn ($g) => $g->max('revisi') + 1)->all(),
        ];

        if ($tipe === MtoRevision::BREAKDOWN) {
            $actual = $this->actualAktif($project->id);

            // null = hull belum punya Actual aktif; selain itu {jenis_id: {material_id: qty}}
            // Dari sini form Breakdown menentukan jenis dan material yang boleh dipilih
            $data['actual'] = $actual === null ? null : $this->asObjects($actual);

            // {jenis_id: nomor Rev Actual aktif yang diikuti Breakdown}
            $data['actual_rev'] = (object) $this->actualAktifRev($project->id);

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
        $revision->load(['project.jenisKapal', 'jenisMto']);

        $items = $revision->items()
            ->with(['material', 'jenisMto'])
            ->orderBy('id')
            ->get()
            // Material yang sama di beberapa panel (Breakdown) dijumlahkan jadi satu baris
            ->groupBy('material_id')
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
            'jenis' => $revision->jenisMto,
        ]);
    }

    /* ================= Helper ================= */

    // Hanya role project dan superadmin yang boleh mengedit revisi
    private function authorizeEdit(MtoRevision $revision): void
    {
        abort_unless(in_array(Auth::user()->role, ['project', 'superadmin'], true), 403);

        // Data lama yang tidak punya jenis hanya bisa dilihat dan disalin ke MTO baru
        abort_unless((bool) $revision->jenis_mto_id, 403, 'MTO lama tanpa jenis tidak bisa diedit. Buat MTO baru, lalu salin item dari revisi ini.');
    }

    private function hasPending(MtoRevision $revision): bool
    {
        return MtoRevisionEdit::where('mto_revision_id', $revision->id)
            ->where('status', 'pending')
            ->exists();
    }

    // Ganti semua item satu revisi (dipanggil di dalam transaksi)
    private function gantiItem(MtoRevision $revision, array $items): void
    {
        MtoItem::where('mto_revision_id', $revision->id)->delete();

        $now = now();
        $rows = collect($items)->map(fn ($i) => [
            'mto_revision_id' => $revision->id,
            'material_id' => (int) $i['material_id'],
            'panel_id' => $i['panel_id'] ?? null,
            // Jenis item selalu sama dengan jenis revisinya
            'jenis_mto_id' => $revision->jenis_mto_id,
            'qty_mto' => (int) $i['qty_mto'],
            'created_at' => $now,
            'updated_at' => $now,
        ])->all();

        foreach (array_chunk($rows, 500) as $chunk) {
            MtoItem::insert($chunk);
        }
    }

    // Penanda isi revisi, untuk mendeteksi perubahan orang lain sejak halaman edit dibuka
    private function versiItem(array $items): string
    {
        return md5(json_encode($items));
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

    /**
     * Revisi satu hull + tipe, dikelompokkan per jenis.
     * Mengembalikan [tab jenis, jenis yang dibuka, revisi jenis itu, revisi yang dibuka].
     */
    private function daftarRevisi(Request $request, ?Project $project, string $tipe, Collection $jenisMtos): array
    {
        $diminta = (int) $request->jenis ?: null;

        if ($diminta && ! $jenisMtos->contains('id', $diminta)) {
            $diminta = null;
        }

        if (! $project) {
            return [collect(), $diminta, collect(), null];
        }

        $semua = $project->mtoRevisions()
            ->tipe($tipe)
            ->withCount('items')
            ->orderByDesc('revisi')
            ->get();

        $namaJenis = $jenisMtos->pluck('nama_jenis_mto', 'id');

        // Satu tab per jenis yang punya MTO di hull ini; "Tanpa jenis" (data lama) paling belakang
        $tabs = $semua->groupBy(fn ($r) => (int) $r->jenis_mto_id)
            ->map(fn ($g, $jid) => (object) [
                'id' => $jid ?: null,
                'nama' => $jid ? ($namaJenis[$jid] ?? '-') : 'Tanpa jenis',
                'aktif' => $g->firstWhere('is_active', true)?->revisi,
                'buka' => ($g->firstWhere('is_active', true) ?? $g->first())->id,
            ])
            ->sortBy(fn ($t) => [$t->id === null ? 1 : 0, $t->nama])
            ->values();

        // Prioritas: jenis yang dipilih, lalu jenis dari revisi di alamat, lalu tab pertama
        $dariRevisi = $semua->firstWhere('id', (int) $request->revision);
        $jenisId = $diminta ?? ($dariRevisi ? $dariRevisi->jenis_mto_id : $tabs->first()?->id);

        $revisions = $semua->filter(fn ($r) => (int) $r->jenis_mto_id === (int) $jenisId)->values();

        // Prioritas: yang dipilih, lalu yang aktif, lalu yang terbaru
        $revision = $revisions->firstWhere('id', (int) $request->revision)
            ?? $revisions->firstWhere('is_active', true)
            ?? $revisions->first();

        return [$tabs, $jenisId, $revisions, $revision];
    }

    // BA untuk material yang ada di revisi ini saja: [material_id => data BA], material jenis lain tidak ikut.
    // Breakdown: material di MTO Plan aktif jenis yang sama juga ikut, karena bisa muncul di peringatan merah
    private function baMaterial(MtoRevision $revision): array
    {
        $ids = MtoItem::where('mto_revision_id', $revision->id)->distinct()->pluck('material_id')->flip()->all();

        if ($revision->tipe === MtoRevision::BREAKDOWN) {
            $ids += $this->actualAktif($revision->project_id)[$revision->jenis_mto_id] ?? [];
        }

        return array_intersect_key(BeritaAcaraController::perMaterial([$revision->project_id])[$revision->project_id] ?? [], $ids);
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

    // Nomor Rev MTO Actual yang aktif satu hull: [jenis_id => nomor rev]
    private function actualAktifRev(int $projectId): array
    {
        return MtoRevision::tipe(MtoRevision::ACTUAL)
            ->where('project_id', $projectId)
            ->where('is_active', true)
            ->whereNotNull('jenis_mto_id')
            ->pluck('revisi', 'jenis_mto_id')
            ->map(fn ($r) => (int) $r)
            ->all();
    }

    // Qty MTO Actual aktif satu hull: [jenis_id => [material_id => qty]], atau null kalau belum ada yang aktif
    private function actualAktif(int $projectId): ?array
    {
        $revs = MtoRevision::tipe(MtoRevision::ACTUAL)
            ->where('project_id', $projectId)
            ->where('is_active', true)
            ->whereNotNull('jenis_mto_id')
            ->pluck('jenis_mto_id', 'id');

        if ($revs->isEmpty()) {
            return null;
        }

        $items = MtoItem::whereIn('mto_revision_id', $revs->keys())
            ->get(['mto_revision_id', 'material_id', 'qty_mto'])
            ->groupBy('mto_revision_id');

        $hasil = [];
        foreach ($revs as $revId => $jenisId) {
            $hasil[(int) $jenisId] = ($items[$revId] ?? collect())
                ->pluck('qty_mto', 'material_id')
                ->map(fn ($q) => (int) $q)
                ->all();
        }

        return $hasil;
    }

    // Selisih satu revisi Breakdown terhadap MTO Actual aktif jenis yang sama, per material (semua panel dijumlahkan).
    // Mengembalikan [daftar (maks. 10), jumlah material yang belum sesuai]; kosong = sudah sesuai semua
    private function selisihTerhadapActual(MtoRevision $revision): array
    {
        $plan = $this->actualAktif($revision->project_id)[$revision->jenis_mto_id] ?? null;

        if ($plan === null) {
            return [[], 0];
        }

        $breakdown = MtoItem::where('mto_revision_id', $revision->id)
            ->selectRaw('material_id, SUM(qty_mto) as total')
            ->groupBy('material_id')
            ->pluck('total', 'material_id')
            ->map(fn ($t) => (int) round((float) $t))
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

        $materials = Material::whereIn('id', array_keys($sepuluh))
            ->get(['id', 'item_code', 'deskripsi'])
            ->keyBy('id');

        $daftar = [];
        foreach ($sepuluh as $mid => $v) {
            $daftar[] = [
                'material_id' => $mid,
                'code' => $materials[$mid]->item_code ?? (string) $mid,
                'desc' => $materials[$mid]->deskripsi ?? (string) $mid,
                'plan' => $v['plan'],
                'breakdown' => $v['breakdown'],
            ];
        }

        return [$daftar, $total];
    }

    // Breakdown: satu kombinasi material + panel hanya boleh sekali dalam satu revisi
    private function periksaDobelBreakdown(array $data): void
    {
        $keys = collect($data['items'])->map(fn ($i) => $i['material_id'].'-'.$i['panel_id']);

        if ($keys->count() !== $keys->unique()->count()) {
            throw ValidationException::withMessages([
                'items' => 'Satu material hanya boleh satu baris per panel dalam satu revisi.',
            ]);
        }
    }

    // Breakdown: material harus ada di MTO Plan aktif jenis yang sama;
    // total per material (semua panel) dibandingkan dengan Qty Plan-nya
    private function periksaTerhadapActual(array $data): void
    {
        $jenisId = (int) $data['jenis_mto_id'];
        $plan = $this->actualAktif((int) $data['project_id'])[$jenisId] ?? null;
        $jenisNama = JenisMto::whereKey($jenisId)->value('nama_jenis_mto');

        if ($plan === null) {
            throw ValidationException::withMessages([
                'jenis_mto_id' => 'Hull ini belum punya MTO Plan '.$jenisNama.' yang aktif. Isi MTO Plan dulu.',
            ]);
        }

        $rev = $this->actualAktifRev((int) $data['project_id'])[$jenisId] ?? '-';

        $diLuar = collect($data['items'])
            ->map(fn ($i) => (int) $i['material_id'])
            ->unique()
            ->reject(fn ($mid) => isset($plan[$mid]))
            ->values();

        if ($diLuar->isNotEmpty()) {
            $daftar = Material::whereIn('id', $diLuar->take(5))->pluck('item_code')->implode(', ');

            throw ValidationException::withMessages([
                'items' => 'Material tidak ada di MTO Plan '.$jenisNama.' Rev '.$rev.' (aktif): '
                    .$daftar.($diLuar->count() > 5 ? ' dan lainnya.' : '.'),
            ]);
        }

        if (! self::BLOKIR_MELEBIHI) {
            return;
        }

        // Total Breakdown per material (semua panel dijumlahkan)
        $lebih = collect($data['items'])
            ->groupBy(fn ($i) => (int) $i['material_id'])
            ->map(fn ($g) => (int) $g->sum('qty_mto'))
            ->filter(fn ($total, $mid) => $total > $plan[$mid]);

        if ($lebih->isNotEmpty()) {
            $lima = $lebih->take(5);
            $kodeMap = Material::whereIn('id', $lima->keys())->pluck('item_code', 'id');

            throw ValidationException::withMessages([
                'items' => $lima->map(fn ($total, $mid) => ($kodeMap[$mid] ?? $mid)
                    .' melebihi Qty Plan: plan '.$plan[$mid].', breakdown '.$total)->implode('; ')
                    .($lebih->count() > 5 ? '; dan '.($lebih->count() - 5).' lainnya.' : '.'),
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
            // Jenis dipilih sekali untuk satu MTO, bukan per item
            'jenis_mto_id' => ['required', Rule::in(JenisMto::pluck('id')->all())],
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
            'jenis_mto_id.required' => 'Pilih jenis MTO terlebih dahulu.',
            'jenis_mto_id.in' => 'Jenis MTO tidak valid.',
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

        // Actual tidak punya panel, jadi material tidak boleh dobel dalam satu revisi
        if (! $breakdown) {
            if ($materialIds->count() !== $unik->count()) {
                throw ValidationException::withMessages([
                    'items' => 'Ada material yang dipakai lebih dari sekali.',
                ]);
            }
        }

        return $data;
    }

    private function simpanRevisi(array $data, string $tipe): MtoRevision
    {
        return DB::transaction(function () use ($data, $tipe) {
            // Baris hull dikunci supaya dua orang yang menyimpan bersamaan tidak dapat nomor yang sama
            Project::whereKey($data['project_id'])->lockForUpdate()->first();

            // Nomor revisi dihitung per hull, tipe, DAN jenis
            $sejenis = MtoRevision::where('project_id', $data['project_id'])
                ->tipe($tipe)
                ->where('jenis_mto_id', $data['jenis_mto_id'])
                ->get(['revisi', 'is_active']);

            $revision = MtoRevision::create([
                'project_id' => $data['project_id'],
                'tipe' => $tipe,
                'jenis_mto_id' => (int) $data['jenis_mto_id'],
                'revisi' => $sejenis->isEmpty() ? 0 : $sejenis->max('revisi') + 1,
                'tanggal_revisi' => now()->toDateString(),
                'is_active' => false,
            ]);

            $now = now();
            $rows = collect($data['items'])->map(fn ($i) => [
                'mto_revision_id' => $revision->id,
                'material_id' => (int) $i['material_id'],
                'panel_id' => isset($i['panel_id']) ? (int) $i['panel_id'] : null,
                'jenis_mto_id' => $revision->jenis_mto_id,
                'qty_mto' => (int) $i['qty_mto'],
                'created_at' => $now,
                'updated_at' => $now,
            ])->all();

            foreach (array_chunk($rows, 500) as $chunk) {
                MtoItem::insert($chunk);
            }

            // Jenis ini belum punya revisi aktif (mis. revisi pertama): langsung aktif
            if (! $sejenis->contains('is_active', true)) {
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
