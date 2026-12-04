<?php

namespace App\Http\Controllers;

use App\Models\JenisKapal;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class JenisKapalController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));

        $jenisKapals = JenisKapal::query()
            ->when($q !== '', function ($query) use ($q) {
                $like = addcslashes($q, '\\%_');
                $query->where('nama_jenis_kapal', 'like', "%{$like}%");
            })
            ->orderBy('nama_jenis_kapal')
            ->paginate(15)
            ->withQueryString();

        return view('jenis-kapal.index', compact('jenisKapals'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'nama_jenis_kapal' => ['required', 'string', 'max:255', 'unique:jenis_kapals,nama_jenis_kapal'],
        ], $this->messages());

        try {
            JenisKapal::create($data);
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) {
                return back()->withInput()->withErrors(['nama_jenis_kapal' => 'Jenis kapal sudah ada.']);
            }
            throw $e;
        }

        return redirect('/jenis-kapal')->with('success', 'Jenis kapal berhasil ditambahkan.');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, JenisKapal $jenisKapal): RedirectResponse
    {
        $data = $request->validate([
            'nama_jenis_kapal' => [
                'required', 'string', 'max:255',
                Rule::unique('jenis_kapals', 'nama_jenis_kapal')->ignore($jenisKapal->id),
            ],
        ], $this->messages());

        try {
            $jenisKapal->update($data);
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) {
                return back()->withInput()->withErrors(['nama_jenis_kapal' => 'Jenis kapal sudah ada.']);
            }
            throw $e;
        }

        return redirect('/jenis-kapal')->with('success', 'Jenis kapal berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(JenisKapal $jenisKapal): RedirectResponse
    {
        try {
            $jenisKapal->delete();
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1451) {
                return redirect('/jenis-kapal')->with('error', 'Jenis kapal tidak bisa dihapus karena masih dipakai.');
            }
            throw $e;
        }

        return redirect('/jenis-kapal')->with('success', 'Jenis kapal berhasil dihapus.');
    }

    private function messages(): array
    {
        return [
            'nama_jenis_kapal.required' => 'Jenis kapal wajib diisi.',
            'nama_jenis_kapal.max' => 'Jenis kapal maksimal 255 karakter.',
            'nama_jenis_kapal.unique' => 'Jenis kapal sudah ada.',
        ];
    }
}
