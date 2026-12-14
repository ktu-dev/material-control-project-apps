<?php

namespace App\Http\Controllers;

use App\Models\Lokasi;
use App\Models\Material;
use App\Models\MaterialRequest;
use App\Models\MaterialRequestEdit;
use App\Models\Panel;
use App\Models\Project;
use App\Models\RequestItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MaterialRequestController extends Controller
{
    /* ---------- Daftar (satu baris per item) ---------- */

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
            ])
            ->orderByDesc('material_requests.tanggal_request')
            ->orderByDesc('material_requests.id')
            ->orderBy('request_items.id')
            ->paginate(25)
            ->withQueryString();

        $lokasis = Lokasi::orderBy('nama_lokasi')->get(['id', 'nama_lokasi']);
        $panels = Panel::orderBy('nama_panel')->get(['id', 'nama_panel']);
        $material = $materialId ? Material::find($materialId, ['id', 'item_code', 'deskripsi']) : null;
        $filtered = (bool) ($lokasiId || $projectId || $panelId || $materialId || $dari || $sampai);

        $pendingIds = MaterialRequestEdit::where('status', 'pending')->pluck('material_request_id')->all();
        $pendingCount = Auth::user()->role === 'superadmin' ? count($pendingIds) : 0;

        return view('material-requests.index', compact(
            'lokasis', 'projects', 'panels', 'items', 'filtered',
            'lokasiId', 'projectId', 'panelId', 'materialId', 'material', 'dari', 'sampai',
            'pendingIds', 'pendingCount'
        ));
    }

    /* ---------- Form request baru ---------- */

    public function create(Request $request): View
    {
        $all = Project::orderBy('hull_no')->get(['id', 'hull_no', 'ukuran_kapal', 'lokasi_id']);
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

        $panels = Panel::orderBy('nama_panel')->get(['id', 'nama_panel']);
        $materials = Material::orderBy('item_code')->get(['id', 'item_code', 'deskripsi']);

        return view('material-requests.create', compact(
            'lokasis', 'lokasiId', 'projects', 'project', 'panels', 'materials', 'all'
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

        $data = $this->validateItems($request, $items, [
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

    /* ---------- Edit (butuh approval superadmin) ---------- */

    public function edit(MaterialRequest $materialRequest): View
    {
        $this->authorizeEdit($materialRequest);

        $materialRequest->load('project:id,hull_no,ukuran_kapal');

        $rows = old('items') ?: RequestItem::where('material_request_id', $materialRequest->id)
            ->orderBy('id')
            ->get(['material_id', 'qty', 'panel_id', 'remark'])
            ->map(fn ($i) => [
                'material_id' => $i->material_id,
                'qty' => (int) $i->qty,
                'panel_id' => $i->panel_id,
                'remark' => $i->remark,
            ])->all();

        $pending = MaterialRequestEdit::where('material_request_id', $materialRequest->id)
            ->where('status', 'pending')->exists();

        return view('material-requests.edit', [
            'mr' => $materialRequest,
            'project' => $materialRequest->project,
            'rows' => $rows,
            'pending' => $pending,
            'panels' => Panel::orderBy('nama_panel')->get(['id', 'nama_panel']),
            'materials' => Material::orderBy('item_code')->get(['id', 'item_code', 'deskripsi']),
        ]);
    }

    public function update(Request $request, MaterialRequest $materialRequest): RedirectResponse
    {
        $this->authorizeEdit($materialRequest);

        $items = $this->collectItems($request);
        $editUrl = '/material-requests/'.$materialRequest->id.'/edit';

        $back = function (Collection $rows) use ($request, $editUrl) {
            if ($rows->isEmpty()) {
                $rows->push($this->blankRow());
            }

            return redirect($editUrl)->withInput([
                'tanggal_request' => $request->input('tanggal_request'),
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

        $data = $this->validateItems($request, $items);
        $newItems = $this->normalizeItems($data['items']);

        $oldItems = RequestItem::where('material_request_id', $materialRequest->id)
            ->orderBy('id')->get(['material_id', 'panel_id', 'qty', 'remark'])->toArray();

        // Superadmin: langsung diterapkan + dicatat sebagai approved otomatis
        if (Auth::user()->role === 'superadmin') {
            DB::transaction(function () use ($materialRequest, $data, $newItems, $oldItems) {
                MaterialRequestEdit::create([
                    'material_request_id' => $materialRequest->id,
                    'requested_by' => Auth::id(),
                    'old_tanggal_request' => $materialRequest->tanggal_request,
                    'old_items' => $oldItems,
                    'tanggal_request' => Carbon::parse($data['tanggal_request']),
                    'items' => $newItems,
                    'status' => 'approved',
                    'reviewed_by' => Auth::id(),
                    'reviewed_at' => now(),
                    'review_note' => 'Diedit langsung oleh superadmin',
                ]);

                $this->applyChanges($materialRequest, $data['tanggal_request'], $newItems);
            });

            return redirect('/material-requests?project='.$materialRequest->project_id)
                ->with('success', 'Request '.$materialRequest->no_invoice.' berhasil diubah.');
        }

        // User lain: jadi pengajuan pending
        $pending = MaterialRequestEdit::where('material_request_id', $materialRequest->id)
            ->where('status', 'pending')->exists();

        if ($pending) {
            return redirect($editUrl)->withInput()->withErrors([
                'items' => 'Request ini masih punya pengajuan perubahan yang menunggu approval.',
            ]);
        }

        MaterialRequestEdit::create([
            'material_request_id' => $materialRequest->id,
            'requested_by' => Auth::id(),
            'old_tanggal_request' => $materialRequest->tanggal_request,
            'old_items' => $oldItems,
            'tanggal_request' => Carbon::parse($data['tanggal_request']),
            'items' => $newItems,
        ]);

        return redirect('/material-requests?project='.$materialRequest->project_id)
            ->with('success', 'Perubahan '.$materialRequest->no_invoice.' diajukan, menunggu approval superadmin.');
    }

    /* ---------- Approval superadmin ---------- */

    public function approvals(): View
    {
        abort_unless(Auth::user()->role === 'superadmin', 403);

        $edits = MaterialRequestEdit::with([
            'materialRequest:id,no_invoice,project_id',
            'materialRequest.project:id,hull_no',
            'requester:id,username',
            'reviewer:id,username',
        ])
            ->orderByRaw("status = 'pending' desc")
            ->latest()
            ->paginate(15);

        $ids = $edits->flatMap(fn ($e) => collect($e->items)->merge($e->old_items)->pluck('material_id'))->unique();

        return view('material-requests.approvals', [
            'edits' => $edits,
            'materials' => Material::whereIn('id', $ids)->get(['id', 'item_code', 'deskripsi'])->keyBy('id'),
            'panels' => Panel::pluck('nama_panel', 'id'),
        ]);
    }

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

        return back()->with('success', 'Perubahan disetujui dan diterapkan.');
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

        return back()->with('success', 'Pengajuan ditolak.');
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

    private function authorizeEdit(MaterialRequest $mr): void
    {
        $user = Auth::user();

        $boleh = $user->role === 'superadmin'
            || (in_array($user->role, ['project', 'production']) && (int) $mr->created_by === (int) $user->id);

        abort_unless($boleh, 403);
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
                'remark' => $r['remark'] ?? null,
            ])
            ->values();
    }

    private function normalizeItems(array $items): array
    {
        return collect($items)->map(fn ($i) => [
            'material_id' => (int) $i['material_id'],
            'panel_id' => (int) $i['panel_id'],
            'qty' => (int) $i['qty'],
            'remark' => ($i['remark'] ?? '') !== '' ? $i['remark'] : null,
        ])->all();
    }

    private function validateItems(Request $request, Collection $items, array $extra = []): array
    {
        $request->merge([
            'items' => $items->reject(fn ($r) => $this->isBlank($r))->values()->all(),
        ]);

        return $request->validate($extra + [
            'tanggal_request' => 'required|date',
            'items' => 'required|array|min:1',
            'items.*.material_id' => 'required|exists:materials,id',
            'items.*.qty' => 'required|integer|min:1',
            'items.*.panel_id' => 'required|exists:panels,id',
            'items.*.remark' => 'nullable|string|max:255',
        ], [
            'items.required' => 'Tambahkan minimal satu item.',
            'items.min' => 'Tambahkan minimal satu item.',
            'items.*.material_id.required' => 'Material pada item :position wajib dipilih.',
            'items.*.qty.required' => 'Qty pada item :position wajib diisi.',
            'items.*.qty.integer' => 'Qty pada item :position harus bilangan bulat.',
            'items.*.qty.min' => 'Qty pada item :position minimal 1.',
            'items.*.panel_id.required' => 'Lokasi/panel pada item :position wajib dipilih.',
        ]);
    }

    private function blankRow(): array
    {
        return ['material_id' => null, 'qty' => null, 'panel_id' => null, 'remark' => null];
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
