<?php

namespace App\Http\Controllers;

use App\Models\JenisKapal;
use App\Models\Lokasi;
use App\Models\Material;
use App\Models\MtoItem;
use App\Models\MtoRevision;
use App\Models\Panel;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $lokasiId = (int) $request->lokasi ?: null;
        $jenisId = (int) $request->jenis ?: null;
        $dari = $this->cleanDate($request->dari);
        $sampai = $this->cleanDate($request->sampai);
        $status = in_array($request->status, ['BOROS', 'KURANG REQ'], true) ? $request->status : null;

        if ($dari && $sampai && $dari > $sampai) {
            [$dari, $sampai] = [$sampai, $dari];
        }

        $lokasis = Lokasi::orderBy('nama_lokasi')->get(['id', 'nama_lokasi']);
        $jenisKapals = JenisKapal::orderBy('nama_jenis_kapal')->get(['id', 'nama_jenis_kapal']);

        // Hull di dropdown mengikuti lokasi dan jenis kapal
        $projects = Project::query()
            ->when($lokasiId, fn ($q) => $q->where('lokasi_id', $lokasiId))
            ->when($jenisId, fn ($q) => $q->where('jenis_kapal_id', $jenisId))
            ->orderBy('hull_no')
            ->get();

        $projectId = (int) $request->project ?: null;
        if ($projectId && ! $projects->contains('id', $projectId)) {
            $projectId = null;
        }

        // Default: semua hull yang lolos filter
        $scope = $projectId ? $projects->where('id', $projectId) : $projects;
        $ids = $scope->pluck('id');
        $hullById = $scope->keyBy('id');

        // MTO ACTUAL aktif per hull (Breakdown tidak ikut): [project_id][material_id] => qty
        $revProject = MtoRevision::whereIn('project_id', $ids)
            ->tipe(MtoRevision::ACTUAL)
            ->where('is_active', true)
            ->pluck('project_id', 'id');

        $mto = [];
        MtoItem::whereIn('mto_revision_id', $revProject->keys())
            ->groupBy('mto_revision_id', 'material_id')
            ->selectRaw('mto_revision_id, material_id, SUM(qty_mto) as total')
            ->get()
            ->each(function ($r) use (&$mto, $revProject) {
                // Satu hull bisa punya beberapa MTO aktif (satu per jenis), jadi dijumlahkan
                $pid = $revProject[$r->mto_revision_id];
                $mto[$pid][$r->material_id] = ($mto[$pid][$r->material_id] ?? 0) + (float) $r->total;
            });

        // Request per hull, material, panel (opsional dibatasi tanggal)
        $reqRows = DB::table('request_items')
            ->join('material_requests', 'material_requests.id', '=', 'request_items.material_request_id')
            ->whereIn('material_requests.project_id', $revProject->values())
            ->when($dari, fn ($q) => $q->where('material_requests.tanggal_request', '>=', Carbon::parse($dari)->startOfDay()))
            ->when($sampai, fn ($q) => $q->where('material_requests.tanggal_request', '<=', Carbon::parse($sampai)->endOfDay()))
            ->groupBy('material_requests.project_id', 'request_items.material_id', 'request_items.panel_id')
            ->selectRaw('material_requests.project_id as pid, request_items.material_id as mid, request_items.panel_id as panel, SUM(request_items.qty) as total')
            ->get();

        $req = [];      // [pid][mid] => total
        $byPanel = [];  // [pid][mid][panel] => total
        foreach ($reqRows as $r) {
            $req[$r->pid][$r->mid] = ($req[$r->pid][$r->mid] ?? 0) + (float) $r->total;
            $byPanel[$r->pid][$r->mid][$r->panel] = (float) $r->total;
        }

        $materials = Material::get(['id', 'item_code', 'deskripsi'])->keyBy('id');
        $panelNames = Panel::pluck('nama_panel', 'id');

        $all = collect();
        foreach ($revProject->values()->unique() as $pid) {
            $mids = collect(array_keys($mto[$pid] ?? []))->merge(array_keys($req[$pid] ?? []))->unique();

            foreach ($mids as $mid) {
                if (! isset($materials[$mid])) {
                    continue;
                }
                $m = round($mto[$pid][$mid] ?? 0, 3);
                $q = round($req[$pid][$mid] ?? 0, 3);

                $all->push((object) [
                    'project_id' => $pid,
                    'hull_no' => $hullById[$pid]->hull_no ?? '-',
                    'material_id' => $mid,
                    'item_code' => $materials[$mid]->item_code,
                    'deskripsi' => $materials[$mid]->deskripsi,
                    'qty_mto' => $m,
                    'qty_req' => $q,
                    'sisa' => round($m - $q, 3),
                    'status' => $q > $m ? 'BOROS' : ($q == $m ? 'SESUAI MTO' : 'KURANG REQ'),
                    'panels' => collect($byPanel[$pid][$mid] ?? [])
                        ->map(fn ($qty, $panelId) => (object) [
                            'id' => $panelId,
                            'nama' => $panelNames[$panelId] ?? 'Tanpa panel',
                            'qty' => $qty,
                        ])
                        ->sortByDesc('qty')->values(),
                ]);
            }
        }

        $boros = $all->where('status', 'BOROS')->count();
        $kurang = $all->where('status', 'KURANG REQ')->count();
        $sesuai = $all->where('status', 'SESUAI MTO')->count();

        $totalMto = $all->sum('qty_mto');
        $totalReq = $all->sum('qty_req');
        $fulfilled = $all->sum(fn ($r) => min($r->qty_req, $r->qty_mto));
        $progress = $totalMto > 0 ? round($fulfilled / $totalMto * 100, 1) : 0;

        // Hanya yang bermasalah: boros dulu (lebih banyak di atas), lalu kurang req
        $problem = $all->where('status', '!=', 'SESUAI MTO')
            ->when($status, fn ($c) => $c->where('status', $status))
            ->sortBy([
                fn ($a, $b) => ($a->status === 'BOROS' ? 0 : 1) <=> ($b->status === 'BOROS' ? 0 : 1),
                fn ($a, $b) => $a->sisa <=> $b->sisa,
            ])
            ->values();

        // Untuk chart: semua item tanpa pagination (ikut filter status kalau dipilih)
        $chartItems = $status ? $problem : $all;

        $perPage = 20;
        $page = max(1, (int) $request->page);
        $list = new LengthAwarePaginator(
            $problem->forPage($page, $perPage)->values(),
            $problem->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        $filtered = (bool) ($lokasiId || $jenisId || $projectId || $dari || $sampai);

        return view('dashboard', compact(
            'lokasis', 'jenisKapals', 'projects', 'lokasiId', 'jenisId', 'projectId', 'dari', 'sampai',
            'status', 'filtered', 'list', 'boros', 'kurang', 'sesuai',
            'totalMto', 'totalReq', 'fulfilled', 'progress', 'chartItems'
        ));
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
