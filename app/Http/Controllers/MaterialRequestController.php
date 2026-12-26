<?php

namespace App\Http\Controllers;

use App\Models\JenisMto;
use App\Models\Lokasi;
use App\Models\Material;
use App\Models\MaterialRequest;
use App\Models\MaterialRequestEdit;
use App\Models\MtoItem;
use App\Models\MtoRevision;
use App\Models\Panel;
use App\Models\Project;
use App\Models\RequestItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MaterialRequestController extends Controller
{
    /* ---------- Daftar (satu baris per item, dikelompokkan per invoice di tampilan) ---------- */

    public function index(Request $request): View
    {
        $lokasiId = (int) $request->input('lokasi') ?: null;
        $projectId = (int) $request->input('project') ?: null;
        $panelId = (int) $request->input('panel') ?: null;
        $materialId = (int) $request->input('material') ?: null;
        $dari = $this->cleanDate($request->input('dari'));
        $sampai = $this->cleanDate($request->input('sampai'));

        if ($dari && $sampai && $dari > $sampai) {
            [$dari, $sampai] = [$sampai, $dari];
        }

        $projects = Project::query()
            ->when($lokasiId, fn ($q) => $q->where('lokasi_id', $lokasiId))
            ->orderBy('hull_no')
            ->get(['id', 'hull_no', 'ukuran_kapal', 'lokasi_id']);

        if ($projectId && ! $projects->contains('id', $projectId)) {
            $projectId = null;
        }

        $filters = [
            'project' => $projectId,
            'panel' => $panelId,
            'dari' => $dari ? Carbon::parse($dari)->startOfDay()->format('Y-m-d H:i:s') : null,
            'sampai' => $sampai ? Carbon::parse($sampai)->endOfDay()->format('Y-m-d H:i:s') : null,
        ];

        $items = RequestItem::query()
            ->filter($filters)
            ->when($materialId, fn ($q) => $q->where('request_items.material_id', $materialId))
            ->when($lokasiId && ! $projectId, fn ($q) => $q->whereHas(
                'materialRequest.project', fn ($p) => $p->where('lokasi_id', $lokasiId)
            ))
            ->with([
                'materialRequest:id,no_invoice,project_id,created_by,tanggal_request',
                'materialRequest.project:id,hull_no',
                'materialRequest.creator:id,username',
                'material:id,item_code,deskripsi',
                'panel:id,nama_panel',
                'jenisMto:id,nama_jenis_mto',
            ])
            ->orderByDesc('material_requests.tanggal_request')
            ->orderByDesc('material_requests.id')
            ->orderBy('request_items.id')
            ->paginate(25)
            ->withQueryString();

        // Material yang sudah punya BA: [project_id => [material_id => BA]]
        $baMaterial = BeritaAcaraController::perMaterial(
            $items->getCollection()->pluck('materialRequest.project_id')->filter()->unique()->values()->all()
        );

        $lokasis = Lokasi::orderBy('nama_lokasi')->get(['id', 'nama_lokasi']);
        $panels = Panel::orderBy('nama_panel')->get(['id', 'nama_panel']);
        $material = $materialId ? Material::find($materialId, ['id', 'item_code', 'deskripsi']) : null;
        $filtered = (bool) ($lokasiId || $projectId || $panelId || $materialId || $dari || $sampai);

        $pendingIds = MaterialRequestEdit::where('status', 'pending')->pluck('material_request_id')->all();
        $pendingCount = Auth::user()->role === 'superadmin' ? count($pendingIds) : 0;

        // Data untuk pop up approval (superadmin saja)
        $pendingEdits = collect();
        $editMaterials = collect();
        $editPanels = collect();
        $editJenis = collect();

        if ($pendingCount > 0) {
            $pendingEdits = MaterialRequestEdit::with([
                'materialRequest:id,no_invoice,project_id',
                'materialRequest.project:id,hull_no',
                'requester:id,username',
            ])->where('status', 'pending')->oldest()->get();

            $mids = $pendingEdits
                ->flatMap(fn ($e) => collect($e->items)->merge($e->old_items)->pluck('material_id'))
                ->unique();

            $editMaterials = Material::whereIn('id', $mids)->get(['id', 'item_code', 'deskripsi'])->keyBy('id');
            $editPanels = Panel::pluck('nama_panel', 'id');
            $editJenis = JenisMto::pluck('nama_jenis_mto', 'id');
        }

        return view('material-requests.index', compact(
            'lokasis', 'projects', 'panels', 'items', 'filtered',
            'lokasiId', 'projectId', 'panelId', 'materialId', 'material', 'dari', 'sampai',
            'pendingIds', 'pendingCount', 'pendingEdits', 'editMaterials', 'editPanels', 'editJenis',
            'baMaterial'
        ));
    }

    /* ---------- Form request baru ---------- */

    public function create(Request $request): View
    {
        $all = Project::orderBy('hull_no')->get(['id', 'hull_no', 'ukuran_kapal', 'lokasi_id', 'jenis_kapal_id']);
        $lokasis = Lokasi::orderBy('nama_lokasi')->get(['id', 'nama_lokasi']);

        $project = $all->firstWhere('id', (int) ($request->project ?? old('project_id')));
        $lokasiId = (int) $request->lokasi ?: null;

        if ($lokasiId && $project && (int) $project->lokasi_id !== $lokasiId) {
            $project = null;
        }

        if (! $lokasiId) {
            $lokasiId = (int) ($project->lokasi_id ?? $all->sortByDesc('id')->first()?->lokasi_id) ?: null;
        }

        $projects = $all->filter(fn ($p) => (int) $p->lokasi_id === $lokasiId)->values();
        $project ??= $projects->sortByDesc('id')->first();

        // Panel yang boleh dipilih = panel untuk jenis kapal hull ini
        $panels = Panel::untukJenisKapal($project?->jenis_kapal_id)->orderBy('nama_panel')->get(['id', 'nama_panel']);

        // Material + jenis yang boleh di-request = isi MTO Actual aktif hull ini
        $jenisMap = $project ? $this->mtoMap((int) $project->id) : [];
        $hasMto = ! empty($jenisMap);
        $qtyPlan = $project ? $this->qtyPlan((int) $project->id) : [];
        $materials = Material::whereIn('id', array_keys($jenisMap))->orderBy('item_code')
            ->get(['id', 'item_code', 'deskripsi']);
        $jenisList = JenisMto::orderBy('nama_jenis_mto')->get(['id', 'nama_jenis_mto']);

        // Material hull ini yang sudah punya BA, untuk penanda di form
        $baMaterial = $project ? (BeritaAcaraController::perMaterial([$project->id])[$project->id] ?? []) : [];

        return view('material-requests.create', compact(
            'lokasis', 'lokasiId', 'projects', 'project', 'panels', 'materials', 'all',
            'jenisList', 'jenisMap', 'hasMto', 'qtyPlan', 'baMaterial'
        ));
    }

    /* ---------- Simpan / tambah baris / hapus baris ---------- */

    public function store(Request $request): RedirectResponse
    {
        $items = $this->collectItems($request);

        if ($request->filled('remove')) {
            $items->forget((int) $request->input('remove'));

            return $this->backToForm($request, $items->values());
        }

        if ($request->input('action') === 'add') {
            return $this->backToForm($request, $items->push($this->blankRow())->values());
        }

        $data = $this->validateItems($request, $items, (int) $request->input('project_id'), [
            'project_id' => 'required|exists:projects,id',
        ]);

        $mr = DB::transaction(function () use ($data) {
            $mr = MaterialRequest::create([
                'no_invoice' => MaterialRequest::generateNumber(),
                'project_id' => $data['project_id'],
                'created_by' => Auth::id(),
                'tanggal_request' => Carbon::parse($data['tanggal_request']),
            ]);

            $this->insertItems($mr, $this->normalizeItems($data['items']));

            return $mr;
        });

        return redirect('/material-requests?project='.$data['project_id'])
            ->with('success', 'Request '.$mr->no_invoice.' berhasil dibuat.');
    }

    /* ---------- Edit (superadmin, project, production: langsung tersimpan, tanpa approval) ---------- */

    public function edit(MaterialRequest $materialRequest): View
    {
        $this->authorizeEdit();

        $materialRequest->load('project:id,hull_no,ukuran_kapal,jenis_kapal_id');

        $rows = old('items') ?: RequestItem::where('material_request_id', $materialRequest->id)
            ->orderBy('id')
            ->get(['material_id', 'qty', 'panel_id', 'jenis_mto_id', 'remark'])
            ->map(fn ($i) => [
                'material_id' => $i->material_id,
                'qty' => (int) $i->qty,
                'panel_id' => $i->panel_id,
                'jenis_mto_id' => $i->jenis_mto_id,
                'remark' => $i->remark,
            ])->all();

        $pending = MaterialRequestEdit::where('material_request_id', $materialRequest->id)
            ->where('status', 'pending')->exists();

        $jenisMap = $this->mtoMap((int) $materialRequest->project_id);

        // Material yang sudah ada di request tetap ditampilkan, walau sudah tidak ada di MTO
        // (validasi akan menolaknya saat disimpan, jadi pengguna tahu harus menggantinya)
        $materialIds = array_unique(array_merge(
            array_keys($jenisMap),
            collect($rows)->pluck('material_id')->filter()->map(fn ($v) => (int) $v)->all()
        ));

        // Sama untuk panel: yang sudah ada di request tetap tampil, walau bukan untuk jenis kapal hull ini
        $panelIds = collect($rows)->pluck('panel_id')->filter()->map(fn ($v) => (int) $v)->unique()->all();

        $panels = Panel::where(fn ($q) => $q
            ->untukJenisKapal($materialRequest->project?->jenis_kapal_id)
            ->orWhereIn('id', $panelIds))
            ->orderBy('nama_panel')
            ->get(['id', 'nama_panel']);

        return view('material-requests.edit', [
            'mr' => $materialRequest,
            'project' => $materialRequest->project,
            'rows' => $rows,
            'pending' => $pending,
            'hasMto' => ! empty($jenisMap),
            'jenisMap' => $jenisMap,
            'baMaterial' => BeritaAcaraController::perMaterial([$materialRequest->project_id])[$materialRequest->project_id] ?? [],
            'qtyPlan' => $this->qtyPlan((int) $materialRequest->project_id, (int) $materialRequest->id),
            'panels' => $panels,
            'materials' => Material::whereIn('id', $materialIds)->orderBy('item_code')
                ->get(['id', 'item_code', 'deskripsi']),
            'jenisList' => JenisMto::orderBy('nama_jenis_mto')->get(['id', 'nama_jenis_mto']),
        ]);
    }

    public function update(Request $request, MaterialRequest $materialRequest): RedirectResponse
    {
        $this->authorizeEdit();

        $items = $this->collectItems($request);
        $editUrl = '/material-requests/'.$materialRequest->id.'/edit';

        $back = function (Collection $rows) use ($request, $editUrl) {
            if ($rows->isEmpty()) {
                $rows->push($this->blankRow());
            }

            return redirect($editUrl)->withInput([
                'tanggal_request' => $request->input('tanggal_request'),
                'jenis_mto_id' => $request->input('jenis_mto_id'),
                'items' => $rows->values()->all(),
            ]);
        };

        if ($request->filled('remove')) {
            $items->forget((int) $request->input('remove'));

            return $back($items->values());
        }

        if ($request->input('action') === 'add') {
            return $back($items->push($this->blankRow())->values());
        }

        $data = $this->validateItems($request, $items, (int) $materialRequest->project_id, [], $materialRequest);
        $newItems = $this->normalizeItems($data['items']);

        // Langsung tersimpan tanpa approval, siapa pun yang mengedit
        DB::transaction(function () use ($materialRequest, $data, $newItems) {
            $mr = MaterialRequest::lockForUpdate()->findOrFail($materialRequest->id);

            $oldTanggal = $mr->tanggal_request;
            $oldItems = RequestItem::where('material_request_id', $mr->id)
                ->orderBy('id')->get(['material_id', 'panel_id', 'jenis_mto_id', 'qty', 'remark'])->toArray();

            $this->applyChanges($mr, $data['tanggal_request'], $newItems);

            // Pengajuan lama yang belum diproses ditutup, supaya tidak menimpa isi yang baru
            MaterialRequestEdit::where('material_request_id', $mr->id)
                ->where('status', 'pending')
                ->update([
                    'status' => 'rejected',
                    'reviewed_by' => Auth::id(),
                    'reviewed_at' => now(),
                    'review_note' => 'Ditutup karena request diedit langsung.',
                ]);

            // Riwayat perubahan (sebelum dan sesudah) tetap dicatat
            $riwayat = MaterialRequestEdit::create([
                'material_request_id' => $mr->id,
                'requested_by' => Auth::id(),
                'old_tanggal_request' => $oldTanggal,
                'old_items' => $oldItems,
                'tanggal_request' => Carbon::parse($data['tanggal_request']),
                'items' => $newItems,
            ]);

            $riwayat->update([
                'status' => 'approved',
                'reviewed_by' => Auth::id(),
                'reviewed_at' => now(),
                'review_note' => 'Diedit langsung, tanpa approval.',
            ]);
        });

        return redirect('/material-requests?project='.$materialRequest->project_id)
            ->with('success', 'Request '.$materialRequest->no_invoice.' berhasil diperbarui.');
    }

    /* ---------- Approval superadmin (hanya untuk sisa pengajuan lama; edit baru tidak butuh approval) ---------- */

    public function approve(MaterialRequestEdit $edit): RedirectResponse
    {
        abort_unless(Auth::user()->role === 'superadmin', 403);

        DB::transaction(function () use ($edit) {
            $edit = MaterialRequestEdit::lockForUpdate()->findOrFail($edit->id);

            if ($edit->status !== 'pending') {
                return;
            }

            $this->applyChanges($edit->materialRequest, $edit->tanggal_request, $edit->items);

            $edit->update([
                'status' => 'approved',
                'reviewed_by' => Auth::id(),
                'reviewed_at' => now(),
            ]);
        });

        return back()->with('success', 'Perubahan disetujui dan diterapkan.')->with('open_approval', true);
    }

    public function reject(Request $request, MaterialRequestEdit $edit): RedirectResponse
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

    /* ---------- Print (ikut filter di halaman daftar, tanpa paginasi) ---------- */

    public function print(Request $request): View
    {
        $lokasiId = (int) $request->input('lokasi') ?: null;
        $projectId = (int) $request->input('project') ?: null;
        $panelId = (int) $request->input('panel') ?: null;
        $materialId = (int) $request->input('material') ?: null;
        $dari = $this->cleanDate($request->input('dari'));
        $sampai = $this->cleanDate($request->input('sampai'));

        if ($dari && $sampai && $dari > $sampai) {
            [$dari, $sampai] = [$sampai, $dari];
        }

        $filters = [
            'project' => $projectId,
            'panel' => $panelId,
            'dari' => $dari ? Carbon::parse($dari)->startOfDay()->format('Y-m-d H:i:s') : null,
            'sampai' => $sampai ? Carbon::parse($sampai)->endOfDay()->format('Y-m-d H:i:s') : null,
        ];

        $items = RequestItem::query()
            ->filter($filters)
            ->when($materialId, fn ($q) => $q->where('request_items.material_id', $materialId))
            ->when($lokasiId && ! $projectId, fn ($q) => $q->whereHas(
                'materialRequest.project', fn ($p) => $p->where('lokasi_id', $lokasiId)
            ))
            ->with([
                'materialRequest:id,no_invoice,project_id,created_by,tanggal_request',
                'materialRequest.project:id,hull_no',
                'materialRequest.creator:id,username',
                'material:id,item_code,deskripsi',
                'panel:id,nama_panel',
                'jenisMto:id,nama_jenis_mto',
            ])
            ->orderByDesc('material_requests.tanggal_request')
            ->orderByDesc('material_requests.id')
            ->orderBy('request_items.id')
            ->get();

        $project = $projectId ? Project::with('jenisKapal')->find($projectId) : null;
        $lokasiNama = Lokasi::find($project?->lokasi_id ?? $lokasiId)?->nama_lokasi;
        $panel = $panelId ? Panel::find($panelId, ['id', 'nama_panel']) : null;
        $material = $materialId ? Material::find($materialId, ['id', 'item_code', 'deskripsi']) : null;

        return view('material-requests.print', compact(
            'items', 'project', 'lokasiNama', 'panel', 'material', 'dari', 'sampai'
        ));
    }

    /* ---------- Helper ---------- */

    private function authorizeEdit(): void
    {
        abort_unless(in_array(Auth::user()->role, ['superadmin', 'project', 'production']), 403);
    }

    // Subquery id revisi MTO Actual aktif satu hull (satu per jenis MTO)
    private function revisiAktif(int $projectId)
    {
        return MtoRevision::tipe(MtoRevision::ACTUAL)
            ->where('project_id', $projectId)
            ->where('is_active', true)
            ->select('id');
    }

    // Isi MTO Actual aktif satu hull: [material_id => [jenis_mto_id, ...]]
    // Hull tanpa Actual aktif menghasilkan array kosong (tidak ada material yang bisa di-request)
    private function mtoMap(int $projectId): array
    {
        $map = [];

        // Satu revisi aktif per jenis MTO
        MtoItem::whereIn('mto_revision_id', $this->revisiAktif($projectId))
            ->get(['material_id', 'jenis_mto_id'])
            ->each(function ($m) use (&$map) {
                $map[(int) $m->material_id][(int) $m->jenis_mto_id] = true;
            });

        return array_map(fn ($jenis) => array_keys($jenis), $map);
    }

    // Qty Plan (MTO Actual aktif) dan total yang sudah di-request, per material + jenis (semua panel):
    // ['material_id-jenis_id' => ['plan' => 100, 'req' => 40]]
    // Saat edit, request yang sedang diedit ($kecualiId) tidak ikut dihitung di 'req'
    private function qtyPlan(int $projectId, ?int $kecualiId = null): array
    {
        $kunci = fn ($r) => (int) $r->material_id.'-'.(int) $r->jenis_mto_id;

        $req = RequestItem::query()
            ->whereIn('material_request_id', MaterialRequest::where('project_id', $projectId)
                ->when($kecualiId, fn ($q) => $q->where('id', '!=', $kecualiId))
                ->select('id'))
            ->groupBy('material_id', 'jenis_mto_id')
            ->selectRaw('material_id, jenis_mto_id, SUM(qty) as total')
            ->get()
            ->mapWithKeys(fn ($r) => [$kunci($r) => (float) $r->total]);

        return MtoItem::whereIn('mto_revision_id', $this->revisiAktif($projectId))
            ->groupBy('material_id', 'jenis_mto_id')
            ->selectRaw('material_id, jenis_mto_id, SUM(qty_mto) as total')
            ->get()
            ->mapWithKeys(fn ($r) => [$kunci($r) => [
                'plan' => (float) $r->total,
                'req' => $req[$kunci($r)] ?? 0,
            ]])
            ->all();
    }

    // Pastikan tiap item (material + jenis) memang ada di MTO Actual aktif hull itu
    private function assertInMto(array $items, int $projectId): void
    {
        $map = $this->mtoMap($projectId);
        $errors = [];

        if (empty($map)) {
            throw ValidationException::withMessages([
                'items' => 'Hull ini belum punya MTO Actual aktif, jadi belum bisa request material.',
            ]);
        }

        foreach (array_values($items) as $n => $i) {
            $pos = $n + 1;
            $mid = (int) $i['material_id'];
            $jid = (int) $i['jenis_mto_id'];

            if (! isset($map[$mid])) {
                $errors["items.$n.material_id"] = "Material pada item $pos tidak ada di MTO hull ini.";
            } elseif (! in_array($jid, $map[$mid], true)) {
                $errors["items.$n.jenis_mto_id"] = "Jenis MTO pada item $pos tidak sesuai dengan MTO material ini.";
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    // Pastikan panel tiap item memang untuk jenis kapal hull itu
    private function assertPanelSesuai(array $items, int $projectId): void
    {
        $jenisKapalId = Project::whereKey($projectId)->value('jenis_kapal_id');
        $boleh = Panel::untukJenisKapal($jenisKapalId)->pluck('id')->flip();
        $errors = [];

        foreach (array_values($items) as $n => $i) {
            if (! $boleh->has((int) $i['panel_id'])) {
                $errors["items.$n.panel_id"] = 'Panel pada item '.($n + 1).' tidak sesuai dengan jenis kapal hull ini.';
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function applyChanges(MaterialRequest $mr, $tanggal, array $items): void
    {
        $mr->update(['tanggal_request' => Carbon::parse($tanggal)]);

        RequestItem::where('material_request_id', $mr->id)->delete();

        $this->insertItems($mr, $items);
    }

    private function insertItems(MaterialRequest $mr, array $items): void
    {
        $now = now();

        $rows = collect($items)->map(fn ($i) => [
            'material_request_id' => $mr->id,
            'panel_id' => (int) $i['panel_id'],
            'jenis_mto_id' => (int) $i['jenis_mto_id'],
            'material_id' => (int) $i['material_id'],
            'qty' => (int) $i['qty'],
            'remark' => ($i['remark'] ?? '') !== '' ? $i['remark'] : null,
            'created_at' => $now,
            'updated_at' => $now,
        ])->all();

        foreach (array_chunk($rows, 100) as $chunk) {
            RequestItem::insert($chunk);
        }
    }

    private function collectItems(Request $request): Collection
    {
        return collect($request->input('items', []))
            ->map(fn ($r) => [
                'material_id' => $r['material_id'] ?? null,
                'qty' => $r['qty'] ?? null,
                'panel_id' => $r['panel_id'] ?? null,
                'jenis_mto_id' => $r['jenis_mto_id'] ?? null,
                'remark' => $r['remark'] ?? null,
            ])
            ->values();
    }

    private function normalizeItems(array $items): array
    {
        return collect($items)->map(fn ($i) => [
            'material_id' => (int) $i['material_id'],
            'panel_id' => (int) $i['panel_id'],
            'jenis_mto_id' => (int) $i['jenis_mto_id'],
            'qty' => (int) $i['qty'],
            'remark' => ($i['remark'] ?? '') !== '' ? $i['remark'] : null,
        ])->all();
    }

    private function validateItems(Request $request, Collection $items, int $projectId, array $extra = [], ?MaterialRequest $materialRequest = null): array
    {
        // Satu request = satu jenis MTO, dipilih sekali di atas lalu dipakai semua item.
        // Form tanpa pilihan di atas = request lama yang isinya campur jenis: jenis tetap per item
        $perItem = $materialRequest && ! $request->has('jenis_mto_id');

        $request->merge([
            'items' => $items->reject(fn ($r) => $this->isBlank($r))
                ->map(fn ($r) => $perItem ? $r : ['jenis_mto_id' => $request->input('jenis_mto_id')] + $r)
                ->values()->all(),
        ]);

        $jenisTable = (new JenisMto)->getTable();

        if (! $perItem) {
            $request->validate(['jenis_mto_id' => 'required|exists:'.$jenisTable.',id'], [
                'jenis_mto_id.required' => 'Pilih jenis MTO terlebih dahulu.',
                'jenis_mto_id.exists' => 'Jenis MTO tidak valid.',
            ]);
        }

        $data = $request->validate($extra + [
            'tanggal_request' => 'required|date',
            'items' => 'required|array|min:1',
            'items.*.material_id' => 'required|exists:materials,id',
            'items.*.qty' => 'required|integer|min:1',
            'items.*.panel_id' => 'required|exists:panels,id',
            'items.*.jenis_mto_id' => 'required|exists:'.$jenisTable.',id',
            'items.*.remark' => 'nullable|string|max:255',
        ], [
            'items.required' => 'Tambahkan minimal satu item.',
            'items.min' => 'Tambahkan minimal satu item.',
            'items.*.material_id.required' => 'Material pada item :position wajib dipilih.',
            'items.*.qty.required' => 'Qty pada item :position wajib diisi.',
            'items.*.qty.integer' => 'Qty pada item :position harus bilangan bulat.',
            'items.*.qty.min' => 'Qty pada item :position minimal 1.',
            'items.*.panel_id.required' => 'Lokasi/panel pada item :position wajib dipilih.',
            'items.*.jenis_mto_id.required' => 'Jenis MTO pada item :position wajib dipilih.',
        ]);

        $this->assertInMto($data['items'], $projectId);
        $this->assertPanelSesuai($data['items'], $projectId);

        return $data;
    }

    private function blankRow(): array
    {
        return ['material_id' => null, 'qty' => null, 'panel_id' => null, 'jenis_mto_id' => null, 'remark' => null];
    }

    private function isBlank(array $row): bool
    {
        return collect($row)->every(fn ($v) => $v === null || trim((string) $v) === '');
    }

    private function backToForm(Request $request, Collection $items): RedirectResponse
    {
        if ($items->isEmpty()) {
            $items->push($this->blankRow());
        }

        return redirect('/material-requests/create?project='.(int) $request->input('project_id'))
            ->withInput([
                'project_id' => $request->input('project_id'),
                'tanggal_request' => $request->input('tanggal_request'),
                'jenis_mto_id' => $request->input('jenis_mto_id'),
                'items' => $items->all(),
            ]);
    }

    private function cleanDate(?string $value): ?string
    {
        if (! $value) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', substr($value, 0, 10))->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }
}
