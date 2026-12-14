<?php

namespace App\Http\Controllers;

use App\Models\Lokasi;
use App\Models\Material;
use App\Models\MtoItem;
use App\Models\MtoRevision;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SisaMtoController extends Controller
{
    public const STATUSES = ['SISA', 'KURANG'];

    private const PER_HALAMAN = 50;

    public function index(Request $request): View
    {
        $lokasiId = (int) $request->lokasi ?: null;
        $q = trim((string) $request->q);
        $status = in_array($request->status, self::STATUSES, true) ? $request->status : null;

        $lokasis = Lokasi::orderBy('nama_lokasi')->get(['id', 'nama_lokasi']);
        $lokasiNames = $lokasis->pluck('nama_lokasi', 'id');

        // Hull di dropdown mengikuti lokasi
        $projects = Project::query()
            ->when($lokasiId, fn ($q2) => $q2->where('lokasi_id', $lokasiId))
            ->orderBy('hull_no')
            ->get();

        // Kosong = semua hull di lokasi yang dipilih
        $projectId = (int) $request->project ?: null;
        if ($projectId && ! $projects->contains('id', $projectId)) {
            $projectId = null;
        }

        $scope = $projectId ? $projects->where('id', $projectId) : $projects;
        $hullById = $scope->keyBy('id');

        // MTO Breakdown aktif per hull: [revision_id => project_id]
        $revProject = MtoRevision::whereIn('project_id', $scope->pluck('id'))
            ->tipe(MtoRevision::BREAKDOWN)
            ->where('is_active', true)
            ->pluck('project_id', 'id');

        // MTO per [project][material]
        $mto = [];
        MtoItem::whereIn('mto_revision_id', $revProject->keys())
            ->groupBy('mto_revision_id', 'material_id')
            ->selectRaw('mto_revision_id, material_id, SUM(qty_mto) as total')
            ->get()
            ->each(function ($r) use (&$mto, $revProject) {
                $mto[$revProject[$r->mto_revision_id]][$r->material_id] = (float) $r->total;
            });

        // Request per [project][material]
        $req = [];
        DB::table('request_items')
            ->join('material_requests', 'material_requests.id', '=', 'request_items.material_request_id')
            ->whereIn('material_requests.project_id', $revProject->values())
            ->groupBy('material_requests.project_id', 'request_items.material_id')
            ->selectRaw('material_requests.project_id as pid, request_items.material_id as mid, SUM(request_items.qty) as total')
            ->get()
            ->each(function ($r) use (&$req) {
                $req[$r->pid][$r->mid] = (float) $r->total;
            });

        $materials = Material::get(['id', 'item_code', 'deskripsi'])->keyBy('id');

        // Satu baris per hull + material
        $all = collect();
        foreach ($revProject->values()->unique() as $pid) {
            $hull = $hullById[$pid] ?? null;
            if (! $hull) {
                continue;
            }

            $mids = collect(array_keys($mto[$pid] ?? []))->merge(array_keys($req[$pid] ?? []))->unique();

            foreach ($mids as $mid) {
                if (! isset($materials[$mid])) {
                    continue;
                }

                $m = round($mto[$pid][$mid] ?? 0, 3);
                $r = round($req[$pid][$mid] ?? 0, 3);
                $sisa = round($m - $r, 3);

                // Material yang pas (MTO = Request) tidak ditampilkan
                if ($sisa == 0) {
                    continue;
                }

                $all->push((object) [
                    'lokasi' => $lokasiNames[$hull->lokasi_id] ?? '-',
                    'hull_no' => $hull->hull_no,
                    'item_code' => $materials[$mid]->item_code,
                    'deskripsi' => $materials[$mid]->deskripsi,
                    'qty_mto' => $m,
                    'qty_req' => $r,
                    'sisa' => $sisa,
                    'status' => $sisa > 0 ? 'SISA' : 'KURANG',
                ]);
            }
        }

        // Hitungan badge (sebelum filter status dan pencarian)
        $counts = [
            'SISA' => $all->where('status', 'SISA')->count(),
            'KURANG' => $all->where('status', 'KURANG')->count(),
        ];

        $filtered = $all
            ->when($status, fn ($c) => $c->where('status', $status))
            ->when($q !== '', fn ($c) => $c->filter(fn ($r) => stripos($r->item_code, $q) !== false
                || stripos($r->deskripsi, $q) !== false))
            ->sortBy([['lokasi', 'asc'], ['hull_no', 'asc'], ['item_code', 'asc']])
            ->values();

        $page = max(1, (int) $request->page);
        $list = new LengthAwarePaginator(
            $filtered->forPage($page, self::PER_HALAMAN)->values(),
            $filtered->count(),
            self::PER_HALAMAN,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        // Hull yang belum punya MTO Breakdown aktif (tidak ikut dihitung)
        $tanpaMto = $scope->reject(fn ($p) => $revProject->contains($p->id))->pluck('hull_no')->values();

        $statuses = self::STATUSES;

        return view('sisa-mto.index', compact(
            'lokasis', 'lokasiId', 'projects', 'projectId', 'q', 'status', 'statuses',
            'list', 'counts', 'tanpaMto'
        ));
    }
}
