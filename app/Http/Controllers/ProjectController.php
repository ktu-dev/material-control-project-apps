<?php

namespace App\Http\Controllers;

use App\Models\JenisKapal;
use App\Models\Lokasi;
use App\Models\Project;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProjectController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));

        $projects = Project::query()
            ->with(['lokasi:id,nama_lokasi', 'jenisKapal:id,nama_jenis_kapal'])
            ->withCount(['mtoRevisions', 'materialRequests'])
            ->when($q !== '', function ($query) use ($q) {
                $like = addcslashes($q, '\\%_');
                $query->where('hull_no', 'like', "%{$like}%");
            })
            ->orderBy('hull_no')
            ->paginate(15)
            ->withQueryString();

        // Pilihan dropdown, diambil dari master data (di-cache).
        $lokasiOptions = Lokasi::options();
        $jenisKapalOptions = JenisKapal::options();

        return view('projects.index', compact('projects', 'lokasiOptions', 'jenisKapalOptions'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'hull_no' => ['required', 'string', 'max:50', 'unique:projects,hull_no'],
            'ukuran_kapal' => ['required', 'string', 'max:100'],
            'lokasi_id' => ['required', 'integer', Rule::exists('lokasis', 'id')],
            'jenis_kapal_id' => ['required', 'integer', Rule::exists('jenis_kapals', 'id')],
        ], $this->messages());

        try {
            Project::create($data);
        } catch (QueryException $e) {
            // Dua request kembar lolos validasi bersamaan: ditolak unique index.
            if (($e->errorInfo[1] ?? null) === 1062) {
                return back()->withInput()->withErrors(['hull_no' => 'Hull no sudah dipakai.']);
            }
            throw $e;
        }

        return redirect('/projects')->with('success', 'Project berhasil ditambahkan.');
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate([
            'hull_no' => ['required', 'string', 'max:50', Rule::unique('projects', 'hull_no')->ignore($project->id)],
            'ukuran_kapal' => ['required', 'string', 'max:100'],
            'lokasi_id' => ['required', 'integer', Rule::exists('lokasis', 'id')],
            'jenis_kapal_id' => ['required', 'integer', Rule::exists('jenis_kapals', 'id')],
        ], $this->messages());

        try {
            $project->update($data);
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) {
                return back()->withInput()->withErrors(['hull_no' => 'Hull no sudah dipakai.']);
            }
            throw $e;
        }

        return redirect('/projects')->with('success', 'Project berhasil diperbarui.');
    }

    public function destroy(Project $project): RedirectResponse
    {
        if ($project->mtoRevisions()->exists() || $project->materialRequests()->exists()) {
            return back()->with('error', 'Project sudah punya MTO/Request, tidak bisa dihapus.');
        }

        $project->delete();

        return redirect('/projects')->with('success', 'Project berhasil dihapus.');
    }

    private function messages(): array
    {
        return [
            'hull_no.required' => 'Hull no wajib diisi.',
            'hull_no.unique' => 'Hull no sudah dipakai.',
            'ukuran_kapal.required' => 'Ukuran kapal wajib diisi.',
            'lokasi_id.required' => 'Lokasi wajib dipilih.',
            'lokasi_id.exists' => 'Lokasi tidak valid.',
            'jenis_kapal_id.required' => 'Jenis kapal wajib dipilih.',
            'jenis_kapal_id.exists' => 'Jenis kapal tidak valid.',
        ];
    }
}
