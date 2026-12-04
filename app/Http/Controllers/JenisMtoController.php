<?php

namespace App\Http\Controllers;

use App\Models\JenisMto;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class JenisMtoController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->q);

        $jenisMtos = JenisMto::query()
            ->when($q !== '', fn ($query) => $query->where('nama_jenis_mto', 'like', "%{$q}%"))
            ->orderBy('nama_jenis_mto')
            ->paginate(10)
            ->withQueryString();

        return view('jenis-mto.index', compact('jenisMtos'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'nama_jenis_mto' => ['required', 'string', 'max:50', 'unique:jenis_mtos,nama_jenis_mto'],
        ], [
            'nama_jenis_mto.unique' => 'Jenis MTO ini sudah ada.',
        ]);

        JenisMto::create($data);

        return redirect('/jenis-mto')->with('success', 'Jenis MTO berhasil ditambahkan.');
    }

    public function update(Request $request, JenisMto $jenisMto): RedirectResponse
    {
        $data = $request->validate([
            'nama_jenis_mto' => [
                'required', 'string', 'max:50',
                Rule::unique('jenis_mtos', 'nama_jenis_mto')->ignore($jenisMto->id),
            ],
        ], [
            'nama_jenis_mto.unique' => 'Jenis MTO ini sudah ada.',
        ]);

        $jenisMto->update($data);

        return redirect('/jenis-mto')->with('success', 'Jenis MTO berhasil diperbarui.');
    }

    public function destroy(JenisMto $jenisMto): RedirectResponse
    {
        try {
            $jenisMto->delete();
        } catch (QueryException $e) {
            // Masih dipakai item MTO (foreign key)
            return back()->with('error', 'Jenis MTO ini masih dipakai di item MTO, tidak bisa dihapus.');
        }

        return redirect('/jenis-mto')->with('success', 'Jenis MTO berhasil dihapus.');
    }
}
