@extends('layouts.app')

@section('title', 'MTO Breakdown')

@section('content')
    @php
        // Tampilkan qty tanpa nol di belakang koma: 34,000 -> 34 ; 0,500 -> 0,5
        $fmt = fn($n) => rtrim(rtrim(number_format((float) $n, 3, ',', '.'), '0'), ',');

        // $items berupa paginator kalau ada revisi, collection kosong kalau tidak
        $itemRows = method_exists($items, 'getCollection') ? $items->getCollection() : $items;
        $grouped = $itemRows->groupBy(fn($i) => $i->jenisMto?->nama_jenis_mto ?? 'Tanpa jenis')->sortKeys();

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
        $panelList = $panels->map(fn($p) => ['id' => (string) $p->id, 'nama' => $p->nama_panel])->values();
        $oldItems = old('items_json') ? (json_decode(old('items_json'), true) ?: null) : null;

        $ctl =
            'h-9 w-full min-w-0 rounded-md border border-slate-300 bg-white px-2 text-xs text-slate-900 focus:border-slate-900 focus:outline-none focus:ring-2 focus:ring-slate-900/10';
        $cell = 'min-w-[7.5rem] flex-1';

        // Select di dalam modal
        $mctl =
            'block w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-sm text-slate-900 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20';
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
        materials: @js($materialList),
        panels: @js($panelList),
        lokasiId: @js($lokasiId),
        projectId: @js(old('project_id', $project?->id)),
        projectOptions: @js($projectOptions),
        urlModal: @js(url('/mto/modal')),
        urlItems: @js(url('/mto/revisions')),
        urlActual: @js(url('/mto/actual')),
        blokirMelebihi: @js($blokirMelebihi),
    })" @keydown.escape.window="openRev = false"
        @scroll.window.capture="tutupSemua($event)" @resize.window="tutupSemua()">

        {{-- Header --}}
        <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="min-w-0">
                <h1 class="text-xl font-semibold tracking-tight text-slate-900 sm:text-2xl">MTO Breakdown</h1>
                <p class="mt-1 text-sm text-slate-500">Material Take Off per project, dikelola dalam revisi.</p>
            </div>
            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:items-center">
                @if (auth()->user()->role === 'superadmin')
                    <button type="button" onclick="document.getElementById('approvalModal').showModal()"
                        class="inline-flex w-full items-center justify-center gap-1.5 rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition-colors hover:bg-slate-100 sm:w-auto">
                        <i class="bi bi-check2-square"></i> Approval
                        @if ($pendingCount)
                            <span class="rounded-full bg-red-600 px-1.5 text-[11px] text-white">{{ $pendingCount }}</span>
                        @endif
                    </button>
                @endif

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
        </div>

        {{-- Filter: Lokasi -> Hull -> Reset (selalu tampil) --}}
        <form method="GET" action="{{ url('/mto/breakdown') }}" class="mto-filter mb-4">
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

            <a href="{{ url('/mto/breakdown') }}"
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
                    <p class="text-sm text-slate-500">Project ini belum punya revisi MTO Breakdown.</p>
                    <button type="button" @click="openCreate()"
                        class="mt-2 text-sm font-medium text-brand-700 hover:underline">Buat revisi pertama</button>
                </div>
            @else
                {{-- Daftar revisi --}}
                <div class="mb-4 flex gap-2 overflow-x-auto pb-1">
                    @foreach ($revisions as $rev)
                        @php $selected = $revision && $rev->id === $revision->id; @endphp
                        <a href="{{ url('/mto/breakdown') . '?' . http_build_query(array_filter(['lokasi' => $lokasiId, 'project' => $project->id, 'revision' => $rev->id, 'jenis' => $jenisId])) }}"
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
                                    Hull {{ $project->hull_no }} &middot; MTO Breakdown Rev {{ $revision->revisi }}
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

                                {{-- Tanda: Breakdown mengikuti MTO Actual yang aktif --}}
                                @if (!is_null($actualAktifRev))
                                    <p
                                        class="mt-2 inline-flex items-center gap-1.5 rounded-full bg-sky-50 px-2.5 py-1 text-xs font-semibold text-sky-700">
                                        <i class="bi bi-link-45deg"></i>
                                        Mengikuti MTO Actual Rev {{ $actualAktifRev }} (aktif)
                                    </p>
                                @else
                                    <p
                                        class="mt-2 inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-700">
                                        <i class="bi bi-exclamation-triangle"></i>
                                        Belum ada MTO Actual aktif
                                    </p>
                                @endif
                            </div>

                            <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                                @if (in_array($revision->id, $pendingRevIds))
                                    <span
                                        class="rounded bg-amber-100 px-2 py-1 text-center text-xs font-semibold text-amber-800">Menunggu
                                        approval</span>
                                @endif

                                @if (auth()->user()->role === 'project')
                                    <a href="{{ url('/mto/revisions/' . $revision->id . '/edit') }}"
                                        class="inline-flex w-full items-center justify-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100 sm:w-auto">
                                        <i class="bi bi-pencil-square"></i> Edit
                                    </a>
                                @endif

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
                        </div>

                        <p class="border-t border-slate-100 bg-slate-50 px-4 py-2 text-xs text-slate-500">
                            Perubahan pada revisi yang sudah disimpan harus disetujui superadmin. Atau klik
                            <strong>Revisi Baru</strong> untuk membuat revisi berikutnya, item revisi sebelumnya otomatis
                            tersalin.
                        </p>
                    </div>

                    {{-- Tab jenis MTO --}}
                    <div class="mb-4 flex gap-2 overflow-x-auto pb-1">
                        @foreach ($tabs as $tab)
                            @php $on = (int) ($tab['id'] ?? 0) === (int) ($jenisId ?? 0); @endphp
                            <a href="{{ url('/mto/breakdown') . '?' . http_build_query(array_filter(['lokasi' => $lokasiId, 'project' => $project->id, 'revision' => $revision->id, 'jenis' => $tab['id']])) }}"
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
                    <form method="GET" action="{{ url('/mto/breakdown') }}" class="mb-4 w-full sm:max-w-sm">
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
                            {{ $items->total() }} item ditemukan &middot;
                            <a href="{{ url('/mto/breakdown') . '?' . http_build_query(array_filter(['lokasi' => $lokasiId, 'project' => $project->id, 'revision' => $revision->id, 'jenis' => $jenisId])) }}"
                                class="text-brand-700 hover:underline">Reset</a>
                        </p>
                    @endif

                    {{-- Item per jenis (per halaman) --}}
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

                    <div class="mt-4">{{ $items->links() }}</div>
                @endif
            @endif
        @endif

        {{-- ================= Modal revisi baru ================= --}}
        <x-modal show="openRev" size="5xl">
            <x-slot:title>Revisi Breakdown Baru</x-slot:title>

            <form method="POST" action="{{ url('/mto/revisions') }}" @submit="beforeSubmit($event)" class="space-y-4">
                @csrf
                <input type="hidden" name="project_id" :value="projectId">
                <input type="hidden" name="items_json" x-ref="itemsJson">

                {{-- Pilih lokasi & hull (terpisah dari filter halaman) --}}
                <div class="grid gap-2 sm:grid-cols-2 md:max-w-xl">
                    <div>
                        <label
                            class="mb-1 block text-xs font-semibold uppercase tracking-wider text-slate-500">Lokasi</label>
                        <select x-model="lokasiId" @change="pilihLokasi()" aria-label="Lokasi"
                            class="{{ $mctl }}">
                            <option value="">Semua lokasi</option>
                            @foreach ($lokasis as $l)
                                <option value="{{ $l->id }}">{{ $l->nama_lokasi }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label
                            class="mb-1 block text-xs font-semibold uppercase tracking-wider text-slate-500">Hull</label>
                        <select x-model="projectId" @change="pilihHull()" aria-label="Hull"
                            class="{{ $mctl }}">
                            <option value="">Pilih hull</option>
                            <template x-for="p in hullOptions" :key="p.id">
                                <option :value="p.id" x-text="p.label" :selected="projectId === p.id"></option>
                            </template>
                        </select>
                    </div>
                </div>

                <p x-show="projectId && !memuat" x-cloak class="text-sm text-slate-500">
                    Disimpan sebagai <strong class="text-slate-700">Rev <span x-text="nextRev"></span></strong>
                    &middot; {{ now()->format('d M Y') }}
                </p>
                <p x-show="memuat" x-cloak class="text-sm text-slate-400">Memuat data...</p>

                {{-- Tanda: Breakdown mengikuti MTO Actual yang aktif --}}
                <div x-show="projectId && !memuat && actual" x-cloak
                    class="rounded-lg border border-sky-200 bg-sky-50 p-3 text-sm text-sky-800">
                    <p class="font-semibold">
                        <i class="bi bi-link-45deg"></i>
                        Mengikuti MTO Actual Rev <span x-text="actualRev"></span> (aktif)
                    </p>
                    <p class="mt-0.5 text-xs text-sky-700">
                        Pilihan material dan batas qty mengikuti Actual ini. Mau mengikuti Rev lain? Aktifkan dulu
                        revisinya di
                        <a :href="urlActual + '?project=' + projectId" class="font-semibold underline">halaman MTO
                            Actual</a>.
                    </p>
                </div>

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

                {{-- Hull belum punya Actual --}}
                <div x-show="projectId && !memuat && !actual" x-cloak
                    class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-800">
                    Hull ini belum punya MTO Actual aktif. Isi MTO Actual dulu sebelum membuat Breakdown.
                </div>

                {{-- Total Breakdown melebihi Actual --}}
                <div x-show="overTotal > 0" x-cloak
                    class="rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-700">
                    <p class="font-semibold" x-text="overTotal + ' material total Breakdown-nya melebihi MTO Actual:'">
                    </p>
                    <template x-for="o in overList" :key="o.code">
                        <p x-text="o.code + ': Breakdown ' + o.total + ' > Actual ' + o.actual"></p>
                    </template>
                    <p x-show="overTotal > overList.length" class="mt-1 text-xs"
                        x-text="'dan ' + (overTotal - overList.length) + ' material lainnya (baris ditandai merah)'">
                    </p>
                </div>

                {{-- Salin item dari --}}
                <div>
                    <label for="copy"
                        class="mb-1 block text-xs font-semibold uppercase tracking-wider text-slate-500">Salin
                        item dari</label>
                    <select id="copy" x-model="copyId" @change="muatSalinan()" :disabled="!projectId || memuat"
                        class="{{ $mctl }} md:max-w-xs disabled:bg-slate-100 disabled:text-slate-400">
                        <option value="">Kosong (tanpa salinan)</option>
                        <template x-for="r in revList" :key="r.id">
                            <option :value="r.id" x-text="'Rev ' + r.revisi + ' (' + r.items_count + ' item)'">
                            </option>
                        </template>
                    </select>
                    <p class="mt-1 text-xs text-slate-400">Mengganti sumber akan mengganti semua baris di bawah.
                    </p>
                </div>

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
                                {{-- Material: pencarian dropdown (isinya hanya material di Actual hull terpilih) --}}
                                <div class="col-span-12 md:col-span-4">
                                    <label
                                        class="mb-0.5 block text-[10px] font-semibold uppercase tracking-wider text-slate-400 md:hidden">Material</label>

                                    <div class="relative min-w-0" @click.outside="row.open = false">
                                        <input type="text" role="combobox" autocomplete="off" data-mat
                                            placeholder="Cari kode / nama material..." aria-label="Material"
                                            :aria-expanded="row.open" :value="row.mat_label"
                                            @input="setMaterial(row, $event.target.value, $event.target)"
                                            @focus="bukaList(row, $event.target)"
                                            @keydown.arrow-down.prevent="geser(row, 1, $event)"
                                            @keydown.arrow-up.prevent="geser(row, -1, $event)"
                                            @keydown.enter="if (row.open) { $event.preventDefault(); enterPilih(row) }"
                                            @keydown.escape="if (row.open) { row.open = false; $event.stopPropagation() }"
                                            @keydown.tab="row.open = false"
                                            :class="isOver(row) ? 'border-red-500 bg-red-50' :
                                                ((row.err && !row.material_id) ? 'border-red-400' :
                                                    (row.mat_label && !row.material_id && !row.open) ? 'border-amber-400' :
                                                    'border-slate-300')"
                                            class="block w-full min-w-0 rounded-lg border bg-white py-2 pl-2.5 pr-8 text-sm text-slate-900 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20">

                                        <i x-show="row.material_id" x-cloak
                                            class="bi bi-check-circle-fill pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 text-emerald-600"></i>
                                        <i x-show="!row.material_id" x-cloak
                                            class="bi bi-search pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400"></i>

                                        {{-- Panel melayang (fixed) supaya tidak kepotong modal --}}
                                        <div x-show="row.open" x-cloak data-dd :style="row.pos"
                                            class="fixed z-[100] flex flex-col overflow-hidden rounded-lg border border-slate-200 bg-white shadow-xl">
                                            <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain py-1">
                                                <template x-for="(m, i) in row.list" :key="m.id">
                                                    <button type="button" :data-i="i"
                                                        @mousedown.prevent="pilihMaterial(row, m)"
                                                        @mousemove="row.hi = i"
                                                        :class="row.hi === i ? 'bg-brand-700/10' : ''"
                                                        class="flex w-full cursor-pointer flex-col gap-0.5 px-3 py-2 text-left sm:flex-row sm:items-center sm:gap-3">
                                                        <span
                                                            class="text-sm font-semibold text-slate-900 sm:w-44 sm:shrink-0 sm:truncate"
                                                            x-text="m.code"></span>
                                                        <span
                                                            class="truncate text-xs text-slate-500 sm:min-w-0 sm:flex-1 sm:text-sm"
                                                            x-text="m.desc"></span>
                                                    </button>
                                                </template>
                                                <p x-show="!row.list.length" x-cloak
                                                    class="px-3 py-3 text-sm text-slate-400">
                                                    Material tidak ditemukan
                                                </p>
                                            </div>
                                            <div
                                                class="hidden shrink-0 items-center justify-between border-t border-slate-100 bg-slate-50 px-3 py-1.5 text-[11px] text-slate-500 sm:flex">
                                                <span><span x-text="row.list.length"></span> hasil<span
                                                        x-show="row.list.length >= 30" x-cloak> (maks. 30, ketik lebih
                                                        spesifik)</span></span>
                                                <span>↑↓ pilih · Enter konfirmasi · Esc tutup</span>
                                            </div>
                                        </div>
                                    </div>

                                    <p x-show="isOver(row)" x-cloak class="mt-1 text-xs font-medium text-red-600"
                                        x-text="'Total ' + totals[row.material_id] + ' / Actual ' + (actual[row.material_id] || 0)">
                                    </p>
                                </div>

                                {{-- Panel (option di-render server sekali, bukan x-for per baris) --}}
                                <div class="col-span-12 md:col-span-3">
                                    <label
                                        class="mb-0.5 block text-[10px] font-semibold uppercase tracking-wider text-slate-400 md:hidden">Panel</label>
                                    <select x-model="row.panel_id"
                                        :class="row.err && !row.panel_id ? 'border-red-400' : 'border-slate-300'"
                                        class="block w-full rounded-lg border bg-white px-2.5 py-2 text-sm text-slate-900 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20">
                                        <option value="">Pilih panel</option>
                                        @foreach ($panels as $p)
                                            <option value="{{ $p->id }}">{{ $p->nama_panel }}</option>
                                        @endforeach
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
                                        @foreach ($jenisMtos as $j)
                                            <option value="{{ $j->id }}">{{ $j->nama_jenis_mto }}</option>
                                        @endforeach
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
                                        :class="isOver(row) ? 'border-red-500 bg-red-50' : (row.err && !isQtyOk(row.qty_mto) ?
                                            'border-red-400' : 'border-slate-300')"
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
                        <span class="font-semibold text-slate-900" x-text="jumlah"></span> item
                    </p>
                    <div class="flex flex-col-reverse gap-2 sm:flex-row sm:items-center sm:gap-3">
                        <button type="button" @click="openRev = false"
                            class="w-full rounded-lg px-4 py-2.5 text-center text-sm font-medium text-slate-600 hover:bg-slate-100 sm:w-auto">Batal</button>
                        <button type="submit" :disabled="memuat"
                            class="w-full rounded-lg bg-brand-700 px-4 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-brand-600 disabled:opacity-50 sm:w-auto">
                            Simpan Revisi
                        </button>
                    </div>
                </div>
            </form>
        </x-modal>
    </div>

    {{-- Pop up approval (superadmin) --}}
    @include('mto._approval')

    <script>
        function mtoModal({
            openOnLoad,
            old,
            materials,
            panels,
            lokasiId,
            projectId,
            projectOptions,
            urlModal,
            urlItems,
            urlActual,
            blokirMelebihi
        }) {
            let seq = 0;

            // Lookup semua material (untuk label baris yang dipulihkan)
            const byId = {};
            const idByLabel = {};
            const idByCode = {};
            materials.forEach(m => {
                m.label = m.code + ' — ' + m.desc;
                m.hay = (m.code + ' ' + m.desc).toLowerCase();
                byId[m.id] = m;
                idByLabel[m.label] = m.id;
                idByCode[m.code] = m.id;
            });
            const panelById = Object.fromEntries(panels.map(p => [p.id, p]));

            // Qty selalu bilangan bulat; data lama yang desimal dibulatkan saat disalin
            const newRow = (o = {}) => {
                const id = String(o.material_id ?? '');
                return {
                    uid: ++seq,
                    material_id: id,
                    mat_label: id && byId[id] ? byId[id].label : '',
                    panel_id: String(o.panel_id ?? ''),
                    jenis_mto_id: String(o.jenis_mto_id ?? ''),
                    qty_mto: o.qty_mto === undefined || o.qty_mto === null || o.qty_mto === '' ?
                        '' : Math.round(Number(o.qty_mto)),
                    err: false,
                    open: false,
                    list: [],
                    hi: 0,
                    pos: '',
                };
            };

            const awalLokasi = String(lokasiId ?? '');
            const awalProject = String(projectId ?? '');

            return {
                openRev: openOnLoad,
                lokasiId: awalLokasi,
                projectId: awalProject,
                projectOptions,
                urlActual,
                revList: [],
                nextRev: 0,
                copyId: '',
                rows: [],
                formError: '',
                memuat: false,
                tok: 0,
                cacheHull: {},
                cacheItems: {},

                // null = hull belum punya MTO Actual aktif; selain itu {material_id: qty}
                actual: null,
                // Nomor Rev MTO Actual aktif yang diikuti Breakdown
                actualRev: null,
                // Material yang boleh dipilih (yang ada di Actual hull terpilih)
                pool: [],
                totals: {},
                overList: [],
                overTotal: 0,
                jumlah: 0,

                get hullOptions() {
                    return this.lokasiId ?
                        this.projectOptions.filter(p => p.lokasi_id === this.lokasiId) :
                        this.projectOptions;
                },

                isQtyOk(q) {
                    return q !== '' && q !== null && Number.isInteger(q) && q >= 0;
                },

                isBlank(r) {
                    return !r.material_id && !r.mat_label && !r.panel_id && !r.jenis_mto_id &&
                        (r.qty_mto === '' || r.qty_mto === null);
                },

                isComplete(r) {
                    return r.material_id && r.panel_id && r.jenis_mto_id && this.isQtyOk(r.qty_mto);
                },

                filledRows() {
                    return this.rows.filter(r => !this.isBlank(r));
                },

                // Dihitung SEKALI per perubahan (O(n)); isOver(row) per baris tinggal O(1)
                hitung() {
                    const t = {};
                    let isi = 0;

                    for (const r of this.rows) {
                        if (!this.isBlank(r)) isi++;
                        if (r.material_id && this.isQtyOk(r.qty_mto)) {
                            t[r.material_id] = (t[r.material_id] || 0) + r.qty_mto;
                        }
                    }

                    const over = [];
                    let total = 0;

                    if (this.actual) {
                        for (const id in t) {
                            const a = this.actual[id] || 0;
                            if (t[id] > a) {
                                total++;
                                if (over.length < 10) {
                                    over.push({
                                        code: byId[id] ? byId[id].code : id,
                                        total: t[id],
                                        actual: a
                                    });
                                }
                            }
                        }
                    }

                    this.totals = t;
                    this.jumlah = isi;
                    this.overList = over;
                    this.overTotal = total;
                },

                isOver(r) {
                    if (!this.actual || !r.material_id) return false;
                    return (this.totals[r.material_id] || 0) > (this.actual[r.material_id] || 0);
                },

                init() {
                    this.$watch('rows', () => this.hitung());

                    // Validasi server gagal: pulihkan baris yang tadi diketik, data hull dimuat tanpa menimpa baris
                    if (old) {
                        this.rows = old.map(newRow);
                        this.muatHull(false);
                    } else {
                        this.rows = [newRow()];
                    }
                },

                async ambil(url) {
                    const res = await fetch(url, {
                        headers: {
                            Accept: 'application/json'
                        }
                    });
                    if (!res.ok) throw new Error('HTTP ' + res.status);
                    return res.json();
                },

                setRows(list) {
                    this.rows = list.length ? list : [newRow()];
                },

                async muatHull(muatBaris = true) {
                    this.formError = '';

                    if (!this.projectId) {
                        this.tok++;
                        this.revList = [];
                        this.nextRev = 0;
                        this.copyId = '';
                        this.actual = null;
                        this.actualRev = null;
                        this.pool = [];
                        this.memuat = false;
                        if (muatBaris) this.setRows([]);
                        this.hitung();
                        return;
                    }

                    const tok = ++this.tok;
                    this.memuat = true;

                    try {
                        let d = this.cacheHull[this.projectId];
                        if (!d) {
                            d = await this.ambil(`${urlModal}/${this.projectId}/breakdown`);
                            this.cacheHull[this.projectId] = d;
                        }
                        if (tok !== this.tok) return;

                        this.revList = d.revisions;
                        this.nextRev = d.next_rev;
                        this.actual = d.actual ?? null;
                        this.actualRev = d.actual_rev ?? null;
                        // Pilihan material = yang ada di Actual hull ini
                        this.pool = this.actual ?
                            materials.filter(m => this.actual[m.id] !== undefined) : [];
                        this.copyId = this.revList.length ? this.revList[0].id : '';
                        this.memuat = false;
                        this.hitung();

                        if (muatBaris) await this.muatSalinan();
                    } catch (e) {
                        if (tok === this.tok) {
                            this.memuat = false;
                            this.formError = 'Gagal memuat data hull. Coba lagi.';
                        }
                    }
                },

                async muatSalinan() {
                    this.formError = '';

                    if (!this.copyId) {
                        this.setRows([]);
                        return;
                    }

                    const tok = ++this.tok;
                    this.memuat = true;

                    try {
                        let list = this.cacheItems[this.copyId];
                        if (!list) {
                            list = await this.ambil(`${urlItems}/${this.copyId}/items`);
                            this.cacheItems[this.copyId] = list;
                        }
                        if (tok !== this.tok) return;

                        this.setRows(list.map(newRow));
                    } catch (e) {
                        if (tok === this.tok) this.formError = 'Gagal memuat item revisi. Coba lagi.';
                    } finally {
                        if (tok === this.tok) this.memuat = false;
                    }
                },

                async openCreate() {
                    this.lokasiId = awalLokasi;
                    this.projectId = awalProject;
                    // Data Actual bisa berubah sejak modal terakhir dibuka, jadi cache hull dibuang
                    this.cacheHull = {};
                    this.openRev = true;
                    await this.muatHull(true);
                },

                pilihLokasi() {
                    // Hull yang sudah dipilih tetap dipakai kalau masih ada di lokasi ini
                    if (!this.hullOptions.some(p => p.id === this.projectId)) {
                        this.projectId = '';
                        this.muatHull(true);
                    }
                },

                pilihHull() {
                    this.muatHull(true);
                },

                // ---------- Dropdown material ----------
                // Cari di material Actual hull: semua kata harus cocok (kode atau deskripsi), maksimal 30 hasil
                cari(q) {
                    const kata = q.toLowerCase().split(/\s+/).filter(Boolean);
                    const hasil = [];
                    for (const m of this.pool) {
                        if (kata.every(k => m.hay.includes(k))) {
                            hasil.push(m);
                            if (hasil.length >= 30) break;
                        }
                    }
                    return hasil;
                },

                // Hitung posisi panel (fixed): lebih lebar di desktop, otomatis ke atas kalau ruang bawah sempit
                posisi(row, el) {
                    if (!el) return;
                    const r = el.getBoundingClientRect();
                    const vw = window.innerWidth;
                    const vh = window.innerHeight;
                    const lebar = Math.min(Math.max(r.width, vw >= 640 ? 560 : r.width), vw - 16);
                    const kiri = Math.max(8, Math.min(r.left, vw - lebar - 8));
                    const bawah = vh - r.bottom - 12;
                    const atas = r.top - 12;
                    const keAtas = bawah < 220 && atas > bawah;
                    const tinggi = Math.max(140, Math.min(340, keAtas ? atas : bawah));

                    row.pos = `left:${kiri}px;width:${lebar}px;max-height:${tinggi}px;` +
                        (keAtas ? `bottom:${vh - r.top + 4}px;` : `top:${r.bottom + 4}px;`);
                },

                // Buka daftar saat input difokus (kalau sudah terpilih, tampilkan daftar lengkap)
                bukaList(row, el) {
                    this.rows.forEach(r => {
                        if (r !== row) r.open = false;
                    });
                    row.list = this.cari(row.material_id ? '' : row.mat_label);
                    row.hi = 0;
                    this.posisi(row, el);
                    row.open = true;
                },

                setMaterial(row, teks, el) {
                    row.mat_label = teks;
                    const id = idByLabel[teks] ?? idByCode[teks.trim()] ?? '';
                    // Hanya material yang ada di Actual hull ini yang dianggap valid
                    row.material_id = (id && this.actual && this.actual[id] !== undefined) ? id : '';
                    row.list = this.cari(teks);
                    row.hi = 0;
                    this.posisi(row, el);
                    row.open = true;
                },

                pilihMaterial(row, m) {
                    row.material_id = m.id;
                    row.mat_label = m.label;
                    row.err = false;
                    row.open = false;
                },

                geser(row, arah, e) {
                    if (!row.open) {
                        this.bukaList(row, e.target);
                        return;
                    }
                    if (!row.list.length) return;
                    row.hi = (row.hi + arah + row.list.length) % row.list.length;
                    this.$nextTick(() => {
                        const el = e.target.parentElement.querySelector(`[data-i="${row.hi}"]`);
                        if (el) el.scrollIntoView({
                            block: 'nearest'
                        });
                    });
                },

                enterPilih(row) {
                    const m = row.list[row.hi];
                    if (m) this.pilihMaterial(row, m);
                },

                // Tutup semua daftar saat halaman/modal di-scroll (scroll di dalam daftar diabaikan)
                tutupSemua(e) {
                    const t = e && e.target;
                    if (t && t.nodeType === 1 && t.closest('[data-dd]')) return;
                    this.rows.forEach(r => {
                        if (r.open) r.open = false;
                    });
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
                        const el = document.querySelector(`[data-row="${row.uid}"] input[data-mat]`);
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

                    if (!this.projectId) {
                        e.preventDefault();
                        this.formError = 'Pilih hull terlebih dahulu.';
                        return;
                    }

                    if (!this.actual) {
                        e.preventDefault();
                        this.formError = 'Hull ini belum punya MTO Actual. Isi MTO Actual dulu.';
                        return;
                    }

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
                            'Ada baris yang belum lengkap atau qty bukan bilangan bulat (material dipilih dari daftar, panel, jenis, dan qty wajib diisi).';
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

                    if (blokirMelebihi && this.overTotal > 0) {
                        e.preventDefault();
                        this.formError = 'Total Breakdown melebihi MTO Actual. Perbaiki baris yang merah.';
                        return;
                    }

                    // Payload dibuat sekali saat submit, bukan di tiap ketikan
                    this.$refs.itemsJson.value = JSON.stringify(filled.map(r => ({
                        jenis_mto_id: r.jenis_mto_id,
                        material_id: r.material_id,
                        panel_id: r.panel_id,
                        qty_mto: r.qty_mto,
                    })));
                },
            };
        }
    </script>
@endsection
