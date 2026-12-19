<?php

namespace App\Http\Controllers;

use App\Models\Material;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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

    /**
     * Tambah banyak material sekaligus (form multi-baris).
     */
    public function storeBulk(Request $request): RedirectResponse
    {
        // rapikan spasi dulu supaya validasi unique/distinct akurat
        $items = collect($request->input('items', []))
            ->map(fn ($i) => ['deskripsi' => trim($i['deskripsi'] ?? '')])
            ->values()
            ->all();

        $request->merge(['items' => $items]);

        $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.deskripsi' => ['required', 'string', 'max:255', 'distinct', 'unique:materials,deskripsi'],
        ], [
            'items.*.deskripsi.required' => 'Deskripsi baris ke-:position wajib diisi.',
            'items.*.deskripsi.max' => 'Deskripsi baris ke-:position maksimal 255 karakter.',
            'items.*.deskripsi.distinct' => 'Deskripsi baris ke-:position duplikat dengan baris lain.',
            'items.*.deskripsi.unique' => 'Deskripsi baris ke-:position sudah ada di database.',
        ]);

        // create() satu-satu supaya item_code otomatis dari model tetap jalan
        DB::transaction(function () use ($items) {
            foreach ($items as $item) {
                Material::create($item);
            }
        });

        return redirect('/materials')->with('success', count($items).' material berhasil ditambahkan.');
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
