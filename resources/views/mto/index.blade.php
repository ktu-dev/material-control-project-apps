@extends('layouts.app')

@section('title', 'MTO')

@section('content')
    @php
        // Tampilkan qty tanpa nol di belakang koma: 34,000 -> 34 ; 0,500 -> 0,5
        $fmt = fn($n) => rtrim(rtrim(number_format((float) $n, 3, ',', '.'), '0'), ',');
        $grouped = $items->groupBy(fn($i) => $i->jenisMto?->nama_jenis_mto ?? 'Tanpa jenis')->sortKeys();

        // Tab jenis: "Semua" + tiap jenis dari master
        $tabs = collect([['id' => null, 'nama' => 'Semua', 'count' => $revision?->items_count ?? 0]])->concat(
            $jenisMtos->map(
                fn($j) => ['id' => $j->id, 'nama' => $j->nama_jenis_mto, 'count' => $jenisCounts[$j->id] ?? 0],
            ),
        );

        // Data untuk modal revisi baru
        $materialList = $materialOptions
            ->map(fn($m) => ['id' => (string) $m->id, 'code' => $m->item_code, 'desc' => $m->deskripsi])
            ->values();
        $jenisList = $jenisMtos->map(fn($j) => ['id' => (string) $j->id, 'nama' => $j->nama_jenis_mto])->values();
        $panelList = $panels->map(fn($p) => ['id' => (string) $p->id, 'nama' => $p->nama_panel])->values();
        $oldItems = old('items_json') ? (json_decode(old('items_json'), true) ?: null) : null;
        $defaultCopy = $revisions->isNotEmpty() ? (string) $revisions->first()->id : '';

        $ctl =
            'h-9 w-full min-w-0 rounded-md border border-slate-300 bg-white px-2 text-xs text-slate-900 focus:border-slate-900 focus:outline-none focus:ring-2 focus:ring-slate-900/10';
        $cell = 'min-w-[7.5rem] flex-1';
    @endphp

    {{-- Filter: HP tersusun ke bawah (1 kolom), web tetap satu baris --}}
    <style>
        .mto-filter {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.5rem;
        }

        .mto-filter>div,
        .mto-filter>a {
            flex: 1 1 0%;
            min-width: 7.5rem;
        }

        .mto-filter select,
        .mto-filter>a {
            height: 2.25rem;
            box-sizing: border-box;
        }

        @media (max-width: 639px) {
            .mto-filter {
                flex-direction: column;
                align-items: stretch;
                flex-wrap: nowrap;
            }

            .mto-filter>div,
            .mto-filter>a {
                flex: none;
                width: 100%;
                min-width: 0;
            }

            .mto-filter select {
                width: 100%;
                min-width: 0;
            }
        }
    </style>

    <div x-data="mtoModal({
        openOnLoad: {{ $oldItems !== null || $errors->any() ? 'true' : 'false' }},
        old: @js($oldItems),
        revItems: @js($revItems),
        defaultCopy: @js($defaultCopy),
        materials: @js($materialList),
        jenis: @js($jenisList),
        panels: @js($panelList),
    })" @keydown.escape.window="openRev = false">

        {{-- Header --}}
        <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="min-w-0">
                <h1 class="text-xl font-semibold tracking-tight text-slate-900 sm:text-2xl">MTO</h1>
                <p class="mt-1 text-sm text-slate-500">Material Take Off per project, dikelola dalam revisi.</p>
            </div>
            @if ($project)
                <div class="flex flex-col-reverse gap-2 sm:flex-row sm:items-center">
                    <button type="button" @click="openCreate()"
                        class="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-brand-700 px-4 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-brand-600 sm:w-auto">
                        <i class="bi bi-plus-lg"></i> Revisi Baru
                    </button>

                    @if ($revision)
                        <a href="{{ url('/mto/revisions/' . $revision->id . '/print' . ($jenisId ? '?jenis=' . $jenisId : '')) }}"
                            target="_blank"
                            class="inline-flex w-full items-center justify-center gap-2 rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition-colors hover:bg-slate-100 sm:w-auto">
                            <i class="bi bi-printer"></i> Print
                        </a>
                    @endif
                </div>
            @endif
        </div>

        {{-- Filter: Lokasi -> Hull -> Reset (selalu tampil) --}}
        <form method="GET" action="{{ url('/mto') }}" class="mto-filter mb-4">
            <div class="{{ $cell }}">
                <select name="lokasi" aria-label="Lokasi" onchange="this.form.project.value=''; this.form.submit()"
                    class="{{ $ctl }}">
                    <option value="">Semua lokasi</option>
                    @foreach ($lokasis as $l)
                        <option value="{{ $l->id }}" @selected($l->id === $lokasiId)>{{ $l->nama_lokasi }}</option>
                    @endforeach
                </select>
            </div>

            <div class="{{ $cell }}">
                <select name="project" aria-label="Hull" onchange="this.form.submit()" class="{{ $ctl }}">
                    @forelse ($projects as $p)
                        <option value="{{ $p->id }}" @selected($project && $p->id === $project->id)>
                            Hull {{ $p->hull_no }} ({{ $p->ukuran_kapal }} Ft)</option>
                    @empty
                        <option value="">Tidak ada hull</option>
                    @endforelse
                </select>
            </div>

            <a href="{{ url('/mto') }}"
                class="{{ $cell }} inline-flex h-9 items-center justify-center rounded-md border px-3 text-xs font-semibold transition-colors {{ $lokasiId ? 'border-red-200 text-red-600 hover:bg-red-50' : 'border-slate-300 text-slate-500 hover:bg-slate-100' }}">
                Reset
            </a>

            <noscript><button type="submit"
                    class="h-9 rounded-md bg-slate-900 px-3 text-xs text-white">OK</button></noscript>
        </form>

        @if (!$project)
            <div class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center">
                <p class="text-sm text-slate-500">Belum ada project{{ $lokasiId ? ' di lokasi ini' : '' }}.</p>
                <a href="{{ url('/projects') }}"
                    class="mt-2 inline-block text-sm font-medium text-brand-700 hover:underline">
                    Buat project dulu
                </a>
            </div>
        @else
            @if ($revisions->isEmpty())
                <div class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center">
                    <p class="text-sm text-slate-500">Project ini belum punya revisi MTO.</p>
                    <button type="button" @click="openCreate()"
                        class="mt-2 text-sm font-medium text-brand-700 hover:underline">Buat revisi pertama</button>
                </div>
            @else
                {{-- Daftar revisi --}}
                <div class="mb-4 flex gap-2 overflow-x-auto pb-1">
                    @foreach ($revisions as $rev)
                        @php $selected = $revision && $rev->id === $revision->id; @endphp
                        <a href="{{ url('/mto') . '?' . http_build_query(array_filter(['lokasi' => $lokasiId, 'project' => $project->id, 'revision' => $rev->id, 'jenis' => $jenisId])) }}"
                            class="inline-flex shrink-0 items-center gap-2 rounded-lg border px-3.5 py-2 text-sm font-medium transition-colors
                                {{ $selected ? 'border-brand-700 bg-brand-700 text-white' : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50' }}">
                            Rev {{ $rev->revisi }}
                            @if ($rev->is_active)
                                <span
                                    class="rounded-full px-1.5 py-0.5 text-[10px] font-semibold uppercase {{ $selected ? 'bg-white/20 text-white' : 'bg-emerald-50 text-emerald-700' }}">Aktif</span>
                            @endif
                        </a>
                    @endforeach
                </div>

                @if ($revision)
                    {{-- Kartu info revisi --}}
                    <div class="mb-4 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                        <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                            <div class="min-w-0">
                                <p class="text-base font-semibold text-slate-900">
                                    Hull {{ $project->hull_no }} &middot; MTO Rev {{ $revision->revisi }}
                                </p>
                                <p class="mt-0.5 text-sm text-slate-500">
                                    {{ $revision->items_count }} item
                                    @if ($revision->tanggal_revisi)
                                        &middot; {{ $revision->tanggal_revisi->format('d M Y') }}
                                    @endif
                                    &middot;
                                    @if ($revision->is_active)
                                        <span class="font-medium text-emerald-600">Revisi aktif</span>
                                    @else
                                        <span class="text-slate-400">Tidak aktif</span>
                                    @endif
                                </p>
                            </div>

                            @unless ($revision->is_active)
                                <form method="POST" action="{{ url('/mto/revisions/' . $revision->id . '/activate') }}"
                                    onsubmit="return confirm('Jadikan Rev {{ $revision->revisi }} sebagai revisi aktif? Summary dan Breakdown akan memakai revisi ini.')">
                                    @csrf
                                    <button type="submit"
                                        class="w-full rounded-lg border border-emerald-300 bg-emerald-50 px-3.5 py-2 text-sm font-medium text-emerald-700 hover:bg-emerald-100 sm:w-auto">
                                        <i class="bi bi-check2-circle"></i> Aktifkan
                                    </button>
                                </form>
                            @endunless
                        </div>

                        <p class="border-t border-slate-100 bg-slate-50 px-4 py-2 text-xs text-slate-500">
                            Revisi yang sudah disimpan tidak bisa diedit atau dihapus. Untuk mengubah, klik
                            <strong>Revisi Baru</strong>, item revisi sebelumnya otomatis tersalin lalu bisa diedit.
                        </p>
                    </div>

                    {{-- Tab jenis MTO --}}
                    <div class="mb-4 flex gap-2 overflow-x-auto pb-1">
                        @foreach ($tabs as $tab)
                            @php $on = (int) ($tab['id'] ?? 0) === (int) ($jenisId ?? 0); @endphp
                            <a href="{{ url('/mto') . '?' . http_build_query(array_filter(['lokasi' => $lokasiId, 'project' => $project->id, 'revision' => $revision->id, 'jenis' => $tab['id']])) }}"
                                class="inline-flex shrink-0 items-center gap-2 rounded-lg border px-3.5 py-2 text-sm font-semibold transition-colors
                                    {{ $on ? 'border-slate-900 bg-slate-900 text-white' : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50' }}">
                                {{ $tab['nama'] }}
                                <span class="text-xs font-normal {{ $on ? 'text-white/70' : 'text-slate-400' }}">
                                    {{ $tab['count'] }}
                                </span>
                            </a>
                        @endforeach
                    </div>

                    {{-- Cari --}}
                    <form method="GET" action="{{ url('/mto') }}" class="mb-4 w-full sm:max-w-sm">
                        @if ($lokasiId)
                            <input type="hidden" name="lokasi" value="{{ $lokasiId }}">
                        @endif
                        <input type="hidden" name="project" value="{{ $project->id }}">
                        <input type="hidden" name="revision" value="{{ $revision->id }}">
                        @if ($jenisId)
                            <input type="hidden" name="jenis" value="{{ $jenisId }}">
                        @endif
                        <div class="relative">
                            <i class="bi bi-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"></i>
                            <input type="text" name="q" value="{{ request('q') }}"
                                placeholder="Cari item code / material"
                                class="block w-full rounded-lg border border-slate-300 bg-white py-2 pl-9 pr-3 text-sm text-slate-900 placeholder:text-slate-400 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20">
                        </div>
                    </form>

                    @if (request('q'))
                        <p class="mb-3 text-xs text-slate-500">
                            {{ $items->count() }} item ditemukan &middot;
                            <a href="{{ url('/mto') . '?' . http_build_query(array_filter(['lokasi' => $lokasiId, 'project' => $project->id, 'revision' => $revision->id, 'jenis' => $jenisId])) }}"
                                class="text-brand-700 hover:underline">Reset</a>
                        </p>
                    @endif

                    {{-- Item per jenis --}}
                    @forelse ($grouped as $jenisName => $group)
                        <div class="mb-4 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                            <div
                                class="flex items-center justify-between border-b border-slate-200 bg-slate-50 px-4 py-2.5">
                                <h3 class="text-sm font-semibold text-slate-800">{{ $jenisName }}</h3>
                                <span class="text-xs text-slate-500">{{ $group->count() }} item</span>
                            </div>

                            {{-- HP: kartu --}}
                            <ul class="divide-y divide-slate-100 md:hidden">
                                @foreach ($group as $item)
                                    <li class="flex items-start justify-between gap-3 p-4">
                                        <div class="min-w-0">
                                            <p class="text-xs font-semibold text-slate-500">
                                                {{ $item->material->item_code }}</p>
                                            <p class="mt-0.5 break-words text-sm font-medium text-slate-900">
                                                {{ $item->material->deskripsi }}</p>
                                            <p class="mt-1 text-xs text-slate-500">
                                                Panel: {{ $item->panel?->nama_panel ?? 'Tanpa panel' }}</p>
                                        </div>
                                        <p class="shrink-0 text-sm font-semibold text-slate-900">
                                            {{ $fmt($item->qty_mto) }}</p>
                                    </li>
                                @endforeach
                            </ul>

                            {{-- Tablet/desktop: tabel --}}
                            <div class="hidden overflow-x-auto md:block">
                                <table class="min-w-full divide-y divide-slate-200 text-sm">
                                    <thead class="text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                                        <tr>
                                            <th class="px-4 py-2.5">Item Code</th>
                                            <th class="px-4 py-2.5">Material</th>
                                            <th class="px-4 py-2.5">Panel</th>
                                            <th class="px-4 py-2.5 text-right">Qty MTO</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        @foreach ($group as $item)
                                            <tr class="hover:bg-slate-50">
                                                <td class="whitespace-nowrap px-4 py-2.5 font-medium text-slate-900">
                                                    {{ $item->material->item_code }}</td>
                                                <td class="px-4 py-2.5">{{ $item->material->deskripsi }}</td>
                                                <td class="px-4 py-2.5 text-slate-600">
                                                    {{ $item->panel?->nama_panel ?? 'Tanpa panel' }}</td>
                                                <td
                                                    class="whitespace-nowrap px-4 py-2.5 text-right font-semibold text-slate-900">
                                                    {{ $fmt($item->qty_mto) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @empty
                        <div
                            class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-400">
                            @if (request('q'))
                                Tidak ada item yang cocok.
                            @elseif ($jenisId)
                                Belum ada item di jenis ini.
                            @else
                                Belum ada item MTO di revisi ini.
                            @endif
                        </div>
                    @endforelse
                @endif
            @endif
        @endif

        {{-- ================= Modal revisi baru ================= --}}
        @if ($project)
            <x-modal show="openRev" size="5xl">
                <x-slot:title>Revisi Baru &middot; Hull {{ $project->hull_no }}</x-slot:title>

                <form method="POST" action="{{ url('/mto/revisions') }}" @submit="beforeSubmit($event)"
                    class="space-y-4">
                    @csrf
                    <input type="hidden" name="project_id" value="{{ $project->id }}">
                    <input type="hidden" name="items_json" :value="payload">

                    <p class="text-sm text-slate-500">
                        Disimpan sebagai <strong class="text-slate-700">Rev {{ $nextRevisi }}</strong>
                        &middot; {{ now()->format('d M Y') }}
                    </p>

                    {{-- Error server --}}
                    @if ($errors->any())
                        <div class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
                            <ul class="list-inside list-disc space-y-0.5">
                                @foreach ($errors->unique() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    {{-- Salin item dari --}}
                    @if ($revisions->isNotEmpty())
                        <div>
                            <label for="copy"
                                class="mb-1 block text-xs font-semibold uppercase tracking-wider text-slate-500">Salin
                                item dari</label>
                            <select id="copy" x-model="copyId" @change="loadCopy()"
                                class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20 md:max-w-xs">
                                <option value="">Kosong (tanpa salinan)</option>
                                @foreach ($revisions as $rev)
                                    <option value="{{ $rev->id }}">Rev {{ $rev->revisi }} ({{ $rev->items_count }}
                                        item)</option>
                                @endforeach
                            </select>
                            <p class="mt-1 text-xs text-slate-400">Mengganti sumber akan mengganti semua baris di bawah.
                            </p>
                        </div>
                    @endif

                    {{-- Baris item (tanpa scrollbar sendiri; modal yang scroll) --}}
                    <div class="rounded-xl border border-slate-200 bg-white">
                        {{-- Header kolom: hanya tablet/desktop --}}
                        <div
                            class="hidden grid-cols-12 gap-2 rounded-t-xl border-b border-slate-200 bg-slate-50 px-3 py-2 text-[11px] font-semibold uppercase tracking-wider text-slate-500 md:grid">
                            <div class="col-span-4">Material</div>
                            <div class="col-span-3">Panel</div>
                            <div class="col-span-2">Jenis</div>
                            <div class="col-span-2 text-right">Qty</div>
                            <div class="col-span-1"></div>
                        </div>

                        <div class="divide-y divide-slate-100">
                            <template x-for="(row, idx) in rows" :key="row.uid">
                                <div class="grid grid-cols-12 items-end gap-x-2 gap-y-2 px-3 py-3 md:items-center"
                                    :data-row="row.uid">
                                    {{-- Material --}}
                                    <div class="col-span-12 md:col-span-4">
                                        <label
                                            class="mb-0.5 block text-[10px] font-semibold uppercase tracking-wider text-slate-400 md:hidden">Material</label>
                                        <select data-mat x-model="row.material_id"
                                            :class="row.err && !row.material_id ? 'border-red-400' : 'border-slate-300'"
                                            class="block w-full rounded-lg border bg-white px-2.5 py-2 text-sm text-slate-900 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20">
                                            <option value="">Pilih material</option>
                                            <template x-for="m in materialList" :key="m.id">
                                                <option :value="m.id" x-text="m.code + ' — ' + m.desc"
                                                    :selected="row.material_id === m.id"></option>
                                            </template>
                                        </select>
                                    </div>

                                    {{-- Panel --}}
                                    <div class="col-span-12 md:col-span-3">
                                        <label
                                            class="mb-0.5 block text-[10px] font-semibold uppercase tracking-wider text-slate-400 md:hidden">Panel</label>
                                        <select x-model="row.panel_id"
                                            :class="row.err && !row.panel_id ? 'border-red-400' : 'border-slate-300'"
                                            class="block w-full rounded-lg border bg-white px-2.5 py-2 text-sm text-slate-900 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20">
                                            <option value="">Pilih panel</option>
                                            <template x-for="p in panelList" :key="p.id">
                                                <option :value="p.id" x-text="p.nama"
                                                    :selected="row.panel_id === p.id"></option>
                                            </template>
                                        </select>
                                    </div>

                                    {{-- Jenis --}}
                                    <div class="col-span-7 md:col-span-2">
                                        <label
                                            class="mb-0.5 block text-[10px] font-semibold uppercase tracking-wider text-slate-400 md:hidden">Jenis</label>
                                        <select x-model="row.jenis_mto_id"
                                            :class="row.err && !row.jenis_mto_id ? 'border-red-400' : 'border-slate-300'"
                                            class="block w-full rounded-lg border bg-white px-2.5 py-2 text-sm text-slate-900 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20">
                                            <option value="">Pilih jenis</option>
                                            <template x-for="j in jenisList" :key="j.id">
                                                <option :value="j.id" x-text="j.nama"
                                                    :selected="row.jenis_mto_id === j.id"></option>
                                            </template>
                                        </select>
                                    </div>

                                    {{-- Qty (bilangan bulat) --}}
                                    <div class="col-span-4 md:col-span-2">
                                        <label
                                            class="mb-0.5 block text-[10px] font-semibold uppercase tracking-wider text-slate-400 md:hidden">Qty</label>
                                        <input type="number" step="1" min="0" inputmode="numeric"
                                            pattern="[0-9]*" x-model.number="row.qty_mto" placeholder="0"
                                            @keydown="if (['.', ',', 'e', 'E', '-', '+'].includes($event.key)) $event.preventDefault()"
                                            @keydown.enter.prevent="addRow()"
                                            :class="row.err && !isQtyOk(row.qty_mto) ? 'border-red-400' : 'border-slate-300'"
                                            class="block w-full rounded-lg border bg-white px-2.5 py-2 text-right text-sm font-semibold text-slate-900 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20">
                                    </div>

                                    {{-- Hapus --}}
                                    <div class="col-span-1 flex justify-end">
                                        <button type="button" @click="removeRow(idx)" aria-label="Hapus baris"
                                            class="grid size-9 place-items-center rounded-lg text-slate-400 hover:bg-red-50 hover:text-red-600">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <div class="rounded-b-xl border-t border-slate-200 bg-slate-50 p-2.5">
                            <button type="button" @click="addRow()"
                                class="inline-flex w-full items-center justify-center gap-2 rounded-lg border border-dashed border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-100">
                                <i class="bi bi-plus-lg"></i> Tambah Baris
                            </button>
                        </div>
                    </div>

                    <p x-show="formError" x-text="formError" x-cloak class="text-sm text-red-600"></p>

                    <div class="flex flex-col-reverse gap-2 sm:flex-row sm:items-center sm:justify-between sm:gap-3">
                        <p class="text-sm text-slate-500">
                            <span class="font-semibold text-slate-900" x-text="filledRows().length"></span> item
                        </p>
                        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:items-center sm:gap-3">
                            <button type="button" @click="openRev = false"
                                class="w-full rounded-lg px-4 py-2.5 text-center text-sm font-medium text-slate-600 hover:bg-slate-100 sm:w-auto">Batal</button>
                            <button type="submit"
                                class="w-full rounded-lg bg-brand-700 px-4 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-brand-600 sm:w-auto">
                                Simpan Revisi
                            </button>
                        </div>
                    </div>
                </form>
            </x-modal>
        @endif
    </div>

    <script>
        function mtoModal({
            openOnLoad,
            old,
            revItems,
            defaultCopy,
            materials,
            jenis,
            panels
        }) {
            let seq = 0;

            // Qty selalu bilangan bulat; data lama yang desimal dibulatkan saat disalin
            const newRow = (o = {}) => ({
                uid: ++seq,
                material_id: String(o.material_id ?? ''),
                panel_id: String(o.panel_id ?? ''),
                jenis_mto_id: String(o.jenis_mto_id ?? ''),
                qty_mto: o.qty_mto === undefined || o.qty_mto === null || o.qty_mto === '' ?
                    '' : Math.round(Number(o.qty_mto)),
                err: false,
            });

            const byId = Object.fromEntries(materials.map(m => [m.id, m]));
            const panelById = Object.fromEntries(panels.map(p => [p.id, p]));
            const itemsFor = id => ((revItems && revItems[id]) || []).map(newRow);

            return {
                openRev: openOnLoad,
                copyId: defaultCopy,
                rows: [],
                formError: '',
                // Daftar ini harus ada di objek supaya terbaca oleh x-for di template
                jenisList: jenis,
                panelList: panels,
                materialList: materials,

                init() {
                    // Kalau validasi server gagal, pulihkan isi baris yang tadi diketik
                    this.rows = old ? old.map(newRow) : itemsFor(this.copyId);
                    if (this.rows.length === 0) this.rows.push(newRow());
                },

                openCreate() {
                    this.formError = '';
                    this.copyId = defaultCopy;
                    this.rows = itemsFor(this.copyId);
                    if (this.rows.length === 0) this.rows.push(newRow());
                    this.openRev = true;
                },

                loadCopy() {
                    this.formError = '';
                    this.rows = itemsFor(this.copyId);
                    if (this.rows.length === 0) this.rows.push(newRow());
                },

                isQtyOk(q) {
                    return q !== '' && q !== null && Number.isInteger(q) && q >= 0;
                },

                isBlank(r) {
                    return !r.material_id && !r.panel_id && !r.jenis_mto_id &&
                        (r.qty_mto === '' || r.qty_mto === null);
                },

                isComplete(r) {
                    return r.material_id && r.panel_id && r.jenis_mto_id && this.isQtyOk(r.qty_mto);
                },

                filledRows() {
                    return this.rows.filter(r => !this.isBlank(r));
                },

                get payload() {
                    return JSON.stringify(this.rows.filter(r => this.isComplete(r)).map(r => ({
                        jenis_mto_id: r.jenis_mto_id,
                        material_id: r.material_id,
                        panel_id: r.panel_id,
                        qty_mto: r.qty_mto,
                    })));
                },

                addRow() {
                    // Jenis dan panel baris sebelumnya dipakai lagi supaya input berikutnya lebih cepat
                    const last = this.rows[this.rows.length - 1];
                    const row = newRow({
                        jenis_mto_id: last ? last.jenis_mto_id : '',
                        panel_id: last ? last.panel_id : ''
                    });
                    this.rows.push(row);
                    this.$nextTick(() => {
                        const el = document.querySelector(`[data-row="${row.uid}"] select[data-mat]`);
                        if (el) {
                            el.focus();
                            el.scrollIntoView({
                                block: 'nearest'
                            });
                        }
                    });
                },

                removeRow(idx) {
                    this.rows.splice(idx, 1);
                    if (this.rows.length === 0) this.rows.push(newRow());
                },

                beforeSubmit(e) {
                    this.formError = '';
                    this.rows.forEach(r => r.err = false);

                    const filled = this.filledRows();
                    if (filled.length === 0) {
                        e.preventDefault();
                        this.formError = 'Tambahkan minimal satu item sebelum menyimpan.';
                        return;
                    }

                    const bad = filled.filter(r => !this.isComplete(r));
                    if (bad.length) {
                        e.preventDefault();
                        bad.forEach(r => r.err = true);
                        this.formError =
                            'Ada baris yang belum lengkap atau qty bukan bilangan bulat (material, panel, jenis, dan qty wajib diisi).';
                        return;
                    }

                    // Pengaman: satu kombinasi material + panel hanya boleh satu baris
                    const seen = new Set();
                    for (const r of filled) {
                        const key = r.material_id + '-' + r.panel_id;
                        if (seen.has(key)) {
                            e.preventDefault();
                            r.err = true;
                            this.formError = 'Material ' + byId[r.material_id].code + ' di panel ' +
                                panelById[r.panel_id].nama +
                                ' muncul lebih dari sekali. Hapus salah satu barisnya.';
                            return;
                        }
                        seen.add(key);
                    }
                },
            };
        }
    </script>
@endsection
