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
        $d = $this->data($request);

        $page = max(1, (int) $request->page);
        $list = new LengthAwarePaginator(
            $d['rows']->forPage($page, self::PER_HALAMAN)->values(),
            $d['rows']->count(),
            self::PER_HALAMAN,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('sisa-mto.index', $d + ['list' => $list, 'statuses' => self::STATUSES]);
    }

    /* ---------- Print (ikut filter di halaman, tanpa paginasi) ---------- */

    public function print(Request $request): View
    {
        $d = $this->data($request);

        return view('sisa-mto.print', $d + [
            'lokasiNama' => $d['lokasiId'] ? $d['lokasis']->firstWhere('id', $d['lokasiId'])?->nama_lokasi : null,
            'hullNama' => $d['projects']->whereIn('id', $d['hullIds'])->pluck('hull_no')->implode(', '),
        ]);
    }

    /**
     * Data bersama untuk halaman dan print, supaya angkanya selalu sama.
     */
    private function data(Request $request): array
    {
        $lokasiId = (int) $request->lokasi ?: null;
        $q = trim((string) $request->q);
        $status = in_array($request->status, self::STATUSES, true) ? $request->status : null;

        $lokasis = Lokasi::orderBy('nama_lokasi')->get(['id', 'nama_lokasi']);
        $lokasiNames = $lokasis->pluck('nama_lokasi', 'id');

        // Hull di filter mengikuti lokasi
        $projects = Project::query()
            ->when($lokasiId, fn ($q2) => $q2->where('lokasi_id', $lokasiId))
            ->orderBy('hull_no')
            ->get();

        // Hull terpilih (boleh banyak). Kosong = semua hull di lokasi
        $hullIds = collect((array) $request->hull)
            ->map(fn ($v) => (int) $v)
            ->filter(fn ($id) => $projects->contains('id', $id))
            ->values()
            ->all();

        $scope = $hullIds ? $projects->whereIn('id', $hullIds) : $projects;
        $lokasiByHull = $scope->pluck('lokasi_id', 'id'); // [project_id => lokasi_id]

        // MTO Plan (Actual) aktif per hull: [revision_id => project_id]
        $revProject = MtoRevision::whereIn('project_id', $scope->pluck('id'))
            ->tipe(MtoRevision::ACTUAL)
            ->where('is_active', true)
            ->pluck('project_id', 'id');

        // Hull yang dihitung = hull yang punya Plan aktif
        $hullAktif = $revProject->values()->unique();

        // MTO per [lokasi][material], semua hull + semua jenis dijumlahkan
        $mto = [];
        MtoItem::whereIn('mto_revision_id', $revProject->keys())
            ->groupBy('mto_revision_id', 'material_id')
            ->selectRaw('mto_revision_id, material_id, SUM(qty_mto) as total')
            ->get()
            ->each(function ($r) use (&$mto, $revProject, $lokasiByHull) {
                $lid = $lokasiByHull[$revProject[$r->mto_revision_id]] ?? null;
                if ($lid === null) {
                    return;
                }
                $mto[$lid][$r->material_id] = ($mto[$lid][$r->material_id] ?? 0) + (float) $r->total;
            });

        // Request per [lokasi][material], hanya dari hull yang dihitung
        $req = [];
        DB::table('request_items')
            ->join('material_requests', 'material_requests.id', '=', 'request_items.material_request_id')
            ->whereIn('material_requests.project_id', $hullAktif)
            ->groupBy('material_requests.project_id', 'request_items.material_id')
            ->selectRaw('material_requests.project_id as pid, request_items.material_id as mid, SUM(request_items.qty) as total')
            ->get()
            ->each(function ($r) use (&$req, $lokasiByHull) {
                $lid = $lokasiByHull[$r->pid] ?? null;
                if ($lid === null) {
                    return;
                }
                $req[$lid][$r->mid] = ($req[$lid][$r->mid] ?? 0) + (float) $r->total;
            });

        $materials = Material::get(['id', 'item_code', 'deskripsi'])->keyBy('id');

        // Satu baris per lokasi + material
        $all = collect();
        $lokasiIds = collect(array_keys($mto))->merge(array_keys($req))->unique();

        foreach ($lokasiIds as $lid) {
            $mids = collect(array_keys($mto[$lid] ?? []))->merge(array_keys($req[$lid] ?? []))->unique();

            foreach ($mids as $mid) {
                if (! isset($materials[$mid])) {
                    continue;
                }

                $m = round($mto[$lid][$mid] ?? 0, 3);
                $r = round($req[$lid][$mid] ?? 0, 3);
                $sisa = round($m - $r, 3);

                if ($sisa == 0) {
                    continue;
                }

                $all->push((object) [
                    'lokasi' => $lokasiNames[$lid] ?? '-',
                    'item_code' => $materials[$mid]->item_code,
                    'deskripsi' => $materials[$mid]->deskripsi,
                    'qty_mto' => $m,
                    'qty_req' => $r,
                    'sisa' => $sisa,
                    'status' => $sisa > 0 ? 'SISA' : 'KURANG',
                ]);
            }
        }

        $counts = [
            'SISA' => $all->where('status', 'SISA')->count(),
            'KURANG' => $all->where('status', 'KURANG')->count(),
        ];

        $rows = $all
            ->when($status, fn ($c) => $c->where('status', $status))
            ->when($q !== '', fn ($c) => $c->filter(fn ($r) => stripos($r->item_code, $q) !== false
                || stripos($r->deskripsi, $q) !== false))
            ->sortBy([['lokasi', 'asc'], ['item_code', 'asc']])
            ->values();

        // Hull yang belum punya MTO Plan aktif (tidak ikut dihitung)
        $tanpaMto = $scope->reject(fn ($p) => $hullAktif->contains($p->id))->pluck('hull_no')->values();

        return compact(
            'lokasis', 'lokasiId', 'projects', 'hullIds', 'q', 'status',
            'rows', 'counts', 'tanpaMto'
        );
    }
}
