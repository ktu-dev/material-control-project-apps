<?php

namespace App\Http\Controllers;

use App\Models\Lokasi;
use App\Models\Material;
use App\Models\MaterialRequest;
use App\Models\MtoRevision;
use App\Models\Panel;
use App\Models\Project;
use App\Models\RequestItem;
use Illuminate\Http\Request;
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

        // Status hull (open/ongoing/closed) dipakai bersama dengan Summary
        $hullStatuses = SummaryController::STATUSES;

        // Filter status hull: kosong = open + ongoing
        $hullStatus = array_key_exists((string) $request->hull_status, $hullStatuses)
            ? $request->hull_status
            : null;

        // Link ke hull yang sudah closed (mis. dari halaman lain) tetap bisa dibuka
        if (! $hullStatus && $request->project
            && Project::whereKey((int) $request->project)->where('status', 'closed')->exists()) {
            $hullStatus = 'closed';
        }

        $lokasis = Lokasi::orderBy('nama_lokasi')->get(['id', 'nama_lokasi']);
        $panels = Panel::orderBy('nama_panel')->get(['id', 'nama_panel']);

        // Hull di dropdown mengikuti lokasi dan status hull (default: open + ongoing)
        $projects = Project::query()
            ->when($lokasiId, fn ($q2) => $q2->where('lokasi_id', $lokasiId))
            ->when(
                $hullStatus,
                fn ($q2) => $q2->where('status', $hullStatus),
                fn ($q2) => $q2->whereIn('status', ['open', 'ongoing'])
            )
            ->orderBy('hull_no')
            ->get();

        // Belum pilih hull -> hull terbaru (id terbesar)
        $project = $projects->firstWhere('id', (int) $request->project)
            ?? $projects->sortByDesc('id')->first();

        // Hanya revisi tipe BREAKDOWN (Actual tidak ikut). Status mengacu ke revisi aktif.
        $revisions = $project
            ? MtoRevision::where('project_id', $project->id)
                ->tipe(MtoRevision::BREAKDOWN)
                ->orderBy('revisi')
                ->get()
            : collect();
        $revision = $revisions->firstWhere('is_active', true) ?? $revisions->last();

        $all = collect();
        $allMrs = collect();
        $mrs = collect();
        $selectedMr = null;

        if ($project && $revision) {
            // Tab MR: default MR terakhir (akumulasi semua request), sama seperti Summary
            $allMrs = MaterialRequest::where('project_id', $project->id)
                ->orderBy('tanggal_request')->orderBy('id')->get();

            $selectedMr = $allMrs->firstWhere('id', (int) $request->mr) ?? $allMrs->last();

            if ($selectedMr) {
                $idx = $allMrs->search(fn ($m) => $m->id === $selectedMr->id);
                $mrs = $allMrs->take($idx + 1)->values();
            }

            // MTO per revisi, per [panel][material]
            $mtoRows = DB::table('mto_items')
                ->whereIn('mto_revision_id', $revisions->pluck('id'))
                ->groupBy('mto_revision_id', 'panel_id', 'material_id')
                ->selectRaw('mto_revision_id, panel_id, material_id, SUM(qty_mto) as total')
                ->get();

            // Request akumulasi sampai MR terpilih, per [panel][material] dan per MR
            $items = RequestItem::query()
                ->whereIn('material_request_id', $mrs->pluck('id'))
                ->get(['panel_id', 'material_id', 'material_request_id', 'qty']);

            $mtoByRev = [];
            foreach ($mtoRows as $r) {
                $mtoByRev[$r->mto_revision_id][(int) $r->panel_id.'-'.$r->material_id] = (float) $r->total;
            }
            $mto = $mtoByRev[$revision->id] ?? [];

            $req = [];
            $hist = [];
            foreach ($items as $i) {
                $key = (int) $i->panel_id.'-'.$i->material_id;
                $req[$key] = ($req[$key] ?? 0) + (float) $i->qty;
                $hist[$key][$i->material_request_id] = ($hist[$key][$i->material_request_id] ?? 0) + (float) $i->qty;
            }

            $materials = Material::get(['id', 'item_code', 'deskripsi'])->keyBy('id');
            $panelNames = $panels->pluck('nama_panel', 'id');

            $keys = collect($mtoByRev)->flatMap(fn ($m) => array_keys($m))
                ->merge(array_keys($req))
                ->unique();

            foreach ($keys as $key) {
                [$pid, $mid] = array_map('intval', explode('-', $key));

                if (! isset($materials[$mid])) {
                    continue;
                }

                $m = round($mto[$key] ?? 0, 3);
                $r = round($req[$key] ?? 0, 3);

                // MTO tiap revisi (untuk kolom Rev)
                $revs = [];
                foreach ($revisions as $rev) {
                    $revs[$rev->id] = round($mtoByRev[$rev->id][$key] ?? 0, 3);
                }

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
                    'revs' => $revs,
                    'hist' => array_map(fn ($v) => round($v, 3), $hist[$key] ?? []),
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

        $statuses = self::STATUSES;

        return view('breakdown.index', compact(
            'lokasis', 'lokasiId', 'projects', 'project', 'revision', 'revisions',
            'panels', 'panelId', 'status', 'statuses', 'q',
            'list', 'counts', 'hullStatus', 'hullStatuses',
            'allMrs', 'mrs', 'selectedMr'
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
