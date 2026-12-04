<?php

namespace App\Http\Controllers;

use App\Models\Panel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PanelController extends Controller
{
    public function index(Request $request): View
    {
        $panels = Panel::query()
            ->when($request->q, fn ($query, $q) => $query->where('nama_panel', 'like', "%{$q}%"))
            ->orderBy('nama_panel')
            ->paginate(15)
            ->withQueryString();

        return view('panels.index', compact('panels'));
    }

    public function create(): View
    {
        return view('panels.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'nama_panel' => ['required', 'string', 'max:255', 'unique:panels,nama_panel'],
        ]);

        Panel::create($data);

        return redirect('/panels')->with('success', 'Panel berhasil ditambahkan.');
    }

    public function edit(Panel $panel): View
    {
        return view('panels.edit', compact('panel'));
    }

    public function update(Request $request, Panel $panel): RedirectResponse
    {
        $data = $request->validate([
            'nama_panel' => ['required', 'string', 'max:255', Rule::unique('panels', 'nama_panel')->ignore($panel->id)],
        ]);

        $panel->update($data);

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
}
