@extends('layouts.app')

@section('title', 'Edit MTO Rev ' . $revision->revisi)

@section('content')
    @php
        $isSuper = auth()->user()->role === 'superadmin';
        $isActual = $revision->tipe === 'actual';
        $backUrl =
            url($isActual ? '/mto/actual' : '/mto/breakdown') .
            '?' .
            http_build_query(['project' => $project->id, 'revision' => $revision->id]);
        $field =
            'block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20';
        $materialList = $materialOptions
            ->map(fn($m) => ['id' => (string) $m->id, 'code' => $m->item_code, 'desc' => $m->deskripsi])
            ->values();
        $oldItems = old('items_json') ? json_decode(old('items_json'), true) : null;
        $startItems = $oldItems ?? $items; // $items: [{material_id, panel_id, jenis_mto_id, qty_mto}]
        $locked = $pending && !$isSuper;
        $jenisList = $jenisMtos->map(fn($j) => ['id' => (string) $j->id, 'nama' => $j->nama_jenis_mto])->values();

        // Kelas kolom per baris:
        // Actual    : Material, Jenis, Qty
        // Breakdown : Material, Panel, Qty Plan, Qty (tanpa Jenis)
        $colMaterial = $isActual ? 'col-span-12 md:col-span-6' : 'col-span-12 md:col-span-4';
        $colJenis = 'col-span-8 md:col-span-3'; // hanya Actual
        $colQty = $isActual ? 'col-span-3 md:col-span-2' : 'col-span-6 md:col-span-2';
    @endphp

    <div class="mb-5">
        <a href="{{ $backUrl }}" class="text-sm text-slate-500 hover:text-slate-700">
            <i class="bi bi-arrow-left"></i> Kembali
        </a>
        <h1 class="mt-2 text-xl font-semibold tracking-tight text-slate-900 sm:text-2xl">
            Edit MTO {{ $isActual ? 'Actual' : 'Breakdown' }} Rev {{ $revision->revisi }}
        </h1>
        <p class="mt-1 text-sm text-slate-500">
            @if ($isSuper)
                Perubahan langsung tersimpan.
            @else
                Perubahan tidak langsung berlaku. Harus disetujui superadmin dulu.
            @endif
        </p>
    </div>

    @if ($locked)
        <div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            Revisi ini masih punya pengajuan perubahan yang menunggu approval. Pengajuan baru belum bisa dikirim.
        </div>
    @endif

    @if ($errors->any())
        <div class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <ul class="list-inside list-disc space-y-0.5">
                @foreach ($errors->unique() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form x-data="mtoEdit({
        old: @js($startItems),
        materials: @js($materialList),
        jenisList: @js($jenisList),
        actual: @js($isActual ? null : $actual),
        isActual: @js($isActual),
        blokir: @js((bool) ($blokirMelebihi ?? false)),
    })" method="POST" action="{{ url('/mto/revisions/' . $revision->id . '/edit') }}"
        @submit="beforeSubmit($event)" @scroll.window.capture="tutupSemua($event)" @resize.window="tutupSemua()"
        class="space-y-4">
        @csrf
        <input type="hidden" name="items_json" x-ref="itemsJson">
        <button type="submit" class="sr-only" tabindex="-1" aria-hidden="true">Kirim</button>

        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <p class="text-sm font-semibold text-slate-900">
                Hull {{ $project->hull_no }} &middot; {{ $project->ukuran_kapal }} Ft
            </p>
            <p class="mt-0.5 text-sm text-slate-500">
                Rev {{ $revision->revisi }}
                @if ($revision->tanggal_revisi)
                    &middot; {{ $revision->tanggal_revisi->format('d M Y') }}
                @endif
                @if ($revision->is_active)
                    &middot; <span class="font-medium text-emerald-600">Revisi aktif</span>
                @endif
            </p>
            @if (!$isActual && !empty($actualRev))
                <p
                    class="mt-2 inline-flex items-center gap-1.5 rounded-full bg-sky-50 px-2.5 py-1 text-xs font-semibold text-sky-700">
                    <i class="bi bi-link-45deg"></i> Mengikuti MTO Actual Rev {{ $actualRev }} (aktif)
                </p>
            @endif
        </div>

        {{-- Over Actual (Breakdown) --}}
        <div x-show="overTotal > 0" x-cloak class="rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-700">
            <p class="font-semibold" x-text="overTotal + ' material melebihi Qty Plan:'"></p>
            <template x-for="o in overList" :key="o.code">
                <p x-text="o.code + ' melebihi Qty Plan: plan ' + o.actual + ', breakdown ' + o.total"></p>
            </template>
        </div>

        <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="divide-y divide-slate-100">
                <template x-for="(row, idx) in rows" :key="row.uid">
                    <div class="grid grid-cols-12 items-end gap-x-2 gap-y-2 px-3 py-3 md:items-center"
                        :data-row="row.uid">
                        <div class="relative min-w-0 {{ $colMaterial }}" @click.outside="row.open = false">
                            <label
                                class="mb-0.5 block text-[10px] font-semibold uppercase tracking-wider text-slate-400 md:hidden">Material</label>
                            <div class="relative">
                                <input type="text" role="combobox" autocomplete="off" data-mat
                                    placeholder="Cari kode / nama material..." :value="row.mat_label"
                                    @input="setMaterial(row, $event.target.value, $event.target)"
                                    @focus="bukaList(row, $event.target)"
                                    @keydown.arrow-down.prevent="geser(row, 1, $event)"
                                    @keydown.arrow-up.prevent="geser(row, -1, $event)"
                                    @keydown.enter="if (row.open) { $event.preventDefault(); enterPilih(row) }"
                                    @keydown.escape="if (row.open) { row.open = false; $event.stopPropagation() }"
                                    @keydown.tab="row.open = false"
                                    :class="isOver(row) ? 'border-red-500 bg-red-50' : ((row.err && !row.material_id) ?
                                        'border-red-400' : (row.mat_label && !row.material_id && !row.open) ?
                                        'border-amber-400' : 'border-slate-300')"
                                    class="block w-full min-w-0 rounded-lg border bg-white py-2 pl-2.5 pr-8 text-sm text-slate-900 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20 disabled:bg-slate-100 disabled:text-slate-400">
                                <i x-show="row.material_id" x-cloak
                                    class="bi bi-check-circle-fill pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 text-emerald-600"></i>
                                <i x-show="!row.material_id" x-cloak
                                    class="bi bi-search pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400"></i>

                                <div x-show="row.open" x-cloak data-dd :style="row.pos"
                                    class="fixed z-[100] flex flex-col overflow-hidden rounded-lg border border-slate-200 bg-white shadow-xl">
                                    <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain py-1">
                                        <template x-for="(m, i) in row.list" :key="m.id">
                                            <button type="button" :data-i="i"
                                                @mousedown.prevent="pilihMaterial(row, m)" @mousemove="row.hi = i"
                                                :disabled="isActual && dipakai(m.id, row)"
                                                :class="[row.hi === i ? 'bg-brand-700/10' : '', (isActual && dipakai(m.id,
                                                    row)) ? 'cursor-not-allowed opacity-50' : 'cursor-pointer']"
                                                class="flex w-full flex-col gap-0.5 px-3 py-2 text-left sm:flex-row sm:items-center sm:gap-3">
                                                <span
                                                    class="text-sm font-semibold text-slate-900 sm:w-44 sm:shrink-0 sm:truncate"
                                                    x-text="m.code"></span>
                                                <span
                                                    class="truncate text-xs text-slate-500 sm:min-w-0 sm:flex-1 sm:text-sm"
                                                    x-text="m.desc"></span>
                                            </button>
                                        </template>
                                        <p x-show="!row.list.length" x-cloak class="px-3 py-3 text-sm text-slate-400">
                                            Material tidak ditemukan</p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        @if ($isActual)
                            {{-- Jenis MTO (hanya Actual) --}}
                            <div class="{{ $colJenis }}">
                                <label
                                    class="mb-0.5 block text-[10px] font-semibold uppercase tracking-wider text-slate-400 md:hidden">Jenis</label>
                                <select x-model="row.jenis_mto_id" @change="row.err = false" aria-label="Jenis MTO"
                                    :class="row.err && !row.jenis_mto_id ? 'border-red-400' : 'border-slate-300'"
                                    class="block w-full rounded-lg border bg-white px-2.5 py-2 text-sm text-slate-900 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20">
                                    <option value="">Pilih jenis</option>
                                    <template x-for="j in jenisList" :key="j.id">
                                        <option :value="j.id" x-text="j.nama" :selected="row.jenis_mto_id === j.id">
                                        </option>
                                    </template>
                                </select>
                            </div>
                        @else
                            {{-- Panel (hanya Breakdown) --}}
                            <div class="col-span-12 md:col-span-3">
                                <label
                                    class="mb-0.5 block text-[10px] font-semibold uppercase tracking-wider text-slate-400 md:hidden">Panel</label>
                                <select x-model="row.panel_id"
                                    :class="row.err && !row.panel_id ? 'border-red-400' : 'border-slate-300'"
                                    class="block w-full rounded-lg border bg-white px-2.5 py-2 text-sm text-slate-900 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20">
                                    <option value="">Pilih panel</option>
                                    @foreach ($panels as $p)
                                        <option value="{{ $p->id }}"
                                            :disabled="panelDipakai(row, '{{ $p->id }}')">{{ $p->nama_panel }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            {{-- Qty plan: sisa Actual total material ini (semua jenis, semua panel) --}}
                            <div class="col-span-5 md:col-span-2">
                                <label
                                    class="mb-0.5 block text-[10px] font-semibold uppercase tracking-wider text-slate-400 md:hidden">Qty
                                    Plan</label>
                                <div class="flex h-[38px] items-center justify-end rounded-lg border px-2.5 text-sm font-semibold"
                                    :class="isOver(row) ? 'border-red-300 bg-red-50 text-red-600' :
                                        'border-slate-200 bg-slate-50 text-slate-600'"
                                    :title="row.material_id ? 'Actual ' + actualOf(row) : ''"
                                    x-text="row.material_id ? sisaOf(row) : '-'"></div>
                            </div>
                        @endif

                        <div class="{{ $colQty }}">
                            <label
                                class="mb-0.5 block text-[10px] font-semibold uppercase tracking-wider text-slate-400 md:hidden">Qty</label>
                            <input type="number" step="1" min="0" inputmode="numeric"
                                x-model.number="row.qty_mto" placeholder="0"
                                @keydown="if (['.', ',', 'e', 'E', '-', '+'].includes($event.key)) $event.preventDefault()"
                                @keydown.enter.prevent="addRow()"
                                :class="isOver(row) ? 'border-red-500 bg-red-50' : (row.err && !isQtyOk(row.qty_mto) ?
                                    'border-red-400' : 'border-slate-300')"
                                class="block w-full rounded-lg border bg-white px-2.5 py-2 text-right text-sm font-semibold text-slate-900 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20">
                        </div>

                        <div class="col-span-1 flex justify-end">
                            <button type="button" @click="removeRow(idx)" aria-label="Hapus baris"
                                class="grid size-9 place-items-center rounded-lg text-slate-400 hover:bg-red-50 hover:text-red-600">
                                <i class="bi bi-trash"></i>
                            </button>
                        </div>
                    </div>
                </template>
            </div>

            <div class="border-t border-slate-200 bg-slate-50 p-2.5">
                <button type="button" @click="addRow()"
                    class="inline-flex w-full items-center justify-center gap-2 rounded-lg border border-dashed border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-100 sm:w-auto">
                    <i class="bi bi-plus-lg"></i> Tambah Baris
                </button>
            </div>
        </div>

        <p x-show="formError" x-text="formError" x-cloak class="text-sm text-red-600"></p>

        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:items-center sm:justify-end sm:gap-3">
            <a href="{{ $backUrl }}"
                class="w-full rounded-lg px-4 py-2.5 text-center text-sm font-medium text-slate-600 hover:bg-slate-100 sm:w-auto">Batal</a>
            <button type="submit" @disabled($locked)
                class="w-full rounded-lg bg-brand-700 px-4 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-brand-600 disabled:cursor-not-allowed disabled:opacity-50 sm:w-auto">
                {{ $isSuper ? 'Simpan Perubahan' : 'Ajukan Perubahan' }}
            </button>
        </div>
    </form>

    <script>
        function mtoEdit({
            old,
            materials,
            jenisList,
            actual,
            isActual,
            blokir
        }) {
            let seq = 0;
            const byId = {},
                idByLabel = {},
                idByCode = {};
            materials.forEach(m => {
                m.label = m.code + ' — ' + m.desc;
                m.hay = (m.code + ' ' + m.desc).toLowerCase();
                byId[m.id] = m;
                idByLabel[m.label] = m.id;
                idByCode[m.code] = m.id;
            });

            // Actual: kunci total = "jenis|material". Breakdown: kunci total = material (jenis tidak dipakai)
            const kunci = r => isActual ? r.jenis_mto_id + '|' + r.material_id : String(r.material_id);

            // Breakdown: total Actual per material, semua jenis dijumlahkan
            const actualMat = {};
            if (!isActual && actual) {
                for (const j in actual) {
                    for (const m in actual[j]) {
                        actualMat[m] = (actualMat[m] || 0) + Number(actual[j][m]);
                    }
                }
            }

            // Pool material: Actual = semua material, Breakdown = material yang ada di Actual aktif (jenis apa pun)
            let poolCache = null;
            const poolAll = () => {
                if (isActual) return materials;
                if (!actual) return [];
                return poolCache ??= materials.filter(m => actualMat[m.id] !== undefined);
            };

            // Data Breakdown lama masih punya jenis; baris dengan material + panel sama dijumlahkan
            const mergeLama = list => {
                if (isActual) return list;
                const m = new Map();
                list.forEach(i => {
                    const k = String(i.material_id) + '-' + String(i.panel_id ?? '');
                    if (m.has(k)) {
                        m.get(k).qty_mto = Number(m.get(k).qty_mto || 0) + Number(i.qty_mto || 0);
                    } else {
                        m.set(k, {
                            ...i,
                            jenis_mto_id: ''
                        });
                    }
                });
                return [...m.values()];
            };

            const newRow = (o = {}) => {
                const id = String(o.material_id ?? '');
                return {
                    uid: ++seq,
                    material_id: id,
                    mat_label: id && byId[id] ? byId[id].label : '',
                    panel_id: String(o.panel_id ?? ''),
                    jenis_mto_id: isActual ? String(o.jenis_mto_id ?? '') : '',
                    qty_mto: (o.qty_mto === undefined || o.qty_mto === null || o.qty_mto === '') ? '' : Math.round(
                        Number(o.qty_mto)),
                    err: false,
                    open: false,
                    list: [],
                    hi: 0,
                    pos: '',
                };
            };

            return {
                isActual,
                actual,
                jenisList,
                rows: mergeLama(old && old.length ? old : [{}]).map(newRow),
                formError: '',
                totals: {},
                overList: [],
                overTotal: 0,

                init() {
                    this.$watch('rows', () => this.hitung());
                    this.hitung();
                },
                // Total Actual material ini (Breakdown: semua jenis dijumlahkan)
                actualOf(r) {
                    return isActual ? 0 : (actualMat[r.material_id] || 0);
                },
                // Qty plan = sisa total Actual material ini setelah dikurangi total semua baris (semua panel)
                sisaOf(r) {
                    return this.actualOf(r) - (this.totals[kunci(r)] || 0);
                },
                // Breakdown: panel sudah dipakai material yang sama di baris lain (item + panel harus unik)
                panelDipakai(row, pid) {
                    return !isActual && !!row.material_id && this.rows.some(r => r !== row && r.material_id === row
                        .material_id && r.panel_id === pid);
                },
                cekPanel(row) {
                    if (row.panel_id && this.panelDipakai(row, row.panel_id)) row.panel_id = '';
                },
                isQtyOk(q) {
                    return q !== '' && q !== null && Number.isInteger(q) && q >= 0;
                },
                // Jenis (Actual) dan panel (Breakdown) terisi otomatis dari baris sebelumnya, jadi tidak dihitung untuk menilai baris kosong
                isBlank(r) {
                    return !r.material_id && !r.mat_label && (r.qty_mto === '' || r.qty_mto === null);
                },
                isComplete(r) {
                    return r.material_id && this.isQtyOk(r.qty_mto) && (isActual ? r.jenis_mto_id : r.panel_id);
                },
                filledRows() {
                    return this.rows.filter(r => !this.isBlank(r));
                },
                dipakai(id, row) {
                    return this.rows.some(r => r !== row && r.material_id === id && r.jenis_mto_id === row
                        .jenis_mto_id);
                },

                hitung() {
                    const t = {};
                    for (const r of this.rows) {
                        if (r.material_id && this.isQtyOk(r.qty_mto) && (!isActual || r.jenis_mto_id)) {
                            const k = kunci(r);
                            t[k] = (t[k] || 0) + r.qty_mto;
                        }
                    }
                    const over = [];
                    let total = 0;
                    if (!isActual && actual) {
                        for (const id in t) {
                            const a = actualMat[id] || 0;
                            if (t[id] > a) {
                                total++;
                                if (over.length < 10) over.push({
                                    code: byId[id]?.code ?? id,
                                    total: t[id],
                                    actual: a
                                });
                            }
                        }
                    }
                    this.totals = t;
                    this.overList = over;
                    this.overTotal = total;
                },
                isOver(r) {
                    if (isActual || !actual || !r.material_id) return false;
                    return (this.totals[kunci(r)] || 0) > this.actualOf(r);
                },

                cari(q, row) {
                    const kata = q.toLowerCase().split(/\s+/).filter(Boolean),
                        hasil = [];
                    for (const m of poolAll()) {
                        if (kata.every(k => m.hay.includes(k))) {
                            hasil.push(m);
                            if (hasil.length >= 30) break;
                        }
                    }
                    return hasil;
                },
                posisi(row, el) {
                    if (!el) return;
                    const r = el.getBoundingClientRect(),
                        vw = window.innerWidth,
                        vh = window.innerHeight;
                    const lebar = Math.min(Math.max(r.width, vw >= 640 ? 560 : r.width), vw - 16);
                    const kiri = Math.max(8, Math.min(r.left, vw - lebar - 8));
                    const bawah = vh - r.bottom - 12,
                        atas = r.top - 12;
                    const keAtas = bawah < 220 && atas > bawah;
                    const tinggi = Math.max(140, Math.min(340, keAtas ? atas : bawah));
                    row.pos = `left:${kiri}px;width:${lebar}px;max-height:${tinggi}px;` + (keAtas ?
                        `bottom:${vh - r.top + 4}px;` : `top:${r.bottom + 4}px;`);
                },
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
                    row.material_id = (id && poolAll().some(m => m.id === id)) ? id : '';
                    this.cekPanel(row);
                    row.list = this.cari(teks, row);
                    row.hi = 0;
                    this.posisi(row, el);
                    row.open = true;
                },
                pilihMaterial(row, m) {
                    if (isActual && this.dipakai(m.id, row)) return;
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
                tutupSemua(e) {
                    const t = e && e.target;
                    if (t && t.nodeType === 1 && t.closest('[data-dd]')) return;
                    this.rows.forEach(r => {
                        if (r.open) r.open = false;
                    });
                },

                addRow() {
                    const last = this.rows[this.rows.length - 1];
                    const row = newRow({
                        jenis_mto_id: isActual ? (last?.jenis_mto_id ?? '') : '',
                        panel_id: last?.panel_id ?? ''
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
                    if (!this.rows.length) this.rows.push(newRow());
                },

                beforeSubmit(e) {
                    this.formError = '';
                    this.rows.forEach(r => r.err = false);
                    const filled = this.filledRows();
                    if (!filled.length) {
                        e.preventDefault();
                        this.formError = 'Tambahkan minimal satu item.';
                        return;
                    }
                    const bad = filled.filter(r => !this.isComplete(r));
                    if (bad.length) {
                        e.preventDefault();
                        bad.forEach(r => r.err = true);
                        this.formError = isActual ?
                            'Ada baris yang belum lengkap (jenis, material, qty) atau qty bukan bilangan bulat.' :
                            'Ada baris yang belum lengkap (material, panel, qty) atau qty bukan bilangan bulat.';
                        return;
                    }
                    const seen = new Set();
                    for (const r of filled) {
                        const key = isActual ? r.jenis_mto_id + '-' + r.material_id : r.material_id + '-' + r
                            .panel_id;
                        if (seen.has(key)) {
                            e.preventDefault();
                            r.err = true;
                            this.formError = 'Material ' + byId[r.material_id].code + (isActual ?
                                ' dipakai lebih dari sekali pada jenis yang sama.' :
                                ' di panel yang sama muncul lebih dari sekali.');
                            return;
                        }
                        seen.add(key);
                    }
                    if (blokir && this.overTotal > 0) {
                        e.preventDefault();
                        this.formError = 'Ada material yang melebihi Qty Plan. Perbaiki baris yang merah.';
                        return;
                    }
                    this.$refs.itemsJson.value = JSON.stringify(filled.map(r => isActual ? {
                        jenis_mto_id: r.jenis_mto_id,
                        material_id: r.material_id,
                        qty_mto: r.qty_mto
                    } : {
                        material_id: r.material_id,
                        panel_id: r.panel_id,
                        qty_mto: r.qty_mto
                    }));
                },
            };
        }
    </script>
@endsection
