<?php

namespace App\Http\Controllers;

use App\Models\Material;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MaterialController extends Controller
{
    public function index(Request $request): View
    {
        $materials = Material::query()
            ->when($request->q, function ($query, $q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('item_code', 'like', "%{$q}%")
                        ->orWhere('deskripsi', 'like', "%{$q}%");
                });
            })
            ->orderBy('item_code')
            ->paginate(15)
            ->withQueryString();

        return view('materials.index', compact('materials'));
    }

    public function create(): View
    {
        return view('materials.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'deskripsi' => ['required', 'string', 'max:255', 'unique:materials,deskripsi'],
        ]);

        // item_code dibuat otomatis oleh model
        Material::create($data);

        return redirect('/materials')->with('success', 'Material berhasil ditambahkan.');
    }

    public function edit(Material $material): View
    {
        return view('materials.edit', compact('material'));
    }

    public function update(Request $request, Material $material): RedirectResponse
    {
        $data = $request->validate([
            'deskripsi' => ['required', 'string', 'max:255', Rule::unique('materials', 'deskripsi')->ignore($material->id)],
        ]);

        $material->update($data);

        return redirect('/materials')->with('success', 'Material berhasil diperbarui.');
    }

    public function destroy(Material $material): RedirectResponse
    {
        // Jangan hapus kalau sudah dipakai di MTO atau request
        if ($material->mtoItems()->exists() || $material->requestItems()->exists()) {
            return back()->with('error', 'Material sudah dipakai di MTO/Request, tidak bisa dihapus.');
        }

        $material->delete();

        return redirect('/materials')->with('success', 'Material berhasil dihapus.');
    }
}
