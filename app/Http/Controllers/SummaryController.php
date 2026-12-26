<?php

namespace App\Http\Controllers;

use App\Models\BeritaAcara;
use App\Models\JenisMto;
use App\Models\Lokasi;
use App\Models\Material;
use App\Models\MaterialRequest;
use App\Models\MtoRevision;
use App\Models\Project;
use App\Models\RequestItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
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

        // Summary selalu per jenis MTO: data baru tampil setelah jenis dipilih
        $jenisMtos = JenisMto::orderBy('nama_jenis_mto')->get(['id', 'nama_jenis_mto']);
        $jenisId = $this->jenisDipilih($request, $jenisMtos);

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

        $semuaRev = $project ? $this->revisiPlan($project) : collect();
        [$revisions, $aktifIds, $revLabel] = self::kolomRevisi($semuaRev, $jenisId);
        $jenisPilihan = self::pilihanJenis($semuaRev, $jenisMtos);

        $rows = collect();
        $allMrs = collect();
        $mrs = collect();
        $selectedMr = null;
        $remarks = collect();
        $baMap = [];

        if ($project && $aktifIds) {
            // Hanya MR yang berisi jenis ini
            $allMrs = MaterialRequest::where('project_id', $project->id)
                ->whereIn('id', RequestItem::where('jenis_mto_id', $jenisId)->select('material_request_id'))
                ->orderBy('tanggal_request')->orderBy('id')->get();

            [$selectedMr, $mrs] = $this->pilihMr($allMrs, (int) $request->mr);

            $rows = $this->rows($revisions, $aktifIds, $mrs->pluck('id'), $jenisId);
            $remarks = $this->remarks($mrs, $jenisId);
            $baMap = $this->beritaAcaraMap($project->id);
        }

        $list = $this->filter($rows, $request->status);

        // Dari Dashboard: tampilkan satu material saja
        if ($materialId = (int) $request->material) {
            $list = $list->where('material_id', $materialId)->values();
        }

        $statuses = self::STATUSES;

        return view('summary.index', compact(
            'lokasis', 'lokasiId', 'projects', 'project', 'revisions', 'aktifIds', 'revLabel', 'rows', 'list',
            'allMrs', 'mrs', 'selectedMr', 'remarks', 'hullStatus', 'statuses',
            'jenisMtos', 'jenisId', 'jenisPilihan', 'baMap'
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

        $jenisMtos = JenisMto::orderBy('nama_jenis_mto')->get(['id', 'nama_jenis_mto']);
        $jenisId = $this->jenisDipilih($request, $jenisMtos);
        $jenis = $jenisId ? $jenisMtos->firstWhere('id', $jenisId) : null;

        abort_unless((bool) $jenisId, 404, 'Pilih jenis MTO dulu.');

        [$revisions, $aktifIds, $revLabel] = self::kolomRevisi($this->revisiPlan($project), $jenisId);
        abort_unless((bool) $aktifIds, 404, 'Hull ini belum punya MTO Plan jenis ini yang aktif.');

        // Hanya MR yang berisi jenis ini
        $allMrs = MaterialRequest::where('project_id', $project->id)
            ->whereIn('id', RequestItem::where('jenis_mto_id', $jenisId)->select('material_request_id'))
            ->orderBy('tanggal_request')->orderBy('id')->get();

        [$selectedMr, $mrs] = $this->pilihMr($allMrs, (int) $request->mr);

        $rows = $this->rows($revisions, $aktifIds, $mrs->pluck('id'), $jenisId);
        $remarks = $this->remarks($mrs, $jenisId);

        $status = in_array($request->status, ['BOROS', 'KURANG REQ', 'SESUAI MTO'], true)
            ? $request->status
            : null;

        $list = $this->filter($rows, $status);

        // Dari Dashboard: satu material saja
        if ($materialId = (int) $request->material) {
            $list = $list->where('material_id', $materialId)->values();
        }

        // Untuk kolom BA (Ada / Tidak); BA di Riwayat tidak ikut
        $baMap = $this->beritaAcaraMap($project->id);

        // Info tambahan untuk kop print
        $lokasiNama = Lokasi::find($project->lokasi_id)?->nama_lokasi;
        $hullStatusLabel = self::STATUSES[$project->status ?? 'open'] ?? 'Open';

        return view('summary.print', compact(
            'project', 'revisions', 'aktifIds', 'revLabel', 'selectedMr', 'list', 'status', 'remarks',
            'lokasiNama', 'hullStatusLabel', 'jenis', 'baMap'
        ));
    }

    // Jenis MTO dari filter; id yang tidak dikenal dianggap belum dipilih
    private function jenisDipilih(Request $request, Collection $jenisMtos): ?int
    {
        $id = (int) $request->jenis ?: null;

        return $id && $jenisMtos->contains('id', $id) ? $id : null;
    }

    /**
     * Pilih MR: tanpa pilihan (atau id tidak ditemukan) = semua MR.
     * MR tertentu = akumulasi dari MR pertama sampai MR itu.
     *
     * @return array{0: ?MaterialRequest, 1: Collection}
     */
    private function pilihMr(Collection $allMrs, int $mrId): array
    {
        $selected = $mrId ? $allMrs->firstWhere('id', $mrId) : null;

        if (! $selected) {
            return [null, $allMrs];
        }

        $idx = $allMrs->search(fn ($m) => $m->id === $selected->id);

        return [$selected, $allMrs->take($idx + 1)->values()];
    }

    // Summary memakai MTO Plan (Breakdown tidak ikut)
    private function revisiPlan(Project $project): Collection
    {
        return $project->mtoRevisions()->tipe(MtoRevision::ACTUAL)->with('jenisMto:id,nama_jenis_mto')->orderBy('revisi')->get();
    }

    /**
     * Revisi satu jenis MTO. Jenis belum dipilih = kosong (jenis tidak pernah dijumlahkan jadi satu).
     * Dipakai Summary dan Breakdown.
     *
     * @return array{0: Collection, 1: array<int>, 2: string} [kolom Rev, id revisi aktif, label "Hull Rev 1"]
     */
    public static function kolomRevisi(Collection $semua, ?int $jenisId): array
    {
        if (! $jenisId) {
            return [collect(), [], ''];
        }

        $berlaku = MtoRevision::berlaku($semua)->where('jenis_mto_id', $jenisId)->values();

        return [
            $semua->where('jenis_mto_id', $jenisId)->values(),
            $berlaku->pluck('id')->all(),
            $berlaku->map(fn ($r) => ($r->jenisMto->nama_jenis_mto ?? '-').' Rev '.$r->revisi)->implode(', '),
        ];
    }

    /**
     * Pilihan jenis MTO: yang sudah punya MTO di hull ini paling atas, beserta Rev yang dipakai.
     * Dipakai Summary dan Breakdown.
     *
     * @return Collection<int, array{id: string, nama: string, info: string, ada: bool}>
     */
    public static function pilihanJenis(Collection $semua, Collection $jenisMtos): Collection
    {
        $punya = $semua->pluck('jenis_mto_id')->filter()->flip();
        $berlaku = MtoRevision::berlaku($semua)->pluck('revisi', 'jenis_mto_id');

        return $jenisMtos
            ->map(fn ($j) => [
                'id' => (string) $j->id,
                'nama' => $j->nama_jenis_mto,
                'info' => ! $punya->has($j->id) ? '' : ($berlaku->has($j->id) ? 'Rev '.$berlaku[$j->id] : 'belum aktif'),
                'ada' => $punya->has($j->id),
            ])
            ->sortBy(fn ($j) => $j['ada'] ? 0 : 1)
            ->values();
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
     * Per material, dijumlahkan lintas semua panel (seperti Excel).
     * MTO dan Request hanya dihitung untuk jenis yang dipilih.
     * Baris dengan MTO aktif 0 dan request 0 tidak ditampilkan (mis. sisa dari revisi lama).
     *
     * @param  Collection<int, MtoRevision>  $revisions  kolom Rev yang ditampilkan
     * @param  array<int>  $aktifIds  revisi aktif yang jadi Qty MTO
     */
    private function rows(Collection $revisions, array $aktifIds, Collection $mrIds, ?int $jenisId = null): Collection
    {
        $requested = RequestItem::query()
            ->whereIn('material_request_id', $mrIds)
            ->when($jenisId, fn ($q) => $q->where('jenis_mto_id', $jenisId))
            ->groupBy('material_id')
            ->selectRaw('material_id, SUM(qty) as total')
            ->pluck('total', 'material_id');

        $mtoByRev = $revisions->mapWithKeys(fn ($rev) => [
            $rev->id => $rev->items()
                ->when($jenisId, fn ($q) => $q->where('jenis_mto_id', $jenisId))
                ->selectRaw('material_id, SUM(qty_mto) as total')
                ->groupBy('material_id')
                ->pluck('total', 'material_id'),
        ]);

        $ids = $mtoByRev->flatMap(fn ($m) => $m->keys())
            ->merge($requested->keys())
            ->unique();

        return Material::whereIn('id', $ids)->get()
            ->map(function ($m) use ($mtoByRev, $requested, $revisions, $aktifIds) {
                $req = round((float) ($requested[$m->id] ?? 0), 3);

                $revs = [];
                foreach ($revisions as $rev) {
                    $revs[$rev->id] = ['mto' => round((float) ($mtoByRev[$rev->id][$m->id] ?? 0), 3)];
                }

                // Qty MTO = revisi aktif jenis ini
                $mto = round(array_sum(array_map(fn ($id) => $revs[$id]['mto'], $aktifIds)), 3);

                return (object) [
                    'material_id' => $m->id,
                    'item_code' => $m->item_code,
                    'deskripsi' => $m->deskripsi,
                    'qty_mto' => $mto,
                    'qty_req' => $req,
                    'sisa' => round($mto - $req, 3),
                    // Persentase request terhadap MTO; null kalau MTO 0
                    'persen' => $mto > 0 ? round($req / $mto * 100, 1) : null,
                    'status' => $this->status($mto, $req),
                    'revs' => $revs,
                ];
            })
            ->filter(fn ($r) => $r->qty_mto > 0 || $r->qty_req > 0)
            ->sortBy('item_code')
            ->values();
    }

    private function filter(Collection $rows, ?string $status): Collection
    {
        return $rows
            ->when($status, fn ($c) => $c->where('status', $status))
            ->values();
    }

    /**
     * Riwayat request per material, digabung per hari:
     * [material_id => [['tanggal' => Carbon, 'qty' => float], ...]] urut dari yang terlama.
     * Hanya request dengan jenis yang dipilih.
     */
    private function remarks(Collection $mrs, ?int $jenisId = null): Collection
    {
        if ($mrs->isEmpty()) {
            return collect();
        }

        $byId = $mrs->keyBy('id');

        return RequestItem::query()
            ->whereIn('material_request_id', $mrs->pluck('id'))
            ->when($jenisId, fn ($q) => $q->where('jenis_mto_id', $jenisId))
            ->groupBy('material_request_id', 'material_id')
            ->selectRaw('material_request_id, material_id, SUM(qty) as total')
            ->get()
            ->groupBy('material_id')
            ->map(fn ($g) => $g
                ->groupBy(fn ($x) => $byId[$x->material_request_id]->tanggal_request->format('Y-m-d'))
                ->map(fn ($d, $tgl) => [
                    'tanggal' => Carbon::parse($tgl),
                    'qty' => round((float) $d->sum('total'), 3),
                ])
                ->sortKeys()
                ->values());
    }

    /**
     * Berita Acara satu hull per material: [material_id => [ringkasan BA, ...]] (terbaru dulu).
     * Dipakai popup status; BA lintas panel ikut karena Summary menjumlahkan semua panel.
     */
    private function beritaAcaraMap(int $projectId): array
    {
        return BeritaAcara::query()
            ->with(['creator:id,username', 'panel:id,nama_panel', 'materials:id'])
            ->where('project_id', $projectId)
            ->latest()
            ->get()
            ->flatMap(fn ($ba) => $ba->materials->map(fn ($m) => [
                'material_id' => $m->id,
                'ba' => [
                    'id' => $ba->id,
                    'nomor' => $ba->nomor_ba ?: 'BA #'.$ba->id,
                    'status' => $ba->status,
                    'keterangan' => $ba->keterangan,
                    'panel' => $ba->panel->nama_panel ?? 'Semua panel',
                    'oleh' => $ba->creator->username ?? '-',
                    'tanggal' => $ba->created_at->format('d M Y'),
                    'url' => url('/berita-acara?ba='.$ba->id),
                ],
            ]))
            ->groupBy('material_id')
            ->map(fn ($g) => $g->pluck('ba')->values()->all())
            ->all();
    }
}
