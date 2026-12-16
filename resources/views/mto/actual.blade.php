@extends('layouts.app')

@section('title', 'MTO Actual')

@section('content')
    @php
        $fmt = fn($n) => rtrim(rtrim(number_format((float) $n, 3, ',', '.'), '0'), ',');
        $materialList = $materialOptions
            ->map(fn($m) => ['id' => (string) $m->id, 'code' => $m->item_code, 'desc' => $m->deskripsi])
            ->values();
        $jenisList = $jenisMtos->map(fn($j) => ['id' => (string) $j->id, 'nama' => $j->nama_jenis_mto])->values();
        $oldItems = old('items_json') ? (json_decode(old('items_json'), true) ?: null) : null;
        $ctl = 'h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm';
        $lbl = 'mb-1 block text-xs font-semibold uppercase tracking-wider text-slate-500';
        $dis = 'disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-400';
        $base = array_filter(['lokasi' => $lokasiId, 'project' => $project?->id, 'jenis' => $jenisId]);
        $adaRevisi = $revisions->isNotEmpty();
        $labelBuat = $adaRevisi ? 'Revisi Baru' : 'Buat Revisi';
    @endphp

    <div x-data="mtoActual({
        open: {{ $oldItems !== null || $errors->any() ? 'true' : 'false' }},
        old: @js($oldItems),
        materials: @js($materialList),
        jenisList: @js($jenisList),
        lokasiId: @js($lokasiId),
        projectId: @js(old('project_id', $project?->id)),
        jenisId: @js($jenisId),
        projectOptions: @js($projectOptions),
        urlModal: @js(url('/mto/modal')),
        urlItems: @js(url('/mto/revisions')),
    })" @keydown.escape.window="openRev = false" @scroll.window.capture="tutupSemua($event)"
        @resize.window="tutupSemua()">

        {{-- Header --}}
        <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <h1 class="text-xl font-semibold text-slate-900 sm:text-2xl">MTO Actual</h1>

            <div class="flex flex-wrap gap-2">
                @if (auth()->user()->role === 'superadmin')
                    <button type="button" onclick="document.getElementById('approvalModal').showModal()"
                        class="inline-flex items-center justify-center gap-1.5 rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition-colors hover:bg-slate-100">
                        <i class="bi bi-check2-square"></i> Approval
                        @if ($pendingCount)
                            <span class="rounded-full bg-red-600 px-1.5 text-[11px] text-white">{{ $pendingCount }}</span>
                        @endif
                    </button>
                @endif

                <button type="button" @click="openCreate()"
                    class="rounded-lg bg-brand-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-600">
                    <i class="bi bi-plus-lg"></i> {{ $labelBuat }}
                </button>

                @if ($revision)
                    <a href="{{ url('/mto/revisions/' . $revision->id . '/print' . ($jenisId ? '?jenis=' . $jenisId : '')) }}"
                        target="_blank"
                        class="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700">
                        <i class="bi bi-printer"></i> Print
                    </a>
                @endif
            </div>
        </div>

        {{-- Filter: Lokasi, Hull, Jenis MTO --}}
        <form method="GET" action="{{ url('/mto/actual') }}" class="mb-4 grid gap-2 sm:max-w-3xl sm:grid-cols-3">
            <select name="lokasi" aria-label="Lokasi" class="{{ $ctl }}"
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
                <option value="">{{ $project ? 'Semua jenis MTO' : 'Pilih hull dulu' }}</option>
                @foreach ($jenisMtos as $j)
                    <option value="{{ $j->id }}" @selected($j->id === $jenisId)>{{ $j->nama_jenis_mto }}</option>
                @endforeach
            </select>
        </form>

        @if (!$project)
            <div class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500">
                @if (!$lokasiId)
                    Pilih lokasi dan hull untuk melihat MTO Actual.
                @elseif ($projects->isEmpty())
                    Belum ada hull di lokasi ini.
                @else
                    Pilih hull untuk melihat MTO Actual.
                @endif
            </div>
        @elseif ($revision)
            {{-- Daftar revisi hull --}}
            <div class="mb-4 flex gap-2 overflow-x-auto pb-1">
                @foreach ($revisions as $rev)
                    <a href="{{ url('/mto/actual') . '?' . http_build_query($base + ['revision' => $rev->id]) }}"
                        class="shrink-0 rounded-lg border px-3.5 py-2 text-sm font-medium {{ $rev->id === $revision->id ? 'border-brand-700 bg-brand-700 text-white' : 'border-slate-300 bg-white text-slate-700' }}">
                        Rev {{ $rev->revisi }}{{ $rev->is_active ? ' · Aktif' : '' }}
                    </a>
                @endforeach
            </div>

            <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <form method="GET" action="{{ url('/mto/actual') }}" class="w-full sm:max-w-sm">
                    @foreach ($base + ['revision' => $revision->id] as $name => $value)
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endforeach
                    <input type="text" name="q" value="{{ request('q') }}"
                        placeholder="Cari item code / material" class="{{ $ctl }}">
                </form>

                <div class="flex flex-wrap items-center gap-2">
                    @if (in_array($revision->id, $pendingRevIds))
                        <span class="rounded bg-amber-100 px-2 py-1 text-xs font-semibold text-amber-800">Menunggu
                            approval</span>
                    @endif

                    @if (auth()->user()->role === 'project')
                        <a href="{{ url('/mto/revisions/' . $revision->id . '/edit') }}"
                            class="inline-flex items-center justify-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100">
                            <i class="bi bi-pencil-square"></i> Edit
                        </a>
                    @endif

                    @unless ($revision->is_active)
                        <form method="POST" action="{{ url('/mto/revisions/' . $revision->id . '/activate') }}"
                            onsubmit="return confirm('Jadikan Rev {{ $revision->revisi }} sebagai revisi aktif?')">
                            @csrf
                            <button
                                class="rounded-lg border border-emerald-300 bg-emerald-50 px-3.5 py-2 text-sm font-medium text-emerald-700">
                                Aktifkan
                            </button>
                        </form>
                    @endunless
                </div>
            </div>

            <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                        <tr>
                            <th class="px-4 py-2.5">Item Code</th>
                            <th class="px-4 py-2.5">Material</th>
                            <th class="px-4 py-2.5">Jenis MTO</th>
                            <th class="px-4 py-2.5 text-right">Qty</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($items as $item)
                            <tr>
                                <td class="whitespace-nowrap px-4 py-2.5 font-medium">{{ $item->material->item_code }}</td>
                                <td class="px-4 py-2.5">{{ $item->material->deskripsi }}</td>
                                <td class="whitespace-nowrap px-4 py-2.5 text-slate-600">
                                    {{ $item->jenisMto->nama_jenis_mto ?? '-' }}</td>
                                <td class="px-4 py-2.5 text-right font-semibold">{{ $fmt($item->qty_mto) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-4 py-8 text-center text-slate-400">
                                    {{ request('q') ? 'Tidak ada item yang cocok.' : ($jenisId ? 'Belum ada item di jenis ini.' : 'Tidak ada item.') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $items->links() }}</div>
        @else
            <div class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500">
                <p>Hull ini belum punya MTO Actual.</p>
                <button type="button" @click="openCreate()"
                    class="mt-2 text-sm font-medium text-brand-700 hover:underline">Buat Revisi</button>
            </div>
        @endif

        {{-- ================= Modal revisi ================= --}}
        <x-modal show="openRev" size="3xl">
            <x-slot:title>{{ $adaRevisi ? 'Revisi Actual Baru' : 'Buat Revisi Actual' }}</x-slot:title>

            <form method="POST" action="{{ url('/mto/actual/revisions') }}" @submit="beforeSubmit($event)"
                class="space-y-4">
                @csrf
                <input type="hidden" name="project_id" :value="projectId">
                <input type="hidden" name="items_json" x-ref="itemsJson">

                {{-- Lokasi -> Hull (berurutan); jenis MTO dipilih per baris item --}}
                <div class="grid gap-2 sm:grid-cols-2">
                    <div>
                        <label class="{{ $lbl }}">Lokasi</label>
                        <select x-model="lokasiId" @change="pilihLokasi()" aria-label="Lokasi"
                            class="{{ $ctl }}">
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
                </div>

                <p x-show="projectId && !memuat" x-cloak class="text-sm text-slate-500">
                    Disimpan sebagai <strong class="text-slate-700">Rev <span x-text="nextRev"></span></strong>.
                </p>
                <p x-show="memuat" x-cloak class="text-sm text-slate-400">Memuat data...</p>

                @if ($errors->any())
                    <div class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
                        @foreach ($errors->unique() as $error)
                            <p>{{ $error }}</p>
                        @endforeach
                    </div>
                @endif

                <p x-show="!projectId" x-cloak class="text-sm text-slate-500">
                    Pilih lokasi dan hull untuk mulai mengisi item. Jenis MTO dipilih di tiap baris.
                </p>

                <div x-show="projectId" x-cloak class="space-y-4">
                    {{-- Salin semua item dari revisi --}}
                    <div x-show="revList.length" x-cloak>
                        <label class="{{ $lbl }}">Salin item dari</label>
                        <select x-model="copyId" @change="muatSalinan()" :disabled="memuat"
                            aria-label="Salin item dari" class="{{ $ctl }} {{ $dis }} sm:max-w-xs">
                            <option value="">Kosong (tanpa salinan)</option>
                            <template x-for="r in revList" :key="r.id">
                                <option :value="r.id"
                                    x-text="'Rev ' + r.revisi + (r.aktif ? ' (aktif)' : '') + ' · ' + r.items_count + ' item'">
                                </option>
                            </template>
                        </select>
                    </div>

                    <div class="flex gap-2 px-0.5 text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <div class="min-w-0 flex-1">Material</div>
                        <div class="w-32 shrink-0 sm:w-44">Jenis MTO</div>
                        <div class="w-24 text-right sm:w-28">Qty</div>
                        <div class="w-9 shrink-0"></div>
                    </div>

                    <template x-for="(row, idx) in rows" :key="row.uid">
                        <div class="flex items-start gap-2" :data-row="row.uid">
                            <div class="relative min-w-0 flex-1" @click.outside="row.open = false">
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
                                    :class="(row.err && !row.material_id) ? 'border-red-400' :
                                    (row.mat_label && !row.material_id && !row.open) ? 'border-amber-400' :
                                    'border-slate-300'"
                                    class="block w-full min-w-0 rounded-lg border bg-white py-2 pl-2.5 pr-8 text-sm text-slate-900 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20">

                                <i x-show="row.material_id" x-cloak
                                    class="bi bi-check-circle-fill pointer-events-none absolute right-2.5 top-[1.1rem] -translate-y-1/2 text-emerald-600"></i>
                                <i x-show="!row.material_id" x-cloak
                                    class="bi bi-search pointer-events-none absolute right-2.5 top-[1.1rem] -translate-y-1/2 text-slate-400"></i>

                                <div x-show="row.open" x-cloak data-dd :style="row.pos"
                                    class="fixed z-[100] flex flex-col overflow-hidden rounded-lg border border-slate-200 bg-white shadow-xl">
                                    <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain py-1">
                                        <template x-for="(m, i) in row.list" :key="m.id">
                                            <button type="button" :data-i="i"
                                                @mousedown.prevent="pilihMaterial(row, m)" @mousemove="row.hi = i"
                                                :disabled="dipakai(m.id, row)"
                                                :class="[
                                                    row.hi === i ? 'bg-brand-700/10' : '',
                                                    dipakai(m.id, row) ? 'cursor-not-allowed opacity-50' :
                                                    'cursor-pointer'
                                                ]"
                                                class="flex w-full flex-col gap-0.5 px-3 py-2 text-left sm:flex-row sm:items-center sm:gap-3">
                                                <span
                                                    class="text-sm font-semibold text-slate-900 sm:w-44 sm:shrink-0 sm:truncate"
                                                    x-text="m.code"></span>
                                                <span
                                                    class="truncate text-xs text-slate-500 sm:min-w-0 sm:flex-1 sm:text-sm"
                                                    x-text="m.desc"></span>
                                                <span x-show="dipakai(m.id, row)" x-cloak
                                                    class="shrink-0 self-start rounded bg-slate-200 px-1.5 py-0.5 text-[11px] text-slate-600 sm:self-auto">Sudah
                                                    dipakai di jenis ini</span>
                                            </button>
                                        </template>
                                        <p x-show="!row.list.length" x-cloak class="px-3 py-3 text-sm text-slate-400">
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

                            <select x-model="row.jenis_mto_id" aria-label="Jenis MTO"
                                :class="row.err && !row.jenis_mto_id ? 'border-red-400' : 'border-slate-300'"
                                class="block w-32 shrink-0 rounded-lg border bg-white px-2 py-2 text-sm text-slate-900 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20 sm:w-44">
                                <option value="">Pilih jenis</option>
                                <template x-for="j in jenisList" :key="j.id">
                                    <option :value="j.id" x-text="j.nama" :selected="row.jenis_mto_id === j.id">
                                    </option>
                                </template>
                            </select>

                            <input type="number" min="0" step="1" inputmode="numeric"
                                x-model.number="row.qty_mto" placeholder="0" aria-label="Qty"
                                @keydown="if (['.', ',', 'e', 'E', '-', '+'].includes($event.key)) $event.preventDefault()"
                                :class="row.err && (row.qty_mto === '' || !Number.isInteger(Number(row.qty_mto))) ?
                                    'border-red-400' : 'border-slate-300'"
                                class="block w-24 shrink-0 rounded-lg border bg-white px-2.5 py-2 text-right text-sm font-semibold text-slate-900 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20 sm:w-28">

                            <button type="button" @click="removeRow(idx)" aria-label="Hapus baris"
                                class="grid size-9 shrink-0 place-items-center rounded-lg text-slate-400 hover:bg-red-50 hover:text-red-600">
                                <i class="bi bi-trash"></i>
                            </button>
                        </div>
                    </template>

                    <button type="button" @click="addRow()"
                        class="w-full rounded-lg border border-dashed border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700">
                        <i class="bi bi-plus-lg"></i> Tambah Baris
                    </button>
                </div>

                <p x-show="formError" x-text="formError" x-cloak class="text-sm text-red-600"></p>

                <div class="flex items-center justify-between gap-2">
                    <p class="text-sm text-slate-500">
                        <span class="font-semibold text-slate-900" x-text="filledRows().length"></span> item
                    </p>
                    <div class="flex gap-2">
                        <button type="button" @click="openRev = false"
                            class="px-4 py-2.5 text-sm text-slate-600">Batal</button>
                        <button :disabled="memuat || menyimpan || !projectId"
                            class="rounded-lg bg-brand-700 px-4 py-2.5 text-sm font-semibold text-white disabled:opacity-50">Simpan
                            Revisi</button>
                    </div>
                </div>
            </form>
        </x-modal>
    </div>

    @include('mto._approval')

    <script>
        function mtoActual({
            open,
            old,
            materials,
            jenisList,
            lokasiId,
            projectId,
            jenisId,
            projectOptions,
            urlModal,
            urlItems
        }) {
            let seq = 0;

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

            // Cari material: semua kata harus cocok (kode atau deskripsi), maksimal 30 hasil
            const cari = q => {
                const kata = q.toLowerCase().split(/\s+/).filter(Boolean);
                const hasil = [];
                for (const m of materials) {
                    if (kata.every(k => m.hay.includes(k))) {
                        hasil.push(m);
                        if (hasil.length >= 30) break;
                    }
                }
                return hasil;
            };

            const newRow = (o = {}) => {
                const id = String(o.material_id ?? '');
                return {
                    uid: ++seq,
                    material_id: id,
                    jenis_mto_id: String(o.jenis_mto_id ?? ''),
                    mat_label: id && byId[id] ? byId[id].label : '',
                    qty_mto: o.qty_mto === undefined || o.qty_mto === null || o.qty_mto === '' ?
                        '' : Math.round(Number(o.qty_mto)),
                    err: false,
                    open: false,
                    list: [],
                    hi: 0,
                    pos: '',
                };
            };
            const isBlank = r => !r.material_id && !r.mat_label && r.qty_mto === '';
            // Baris kosong baru memakai jenis dari filter halaman (kalau ada) agar input lebih cepat
            const barisBaru = (jenis = '') => newRow({
                jenis_mto_id: jenis
            });

            const awalProject = String(projectId ?? '');
            const awalJenis = String(jenisId ?? '');
            // Lokasi awal: filter halaman, atau lokasi milik hull yang sedang dilihat
            const awalLokasi = String(lokasiId ?? '') ||
                (projectOptions.find(p => p.id === awalProject)?.lokasi_id ?? '');

            return {
                openRev: open,
                lokasiId: awalLokasi,
                projectId: awalProject,
                projectOptions,
                jenisList,
                revList: [],
                nextRev: 0,
                copyId: '',
                rows: [],
                formError: '',
                memuat: false,
                menyimpan: false,
                tok: 0,
                cacheRev: {},
                cacheItems: {},

                // Hull hanya muncul setelah lokasi dipilih
                get hullOptions() {
                    if (!this.lokasiId) return [];
                    return this.projectOptions.filter(p => p.lokasi_id === this.lokasiId);
                },

                filledRows() {
                    return this.rows.filter(r => !isBlank(r));
                },

                init() {
                    if (old) {
                        // Validasi server gagal: pulihkan baris yang tadi diketik
                        this.rows = old.map(newRow);
                        this.muatRevisi(false);
                    } else {
                        this.rows = [barisBaru(awalJenis)];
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
                    this.rows = list.length ? list : [barisBaru(awalJenis)];
                },

                resetRevisi() {
                    this.tok++;
                    this.memuat = false;
                    this.revList = [];
                    this.nextRev = 0;
                    this.copyId = '';
                },

                // Daftar revisi hull: nomor berikutnya + sumber salinan (default: revisi aktif)
                async muatRevisi(muatBaris = true) {
                    this.formError = '';

                    if (!this.projectId) {
                        this.resetRevisi();
                        if (muatBaris) this.setRows([]);
                        return;
                    }

                    const tok = ++this.tok;
                    this.memuat = true;

                    try {
                        let d = this.cacheRev[this.projectId];
                        if (!d) {
                            d = await this.ambil(`${urlModal}/${this.projectId}/actual`);
                            this.cacheRev[this.projectId] = d;
                        }
                        if (tok !== this.tok) return;

                        this.revList = d.revisions;
                        this.nextRev = d.next_rev;
                        if (!this.copyId || !this.revList.some(r => r.id === this.copyId)) {
                            const aktif = this.revList.find(r => r.aktif) ?? this.revList[0];
                            this.copyId = aktif ? aktif.id : '';
                        }
                        this.memuat = false;

                        if (muatBaris) await this.muatSalinan();
                    } catch (e) {
                        if (tok === this.tok) {
                            this.memuat = false;
                            this.formError = 'Gagal memuat data hull. Coba lagi.';
                        }
                    }
                },

                // Isi baris = semua item (semua jenis) dari revisi sumber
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
                    this.menyimpan = false;
                    this.lokasiId = awalLokasi;
                    this.projectId = awalProject;
                    this.cacheRev = {};
                    this.cacheItems = {};
                    this.resetRevisi();
                    this.setRows([]);
                    this.openRev = true;
                    await this.muatRevisi(true);
                },

                pilihLokasi() {
                    this.projectId = '';
                    this.resetRevisi();
                    this.setRows([]);
                },

                pilihHull() {
                    this.resetRevisi();
                    this.setRows([]);
                    this.muatRevisi(true);
                },

                // ---------- Dropdown material ----------
                // Material yang sama boleh dipakai di jenis MTO lain, tapi tidak dobel di jenis yang sama
                dipakai(id, row) {
                    return !!row.jenis_mto_id &&
                        this.rows.some(r => r !== row && r.material_id === id && r.jenis_mto_id === row.jenis_mto_id);
                },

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

                bukaList(row, el) {
                    this.rows.forEach(r => {
                        if (r !== row) r.open = false;
                    });
                    row.list = cari(row.material_id ? '' : row.mat_label);
                    row.hi = 0;
                    this.posisi(row, el);
                    row.open = true;
                },

                setMaterial(row, teks, el) {
                    row.mat_label = teks;
                    row.material_id = idByLabel[teks] ?? idByCode[teks.trim()] ?? '';
                    row.list = cari(teks);
                    row.hi = 0;
                    this.posisi(row, el);
                    row.open = true;
                },

                pilihMaterial(row, m) {
                    if (this.dipakai(m.id, row)) return;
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

                tutupSemua(e) {
                    const t = e && e.target;
                    if (t && t.nodeType === 1 && t.closest('[data-dd]')) return;
                    this.rows.forEach(r => {
                        if (r.open) r.open = false;
                    });
                },

                addRow() {
                    const last = this.rows[this.rows.length - 1];
                    this.rows.push(barisBaru(last ? last.jenis_mto_id : awalJenis));
                },

                removeRow(idx) {
                    this.rows.splice(idx, 1);
                    if (!this.rows.length) this.rows.push(barisBaru(awalJenis));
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
                        this.formError = 'Pilih lokasi terlebih dahulu.';
                    } else if (!this.projectId) {
                        this.formError = 'Pilih hull terlebih dahulu.';
                    }

                    if (!this.formError) {
                        const filled = this.filledRows();

                        if (!filled.length) {
                            this.formError = 'Tambahkan minimal satu item.';
                        } else {
                            const bad = filled.filter(r => !r.material_id || !r.jenis_mto_id || r.qty_mto === '' ||
                                !Number.isInteger(Number(r.qty_mto)) || Number(r.qty_mto) < 0);

                            if (bad.length) {
                                bad.forEach(r => r.err = true);
                                this.formError =
                                    'Jenis MTO, material (pilih dari daftar), dan qty (bilangan bulat) wajib diisi di semua baris.';
                            } else {
                                const seen = new Set();
                                const dobel = filled.find(r => seen.size === seen.add(r.material_id + '-' + r.jenis_mto_id)
                                    .size);
                                if (dobel) {
                                    dobel.err = true;
                                    this.formError = 'Material ' + byId[dobel.material_id].code +
                                        ' dipakai lebih dari sekali pada jenis MTO yang sama.';
                                }
                            }
                        }
                    }

                    if (this.formError) {
                        e.preventDefault();
                        return;
                    }

                    this.menyimpan = true;

                    this.$refs.itemsJson.value = JSON.stringify(this.filledRows().map(r => ({
                        jenis_mto_id: r.jenis_mto_id,
                        material_id: r.material_id,
                        qty_mto: r.qty_mto,
                    })));
                },
            };
        }
    </script>
@endsection
