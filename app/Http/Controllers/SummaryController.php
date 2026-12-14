<?php

namespace App\Http\Controllers;

use App\Models\Lokasi;
use App\Models\Material;
use App\Models\MaterialRequest;
use App\Models\MtoRevision;
use App\Models\Project;
use App\Models\RequestItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SummaryController extends Controller
{
    public const STATUSES = ['open' => 'Open', 'ongoing' => 'Ongoing', 'closed' => 'Closed'];

    public function index(Request $request): View
    {
        $lokasiId = (int) $request->lokasi ?: null;

        $lokasis = Lokasi::orderBy('nama_lokasi')->get(['id', 'nama_lokasi']);

        // Filter status hull: kosong = open + ongoing
        $hullStatus = array_key_exists((string) $request->hull_status, self::STATUSES)
            ? $request->hull_status
            : null;

        // Link ke hull yang sudah closed (mis. dari halaman lain) tetap bisa dibuka
        if (! $hullStatus && $request->project
            && Project::whereKey((int) $request->project)->where('status', 'closed')->exists()) {
            $hullStatus = 'closed';
        }

        // Hull di dropdown mengikuti lokasi dan status (default: open + ongoing)
        $projects = Project::query()
            ->when($lokasiId, fn ($q) => $q->where('lokasi_id', $lokasiId))
            ->when(
                $hullStatus,
                fn ($q) => $q->where('status', $hullStatus),
                fn ($q) => $q->whereIn('status', ['open', 'ongoing'])
            )
            ->orderBy('hull_no')
            ->get();

        // Belum pilih hull -> tampilkan hull terbaru (id terbesar)
        $project = $projects->firstWhere('id', (int) $request->project)
            ?? $projects->sortByDesc('id')->first();

        $revisions = $project ? $this->revisiActual($project) : collect();
        $revision = $revisions->firstWhere('is_active', true) ?? $revisions->last();

        $rows = collect();
        $allMrs = collect();
        $mrs = collect();
        $selectedMr = null;
        $cells = collect();
        $notes = collect();

        if ($project && $revision) {
            $allMrs = MaterialRequest::where('project_id', $project->id)
                ->orderBy('tanggal_request')->orderBy('id')->get();

            // Default: MR terakhir (akumulasi semua request)
            $selectedMr = $allMrs->firstWhere('id', (int) $request->mr) ?? $allMrs->last();

            $mrs = $allMrs;
            if ($selectedMr) {
                $idx = $allMrs->search(fn ($m) => $m->id === $selectedMr->id);
                $mrs = $allMrs->take($idx + 1)->values();
            }

            $rows = $this->rows($revisions, $revision, $mrs->pluck('id'));
            [$cells, $notes] = $this->matrix($mrs->pluck('id'));
        }

        $list = $this->filter($rows, $request->status);

        // Dari Dashboard: tampilkan satu material saja
        if ($materialId = (int) $request->material) {
            $list = $list->where('material_id', $materialId)->values();
        }

        $statuses = self::STATUSES;

        return view('summary.index', compact(
            'lokasis', 'lokasiId', 'projects', 'project', 'revisions', 'revision', 'rows', 'list',
            'allMrs', 'mrs', 'selectedMr', 'cells', 'notes', 'hullStatus', 'statuses'
        ));
    }

    /* ---------- Ubah status hull (hanya role production) ---------- */

    public function updateStatus(Request $request, Project $project): RedirectResponse
    {
        // Hanya role production (superadmin pun tidak)
        abort_unless($request->user()?->role === 'production', 403, 'Hanya role Production yang bisa mengubah status.');

        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(self::STATUSES))],
        ]);

        $project->status = $data['status'];
        $project->save();

        return back()->with('success', 'Status Hull '.$project->hull_no.' menjadi '.self::STATUSES[$data['status']].'.');
    }

    /* ---------- Print ---------- */

    public function print(Request $request, Project $project): View
    {
        $project->load('jenisKapal');

        $revisions = $this->revisiActual($project);
        $revision = $revisions->firstWhere('is_active', true) ?? $revisions->last();
        abort_unless($revision, 404, 'Hull ini belum punya revisi MTO Actual.');

        $allMrs = MaterialRequest::where('project_id', $project->id)
            ->orderBy('tanggal_request')->orderBy('id')->get();

        // Default: MR terakhir (akumulasi semua request)
        $selectedMr = $allMrs->firstWhere('id', (int) $request->mr) ?? $allMrs->last();
        $mrs = $selectedMr
            ? $allMrs->take($allMrs->search(fn ($m) => $m->id === $selectedMr->id) + 1)->values()
            : collect();

        $rows = $this->rows($revisions, $revision, $mrs->pluck('id'));

        $status = in_array($request->status, ['BOROS', 'KURANG REQ', 'SESUAI MTO'], true)
            ? $request->status
            : null;

        $list = $this->filter($rows, $status);

        // Dari Dashboard: satu material saja
        if ($materialId = (int) $request->material) {
            $list = $list->where('material_id', $materialId)->values();
        }

        // Info tambahan untuk kop print
        $lokasiNama = Lokasi::find($project->lokasi_id)?->nama_lokasi;
        $hullStatusLabel = self::STATUSES[$project->status ?? 'open'] ?? 'Open';

        return view('summary.print', compact(
            'project', 'revision', 'revisions', 'selectedMr', 'list', 'status',
            'lokasiNama', 'hullStatusLabel'
        ));
    }

    // Summary memakai MTO Actual (Breakdown tidak ikut). Status mengacu ke Actual yang aktif.
    private function revisiActual(Project $project): Collection
    {
        return $project->mtoRevisions()
            ->tipe(MtoRevision::ACTUAL)
            ->orderBy('revisi')
            ->get();
    }

    private function status(float $mto, float $req): string
    {
        return match (true) {
            $req > $mto => 'BOROS',
            $req == $mto => 'SESUAI MTO',
            default => 'KURANG REQ',
        };
    }

    /**
     * Per material, dijumlah lintas semua panel (seperti Excel).
     *
     * @param  Collection<int, MtoRevision>  $revisions
     */
    private function rows(Collection $revisions, MtoRevision $base, Collection $mrIds): Collection
    {
        $requested = RequestItem::query()
            ->whereIn('material_request_id', $mrIds)
            ->groupBy('material_id')
            ->selectRaw('material_id, SUM(qty) as total')
            ->pluck('total', 'material_id');

        $mtoByRev = $revisions->mapWithKeys(fn ($rev) => [
            $rev->id => $rev->items()
                ->selectRaw('material_id, SUM(qty_mto) as total')
                ->groupBy('material_id')
                ->pluck('total', 'material_id'),
        ]);

        $ids = $mtoByRev->flatMap(fn ($m) => $m->keys())
            ->merge($requested->keys())
            ->unique();

        return Material::whereIn('id', $ids)->get()
            ->map(function ($m) use ($mtoByRev, $requested, $revisions, $base) {
                $req = round((float) ($requested[$m->id] ?? 0), 3);

                $revs = [];
                foreach ($revisions as $rev) {
                    $mto = round((float) ($mtoByRev[$rev->id][$m->id] ?? 0), 3);
                    $revs[$rev->id] = [
                        'mto' => $mto,
                        'sisa' => round($mto - $req, 3),
                        'status' => $this->status($mto, $req),
                    ];
                }

                $b = $revs[$base->id];

                return (object) [
                    'material_id' => $m->id,
                    'item_code' => $m->item_code,
                    'deskripsi' => $m->deskripsi,
                    'qty_mto' => $b['mto'],
                    'qty_req' => $req,
                    'sisa' => $b['sisa'],
                    'status' => $b['status'],
                    'revs' => $revs,
                ];
            })
            ->sortBy('item_code')
            ->values();
    }

    private function filter(Collection $rows, ?string $status): Collection
    {
        return $rows
            ->when($status, fn ($c) => $c->where('status', $status))
            ->values();
    }

    private function matrix(Collection $mrIds): array
    {
        $byMaterial = RequestItem::query()
            ->whereIn('material_request_id', $mrIds)
            ->with('panel:id,nama_panel')
            ->get()
            ->groupBy('material_id');

        $cells = $byMaterial->map(fn ($g) => $g->groupBy('material_request_id')
            ->map(fn ($x) => round((float) $x->sum('qty'), 3)));

        $notes = $byMaterial->map(fn ($g) => $g->groupBy('material_request_id')
            ->map(fn ($x) => $x->map(fn ($i) => ($i->panel?->nama_panel ?? 'Tanpa panel')
                .': '.(float) $i->qty)
                ->implode("\n")));

        return [$cells, $notes];
    }
}
