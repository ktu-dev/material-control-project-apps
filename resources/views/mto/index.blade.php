@extends('layouts.app')

@section('title', 'MTO Breakdown')

@section('content')
    @php
        // Tampilkan qty tanpa nol di belakang koma: 34,000 -> 34 ; 0,500 -> 0,5
        $fmt = fn($n) => rtrim(rtrim(number_format((float) $n, 3, ',', '.'), '0'), ',');

        // $items berupa paginator kalau ada revisi, collection kosong kalau tidak
        $itemRows = method_exists($items, 'getCollection') ? $items->getCollection() : $items;
        // Satu kelompok saja; jenis MTO ditampilkan sebagai kolom di tiap item
        $grouped = $itemRows->isEmpty() ? collect() : collect(['Item Breakdown' => $itemRows]);

        // Data untuk modal revisi baru
        $materialList = $materialOptions
            ->map(fn($m) => ['id' => (string) $m->id, 'code' => $m->item_code, 'desc' => $m->deskripsi])
            ->values();
        $panelList = $panels->map(fn($p) => ['id' => (string) $p->id, 'nama' => $p->nama_panel])->values();
        $jenisList = $jenisMtos->map(fn($j) => ['id' => (string) $j->id, 'nama' => $j->nama_jenis_mto])->values();
        $oldItems = old('items_json') ? (json_decode(old('items_json'), true) ?: null) : null;

        // Belum ada revisi = "Buat Revisi", sudah ada = "Revisi Baru"
        $adaRevisi = $revisions->isNotEmpty();
        $labelBuat = $adaRevisi ? 'Tambah Revisi' : 'Buat MTO';

        $ctl =
            'h-9 w-full min-w-0 rounded-md border border-slate-300 bg-white px-2 text-xs text-slate-900 focus:border-slate-900 focus:outline-none focus:ring-2 focus:ring-slate-900/10 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-400';
        $cell = 'min-w-[7.5rem] flex-1';

        // Select di dalam modal
        $mctl =
            'block w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-sm text-slate-900 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-400';
        $lbl = 'mb-1 block text-xs font-semibold uppercase tracking-wider text-slate-500';

        $qs = fn(array $extra = []) => http_build_query(
            array_filter(
                [
                    'lokasi' => $lokasiId,
                    'project' => $project?->id,
                    'revision' => $revision?->id,
                    'jenis' => $jenisId,
                ] + $extra,
            ),
        );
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
        jenisList: @js($jenisList),
        lokasiId: @js($lokasiId),
        projectId: @js(old('project_id', $project?->id)),
        jenisId: @js($jenisId),
        projectOptions: @js($projectOptions),
        urlModal: @js(url('/mto/modal')),
        urlItems: @js(url('/mto/revisions')),
        urlActual: @js(url('/mto/actual')),
        blokirMelebihi: @js($blokirMelebihi),
    })" @keydown.escape.window="openRev = false" @scroll.window.capture="tutupSemua($event)"
        @resize.window="tutupSemua()">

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
                    <i class="bi bi-plus-lg"></i> {{ $labelBuat }}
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

        {{-- Filter berurutan: Lokasi -> Hull -> Jenis MTO -> Reset --}}
        <form method="GET" action="{{ url('/mto/breakdown') }}" class="mto-filter mb-4">
            <div class="{{ $cell }}">
                <select name="lokasi" aria-label="Lokasi"
                    onchange="this.form.project.value=''; this.form.jenis.value=''; this.form.submit()"
                    class="{{ $ctl }}">
                    <option value="">Pilih lokasi</option>
                    @foreach ($lokasis as $l)
                        <option value="{{ $l->id }}" @selected($l->id === $lokasiId)>{{ $l->nama_lokasi }}</option>
                    @endforeach
                </select>
            </div>

            <div class="{{ $cell }}">
                <select name="project" aria-label="Hull" @disabled(!$lokasiId)
                    onchange="this.form.jenis.value=''; this.form.submit()" class="{{ $ctl }}">
                    <option value="">
                        {{ $lokasiId ? ($projects->isEmpty() ? 'Tidak ada hull' : 'Pilih hull') : 'Pilih lokasi dulu' }}
                    </option>
                    @if ($lokasiId)
                        @foreach ($projects as $p)
                            <option value="{{ $p->id }}" @selected($project && $p->id === $project->id)>
                                Hull {{ $p->hull_no }} ({{ $p->ukuran_kapal }} Ft)</option>
                        @endforeach
                    @endif
                </select>
            </div>

            <div class="{{ $cell }}">
                <select name="jenis" aria-label="Jenis MTO" @disabled(!$project) onchange="this.form.submit()"
                    class="{{ $ctl }}">
                    <option value="">{{ $project ? 'Semua jenis MTO' : 'Pilih hull dulu' }}</option>
                    @foreach ($jenisMtos as $j)
                        <option value="{{ $j->id }}" @selected($j->id === $jenisId)>{{ $j->nama_jenis_mto }}
                        </option>
                    @endforeach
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
            <div class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500">
                @if (!$lokasiId)
                    Pilih lokasi dan hull untuk melihat MTO Breakdown.
                @elseif ($projects->isEmpty())
                    Belum ada hull di lokasi ini.
                    <a href="{{ url('/projects') }}"
                        class="mt-2 block text-sm font-medium text-brand-700 hover:underline">Buat project dulu</a>
                @else
                    Pilih hull untuk melihat MTO Breakdown.
                @endif
            </div>
        @else
            @if ($revisions->isEmpty())
                <div class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center">
                    <p class="text-sm text-slate-500">Project ini belum punya revisi MTO Breakdown.</p>
                    <button type="button" @click="openCreate()"
                        class="mt-2 text-sm font-medium text-brand-700 hover:underline">Buat MTO Breakdown</button>
                </div>
            @else
                {{-- Daftar revisi --}}
                <div class="mb-4 flex gap-2 overflow-x-auto pb-1">
                    @foreach ($revisions as $rev)
                        @php $selected = $revision && $rev->id === $revision->id; @endphp
                        <a href="{{ url('/mto/breakdown') . '?' . $qs(['revision' => $rev->id]) }}"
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

                                {{-- Tanda: Breakdown mengikuti MTO Plan yang aktif --}}
                                @if (!is_null($actualAktifRev))
                                    <p
                                        class="mt-2 inline-flex items-center gap-1.5 rounded-full bg-sky-50 px-2.5 py-1 text-xs font-semibold text-sky-700">
                                        <i class="bi bi-link-45deg"></i>
                                        Mengikuti MTO Plan Rev {{ $actualAktifRev }} (aktif)
                                    </p>
                                @else
                                    <p
                                        class="mt-2 inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-700">
                                        <i class="bi bi-exclamation-triangle"></i>
                                        Belum ada MTO Plan aktif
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

                    {{-- Peringatan permanen: tetap ada sampai ada revisi yang totalnya sesuai Qty Plan (per jenis + material) --}}
                    @if ($selisihTotal > 0)
                        <div class="mb-4 rounded-xl border border-red-300 bg-red-50 p-3 text-sm text-red-700">
                            <ul class="space-y-0.5">
                                @foreach ($selisihMto as $s)
                                    <li>
                                        <i class="bi bi-exclamation-triangle"></i>
                                        <span class="font-semibold">{{ $s['desc'] }}</span>
                                        ({{ $s['jenis'] }})
                                        tidak sesuai dengan Qty Plan, silakan revisi
                                    </li>
                                @endforeach
                            </ul>
                            @if ($selisihTotal > count($selisihMto))
                                <p class="mt-1 text-xs">dan {{ $selisihTotal - count($selisihMto) }} lainnya</p>
                            @endif
                        </div>
                    @endif

                    {{-- Cari --}}
                    <form method="GET" action="{{ url('/mto/breakdown') }}" class="mb-4 w-full sm:max-w-sm">
                        @foreach (array_filter(['lokasi' => $lokasiId, 'project' => $project->id, 'revision' => $revision->id, 'jenis' => $jenisId]) as $name => $value)
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                        @endforeach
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
                            <a href="{{ url('/mto/breakdown') . '?' . $qs() }}"
                                class="text-brand-700 hover:underline">Reset</a>
                        </p>
                    @endif

                    {{-- Item (per halaman) --}}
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
                                                Jenis: {{ $item->jenisMto?->nama_jenis_mto ?? 'Tanpa jenis' }}
                                                &middot; Panel: {{ $item->panel?->nama_panel ?? 'Tanpa panel' }}</p>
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
                                            <th class="px-4 py-2.5">Jenis MTO</th>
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
                                                <td class="whitespace-nowrap px-4 py-2.5 text-slate-600">
                                                    {{ $item->jenisMto?->nama_jenis_mto ?? 'Tanpa jenis' }}</td>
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

        {{-- ================= Modal revisi ================= --}}
        <x-modal show="openRev" size="5xl">
            <x-slot:title>{{ $adaRevisi ? 'Revisi Breakdown Baru' : 'Buat Revisi Breakdown' }}</x-slot:title>

            <form method="POST" action="{{ url('/mto/revisions') }}" @submit="beforeSubmit($event)" class="space-y-4">
                @csrf
                <input type="hidden" name="project_id" :value="projectId">
                <input type="hidden" name="items_json" x-ref="itemsJson">

                {{-- Lokasi -> Hull (berurutan) --}}
                <div class="grid gap-2 sm:grid-cols-2 md:max-w-xl">
                    <div>
                        <label class="{{ $lbl }}">Lokasi</label>
                        <select x-model="lokasiId" @change="pilihLokasi()" aria-label="Lokasi"
                            class="{{ $mctl }}">
                            <option value="">Pilih lokasi</option>
                            @foreach ($lokasis as $l)
                                <option value="{{ $l->id }}">{{ $l->nama_lokasi }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="{{ $lbl }}">Hull</label>
                        <select x-model="projectId" @change="pilihHull()" :disabled="!lokasiId" aria-label="Hull"
                            class="{{ $mctl }}">
                            <option value="" x-text="lokasiId ? 'Pilih hull' : 'Pilih lokasi dulu'"></option>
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

                {{-- Tanda: Breakdown mengikuti MTO Plan yang aktif --}}
                <div x-show="projectId && !memuat && actual" x-cloak
                    class="rounded-lg border border-sky-200 bg-sky-50 p-3 text-sm text-sky-800">
                    <p class="font-semibold">
                        <i class="bi bi-link-45deg"></i>
                        Mengikuti MTO Plan Rev <span x-text="actualRev"></span> (aktif)
                    </p>
                    <p class="mt-0.5 text-xs text-sky-700">
                        Pilihan material, jenis MTO, dan batas qty (per jenis + material) mengikuti Plan ini. Mau
                        mengikuti Rev lain? Aktifkan dulu revisinya di
                        <a
                            :href="urlActual +
                                '?project=' + projectId" class="font-semibold underline">halaman MTO
                            Plan</a>.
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

                <p x-show="!projectId" x-cloak class="text-sm text-slate-500">
                    Pilih lokasi dan hull untuk mulai mengisi item. Di tiap baris pilih material (sesuai yang ada di
                    Plan), jenis MTO, dan panel.
                </p>

                {{-- Hull belum punya Actual --}}
                <div x-show="projectId && !memuat && !actual" x-cloak
                    class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-800">
                    Hull ini belum punya MTO Plan aktif. Isi MTO Plan dulu sebelum membuat Breakdown.
                </div>

                {{-- Actual aktif ada, tapi belum ada item --}}
                <div x-show="projectId && !memuat && actual && !adaMaterial" x-cloak
                    class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-800">
                    MTO Plan aktif hull ini belum punya item. Lengkapi MTO Plan dulu.
                </div>

                {{-- Belum ada panel untuk jenis kapal hull ini --}}
                <div x-show="projectId && !memuat && actual && adaMaterial && !adaPanel" x-cloak
                    class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-800">
                    Belum ada panel untuk jenis kapal hull ini. Atur jenis kapalnya di master Panel dulu.
                </div>

                {{-- Total Breakdown melebihi Actual (per jenis + material) --}}
                <div x-show="overTotal > 0" x-cloak
                    class="rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-700">
                    <p class="font-semibold" x-text="overTotal + ' baris(
                                    jenis + material) melebihi Qty Plan: '">
                    </p>
                    <template x-for="o in overList" :key="o.key">
                        <p
                            x-text="o.code + ' (' + o.jenis + ') melebihi Qty Plan: plan ' + o.actual + ', breakdown ' + o.total">
                        </p>
                    </template>
                    <p x-show="overTotal > overList.length" class="mt-1 text-xs"
                        x-text="'dan ' + (overTotal - overList.length) + ' lainnya (baris ditandai merah)'">
                    </p>
                </div>

                <div x-show="projectId && actual && adaMaterial" x-cloak class="space-y-4">
                    {{-- Salin semua item dari revisi --}}
                    <div x-show="revList.length" x-cloak>
                        <label for="copy" class="{{ $lbl }}">Salin item dari</label>
                        <select id="copy" x-model="copyId" @change="muatSalinan()" :disabled="memuat"
                            class="{{ $mctl }} md:max-w-xs">
                            <option value="">Kosong (tanpa salinan)</option>
                            <template x-for="r in revList" :key="r.id">
                                <option :value="r.id"
                                    x-text="'Rev ' + r.revisi + (r.aktif ? ' (aktif)' : '') + ' · ' + r.items_count + ' item'">
                                </option>
                            </template>
                        </select>
                        <p class="mt-1 text-xs text-slate-400">Mengganti sumber akan mengganti semua baris di bawah.
                            Item yang materialnya sudah tidak ada di MTO Plan aktif tidak ikut disalin. Jenis MTO
                            diisi otomatis kalau materialnya hanya ada di satu jenis; kalau ada di beberapa jenis,
                            pilih sendiri. Material, jenis, dan panel yang sama dijumlahkan.</p>
                    </div>

                    {{-- Baris item (tanpa scrollbar sendiri; modal yang scroll) --}}
                    <div class="rounded-xl border border-slate-200 bg-white">
                        {{-- Header kolom: hanya tablet/desktop --}}
                        <div
                            class="hidden grid-cols-12 gap-2 rounded-t-xl border-b border-slate-200 bg-slate-50 px-3 py-2 text-[11px] font-semibold uppercase tracking-wider text-slate-500 md:grid">
                            <div class="col-span-3">Material</div>
                            <div class="col-span-2">Jenis MTO</div>
                            <div class="col-span-2">Panel</div>
                            <div class="col-span-2 text-right">Qty Plan</div>
                            <div class="col-span-2 text-right">Qty</div>
                            <div class="col-span-1"></div>
                        </div>

                        <div class="divide-y divide-slate-100">
                            <template x-for="(row, idx) in rows" :key="row.uid">
                                <div class="grid grid-cols-12 items-end gap-x-2 gap-y-2 px-3 py-3 md:items-center"
                                    :data-row="row.uid">
                                    {{-- Material: semua material yang ada di MTO Plan aktif hull ini --}}
                                    <div class="col-span-12 md:col-span-3">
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
                                                        (row.mat_label && !row.material_id && !row.open) ?
                                                        'border-amber-400' :
                                                        'border-slate-300')"
                                                class="block w-full min-w-0 rounded-lg border bg-white py-2 pl-2.5 pr-8 text-sm text-slate-900 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-400">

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
                                                            x-show="row.list.length >= 30" x-cloak> (maks. 30, ketik
                                                            lebih
                                                            spesifik)</span></span>
                                                    <span>↑↓ pilih · Enter konfirmasi · Esc tutup</span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    {{-- Jenis MTO: hanya jenis yang memuat material ini di MTO Plan aktif --}}
                                    <div class="col-span-6 md:col-span-2">
                                        <label
                                            class="mb-0.5 block text-[10px] font-semibold uppercase tracking-wider text-slate-400 md:hidden">Jenis
                                            MTO</label>
                                        <select x-model="row.jenis_mto_id" @change="cekPanel(row)"
                                            :disabled="!row.material_id" aria-label="Jenis MTO"
                                            :class="row.err && !row.jenis_mto_id ? 'border-red-400' : 'border-slate-300'"
                                            class="block w-full rounded-lg border bg-white px-2.5 py-2 text-sm text-slate-900 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-400">
                                            <option value=""
                                                x-text="row.material_id ? 'Pilih jenis' : 'Pilih material dulu'">
                                            </option>
                                            <template x-for="j in jenisOptions(row)" :key="j.id">
                                                <option :value="j.id" x-text="j.nama"
                                                    :selected="row.jenis_mto_id === j.id"></option>
                                            </template>
                                        </select>
                                    </div>

                                    {{-- Panel (option di-render server sekali, bukan x-for per baris);
                                         hanya panel untuk jenis kapal hull ini yang tampil --}}
                                    <div class="col-span-6 md:col-span-2">
                                        <label
                                            class="mb-0.5 block text-[10px] font-semibold uppercase tracking-wider text-slate-400 md:hidden">Panel</label>
                                        <select x-model="row.panel_id"
                                            :class="row.err && !row.panel_id ? 'border-red-400' : 'border-slate-300'"
                                            class="block w-full rounded-lg border bg-white px-2.5 py-2 text-sm text-slate-900 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20">
                                            <option value="">Pilih panel</option>
                                            @foreach ($panels as $p)
                                                <option value="{{ $p->id }}"
                                                    :hidden="!panelOk['{{ $p->id }}']"
                                                    :disabled="!panelOk['{{ $p->id }}'] || panelDipakai(row, '{{ $p->id }}')">
                                                    {{ $p->nama_panel }}</option>
                                            @endforeach
                                        </select>
                                    </div>

                                    {{-- Qty plan: sisa Actual jenis + material ini (semua panel) --}}
                                    <div class="col-span-5 md:col-span-2">
                                        <label
                                            class="mb-0.5 block text-[10px] font-semibold uppercase tracking-wider text-slate-400 md:hidden">Qty
                                            Plan</label>
                                        <div class="flex h-[38px] items-center justify-end rounded-lg border px-2.5 text-sm font-semibold"
                                            :class="isOver(row) ? 'border-red-300 bg-red-50 text-red-600' :
                                                'border-slate-200 bg-slate-50 text-slate-600'"
                                            :title="(row.material_id && row.jenis_mto_id) ? 'Actual ' + actualRow(row): ''"
                                            x-text="(row.material_id && row.jenis_mto_id) ? sisaRow(row) : '-'"></div>
                                    </div>

                                    {{-- Qty (bilangan bulat) --}}
                                    <div class="col-span-6 md:col-span-2">
                                        <label
                                            class="mb-0.5 block text-[10px] font-semibold uppercase tracking-wider text-slate-400 md:hidden">Qty</label>
                                        <input type="number" step="1" min="0" inputmode="numeric"
                                            pattern="[0-9]*" x-model.number="row.qty_mto" placeholder="0"
                                            @keydown="if (['.', ',', 'e', 'E', '-', '+'].includes($event.key)) $event.preventDefault()"
                                            @keydown.enter.prevent="addRow()"
                                            :class="isOver(row) ? 'border-red-500 bg-red-50' : (row.err && !isQtyOk(row
                                                    .qty_mto) ?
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
                </div>

                <p x-show="formError" x-text="formError" x-cloak class="text-sm text-red-600"></p>

                <div class="flex flex-col-reverse gap-2 sm:flex-row sm:items-center sm:justify-between sm:gap-3">
                    <p class="text-sm text-slate-500">
                        <span class="font-semibold text-slate-900" x-text="jumlah"></span> item
                    </p>
                    <div class="flex flex-col-reverse gap-2 sm:flex-row sm:items-center sm:gap-3">
                        <button type="button" @click="openRev = false"
                            class="w-full rounded-lg px-4 py-2.5 text-center text-sm font-medium text-slate-600 hover:bg-slate-100 sm:w-auto">Batal</button>
                        <button type="submit" :disabled="memuat || menyimpan || !actual"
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
            jenisList,
            lokasiId,
            projectId,
            jenisId,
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
            const jenisById = Object.fromEntries(jenisList.map(j => [j.id, j]));

            // Qty selalu bilangan bulat; data lama yang desimal dibulatkan saat disalin
            // Batas qty dihitung per jenis + material (semua panel dijumlahkan)
            const newRow = (o = {}) => {
                const id = String(o.material_id ?? '');
                return {
                    uid: ++seq,
                    material_id: id,
                    mat_label: id && byId[id] ? byId[id].label : '',
                    jenis_mto_id: String(o.jenis_mto_id ?? ''),
                    panel_id: String(o.panel_id ?? ''),
                    qty_mto: o.qty_mto === undefined || o.qty_mto === null || o.qty_mto === '' ?
                        '' : Math.round(Number(o.qty_mto)),
                    err: false,
                    open: false,
                    list: [],
                    hi: 0,
                    pos: '',
                };
            };

            const awalProject = String(projectId ?? '');
            // Lokasi awal: filter halaman, atau lokasi milik hull yang sedang dilihat
            const awalLokasi = String(lokasiId ?? '') ||
                (projectOptions.find(p => p.id === awalProject)?.lokasi_id ?? '');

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
                menyimpan: false,
                tok: 0,
                cacheHull: {},
                cacheItems: {},

                // null = hull belum punya MTO Plan aktif; selain itu {jenis_id: {material_id: qty}}
                actual: null,
                // {"jenis_id-material_id": qty Plan}
                actualJM: {},
                // {material_id: [jenis_id, ...]} jenis yang memuat material itu di Plan
                matJenis: {},
                // Nomor Rev MTO Plan aktif yang diikuti Breakdown
                actualRev: null,
                // {panel_id: true} panel untuk jenis kapal hull yang dipilih
                panelOk: {},
                poolCache: {},
                totals: {},
                overList: [],
                overTotal: 0,
                jumlah: 0,

                // Hull hanya muncul setelah lokasi dipilih
                get hullOptions() {
                    if (!this.lokasiId) return [];
                    return this.projectOptions.filter(p => p.lokasi_id === this.lokasiId);
                },

                // Ada minimal satu material di MTO Plan aktif
                get adaMaterial() {
                    return Object.keys(this.matJenis).length > 0;
                },

                // Ada minimal satu panel untuk jenis kapal hull ini
                get adaPanel() {
                    return Object.keys(this.panelOk).length > 0;
                },

                // Kunci batas qty: jenis + material
                kunci(r) {
                    return r.jenis_mto_id + '-' + r.material_id;
                },

                // Jenis yang boleh dipilih untuk material di baris ini
                jenisOptions(row) {
                    const ids = this.matJenis[row.material_id] || [];
                    return jenisList.filter(j => ids.includes(j.id));
                },

                // Jenis otomatis terisi kalau material hanya ada di satu jenis; tidak valid -> dikosongkan
                autoJenis(row) {
                    const ids = this.matJenis[row.material_id] || [];
                    if (!ids.includes(row.jenis_mto_id)) {
                        row.jenis_mto_id = ids.length === 1 ? ids[0] : '';
                    }
                },

                // Panel sudah dipakai kombinasi material + jenis yang sama di baris lain
                panelDipakai(row, pid) {
                    return !!row.material_id && !!row.jenis_mto_id && this.rows.some(r => r !== row &&
                        r.material_id === row.material_id && r.jenis_mto_id === row.jenis_mto_id &&
                        r.panel_id === pid);
                },

                // Setelah material/jenis diganti: kosongkan panel kalau kombinasinya sudah dipakai
                cekPanel(row) {
                    if (row.panel_id && this.panelDipakai(row, row.panel_id)) row.panel_id = '';
                },

                isQtyOk(q) {
                    return q !== '' && q !== null && Number.isInteger(q) && q >= 0;
                },

                // Panel terisi otomatis dari baris sebelumnya, jadi tidak dihitung untuk menilai baris kosong
                isBlank(r) {
                    return !r.material_id && !r.mat_label && (r.qty_mto === '' || r.qty_mto === null);
                },

                isComplete(r) {
                    return r.material_id && r.jenis_mto_id && r.panel_id && this.isQtyOk(r.qty_mto);
                },

                filledRows() {
                    return this.rows.filter(r => !this.isBlank(r));
                },

                // Qty Plan per jenis + material, dan daftar jenis per material
                hitungActual() {
                    const jm = {};
                    const mj = {};
                    if (this.actual) {
                        for (const j in this.actual) {
                            for (const m in this.actual[j]) {
                                jm[j + '-' + m] = Number(this.actual[j][m]);
                                (mj[m] ??= []).push(j);
                            }
                        }
                    }
                    this.actualJM = jm;
                    this.matJenis = mj;
                },

                // Semua material yang ada di MTO Plan aktif (jenis apa pun)
                poolAll() {
                    if (!this.actual) return [];
                    return this.poolCache.all ??= materials.filter(m => this.matJenis[m.id] !== undefined);
                },

                // Dihitung SEKALI per perubahan (O(n)); isOver(row) per baris tinggal O(1)
                // Kunci total: jenis_id-material_id
                hitung() {
                    const t = {};
                    let isi = 0;

                    for (const r of this.rows) {
                        if (!this.isBlank(r)) isi++;
                        if (r.material_id && r.jenis_mto_id && this.isQtyOk(r.qty_mto)) {
                            const k = this.kunci(r);
                            t[k] = (t[k] || 0) + r.qty_mto;
                        }
                    }

                    const over = [];
                    let total = 0;

                    if (this.actual) {
                        for (const k in t) {
                            const a = this.actualJM[k] || 0;
                            if (t[k] > a) {
                                total++;
                                if (over.length < 10) {
                                    const [jid, mid] = k.split('-');
                                    over.push({
                                        key: k,
                                        code: byId[mid] ? byId[mid].code : mid,
                                        jenis: jenisById[jid] ? jenisById[jid].nama : '-',
                                        total: t[k],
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

                totalRow(r) {
                    return this.totals[this.kunci(r)] || 0;
                },

                actualRow(r) {
                    return this.actualJM[this.kunci(r)] || 0;
                },

                // Qty plan = sisa Actual jenis + material ini setelah dikurangi total semua baris (semua panel)
                sisaRow(r) {
                    return this.actualRow(r) - this.totalRow(r);
                },

                isOver(r) {
                    if (!this.actual || !r.material_id || !r.jenis_mto_id) return false;
                    return this.totalRow(r) > this.actualRow(r);
                },

                init() {
                    this.$watch('rows', () => this.hitung());

                    if (old) {
                        // Validasi server gagal: pulihkan baris yang tadi diketik, data hull dimuat tanpa menimpa baris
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

                resetHull() {
                    this.tok++;
                    this.memuat = false;
                    this.revList = [];
                    this.nextRev = 0;
                    this.copyId = '';
                    this.actual = null;
                    this.actualJM = {};
                    this.matJenis = {};
                    this.actualRev = null;
                    this.panelOk = {};
                    this.poolCache = {};
                    this.hitung();
                },

                // Material/jenis yang tidak ada di Actual aktif, dan panel yang tidak sesuai jenis kapal, dikosongkan supaya tidak lolos tanpa sadar
                rapikanBaris() {
                    this.rows.forEach(r => {
                        if (r.material_id && this.matJenis[r.material_id] === undefined) r.material_id = '';
                        if (r.material_id) this.autoJenis(r);
                        else r.jenis_mto_id = '';
                        if (r.panel_id && !this.panelOk[r.panel_id]) r.panel_id = '';
                    });
                },

                async muatHull(muatBaris = true) {
                    this.formError = '';

                    if (!this.projectId) {
                        this.resetHull();
                        if (muatBaris) this.setRows([]);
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
                        this.panelOk = Object.fromEntries((d.panel_ids ?? []).map(id => [id, true]));
                        this.poolCache = {};
                        this.hitungActual();
                        if (!this.copyId || !this.revList.some(r => r.id === this.copyId)) {
                            const aktif = this.revList.find(r => r.aktif) ?? this.revList[0];
                            this.copyId = aktif ? aktif.id : '';
                        }
                        this.memuat = false;

                        if (muatBaris) {
                            if (this.actual) await this.muatSalinan();
                            else this.setRows([]);
                        }

                        this.rapikanBaris();
                        this.hitung();
                    } catch (e) {
                        if (tok === this.tok) {
                            this.memuat = false;
                            this.formError = 'Gagal memuat data hull. Coba lagi.';
                        }
                    }
                },

                // Isi baris = item dari revisi sumber; material + jenis + panel yang sama dijumlahkan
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

                        let lewat = 0;
                        const gabung = new Map();
                        list.forEach(i => {
                            const mid = String(i.material_id ?? '');
                            const ids = this.matJenis[mid];
                            if (!this.actual || !ids) {
                                lewat++;
                                return;
                            }

                            // Jenis dari item; kalau kosong/tidak valid: otomatis kalau hanya satu jenis, selain itu kosong
                            let jid = String(i.jenis_mto_id ?? '');
                            if (!ids.includes(jid)) jid = ids.length === 1 ? ids[0] : '';

                            const k = mid + '-' + jid + '-' + String(i.panel_id ?? '');
                            const ada = gabung.get(k);
                            if (ada) {
                                ada.qty_mto += Math.round(Number(i.qty_mto));
                            } else {
                                gabung.set(k, newRow({
                                    material_id: mid,
                                    jenis_mto_id: jid,
                                    panel_id: i.panel_id,
                                    qty_mto: i.qty_mto
                                }));
                            }
                        });

                        // Panel yang tidak sesuai jenis kapal dikosongkan, qty dan barisnya tetap disalin
                        let tanpaPanel = 0;
                        const baris = [...gabung.values()];
                        baris.forEach(r => {
                            if (r.panel_id && !this.panelOk[r.panel_id]) {
                                r.panel_id = '';
                                tanpaPanel++;
                            }
                        });

                        this.setRows(baris);

                        const pesan = [];
                        if (lewat) {
                            pesan.push(lewat +
                                ' item tidak disalin karena materialnya tidak ada di MTO Plan aktif.');
                        }
                        if (tanpaPanel) {
                            pesan.push(tanpaPanel +
                                ' baris perlu dipilih ulang panelnya karena panel lamanya tidak sesuai jenis kapal hull ini.');
                        }
                        this.formError = pesan.join(' ');
                    } catch (e) {
                        if (tok === this.tok) this.formError = 'Gagal memuat item revisi. Coba lagi.';
                    } finally {
                        if (tok === this.tok) this.memuat = false;
                    }
                },

                async openCreate() {
                    this.menyimpan = false;
                    this.lokasiId = awalLokasi;
                    this.projectId = awalProject;
                    // Data Actual bisa berubah sejak modal terakhir dibuka, jadi cache dibuang
                    this.cacheHull = {};
                    this.cacheItems = {};
                    this.resetHull();
                    this.setRows([]);
                    this.openRev = true;
                    await this.muatHull(true);
                },

                pilihLokasi() {
                    this.projectId = '';
                    this.resetHull();
                    this.setRows([]);
                },

                pilihHull() {
                    this.resetHull();
                    this.setRows([]);
                    this.muatHull(true);
                },

                // ---------- Dropdown material ----------
                // Cari di material Actual: semua kata harus cocok (kode atau deskripsi), maksimal 30 hasil
                cari(q, row) {
                    const kata = q.toLowerCase().split(/\s+/).filter(Boolean);
                    const hasil = [];
                    for (const m of this.poolAll()) {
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
                    row.list = this.cari(row.material_id ? '' : row.mat_label, row);
                    row.hi = 0;
                    this.posisi(row, el);
                    row.open = true;
                },

                setMaterial(row, teks, el) {
                    row.mat_label = teks;
                    const id = idByLabel[teks] ?? idByCode[teks.trim()] ?? '';
                    // Hanya material yang ada di MTO Plan aktif hull ini yang dianggap valid
                    row.material_id = (id && this.poolAll().some(m => m.id === id)) ? id : '';
                    this.autoJenis(row);
                    this.cekPanel(row);
                    row.list = this.cari(teks, row);
                    row.hi = 0;
                    this.posisi(row, el);
                    row.open = true;
                },

                pilihMaterial(row, m) {
                    row.material_id = m.id;
                    row.mat_label = m.label;
                    row.err = false;
                    row.open = false;
                    this.autoJenis(row);
                    this.cekPanel(row);
                    this.hitung();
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
                    // Panel baris sebelumnya dipakai lagi
                    const last = this.rows[this.rows.length - 1];
                    const row = newRow({
                        panel_id: last ? last.panel_id : ''
                    });
                    this.rows.push(row);
                    this.$nextTick(() => {
                        const el = document.querySelector(`[data-row="${row.uid}"] input[data-mat]`);
                        if (el && !el.disabled) {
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
                    // Cegah klik ganda: submit kedua diabaikan selama yang pertama diproses
                    if (this.menyimpan) {
                        e.preventDefault();
                        return;
                    }

                    this.formError = '';
                    this.rows.forEach(r => r.err = false);

                    if (!this.lokasiId) {
                        e.preventDefault();
                        this.formError = 'Pilih lokasi terlebih dahulu.';
                        return;
                    }

                    if (!this.projectId) {
                        e.preventDefault();
                        this.formError = 'Pilih hull terlebih dahulu.';
                        return;
                    }

                    if (!this.actual) {
                        e.preventDefault();
                        this.formError = 'Hull ini belum punya MTO Plan. Isi MTO Plan dulu.';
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
                            'Ada baris yang belum lengkap atau qty bukan bilangan bulat (material dipilih dari daftar, jenis MTO, panel, dan qty wajib diisi).';
                        return;
                    }

                    // Pengaman: satu kombinasi material + jenis + panel hanya boleh satu baris
                    const seen = new Set();
                    for (const r of filled) {
                        const key = r.material_id + '-' + r.jenis_mto_id + '-' + r.panel_id;
                        if (seen.has(key)) {
                            e.preventDefault();
                            r.err = true;
                            this.formError = 'Material ' + byId[r.material_id].code + ' (' +
                                jenisById[r.jenis_mto_id].nama + ') di panel ' +
                                panelById[r.panel_id].nama + ' muncul lebih dari sekali. Hapus salah satu barisnya.';
                            return;
                        }
                        seen.add(key);
                    }

                    if (blokirMelebihi && this.overTotal > 0) {
                        e.preventDefault();
                        this.formError = 'Ada material yang melebihi Qty Plan. Perbaiki baris yang merah.';
                        return;
                    }

                    this.menyimpan = true;

                    // Payload dibuat sekali saat submit, bukan di tiap ketikan
                    this.$refs.itemsJson.value = JSON.stringify(filled.map(r => ({
                        material_id: r.material_id,
                        jenis_mto_id: r.jenis_mto_id,
                        panel_id: r.panel_id,
                        qty_mto: r.qty_mto,
                    })));
                },
            };
        }
    </script>
@endsection
