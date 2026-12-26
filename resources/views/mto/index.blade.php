@extends('layouts.app')

@section('title', 'MTO Breakdown')

@section('content')
    @php
        // Tampilkan qty tanpa nol di belakang koma: 34,000 -> 34 ; 0,500 -> 0,5
        $fmt = fn($n) => rtrim(rtrim(number_format((float) $n, 3, ',', '.'), '0'), ',');

        // Data untuk modal revisi baru
        $materialList = $materialOptions
            ->map(fn($m) => ['id' => (string) $m->id, 'code' => $m->item_code, 'desc' => $m->deskripsi])
            ->values();
        $panelList = $panels->map(fn($p) => ['id' => (string) $p->id, 'nama' => $p->nama_panel])->values();
        $oldItems = old('items_json') ? (json_decode(old('items_json'), true) ?: null) : null;

        $labelBuat = $jenisTabs->isNotEmpty() ? 'Tambah MTO / Revisi' : 'Buat MTO';
        // Pilihan jenis di filter: yang sudah ada di hull ini paling atas, beserta Rev aktifnya
        $jenisHull = $jenisTabs->keyBy('id');
        $jenisPilihan = $jenisMtos
            ->map(fn($j) => [
                'id' => (string) $j->id,
                'nama' => $j->nama_jenis_mto,
                'info' => !$jenisHull->has($j->id)
                    ? ''
                    : ($jenisHull[$j->id]->aktif === null ? 'belum aktif' : 'Rev ' . $jenisHull[$j->id]->aktif . ' aktif'),
            ])
            ->sortBy(fn($j) => $j['info'] === '' ? 1 : 0)
            ->values();
        // Nama jenis MTO yang sedang dibuka
        $namaJenis = $jenisId ? $jenisMtos->firstWhere('id', $jenisId)?->nama_jenis_mto : 'Tanpa jenis';

        $ctl = 'h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm';
        $dis = 'disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-400';

        $lbl = 'mb-1 block text-xs font-semibold uppercase tracking-wider text-slate-500';

        $base = array_filter(['lokasi' => $lokasiId, 'project' => $project?->id, 'jenis' => $jenisId]);
    @endphp

    <div x-data="mtoModal({
        openOnLoad: {{ $oldItems !== null || $errors->any() ? 'true' : 'false' }},
        old: @js($oldItems),
        materials: @js($materialList),
        panels: @js($panelList),
        jenisNama: @js((object) $jenisMtos->pluck('nama_jenis_mto', 'id')->all()),
        lokasiId: @js($lokasiId),
        projectId: @js(old('project_id', $project?->id)),
        jenisId: @js((string) old('jenis_mto_id', $jenisId)),
        projectOptions: @js($projectOptions),
        urlModal: @js(url('/mto/modal')),
        urlItems: @js(url('/mto/revisions')),
        urlActual: @js(url('/mto/actual')),
        blokirMelebihi: @js($blokirMelebihi),
    })" @keydown.escape.window="openRev = false" @scroll.window.capture="tutupSemua($event)"
        @resize.window="tutupSemua()">

        {{-- Header --}}
        <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <h1 class="text-xl font-semibold text-slate-900 sm:text-2xl">MTO Breakdown</h1>

            {{-- Sama seperti Berita Acara. HP: dua kolom, web: satu baris --}}
            <div class="grid grid-cols-2 gap-2 sm:flex">
                @if ($revision)
                    <a href="{{ url('/mto/revisions/' . $revision->id . '/print') }}" target="_blank"
                        class="inline-flex items-center justify-center gap-2 rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition-colors hover:bg-slate-100">
                        <i class="bi bi-printer"></i> Print
                    </a>
                @endif

                {{-- Log Activity: siapa membuat / mengubah / mengaktifkan MTO Breakdown --}}
                @include('log-activity._tombol', ['modul' => 'MTO Breakdown'])

                <button type="button" @click="openCreate()"
                    class="{{ $revision ? 'col-span-2' : '' }} inline-flex items-center justify-center gap-2 rounded-lg bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-slate-700">
                    <i class="bi bi-plus-lg"></i> {{ $labelBuat }}
                </button>
            </div>
        </div>

        {{-- Filter: Lokasi, Hull, Jenis MTO --}}
        <form method="GET" action="{{ url('/mto/breakdown') }}" class="mb-3 grid grid-cols-2 gap-2 sm:max-w-3xl sm:grid-cols-3">
            <select name="lokasi" aria-label="Lokasi" class="{{ $ctl }} col-span-2 sm:col-span-1"
                onchange="this.form.project.value=''; this.form.jenis.value=''; this.form.submit()">
                <option value="">Pilih lokasi</option>
                @foreach ($lokasis as $l)
                    <option value="{{ $l->id }}" @selected($l->id === $lokasiId)>{{ $l->nama_lokasi }}</option>
                @endforeach
            </select>

            <select name="project" aria-label="Hull" class="{{ $ctl }} {{ $dis }}"
                @disabled(!$lokasiId) onchange="this.form.jenis.value=''; this.form.submit()">
                <option value="">
                    {{ $lokasiId ? ($projects->isEmpty() ? 'Tidak ada hull' : 'Pilih hull') : 'Pilih lokasi dulu' }}
                </option>
                @if ($lokasiId)
                    @foreach ($projects as $p)
                        <option value="{{ $p->id }}" @selected($project && $p->id === $project->id)>
                            Hull {{ $p->hull_no }} ({{ $p->ukuran_kapal }} Ft)
                        </option>
                    @endforeach
                @endif
            </select>

            <select name="jenis" aria-label="Jenis MTO" class="{{ $ctl }} {{ $dis }}"
                @disabled(!$project) onchange="this.form.submit()">
                <option value="">{{ $project ? 'Pilih jenis MTO' : 'Pilih hull dulu' }}</option>
                @foreach ($jenisPilihan as $j)
                    <option value="{{ $j['id'] }}" @selected((int) $j['id'] === $jenisId)>{{ $j['nama'] }}</option>
                @endforeach
            </select>
        </form>

        {{-- Satu baris: jenis MTO di kiri (2 sampai 6 jenis; lebih dari itu lewat dropdown di atas), revisi di kanan --}}
        @php $tampilTab = $jenisTabs->count() > 1 && $jenisTabs->count() <= 6; @endphp
        @if ($project && ($revision || $tampilTab))
            <div class="mb-3 flex flex-col gap-x-6 border-b border-slate-200 sm:flex-row sm:items-center sm:justify-between">
                @if ($tampilTab)
                    <div class="flex min-w-0 gap-4 overflow-x-auto overflow-y-hidden"
                        x-init="$el.querySelector('[aria-current]')?.scrollIntoView({ block: 'nearest', inline: 'nearest' })">
                        @foreach ($jenisTabs as $t)
                            @php $dipilih = $t->id === $jenisId; @endphp
                            <a href="{{ url('/mto/breakdown') . '?' . http_build_query(array_filter(['lokasi' => $lokasiId, 'project' => $project->id, 'jenis' => $t->id, 'revision' => $t->buka])) }}"
                                @if ($dipilih) aria-current="page" @endif
                                title="{{ $t->aktif === null ? 'Belum ada revisi aktif' : 'Rev ' . $t->aktif . ' aktif' }}"
                                class="shrink-0 whitespace-nowrap border-b-2 px-1 py-2 text-base {{ $dipilih ? 'border-brand-700 font-semibold text-brand-700' : 'border-transparent font-medium text-slate-700 hover:text-slate-900' }}">
                                {{ $t->nama }}
                                @if ($t->aktif === null)
                                    <span class="text-[11px] font-normal text-amber-700">belum aktif</span>
                                @endif
                            </a>
                        @endforeach
                    </div>
                @endif

                @if ($revision)
                    <div class="flex items-center gap-1.5 overflow-x-auto py-1.5 sm:max-w-[50%] sm:shrink-0"
                        x-init="$el.querySelector('[aria-current]')?.scrollIntoView({ block: 'nearest', inline: 'nearest' })">
                        <span class="shrink-0 text-sm text-slate-600">Revisi</span>
                        @foreach ($revisions as $rev)
                            <a href="{{ url('/mto/breakdown') . '?' . http_build_query($base + ['revision' => $rev->id]) }}"
                                @if ($rev->id === $revision->id) aria-current="page" @endif
                                class="shrink-0 rounded-md border px-3 py-1.5 text-sm font-medium {{ $rev->id === $revision->id ? 'border-brand-700 bg-brand-700 text-white' : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50' }}">
                                Rev {{ $rev->revisi }}{{ $rev->is_active ? ' · Aktif' : '' }}
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif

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
                    <p class="text-sm text-slate-500">Hull {{ $project->hull_no }} belum punya MTO
                        Breakdown{{ $jenisId ? ' ' . $namaJenis : '' }}.</p>
                    <button type="button" @click="openCreate()"
                        class="mt-2 text-sm font-medium text-brand-700 hover:underline">Buat MTO Breakdown</button>
                </div>
            @else
                @if ($revision)
                    {{-- Tanda: Breakdown mengikuti MTO Plan yang aktif --}}
                    <div class="mb-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
                        @if (!is_null($actualAktifRev))
                            <span
                                class="inline-flex items-center gap-1.5 rounded-full bg-sky-50 px-2.5 py-1 text-xs font-semibold text-sky-700">
                                <i class="bi bi-link-45deg"></i>
                                Mengikuti MTO Plan {{ $namaJenis }} Rev {{ $actualAktifRev }} (aktif)
                            </span>
                        @else
                            <span
                                class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-700">
                                <i class="bi bi-exclamation-triangle"></i>
                                Belum ada MTO Plan {{ $namaJenis }} yang aktif
                            </span>
                        @endif
                        <span class="text-slate-500">
                            {{ $revision->items_count }} item
                            @if ($revision->tanggal_revisi)
                                &middot; {{ $revision->tanggal_revisi->format('d M Y') }}
                            @endif
                        </span>
                    </div>

                    {{-- Peringatan permanen: tetap ada sampai ada revisi yang totalnya sesuai Qty Plan (per material) --}}
                    @if ($selisihTotal > 0)
                        <div class="mb-4 rounded-xl border border-red-300 bg-red-50 p-3 text-sm text-red-700">
                            <ul class="space-y-0.5">
                                @foreach ($selisihMto as $s)
                                    @php $ba = $baMaterial[$s['material_id']] ?? null; @endphp
                                    <li>
                                        <i class="bi bi-exclamation-triangle"></i>
                                        <span class="font-semibold">{{ $s['desc'] }}</span>
                                        tidak sesuai dengan Qty Plan, silakan revisi
                                        @if ($ba)
                                            &middot;
                                            <a href="{{ $ba['url'] }}" class="font-semibold underline">
                                                Sudah ada {{ $ba['jumlah'] > 1 ? $ba['jumlah'] . ' ' : '' }}BA
                                                ({{ $ba['status'] }})
                                                , lihat BA</a>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                            @if ($selisihTotal > count($selisihMto))
                                <p class="mt-1 text-xs">dan {{ $selisihTotal - count($selisihMto) }} lainnya</p>
                            @endif
                        </div>
                    @endif

                    {{-- Material yang sudah punya BA (selain yang sudah ditandai di peringatan merah); klik -> halaman BA --}}
                    @if ($baLainnya)
                        <div class="mb-4 rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-800">
                            <p class="font-semibold">Material yang sudah ada BA ({{ count($baLainnya) }})</p>
                            <ul class="mt-1 max-h-56 space-y-0.5 overflow-y-auto">
                                @foreach ($baLainnya as $ba)
                                    <li>
                                        <a href="{{ $ba['url'] }}" class="hover:underline">
                                            <i class="bi bi-file-earmark-pdf"></i>
                                            <span class="font-semibold">{{ $ba['desc'] }}</span>
                                            sudah ada {{ $ba['jumlah'] > 1 ? $ba['jumlah'] . ' ' : '' }}BA
                                            ({{ $ba['status'] }})
                                            &middot;
                                            <span class="underline">lihat BA</span>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <form method="GET" action="{{ url('/mto/breakdown') }}" class="w-full sm:max-w-sm">
                            @foreach ($base + ['revision' => $revision->id] as $name => $value)
                                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                            @endforeach
                            <input type="text" name="q" value="{{ request('q') }}"
                                placeholder="Cari item code / material" class="{{ $ctl }}">
                        </form>

                        <div class="flex flex-wrap items-center gap-2">
                        @if ($revision->jenis_mto_id && in_array(auth()->user()->role, ['project', 'superadmin'], true))
                            <a href="{{ url('/mto/revisions/' . $revision->id . '/edit') }}"
                                class="inline-flex items-center justify-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100">
                                <i class="bi bi-pencil-square"></i> Edit / Tambah Material
                            </a>
                        @endif

                        @unless ($revision->is_active)
                            <button type="button" onclick="document.getElementById('aktifkanDialog').showModal()"
                                class="rounded-lg border border-emerald-300 bg-emerald-50 px-3.5 py-2 text-sm font-medium text-emerald-700 hover:bg-emerald-100">
                                <i class="bi bi-check2-circle"></i> Aktifkan
                            </button>

                            {{-- Konfirmasi aktifkan revisi: hanya bisa ditutup lewat tombol Batal / Ya, aktifkan --}}
                            <dialog id="aktifkanDialog" closedby="none" oncancel="event.preventDefault()"
                                onkeydown="if (event.key === 'Escape') event.preventDefault()"
                                class="rounded-xl p-0 shadow-xl backdrop:bg-black/40"
                                style="border:0; position:fixed; top:50%; left:50%; margin:0; transform:translate(-50%,-50%); width:calc(100% - 2rem); max-width:24rem;">
                                <form method="POST"
                                    action="{{ url('/mto/revisions/' . $revision->id . '/activate') }}"
                                    onsubmit="this.querySelector('[type=submit]').disabled = true"
                                    class="p-5 text-center">
                                    @csrf
                                    <div class="mx-auto grid place-items-center rounded-full bg-emerald-50 text-emerald-700"
                                        style="width:3rem; height:3rem; font-size:1.5rem;">
                                        <i class="bi bi-check2-circle"></i>
                                    </div>
                                    <h3 class="mt-3 text-base font-semibold text-slate-900">Aktifkan MTO Breakdown
                                        {{ $namaJenis }} Rev
                                        {{ $revision->revisi }}?</h3>
                                    <p class="mt-1 text-sm text-slate-500">
                                        @if ($revisions->contains('is_active', true))
                                            Rev {{ $revisions->firstWhere('is_active', true)->revisi }} yang sekarang
                                            aktif akan digantikan.
                                        @endif
                                        Halaman Breakdown akan memakai revisi ini. Jenis MTO lain tidak berubah.
                                    </p>
                                    <div class="mt-5 grid grid-cols-2 gap-2">
                                        <button type="button" onclick="this.closest('dialog').close()"
                                            class="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-100">
                                            Batal
                                        </button>
                                        <button type="submit"
                                            class="rounded-lg px-4 py-2.5 text-sm font-semibold text-white"
                                            style="background:#047857;">
                                            Ya, aktifkan
                                        </button>
                                    </div>
                                </form>
                            </dialog>
                        @endunless
                        </div>
                    </div>

                    @if (request('q'))
                        <p class="mb-3 text-xs text-slate-500">
                            {{ $items->total() }} item ditemukan &middot;
                            <a href="{{ url('/mto/breakdown') . '?' . http_build_query($base + ['revision' => $revision->id]) }}"
                                class="text-brand-700 hover:underline">Reset</a>
                        </p>
                    @endif

                    {{-- Item (per halaman) --}}
                    @if ($items->count())
                        <div class="mb-4 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                            {{-- HP: kartu --}}
                            <ul class="divide-y divide-slate-100 md:hidden">
                                @foreach ($items as $item)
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
                                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                                        <tr>
                                            <th class="px-4 py-2.5">Item Code</th>
                                            <th class="px-4 py-2.5">Material</th>
                                            <th class="px-4 py-2.5">Panel</th>
                                            <th class="px-4 py-2.5 text-right">Qty</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        @foreach ($items as $item)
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
                    @else
                        <div
                            class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-400">
                            @if (request('q'))
                                Tidak ada item yang cocok.
                            @else
                                Belum ada item MTO di revisi ini.
                            @endif
                        </div>
                    @endif

                    <div class="mt-4">{{ $items->links() }}</div>
                @endif
            @endif
        @endif

        {{-- ================= Modal revisi ================= --}}
        <x-modal show="openRev" size="5xl">
            <x-slot:title>{{ 'Tambah MTO Breakdown' }}</x-slot:title>

            <form method="POST" action="{{ url('/mto/revisions') }}" @submit="beforeSubmit($event)" class="space-y-4">
                @csrf
                <input type="hidden" name="project_id" :value="projectId">
                <input type="hidden" name="jenis_mto_id" :value="jenisPilih">
                <input type="hidden" name="items_json" x-ref="itemsJson">

                {{-- Lokasi -> Hull -> MTO Plan. Jenis MTO dan material ikut dari Plan-nya --}}
                <div class="grid gap-2 sm:grid-cols-3">
                    <div>
                        <label class="{{ $lbl }}">Lokasi</label>
                        <select x-model="lokasiId" @change="pilihLokasi()" aria-label="Lokasi"
                            class="{{ $ctl }} {{ $dis }}">
                            <option value="">Pilih lokasi</option>
                            @foreach ($lokasis as $l)
                                <option value="{{ $l->id }}">{{ $l->nama_lokasi }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="{{ $lbl }}">Hull</label>
                        <select x-model="projectId" @change="pilihHull()" :disabled="!lokasiId" aria-label="Hull"
                            class="{{ $ctl }} {{ $dis }}">
                            <option value="" x-text="lokasiId ? 'Pilih hull' : 'Pilih lokasi dulu'"></option>
                            <template x-for="p in hullOptions" :key="p.id">
                                <option :value="p.id" x-text="p.label" :selected="projectId === p.id"></option>
                            </template>
                        </select>
                    </div>

                    <div>
                        <label class="{{ $lbl }}">MTO Plan</label>
                        <select x-model="jenisPilih" @change="pilihJenis()" :disabled="!projectId || !adaPlan"
                            aria-label="MTO Plan" class="{{ $ctl }} {{ $dis }}">
                            <option value="" x-text="projectId ? 'Pilih MTO Plan' : 'Pilih hull dulu'"></option>
                            <template x-for="p in daftarPlan" :key="p.id">
                                <option :value="p.id" x-text="p.nama" :selected="jenisPilih === p.id"></option>
                            </template>
                        </select>
                    </div>
                </div>

                <p x-show="siap" x-cloak class="text-sm text-slate-500">
                    Disimpan sebagai <strong class="text-slate-700">MTO Breakdown <span x-text="namaJenis"></span> Rev
                        <span x-text="nextRev"></span></strong>
                    &middot; {{ now()->format('d M Y') }}
                </p>
                <p x-show="memuat" x-cloak class="text-sm text-slate-400">Memuat data...</p>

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

                <p x-show="!projectId || (hull && adaPlan && !jenisPilih)" x-cloak class="text-sm text-slate-500">
                    Pilih hull dan MTO Plan untuk mulai mengisi item.
                </p>

                {{-- Hull belum punya MTO Plan aktif --}}
                <div x-show="projectId && hull && !memuat && !adaPlan" x-cloak
                    class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-800">
                    Hull ini belum punya MTO Plan yang aktif. Isi <a :href="urlPlan" class="font-semibold underline">MTO
                        Plan</a> dulu.
                </div>

                <div x-show="siap && actual && !adaMaterial" x-cloak
                    class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-800">
                    MTO Plan ini belum punya material. Lengkapi MTO Plan dulu.
                </div>

                {{-- Belum ada panel untuk jenis kapal hull ini --}}
                <div x-show="siap && actual && adaMaterial && !adaPanel" x-cloak
                    class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-800">
                    Belum ada panel untuk jenis kapal hull ini. Atur jenis kapalnya di master Panel dulu.
                </div>

                {{-- Total Breakdown melebihi Plan (per material) --}}
                <div x-show="overTotal > 0" x-cloak
                    class="rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-700">
                    <p class="font-semibold"><span x-text="overTotal"></span> baris melebihi Qty Plan:</p>
                    <template x-for="o in overList" :key="o.key">
                        <p>
                            <span class="font-semibold" x-text="o.code"></span>: plan <span x-text="o.actual"></span>,
                            breakdown <span x-text="o.total"></span>
                        </p>
                    </template>
                    <p x-show="overTotal > overList.length" class="mt-1 text-xs">
                        dan <span x-text="overTotal - overList.length"></span> lainnya, barisnya ditandai merah
                    </p>
                    @unless ($blokirMelebihi)
                        <p class="mt-1 text-xs">Ini hanya peringatan, revisi tetap bisa disimpan.</p>
                    @endunless
                </div>

                <div x-show="projectId && actual && adaMaterial" x-cloak class="space-y-4">
                    {{-- Salin semua item dari revisi --}}
                    <div>
                        <label for="copy" class="{{ $lbl }}">Salin item dari</label>
                        <select id="copy" x-model="copyId" @change="muatSalinan()" :disabled="memuat"
                            class="{{ $ctl }} {{ $dis }} md:max-w-xs">
                            <option value="">Kosong</option>
                            <option value="plan">Semua material MTO Plan</option>
                            <template x-for="r in revList" :key="r.id">
                                <option :value="r.id" x-text="r.label" :selected="copyId === r.id">
                                </option>
                            </template>
                        </select>
                    </div>

                    {{-- Baris item (tanpa scrollbar sendiri; modal yang scroll) --}}
                    <div class="rounded-xl border border-slate-200 bg-white">
                        {{-- Header kolom: hanya tablet/desktop --}}
                        <div
                            class="hidden grid-cols-12 gap-2 rounded-t-xl border-b border-slate-200 bg-slate-50 px-3 py-2 text-[11px] font-semibold uppercase tracking-wider text-slate-500 md:grid">
                            <div class="col-span-5">Material</div>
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
                                    <div class="col-span-12 md:col-span-5">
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

                                    {{-- Panel (option di-render server sekali, bukan x-for per baris);
                                         hanya panel untuk jenis kapal hull ini yang tampil --}}
                                    <div class="col-span-12 md:col-span-2">
                                        <label
                                            class="mb-0.5 block text-[10px] font-semibold uppercase tracking-wider text-slate-400 md:hidden">Panel</label>
                                        <select x-model="row.panel_id" @change="isiSisa(row)"
                                            :class="row.err && !row.panel_id ? 'border-red-400' : 'border-slate-300'"
                                            class="block w-full rounded-lg border bg-white px-2.5 py-2 text-sm text-slate-900 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20">
                                            <option value="">Pilih panel</option>
                                            @foreach ($panels as $p)
                                                <option value="{{ $p->id }}"
                                                    :hidden="!panelOk['{{ $p->id }}']"
                                                    :disabled="!panelOk['{{ $p->id }}'] || panelDipakai(row,
                                                        '{{ $p->id }}')">
                                                    {{ $p->nama_panel }}</option>
                                            @endforeach
                                        </select>
                                    </div>

                                    {{-- Qty plan: sisa Plan material ini (semua panel) --}}
                                    <div class="col-span-5 md:col-span-2">
                                        <label
                                            class="mb-0.5 block text-[10px] font-semibold uppercase tracking-wider text-slate-400 md:hidden">Qty
                                            Plan</label>
                                        <div class="flex h-[38px] items-center justify-end rounded-lg border px-2.5 text-sm font-semibold"
                                            :class="isOver(row) ? 'border-red-300 bg-red-50 text-red-600' :
                                                'border-slate-200 bg-slate-50 text-slate-600'"
                                            :title="row.material_id ? 'Plan ' + actualRow(row) : ''"
                                            x-text="row.material_id ? sisaRow(row) : '-'"></div>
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
                        <span x-show="copyId === 'plan'">terisi, yang panelnya masih kosong tidak ikut disimpan</span>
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

    <script>
        // Daftar jenis MTO, dipakai untuk pilihan MTO Plan di modal
        const daftarJenisMto = @js($jenisPilihan);

        function mtoModal({
            openOnLoad,
            old,
            materials,
            panels,
            jenisNama,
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

            // Qty selalu bilangan bulat; data lama yang desimal dibulatkan saat disalin
            // Batas qty dihitung per material (semua panel dijumlahkan)
            const newRow = (o = {}) => {
                const id = String(o.material_id ?? '');
                return {
                    uid: ++seq,
                    material_id: id,
                    mat_label: id && byId[id] ? byId[id].label : '',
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
            const awalJenis = String(jenisId ?? '');
            // Lokasi awal: filter halaman, atau lokasi milik hull yang sedang dilihat
            const awalLokasi = String(lokasiId ?? '') ||
                (projectOptions.find(p => p.id === awalProject)?.lokasi_id ?? '');

            return {
                openRev: openOnLoad,
                lokasiId: awalLokasi,
                projectId: awalProject,
                // Jenis MTO dipilih sekali, berlaku untuk semua item
                jenisPilih: awalJenis,
                projectOptions,
                // Data hull untuk semua jenis: {revisions, next_rev, actual, actual_rev, panel_ids}
                hull: null,
                semuaRev: [],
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

                // null = belum ada MTO Plan aktif untuk jenis ini; selain itu {material_id: qty Plan}
                actual: null,
                // Nomor Rev MTO Plan aktif (jenis ini) yang diikuti Breakdown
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

                get namaJenis() {
                    return jenisNama[this.jenisPilih] ?? '';
                },

                // MTO Plan aktif di hull ini, satu per jenis
                get daftarPlan() {
                    const rev = this.hull?.actual_rev ?? {};
                    return daftarJenisMto.filter(j => rev[j.id] !== undefined).map(j => ({
                        id: j.id,
                        nama: j.nama + ' Rev ' + rev[j.id]
                    }));
                },
                get adaPlan() {
                    return Object.keys(this.hull?.actual_rev ?? {}).length > 0;
                },

                // Hull dan MTO Plan sudah dipilih, datanya sudah dimuat
                get siap() {
                    return !!this.projectId && !!this.jenisPilih && !!this.hull && !this.memuat;
                },

                get urlPlan() {
                    return urlActual + '?project=' + this.projectId;
                },

                // Ada minimal satu material di MTO Plan aktif
                get adaMaterial() {
                    return Object.keys(this.actual ?? {}).length > 0;
                },

                // Ada minimal satu panel untuk jenis kapal hull ini
                get adaPanel() {
                    return Object.keys(this.panelOk).length > 0;
                },

                // Revisi sumber salinan: jenis yang sama, ditambah data lama tanpa jenis
                revJenis() {
                    return this.semuaRev
                        .filter(r => r.jenis_id === this.jenisPilih || r.jenis_id === '')
                        .map(r => ({
                            ...r,
                            label: (r.jenis_id ? '' : 'Tanpa jenis, ') + 'Rev ' + r.revisi + (r.aktif ? ' · aktif' :
                                    '') +
                                ' · ' + r.items_count + ' item'
                        }));
                },

                // Panel sudah dipakai material yang sama di baris lain
                panelDipakai(row, pid) {
                    return !!row.material_id && this.rows.some(r => r !== row &&
                        r.material_id === row.material_id && r.panel_id === pid);
                },

                // Setelah material diganti: kosongkan panel kalau kombinasinya sudah dipakai
                cekPanel(row) {
                    if (row.panel_id && this.panelDipakai(row, row.panel_id)) row.panel_id = '';
                },

                isQtyOk(q) {
                    return q !== '' && q !== null && Number.isInteger(q) && q >= 0;
                },

                // Baris tanpa qty dilewati kalau materialnya kosong (panel terisi otomatis dari baris sebelumnya),
                // atau material dari MTO Plan yang belum dibagi ke panel
                isBlank(r) {
                    if (r.qty_mto !== '' && r.qty_mto !== null) return false;
                    return r.material_id ? !r.panel_id : !r.mat_label;
                },

                isComplete(r) {
                    return r.material_id && r.panel_id && this.isQtyOk(r.qty_mto);
                },

                filledRows() {
                    return this.rows.filter(r => !this.isBlank(r));
                },

                // Semua material yang ada di MTO Plan aktif jenis ini
                poolAll() {
                    if (!this.actual) return [];
                    return this.poolCache.all ??= materials.filter(m => this.actual[m.id] !== undefined);
                },

                // Semua material MTO Plan: satu baris per material, panel dan qty masih kosong
                barisPlan() {
                    return this.poolAll()
                        .filter(m => Number(this.actual[m.id]) > 0)
                        .map(m => newRow({
                            material_id: m.id
                        }));
                },

                // Panel dipilih dan qty masih kosong: diisi sisa Qty Plan
                isiSisa(row) {
                    const kosong = row.qty_mto === '' || row.qty_mto === null;
                    if (row.material_id && row.panel_id && kosong && this.sisaRow(row) > 0) row.qty_mto = this.sisaRow(row);
                },

                // Dihitung SEKALI per perubahan (O(n)); isOver(row) per baris tinggal O(1)
                hitung() {
                    const t = {};
                    let isi = 0;

                    for (const r of this.rows) {
                        if (!this.isBlank(r)) isi++;
                        if (r.material_id && this.isQtyOk(r.qty_mto)) {
                            const k = r.material_id;
                            t[k] = (t[k] || 0) + r.qty_mto;
                        }
                    }

                    const over = [];
                    let total = 0;

                    if (this.actual) {
                        for (const k in t) {
                            const a = Number(this.actual[k] ?? 0);
                            if (t[k] > a) {
                                total++;
                                if (over.length < 10) {
                                    over.push({
                                        key: k,
                                        code: byId[k] ? byId[k].code : k,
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
                    return this.totals[r.material_id] || 0;
                },

                actualRow(r) {
                    return Number(this.actual?.[r.material_id] ?? 0);
                },

                // Qty plan = sisa Plan material ini setelah dikurangi total semua baris (semua panel)
                sisaRow(r) {
                    return this.actualRow(r) - this.totalRow(r);
                },

                isOver(r) {
                    if (!this.actual || !r.material_id) return false;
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
                    this.hull = null;
                    this.semuaRev = [];
                    this.panelOk = {};
                    this.terapkanJenis();
                },

                // Ambil bagian data hull untuk jenis yang dipilih
                terapkanJenis() {
                    const j = this.jenisPilih;
                    this.revList = j ? this.revJenis() : [];
                    this.nextRev = this.hull?.next_rev?.[j] ?? 0;
                    this.actual = (j && this.hull?.actual?.[j]) || null;
                    this.actualRev = this.hull?.actual_rev?.[j] ?? null;
                    // Revisi baru dimulai kosong; isinya baru muncul kalau sumber salinan dipilih
                    this.copyId = '';
                    this.poolCache = {};
                    this.hitung();
                },

                // Material yang tidak ada di Plan aktif dan panel yang tidak sesuai jenis kapal dikosongkan supaya tidak lolos tanpa sadar
                rapikanBaris() {
                    this.rows.forEach(r => {
                        if (r.material_id && this.actual?.[r.material_id] === undefined) r.material_id = '';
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

                        this.hull = d;
                        this.semuaRev = d.revisions;
                        this.panelOk = Object.fromEntries((d.panel_ids ?? []).map(id => [id, true]));
                        this.memuat = false;

                        // Jenis tanpa MTO Plan aktif tidak bisa dibagi; kalau Plan-nya hanya satu, langsung dipilih
                        const plan = this.daftarPlan;
                        if (!plan.some(j => j.id === this.jenisPilih)) {
                            this.jenisPilih = plan.length === 1 ? plan[0].id : '';
                        }
                        this.terapkanJenis();

                        if (muatBaris) await this.muatSalinan();
                        else if (this.jenisPilih) this.rapikanBaris();

                        this.hitung();
                    } catch (e) {
                        if (tok === this.tok) {
                            this.memuat = false;
                            this.formError = 'Gagal memuat data hull. Coba lagi.';
                        }
                    }
                },

                // Isi baris = item dari revisi sumber; material + panel yang sama dijumlahkan
                async muatSalinan() {
                    this.formError = '';

                    if (!this.copyId || !this.actual) {
                        this.setRows([]);
                        return;
                    }

                    if (this.copyId === 'plan') {
                        this.setRows(this.barisPlan());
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
                            if (this.actual[mid] === undefined) {
                                lewat++;
                                return;
                            }

                            const k = mid + '-' + String(i.panel_id ?? '');
                            const ada = gabung.get(k);
                            if (ada) {
                                ada.qty_mto += Math.round(Number(i.qty_mto));
                            } else {
                                gabung.set(k, newRow({
                                    material_id: mid,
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
                                ' item tidak disalin karena materialnya tidak ada di MTO Plan aktif jenis ini.');
                        }
                        if (tanpaPanel) {
                            pesan.push(tanpaPanel +
                                ' baris perlu dipilih ulang panelnya karena panel lamanya tidak sesuai jenis kapal hull ini.'
                            );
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
                    this.jenisPilih = awalJenis;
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
                    this.jenisPilih = '';
                    this.resetHull();
                    this.setRows([]);
                    this.muatHull(true);
                },

                // Ganti jenis: baris diganti dengan isi revisi aktif jenis itu
                pilihJenis() {
                    this.tok++;
                    this.memuat = false;
                    this.setRows([]);
                    if (this.hull) {
                        this.terapkanJenis();
                        this.muatSalinan();
                    } else {
                        this.muatHull(true);
                    }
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

                    if (!this.jenisPilih) {
                        e.preventDefault();
                        this.formError = 'Pilih MTO Plan terlebih dahulu.';
                        return;
                    }

                    if (!this.actual) {
                        e.preventDefault();
                        this.formError = 'Hull ini belum punya MTO Plan jenis ini. Isi MTO Plan dulu.';
                        return;
                    }

                    const filled = this.filledRows();
                    if (filled.length === 0) {
                        e.preventDefault();
                        this.formError = 'Isi panel dan qty minimal satu material sebelum menyimpan.';
                        return;
                    }

                    const bad = filled.filter(r => !this.isComplete(r));
                    if (bad.length) {
                        e.preventDefault();
                        bad.forEach(r => r.err = true);
                        this.formError =
                            'Ada baris yang belum lengkap atau qty bukan bilangan bulat (material dipilih dari daftar, panel, dan qty wajib diisi).';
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
                        panel_id: r.panel_id,
                        qty_mto: r.qty_mto,
                    })));
                },
            };
        }
    </script>
@endsection
