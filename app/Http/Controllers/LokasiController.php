<?php

namespace App\Http\Controllers;

use App\Models\Lokasi;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class LokasiController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));

        $lokasis = Lokasi::query()
            ->when($q !== '', function ($query) use ($q) {
                $like = addcslashes($q, '\\%_');
                $query->where('nama_lokasi', 'like', "%{$like}%");
            })
            ->orderBy('nama_lokasi')
            ->paginate(15)
            ->withQueryString();

        return view('lokasi.index', compact('lokasis'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'nama_lokasi' => ['required', 'string', 'max:255', 'unique:lokasis,nama_lokasi'],
        ], $this->messages());

        try {
            Lokasi::create($data);
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) {
                return back()->withInput()->withErrors(['nama_lokasi' => 'Lokasi sudah ada.']);
            }
            throw $e;
        }

        return redirect('/lokasi')->with('success', 'Lokasi berhasil ditambahkan.');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Lokasi $lokasi): RedirectResponse
    {
        $data = $request->validate([
            'nama_lokasi' => [
                'required', 'string', 'max:255',
                Rule::unique('lokasis', 'nama_lokasi')->ignore($lokasi->id),
            ],
        ], $this->messages());

        try {
            $lokasi->update($data);
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) {
                return back()->withInput()->withErrors(['nama_lokasi' => 'Lokasi sudah ada.']);
            }
            throw $e;
        }

        return redirect('/lokasi')->with('success', 'Lokasi berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Lokasi $lokasi): RedirectResponse
    {
        try {
            $lokasi->delete();
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1451) {
                return redirect('/lokasi')->with('error', 'Lokasi tidak bisa dihapus karena masih dipakai.');
            }
            throw $e;
        }

        return redirect('/lokasi')->with('success', 'Lokasi berhasil dihapus.');
    }

    private function messages(): array
    {
        return [
            'nama_lokasi.required' => 'Lokasi wajib diisi.',
            'nama_lokasi.max' => 'Lokasi maksimal 255 karakter.',
            'nama_lokasi.unique' => 'Lokasi sudah ada.',
        ];
    }
}
