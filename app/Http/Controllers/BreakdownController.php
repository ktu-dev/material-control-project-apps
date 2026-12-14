<?php

namespace App\Http\Controllers;

use App\Models\Lokasi;
use App\Models\Material;
use App\Models\MtoRevision;
use App\Models\Panel;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class BreakdownController extends Controller
{
    public const STATUSES = ['BOROS', 'KURANG REQ', 'SESUAI MTO'];

    public function index(Request $request): View
    {
        $lokasiId = (int) $request->lokasi ?: null;
        $panelId = (int) $request->panel ?: null;
        $q = trim((string) $request->q);
        $status = in_array($request->status, self::STATUSES, true) ? $request->status : null;

        $lokasis = Lokasi::orderBy('nama_lokasi')->get(['id', 'nama_lokasi']);
        $panels = Panel::orderBy('nama_panel')->get(['id', 'nama_panel']);

        // Hull di dropdown mengikuti lokasi
        $projects = Project::query()
            ->when($lokasiId, fn ($q2) => $q2->where('lokasi_id', $lokasiId))
            ->orderBy('hull_no')
            ->get();

        // Belum pilih hull -> hull terbaru (id terbesar)
        $project = $projects->firstWhere('id', (int) $request->project)
            ?? $projects->sortByDesc('id')->first();

        // Hanya revisi aktif tipe BREAKDOWN (Actual tidak ikut)
        $revision = $project
            ? MtoRevision::where('project_id', $project->id)
                ->tipe(MtoRevision::BREAKDOWN)
                ->where('is_active', true)
                ->first()
            : null;

        $all = collect();

        if ($project && $revision) {
            // MTO per [panel][material]
            $mtoRows = DB::table('mto_items')
                ->where('mto_revision_id', $revision->id)
                ->groupBy('panel_id', 'material_id')
                ->selectRaw('panel_id, material_id, SUM(qty_mto) as total')
                ->get();

            // Request per [panel][material]
            $reqRows = DB::table('request_items')
                ->join('material_requests', 'material_requests.id', '=', 'request_items.material_request_id')
                ->where('material_requests.project_id', $project->id)
                ->groupBy('request_items.panel_id', 'request_items.material_id')
                ->selectRaw('request_items.panel_id as panel_id, request_items.material_id as material_id, SUM(request_items.qty) as total')
                ->get();

            // Tanggal MR per [panel][material], untuk kolom "Tanggal MR"
            $mrDates = DB::table('request_items')
                ->join('material_requests', 'material_requests.id', '=', 'request_items.material_request_id')
                ->where('material_requests.project_id', $project->id)
                ->orderBy('material_requests.tanggal_request')
                ->get(['request_items.panel_id', 'request_items.material_id', 'material_requests.tanggal_request'])
                ->groupBy(fn ($r) => (int) $r->panel_id.'-'.$r->material_id)
                ->map(fn ($g) => $g->map(fn ($r) => Carbon::parse($r->tanggal_request)->format('d M'))
                    ->unique()->values()->all());

            $mto = [];
            foreach ($mtoRows as $r) {
                $mto[(int) $r->panel_id.'-'.$r->material_id] = (float) $r->total;
            }
            $req = [];
            foreach ($reqRows as $r) {
                $req[(int) $r->panel_id.'-'.$r->material_id] = (float) $r->total;
            }

            $materials = Material::get(['id', 'item_code', 'deskripsi'])->keyBy('id');
            $panelNames = $panels->pluck('nama_panel', 'id');

            foreach (collect(array_keys($mto))->merge(array_keys($req))->unique() as $key) {
                [$pid, $mid] = array_map('intval', explode('-', $key));

                if (! isset($materials[$mid])) {
                    continue;
                }

                $m = round($mto[$key] ?? 0, 3);
                $r = round($req[$key] ?? 0, 3);

                $all->push((object) [
                    'panel_id' => $pid,
                    'panel' => $panelNames[$pid] ?? 'Tanpa panel',
                    'material_id' => $mid,
                    'item_code' => $materials[$mid]->item_code,
                    'deskripsi' => $materials[$mid]->deskripsi,
                    'qty_mto' => $m,
                    'qty_req' => $r,
                    'sisa' => round($m - $r, 3),
                    'status' => $this->status($m, $r),
                    'mr' => $mrDates[$key] ?? [],
                ]);
            }
        }

        // Hitungan badge (sebelum filter status)
        $counts = [
            'BOROS' => $all->where('status', 'BOROS')->count(),
            'KURANG REQ' => $all->where('status', 'KURANG REQ')->count(),
            'SESUAI MTO' => $all->where('status', 'SESUAI MTO')->count(),
        ];

        $list = $all
            ->when($panelId, fn ($c) => $c->where('panel_id', $panelId))
            ->when($status, fn ($c) => $c->where('status', $status))
            ->when($q !== '', fn ($c) => $c->filter(fn ($r) => stripos($r->item_code, $q) !== false
                || stripos($r->deskripsi, $q) !== false))
            ->sortBy([['panel', 'asc'], ['item_code', 'asc']])
            ->values();

        // Dikelompokkan per panel untuk tampilan
        $groups = $list->groupBy('panel');

        $statuses = self::STATUSES;

        return view('breakdown.index', compact(
            'lokasis', 'lokasiId', 'projects', 'project', 'revision',
            'panels', 'panelId', 'status', 'statuses', 'q',
            'groups', 'counts'
        ));
    }

    private function status(float $mto, float $req): string
    {
        return match (true) {
            $req > $mto => 'BOROS',
            $req == $mto => 'SESUAI MTO',
            default => 'KURANG REQ',
        };
    }
}
