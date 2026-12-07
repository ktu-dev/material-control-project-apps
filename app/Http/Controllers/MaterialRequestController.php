<?php

namespace App\Http\Controllers;

use App\Models\Lokasi;
use App\Models\Material;
use App\Models\MaterialRequest;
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
        $materialId = (int) $request->input('material') ?: null; // dari badge status di Summary
        $dari = $this->cleanDate($request->input('dari'));
        $sampai = $this->cleanDate($request->input('sampai'));

        if ($dari && $sampai && $dari > $sampai) {
            [$dari, $sampai] = [$sampai, $dari];
        }

        // Hull di dropdown mengikuti lokasi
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
                'materialRequest:id,project_id,created_by,tanggal_request',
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

        return view('material-requests.index', compact(
            'lokasis', 'projects', 'panels', 'items', 'filtered',
            'lokasiId', 'projectId', 'panelId', 'materialId', 'material', 'dari', 'sampai'
        ));
    }

    /* ---------- Form request baru ---------- */

    public function create(Request $request): View
    {
        $all = Project::orderBy('hull_no')->get(['id', 'hull_no', 'ukuran_kapal', 'lokasi_id']);
        $lokasis = Lokasi::orderBy('nama_lokasi')->get(['id', 'nama_lokasi']);

        $project = $all->firstWhere('id', (int) ($request->project ?? old('project_id')));
        $lokasiId = (int) $request->lokasi ?: null;

        // Hull terpilih bukan milik lokasi yang dipilih -> abaikan
        if ($lokasiId && $project && (int) $project->lokasi_id !== $lokasiId) {
            $project = null;
        }

        // Lokasi belum dipilih -> ikut lokasi hull, atau hull terbaru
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
        $items = collect($request->input('items', []))
            ->map(fn ($r) => [
                'material_id' => $r['material_id'] ?? null,
                'qty' => $r['qty'] ?? null,
                'panel_id' => $r['panel_id'] ?? null,
                'remark' => $r['remark'] ?? null,
            ])
            ->values();

        // Tombol hapus baris
        if ($request->filled('remove')) {
            $items->forget((int) $request->input('remove'));

            return $this->backToForm($request, $items->values());
        }

        // Tombol tambah item
        if ($request->input('action') === 'add') {
            return $this->backToForm($request, $items->push($this->blankRow())->values());
        }

        // Kirim: buang baris kosong total, lalu validasi
        $request->merge([
            'items' => $items->reject(fn ($r) => $this->isBlank($r))->values()->all(),
        ]);

        $data = $request->validate([
            'project_id' => 'required|exists:projects,id',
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

        DB::transaction(function () use ($data) {
            $mr = MaterialRequest::create([
                'project_id' => $data['project_id'],
                'created_by' => Auth::id(),
                'tanggal_request' => Carbon::parse($data['tanggal_request']),
            ]);

            $now = now();

            $rows = collect($data['items'])->map(fn ($i) => [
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
        });

        return redirect('/material-requests?project='.$data['project_id'])
            ->with('success', 'Request material berhasil dibuat.');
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
                'materialRequest:id,project_id,created_by,tanggal_request',
                'materialRequest.project:id,hull_no',
                'materialRequest.creator:id,username',
                'material:id,item_code,deskripsi',
                'panel:id,nama_panel',
            ])
            ->orderByDesc('material_requests.tanggal_request')
            ->orderByDesc('material_requests.id')
            ->orderBy('request_items.id')
            ->get();

        // Info untuk kop print
        $project = $projectId ? Project::with('jenisKapal')->find($projectId) : null;
        $lokasiNama = Lokasi::find($project?->lokasi_id ?? $lokasiId)?->nama_lokasi;
        $panel = $panelId ? Panel::find($panelId, ['id', 'nama_panel']) : null;
        $material = $materialId ? Material::find($materialId, ['id', 'item_code', 'deskripsi']) : null;

        return view('material-requests.print', compact(
            'items', 'project', 'lokasiNama', 'panel', 'material', 'dari', 'sampai'
        ));
    }

    /* ---------- Helper ---------- */

    private function blankRow(): array
    {
        return ['material_id' => null, 'qty' => null, 'panel_id' => null, 'remark' => null];
    }

    private function isBlank(array $row): bool
    {
        return collect($row)->every(fn ($v) => $v === null || trim((string) $v) === '');
    }

    // Kembali ke form dengan isian yang sama dan daftar baris yang sudah diubah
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
