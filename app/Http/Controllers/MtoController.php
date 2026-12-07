<?php

namespace App\Http\Controllers;

use App\Models\JenisMto;
use App\Models\Lokasi;
use App\Models\Material;
use App\Models\MtoItem;
use App\Models\MtoRevision;
use App\Models\Panel;
use App\Models\Project;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MtoController extends Controller
{
    /* ---------- Daftar + modal revisi baru ---------- */

    public function index(Request $request): View
    {
        $lokasiId = (int) $request->lokasi ?: null;
        $lokasis = Lokasi::orderBy('nama_lokasi')->get(['id', 'nama_lokasi']);

        // Hull di dropdown mengikuti lokasi
        $projects = Project::query()
            ->when($lokasiId, fn ($q) => $q->where('lokasi_id', $lokasiId))
            ->orderBy('hull_no')
            ->get();

        $project = $projects->firstWhere('id', (int) $request->project) ?? $projects->first();

        $revisions = collect();
        $revision = null;

        if ($project) {
            $revisions = $project->mtoRevisions()
                ->withCount('items')
                ->orderByDesc('revisi')
                ->get();

            // Prioritas: revisi yang dipilih, lalu yang aktif, lalu yang terbaru
            $revision = $revisions->firstWhere('id', (int) $request->revision)
                ?? $revisions->firstWhere('is_active', true)
                ?? $revisions->first();
        }

        // Master jenis MTO (untuk tab filter dan modal)
        $jenisMtos = JenisMto::orderBy('nama_jenis_mto')->get(['id', 'nama_jenis_mto']);

        // Master panel (untuk dropdown di modal)
        $panels = Panel::orderBy('nama_panel')->get(['id', 'nama_panel']);

        // Tab jenis: kosong = semua jenis
        $jenisId = (int) $request->jenis ?: null;
        if ($jenisId && ! $jenisMtos->contains('id', $jenisId)) {
            $jenisId = null;
        }

        $items = collect();
        $jenisCounts = collect();

        if ($revision) {
            $q = trim((string) $request->q);

            // Jumlah item per jenis, untuk badge di tab
            $jenisCounts = $revision->items()
                ->selectRaw('jenis_mto_id, count(*) as total')
                ->groupBy('jenis_mto_id')
                ->pluck('total', 'jenis_mto_id');

            $items = $revision->items()
                ->with(['material', 'jenisMto', 'panel'])
                ->when($jenisId, fn ($query) => $query->where('jenis_mto_id', $jenisId))
                ->when($q !== '', fn ($query) => $query->whereHas('material', fn ($m) => $m
                    ->where('deskripsi', 'like', "%{$q}%")
                    ->orWhere('item_code', 'like', "%{$q}%")))
                ->get();
        }

        // ---- Data untuk modal "Revisi Baru" ----
        $nextRevisi = $revisions->isNotEmpty() ? $revisions->max('revisi') + 1 : 0;

        $materialOptions = $project
            ? Material::orderBy('item_code')->get(['id', 'item_code', 'deskripsi'])
            : collect();

        // Item semua revisi project ini, dikelompokkan per revisi, untuk fitur "Salin item dari"
        $revItems = $revisions->isEmpty()
            ? collect()
            : MtoItem::whereIn('mto_revision_id', $revisions->pluck('id'))
                ->get(['mto_revision_id', 'jenis_mto_id', 'material_id', 'panel_id', 'qty_mto'])
                ->groupBy('mto_revision_id')
                ->map(fn ($group) => $group->map(fn ($i) => [
                    'jenis_mto_id' => (string) $i->jenis_mto_id,
                    'material_id' => (string) $i->material_id,
                    'panel_id' => (string) $i->panel_id,
                    'qty_mto' => (float) $i->qty_mto,
                ])->values());

        return view('mto.index', compact(
            'lokasis', 'lokasiId',
            'projects', 'project', 'revisions', 'revision',
            'jenisMtos', 'jenisId', 'jenisCounts', 'items',
            'nextRevisi', 'materialOptions', 'panels', 'revItems'
        ));
    }

    /* ---------- Simpan revisi + semua itemnya sekaligus ---------- */

    public function store(Request $request): RedirectResponse
    {
        // Item dikirim sebagai satu string JSON (items_json), bukan ratusan field form,
        // supaya tidak terkena batas max_input_vars PHP.
        $request->merge([
            'items' => json_decode((string) $request->items_json, true) ?: [],
        ]);

        $data = $request->validate([
            'project_id' => ['required', 'exists:projects,id'],
            'items' => ['required', 'array', 'min:1', 'max:5000'],
            'items.*.jenis_mto_id' => ['required', Rule::in(JenisMto::pluck('id')->all())],
            'items.*.material_id' => ['required', Rule::in(Material::pluck('id')->all())],
            'items.*.panel_id' => ['required', Rule::in(Panel::pluck('id')->all())],
            'items.*.qty_mto' => ['required', 'integer', 'min:0', 'max:99999999'],
        ], [
            'items.required' => 'Tambahkan minimal satu item sebelum menyimpan.',
            'items.min' => 'Tambahkan minimal satu item sebelum menyimpan.',
            'items.*.jenis_mto_id.required' => 'Ada item yang jenis MTO-nya belum dipilih.',
            'items.*.jenis_mto_id.in' => 'Ada item dengan jenis MTO yang tidak valid.',
            'items.*.material_id.required' => 'Ada item yang materialnya belum dipilih.',
            'items.*.material_id.in' => 'Ada item dengan material yang tidak valid.',
            'items.*.panel_id.required' => 'Ada item yang panelnya belum dipilih.',
            'items.*.panel_id.in' => 'Ada item dengan panel yang tidak valid.',
            'items.*.qty_mto.required' => 'Ada item yang qty-nya kosong.',
            'items.*.qty_mto.integer' => 'Ada item dengan qty yang bukan bilangan bulat.',
        ]);

        // Satu kombinasi material + panel hanya boleh sekali dalam satu revisi
        $keys = collect($data['items'])
            ->map(fn ($i) => $i['material_id'].'-'.$i['panel_id']);

        if ($keys->count() !== $keys->unique()->count()) {
            throw ValidationException::withMessages([
                'items' => 'Ada kombinasi material dan panel yang dipakai lebih dari sekali. Satu material hanya boleh satu baris per panel dalam satu revisi.',
            ]);
        }

        $revision = DB::transaction(function () use ($data) {
            $max = MtoRevision::where('project_id', $data['project_id'])->max('revisi');

            $revision = MtoRevision::create([
                'project_id' => $data['project_id'],
                'revisi' => $max === null ? 0 : $max + 1,   // nomor otomatis
                'tanggal_revisi' => now()->toDateString(),  // tanggal otomatis
                'is_active' => false,
            ]);

            $now = now();
            $rows = collect($data['items'])->map(fn ($i) => [
                'mto_revision_id' => $revision->id,
                'jenis_mto_id' => (int) $i['jenis_mto_id'],
                'material_id' => (int) $i['material_id'],
                'panel_id' => (int) $i['panel_id'],
                'qty_mto' => (int) $i['qty_mto'],
                'created_at' => $now,
                'updated_at' => $now,
            ])->all();

            foreach (array_chunk($rows, 500) as $chunk) {
                MtoItem::insert($chunk);
            }

            // Revisi pertama project otomatis aktif
            if ($max === null) {
                $revision->activate();
            }

            return $revision;
        });

        return redirect('/mto?'.http_build_query([
            'project' => $revision->project_id,
            'revision' => $revision->id,
        ]))->with('success', 'Revisi '.$revision->revisi.' berhasil disimpan.');
    }

    /* ---------- Aktifkan ---------- */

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
            ->orderBy('id')
            ->get()
            // Material yang sama di beberapa panel dijumlahkan jadi satu baris,
            // supaya format template (NO / ITEM / QTY) tidak berubah.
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
            'jenis' => $jenisId ? JenisMto::find($jenisId) : null,
        ]);
    }
}
