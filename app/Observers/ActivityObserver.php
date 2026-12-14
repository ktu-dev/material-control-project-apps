<?php

namespace App\Observers;

use App\Models\ActivityLog;
use App\Models\MaterialRequest;
use App\Models\MaterialRequestEdit;
use App\Models\MtoRevision;
use App\Models\MtoRevisionEdit;
use App\Models\Project;
use Illuminate\Database\Eloquent\Model;

class ActivityObserver
{
    public function created(Model $m): void
    {
        if ($m instanceof MaterialRequest) {
            ActivityLog::catat('Request Material', 'Tambah', "Membuat request {$m->no_invoice}", $m->project_id);
        }

        if ($m instanceof MaterialRequestEdit) {
            $mr = $m->materialRequest;
            ActivityLog::catat('Request Material', 'Ajukan Edit', "Mengajukan perubahan {$mr->no_invoice}", $mr->project_id);
        }

        if ($m instanceof MtoRevision) {
            ActivityLog::catat($this->modul($m), 'Tambah', 'Membuat '.$this->nama($m), $m->project_id);
        }

        if ($m instanceof MtoRevisionEdit) {
            $r = $m->revision;
            ActivityLog::catat($this->modul($r), 'Ajukan Edit', 'Mengajukan perubahan '.$this->nama($r), $r->project_id);
        }
    }

    public function updated(Model $m): void
    {
        // Status hull: open / ongoing / closed
        if ($m instanceof Project && $m->wasChanged('status')) {
            ActivityLog::catat('Hull', 'Ubah Status',
                "Hull {$m->hull_no}: ".ucfirst((string) $m->getOriginal('status')).' → '.ucfirst((string) $m->status),
                $m->id);
        }

        // Revisi MTO diaktifkan
        if ($m instanceof MtoRevision && $m->wasChanged('is_active') && $m->is_active) {
            ActivityLog::catat($this->modul($m), 'Aktifkan', 'Mengaktifkan '.$this->nama($m), $m->project_id);
        }

        // Approval superadmin
        if ($m instanceof MaterialRequestEdit && $m->wasChanged('status') && in_array($m->status, ['approved', 'rejected'])) {
            $mr = $m->materialRequest;
            ActivityLog::catat('Request Material', $this->aksiApproval($m),
                $this->aksiApproval($m)." perubahan {$mr->no_invoice} (diajukan oleh ".($m->requester?->username ?? '-').')',
                $mr->project_id);
        }

        if ($m instanceof MtoRevisionEdit && $m->wasChanged('status') && in_array($m->status, ['approved', 'rejected'])) {
            $r = $m->revision;
            ActivityLog::catat($this->modul($r), $this->aksiApproval($m),
                $this->aksiApproval($m).' perubahan '.$this->nama($r).' (diajukan oleh '.($m->requester?->username ?? '-').')',
                $r->project_id);
        }
    }

    public function deleted(Model $m): void
    {
        if ($m instanceof MaterialRequest) {
            ActivityLog::catat('Request Material', 'Hapus', "Menghapus request {$m->no_invoice}", $m->project_id);
        }

        if ($m instanceof MtoRevision) {
            ActivityLog::catat($this->modul($m), 'Hapus', 'Menghapus '.$this->nama($m), $m->project_id);
        }
    }

    private function aksiApproval(Model $edit): string
    {
        return $edit->status === 'approved' ? 'Setujui' : 'Tolak';
    }

    private function modul(MtoRevision $r): string
    {
        return 'MTO '.ucfirst((string) $r->tipe);
    }

    private function nama(MtoRevision $r): string
    {
        return $this->modul($r)." Rev {$r->revisi}";
    }
}
