<?php

namespace App\Observers;

use App\Models\ActivityLog;
use App\Models\JenisKapal;
use App\Models\JenisMto;
use App\Models\Lokasi;
use App\Models\Material;
use App\Models\MaterialRequest;
use App\Models\MaterialRequestEdit;
use App\Models\MtoItem;
use App\Models\MtoRevision;
use App\Models\MtoRevisionEdit;
use App\Models\Panel;
use App\Models\Project;
use App\Models\RequestItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ActivityObserver
{
    // Item paling banyak yang disimpan di "Lihat detail"
    private const MAKS_ITEM = 50;

    // Revisi MTO yang baru dibuat: aktivasi otomatisnya tidak dicatat terpisah
    private static array $revisiBaru = [];

    public function created(Model $m): void
    {
        if ($m instanceof Project) {
            rescue(fn () => ActivityLog::catat('Hull', 'Tambah', "Hull {$m->hull_no}", $m->id, $this->isiProject($m, 'baru')));
        }

        // afterCommit: item request baru tersimpan setelah request-nya dibuat
        if ($m instanceof MaterialRequest) {
            DB::afterCommit(fn () => rescue(fn () => ActivityLog::catat(
                'Request Material',
                'Tambah',
                $this->namaRequest($m),
                $m->project_id,
                $this->bedaItem([], RequestItem::where('material_request_id', $m->id)->get()->toArray(), 'qty')
            )));
        }

        if ($m instanceof MtoRevision) {
            self::$revisiBaru[$m->id] = true;

            DB::afterCommit(fn () => rescue(fn () => ActivityLog::catat(
                $this->modul($m),
                'Tambah',
                $this->nama($m),
                $m->project_id,
                $this->bedaItem([], MtoItem::where('mto_revision_id', $m->id)->get()->toArray(), 'qty_mto')
            )));
        }

        // Edit MTO langsung tersimpan sebagai "approved"
        if ($m instanceof MtoRevisionEdit && $m->status === 'approved') {
            rescue(fn () => $this->catatEditMto($m));
        }
    }

    public function updated(Model $m): void
    {
        // Hull: edit di halaman Project, atau status (open / ongoing / closed) di Summary
        if ($m instanceof Project) {
            rescue(fn () => $this->catatEditProject($m));
        }

        // Revisi MTO diaktifkan
        if ($m instanceof MtoRevision && $m->wasChanged('is_active') && $m->is_active && ! isset(self::$revisiBaru[$m->id])) {
            ActivityLog::catat($this->modul($m), 'Aktifkan', 'Mengaktifkan '.$this->nama($m), $m->project_id);
        }

        // Edit request: dicatat sekali, saat perubahannya diterapkan (atau ditolak)
        if ($m instanceof MaterialRequestEdit && $m->wasChanged('status') && in_array($m->status, ['approved', 'rejected'])) {
            rescue(fn () => $this->catatEditRequest($m));
        }

        if ($m instanceof MtoRevisionEdit && $m->wasChanged('status') && in_array($m->status, ['approved', 'rejected'])) {
            rescue(fn () => $this->catatEditMto($m));
        }
    }

    public function deleted(Model $m): void
    {
        if ($m instanceof Project) {
            rescue(fn () => ActivityLog::catat('Hull', 'Hapus', "Hull {$m->hull_no}", null, $this->isiProject($m, 'lama')));
        }

        if ($m instanceof MaterialRequest) {
            ActivityLog::catat('Request Material', 'Hapus', $this->namaRequest($m), $m->project_id);
        }

        if ($m instanceof MtoRevision) {
            ActivityLog::catat($this->modul($m), 'Hapus', $this->nama($m), $m->project_id);
        }
    }

    /* ---------- Project (Hull) ---------- */

    private const KOLOM_PROJECT = [
        'hull_no' => 'Hull',
        'ukuran_kapal' => 'Ukuran Kapal',
        'jenis_kapal_id' => 'Jenis Kapal',
        'lokasi_id' => 'Lokasi',
        'status' => 'Status',
    ];

    // Id diubah jadi nama supaya mudah dibaca
    private function nilaiProject(string $kolom, mixed $nilai): ?string
    {
        return match (true) {
            $nilai === null || $nilai === '' => null,
            $kolom === 'jenis_kapal_id' => JenisKapal::whereKey($nilai)->value('nama_jenis_kapal'),
            $kolom === 'lokasi_id' => Lokasi::whereKey($nilai)->value('nama_lokasi'),
            $kolom === 'status' => ucfirst((string) $nilai),
            default => (string) $nilai,
        };
    }

    // Isi project untuk tambah ('baru') dan hapus ('lama'); nomor hull sudah ada di judul log
    private function isiProject(Project $p, string $sisi): array
    {
        $rincian = [];

        foreach (self::KOLOM_PROJECT as $kolom => $label) {
            $nilai = $kolom === 'hull_no' ? null : $this->nilaiProject($kolom, $p->getAttribute($kolom));

            if ($nilai !== null) {
                $rincian[] = ['label' => $label, 'lama' => null, 'baru' => null, $sisi => $nilai];
            }
        }

        return $rincian;
    }

    private function catatEditProject(Project $p): void
    {
        $rincian = [];

        foreach (self::KOLOM_PROJECT as $kolom => $label) {
            if ($p->wasChanged($kolom)) {
                $rincian[] = [
                    'label' => $label,
                    'lama' => $this->nilaiProject($kolom, $p->getOriginal($kolom)),
                    'baru' => $this->nilaiProject($kolom, $p->getAttribute($kolom)),
                ];
            }
        }

        if ($rincian) {
            ActivityLog::catat('Hull', 'Ubah', 'Hull '.$p->getOriginal('hull_no'), $p->id, $rincian);
        }
    }

    /* ---------- Request Material ---------- */

    private function namaRequest(MaterialRequest $mr): string
    {
        return "Request {$mr->no_invoice} Hull ".(Project::whereKey($mr->project_id)->value('hull_no') ?? '-');
    }

    private function catatEditRequest(MaterialRequestEdit $e): void
    {
        $mr = $e->materialRequest;
        $rincian = $this->bedaItem($e->old_items ?? [], $e->items ?? [], 'qty');

        $tgl = fn ($v) => $v ? Carbon::parse($v)->format('d M Y H:i') : null;
        $lama = $tgl($e->old_tanggal_request);
        $baru = $tgl($e->tanggal_request);

        if ($lama !== $baru) {
            array_unshift($rincian, ['label' => 'Tanggal', 'lama' => $lama, 'baru' => $baru]);
        }

        // Diedit langsung oleh yang bersangkutan
        if ($e->status === 'approved' && (int) $e->requested_by === (int) $e->reviewed_by) {
            // Disimpan tanpa mengubah apa pun: tidak perlu dicatat
            if ($rincian) {
                ActivityLog::catat('Request Material', 'Ubah', $this->namaRequest($mr), $mr->project_id, $rincian);
            }

            return;
        }

        // Sisa pengajuan lama yang disetujui / ditolak superadmin
        ActivityLog::catat('Request Material', $this->aksiApproval($e),
            $this->aksiApproval($e)." perubahan {$mr->no_invoice} (diajukan oleh ".($e->requester?->username ?? '-').')',
            $mr->project_id,
            $e->status === 'approved' ? $rincian : []);
    }

    /* ---------- MTO Plan & Breakdown ---------- */

    private function catatEditMto(MtoRevisionEdit $e): void
    {
        $r = $e->revision;
        $rincian = $this->bedaItem($e->old_items ?? [], $e->items ?? [], 'qty_mto');

        // Diedit langsung oleh yang bersangkutan
        if ($e->status === 'approved' && (int) $e->requested_by === (int) $e->reviewed_by) {
            // Disimpan tanpa mengubah apa pun: tidak perlu dicatat
            if ($rincian) {
                ActivityLog::catat($this->modul($r), 'Ubah', $this->nama($r), $r->project_id, $rincian);
            }

            return;
        }

        // Sisa pengajuan lama yang disetujui / ditolak superadmin
        ActivityLog::catat($this->modul($r), $this->aksiApproval($e),
            $this->aksiApproval($e).' perubahan '.$this->nama($r).' (diajukan oleh '.($e->requester?->username ?? '-').')',
            $r->project_id,
            $e->status === 'approved' ? $rincian : []);
    }

    // Nama menu yang tersimpan di tabel log ("MTO Actual" = halaman MTO Plan)
    private function modul(MtoRevision $r): string
    {
        return 'MTO '.ucfirst((string) $r->tipe);
    }

    // Contoh: "MTO Plan Hull 2026 Plate Rev 1"
    private function nama(MtoRevision $r): string
    {
        $hull = Project::whereKey($r->project_id)->value('hull_no') ?? '-';
        $jenis = JenisMto::whereKey($r->jenis_mto_id)->value('nama_jenis_mto');

        return ($r->tipe === MtoRevision::ACTUAL ? 'MTO Plan' : 'MTO Breakdown')
            ." Hull {$hull}".($jenis ? " {$jenis}" : '')." Rev {$r->revisi}";
    }

    /* ---------- Helper ---------- */

    /**
     * Beda isi item sebelum dan sesudah, per material + panel + jenis MTO.
     * Hanya yang berubah: [['label' => 'Plate 8 mm (Panel A)', 'lama' => '10', 'baru' => '15'], ...]
     */
    private function bedaItem(array $lama, array $baru, string $kolomQty): array
    {
        $ringkas = fn (array $items) => collect($items)
            ->groupBy(fn ($i) => (int) $i['material_id'].'-'.(int) ($i['panel_id'] ?? 0).'-'.(int) ($i['jenis_mto_id'] ?? 0))
            ->map(function ($g) use ($kolomQty) {
                $remark = $g->pluck('remark')->filter()->implode(', ');

                return $g->sum(fn ($i) => (float) $i[$kolomQty]).($remark !== '' ? ' ('.$remark.')' : '');
            })
            ->all();

        $lama = $ringkas($lama);
        $baru = $ringkas($baru);

        $beda = array_filter(
            array_keys($lama + $baru),
            fn ($k) => ($lama[$k] ?? null) !== ($baru[$k] ?? null)
        );

        $tampil = array_slice($beda, 0, self::MAKS_ITEM);
        $id = array_map(fn ($k) => explode('-', $k), $tampil);
        // Nama material; kalau deskripsinya kosong, pakai item code
        $nama = Material::whereIn('id', array_column($id, 0))
            ->get(['id', 'item_code', 'deskripsi'])
            ->mapWithKeys(fn ($m) => [$m->id => $m->deskripsi ?: $m->item_code]);
        $panel = Panel::whereIn('id', array_column($id, 1))->pluck('nama_panel', 'id');

        $hasil = array_map(function ($k) use ($lama, $baru, $nama, $panel) {
            [$materialId, $panelId] = explode('-', $k);

            return [
                'label' => ($nama[$materialId] ?? '-').(isset($panel[$panelId]) ? ' ('.$panel[$panelId].')' : ''),
                'lama' => $lama[$k] ?? null,
                'baru' => $baru[$k] ?? null,
            ];
        }, $tampil);

        if (count($beda) > self::MAKS_ITEM) {
            $hasil[] = ['label' => 'Lainnya', 'lama' => null, 'baru' => (count($beda) - self::MAKS_ITEM).' item'];
        }

        return $hasil;
    }

    private function aksiApproval(Model $edit): string
    {
        return $edit->status === 'approved' ? 'Setujui' : 'Tolak';
    }
}
