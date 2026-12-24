<?php

namespace App\Http\Controllers;

use App\Models\JenisKapal;
use App\Models\Panel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PanelController extends Controller
{
    public function index(Request $request): View
    {
        $jenisKapals = JenisKapal::options();

        $jenisId = (int) $request->query('jenis') ?: null;
        if ($jenisId && ! isset($jenisKapals[$jenisId])) {
            $jenisId = null;
        }

        $panels = Panel::query()
            ->with('jenisKapals:id,nama_jenis_kapal')
            ->when($request->q, fn ($query, $q) => $query->where('nama_panel', 'like', "%{$q}%"))
            ->when($jenisId, fn ($query) => $query->untukJenisKapal($jenisId))
            ->orderBy('nama_panel')
            ->paginate(15)
            ->withQueryString();

        return view('panels.index', compact('panels', 'jenisKapals', 'jenisId'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validasi($request);

        DB::transaction(function () use ($data) {
            $panel = Panel::create(['nama_panel' => $data['nama_panel']]);
            $panel->jenisKapals()->sync($data['jenis_kapal_ids']);
        });

        return redirect('/panels')->with('success', 'Panel berhasil ditambahkan.');
    }

    public function update(Request $request, Panel $panel): RedirectResponse
    {
        $data = $this->validasi($request, $panel);

        DB::transaction(function () use ($data, $panel) {
            $panel->update(['nama_panel' => $data['nama_panel']]);
            $panel->jenisKapals()->sync($data['jenis_kapal_ids']);
        });

        return redirect('/panels')->with('success', 'Panel berhasil diperbarui.');
    }

    public function destroy(Panel $panel): RedirectResponse
    {
        if ($panel->mtoItems()->exists() || $panel->requestItems()->exists()) {
            return back()->with('error', 'Panel sudah dipakai di MTO/Request, tidak bisa dihapus.');
        }

        $panel->delete();

        return redirect('/panels')->with('success', 'Panel berhasil dihapus.');
    }

    private function validasi(Request $request, ?Panel $panel = null): array
    {
        return $request->validate([
            'nama_panel' => [
                'required', 'string', 'max:255',
                Rule::unique('panels', 'nama_panel')->ignore($panel?->id),
            ],
            'jenis_kapal_ids' => ['required', 'array', 'min:1'],
            'jenis_kapal_ids.*' => ['integer', 'distinct', 'exists:jenis_kapals,id'],
        ], [
            'nama_panel.required' => 'Nama panel wajib diisi.',
            'nama_panel.max' => 'Nama panel maksimal 255 karakter.',
            'nama_panel.unique' => 'Nama panel sudah ada. Edit panel itu lalu tambahkan jenis kapalnya.',
            'jenis_kapal_ids.required' => 'Pilih minimal satu jenis kapal.',
            'jenis_kapal_ids.*.exists' => 'Jenis kapal tidak valid.',
        ]);
    }
}
