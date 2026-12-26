@extends('layouts.app')

@section('title', 'Project')

@section('content')
    @php
        // Pilihan dropdown dari master data: [id => nama] diubah ke format yang dibaca Alpine.
        $toOptions = fn($c) => collect($c)
            ->map(fn($label, $id) => ['id' => (string) $id, 'label' => (string) $label])
            ->values();

        $opts = [
            'lokasi_id' => $toOptions($lokasiOptions),
            'jenis_kapal_id' => $toOptions($jenisKapalOptions),
        ];

        // Definisi dropdown di modal (satu markup dipakai berulang).
        $selects = [
            ['name' => 'lokasi_id', 'label' => 'Lokasi', 'placeholder' => 'Pilih lokasi'],
            ['name' => 'jenis_kapal_id', 'label' => 'Jenis Kapal', 'placeholder' => 'Pilih jenis kapal'],
        ];
    @endphp

    <div x-data="{
        open: {{ $errors->any() ? 'true' : 'false' }},
        mode: @js(old('_mode', 'create')),
        action: @js(old('_action', url('/projects'))),
        hull: @js(old('hull_no', '')),
        ukuran: @js(old('ukuran_kapal', '')),

        // ---- Dropdown ----
        sel: {
            lokasi_id: @js((string) old('lokasi_id', '')),
            jenis_kapal_id: @js((string) old('jenis_kapal_id', ''))
        },
        opts: @js($opts),
        dd: null,
        q: '',
        act: 0,

        list(k) {
            const s = this.q.trim().toLowerCase();
            return s === '' ? this.opts[k] : this.opts[k].filter(i => i.label.toLowerCase().includes(s));
        },
        label(k) {
            const f = this.opts[k].find(i => i.id === this.sel[k]);
            return f ? f.label : '';
        },
        toggle(k) {
            if (this.dd === k) { this.dd = null; return; }
            this.dd = k;
            this.q = '';
            const i = this.list(k).findIndex(o => o.id === this.sel[k]);
            this.act = i >= 0 ? i : 0;
            this.$nextTick(() => {
                let el = document.getElementById('dd-search-' + k);
                if (!el || el.offsetParent === null) el = document.getElementById('dd-panel-' + k);
                if (el) el.focus();
                this.scroll(k);
            });
        },
        pick(k, item) {
            this.sel[k] = item.id;
            this.dd = null;
            document.getElementById('dd-btn-' + k).focus();
        },
        move(k, n) {
            const len = this.list(k).length;
            if (!len) return;
            this.act = (this.act + n + len) % len;
            this.scroll(k);
        },
        choose(k) {
            const it = this.list(k)[this.act];
            if (it) this.pick(k, it);
        },
        scroll(k) {
            this.$nextTick(() => {
                const el = document.querySelector('#dd-list-' + k + ' [data-active=true]');
                if (el) el.scrollIntoView({ block: 'nearest' });
            });
        },

        // ---- Modal ----
        openCreate() {
            this.mode = 'create';
            this.action = '{{ url('/projects') }}';
            this.hull = '';
            this.ukuran = '';
            this.sel.lokasi_id = '';
            this.sel.jenis_kapal_id = '';
            this.open = true;
        },
        openEdit(id, hull, ukuran, lokasiId, jenisKapalId) {
            this.mode = 'edit';
            this.action = '{{ url('/projects') }}/' + id;
            this.hull = hull;
            this.ukuran = ukuran;
            this.sel.lokasi_id = lokasiId ? String(lokasiId) : '';
            this.sel.jenis_kapal_id = jenisKapalId ? String(jenisKapalId) : '';
            this.open = true;
        }
    }" x-init="$watch('open', v => { if (v) { $nextTick(() => $refs.hull.focus()); } else { dd = null; } })" @keydown.escape.window="open = false">

        {{-- Header halaman --}}
        <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="min-w-0">
                <h1 class="text-xl font-semibold tracking-tight text-slate-900 sm:text-2xl">Project</h1>
                <p class="mt-1 text-sm text-slate-500">Daftar project (hull) yang dimonitor material requestnya.</p>
            </div>

            {{-- Sama seperti Berita Acara. HP: dua kolom, web: satu baris --}}
            <div class="grid grid-cols-2 gap-2 sm:flex">
                {{-- Log Activity: siapa menambah / mengubah / menghapus project --}}
                @include('log-activity._tombol', ['modul' => 'Project'])

                <button type="button" @click="openCreate()"
                    class="inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-lg bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-slate-700">
                    <i class="bi bi-plus-lg"></i> Tambah Project
                </button>
            </div>
        </div>

        <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            {{-- Pencarian --}}
            <form method="GET" action="{{ url('/projects') }}"
                class="flex flex-col gap-2 border-b border-slate-200 p-3 sm:flex-row sm:items-center sm:justify-between sm:p-4">
                <div class="relative w-full sm:max-w-sm">
                    <i class="bi bi-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"></i>
                    <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari hull"
                        class="block w-full rounded-lg border border-slate-300 bg-white py-2 pl-9 pr-3 text-sm text-slate-900 placeholder:text-slate-400 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20">
                </div>
                <p class="text-xs text-slate-500">
                    {{ $projects->total() }} project
                    @if (request('q'))
                        &middot; <a href="{{ url('/projects') }}" class="text-brand-700 hover:underline">Reset</a>
                    @endif
                </p>
            </form>

            {{-- Tampilan HP: kartu --}}
            <ul class="divide-y divide-slate-100 md:hidden">
                @forelse ($projects as $project)
                    <li class="flex items-start justify-between gap-3 p-4">
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-slate-900">Hull {{ $project->hull_no }}</p>
                            <p class="mt-0.5 break-words text-xs text-slate-500">Ukuran kapal: {{ $project->ukuran_kapal }}
                            </p>
                            <p class="mt-0.5 text-xs text-slate-500">
                                {{ $project->jenisKapal?->nama_jenis_kapal ?? '-' }} &middot;
                                {{ $project->lokasi?->nama_lokasi ?? '-' }}
                            </p>
                            <p class="mt-1 text-xs text-slate-500">
                                {{ $project->mto_revisions_count }} revisi MTO &middot;
                                {{ $project->material_requests_count }} request
                            </p>
                        </div>
                        <div class="flex shrink-0 items-center">
                            <button type="button"
                                @click="openEdit({{ $project->id }}, @js($project->hull_no), @js($project->ukuran_kapal), @js($project->lokasi_id), @js($project->jenis_kapal_id))"
                                class="grid size-9 place-items-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"
                                aria-label="Edit">
                                <i class="bi bi-pencil-square"></i>
                            </button>
                            <form method="POST" action="{{ url('/projects/' . $project->id) }}"
                                onsubmit="return confirm('Hapus project hull {{ $project->hull_no }}?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit"
                                    class="grid size-9 place-items-center rounded-lg text-slate-500 hover:bg-red-50 hover:text-red-600"
                                    aria-label="Hapus">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </form>
                        </div>
                    </li>
                @empty
                    <li class="px-4 py-10 text-center text-sm text-slate-400">Belum ada project.</li>
                @endforelse
            </ul>

            {{-- Tampilan tablet/desktop: tabel --}}
            <div class="hidden overflow-x-auto md:block">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="w-16 px-4 py-3">No</th>
                            <th class="px-4 py-3">Hull</th>
                            <th class="px-4 py-3">Ukuran Kapal</th>
                            <th class="px-4 py-3">Jenis Kapal</th>
                            <th class="px-4 py-3">Lokasi</th>
                            <th class="px-4 py-3 text-center">Revisi MTO</th>
                            <th class="px-4 py-3 text-center">Request</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($projects as $project)
                            <tr class="hover:bg-slate-50">
                                <td class="whitespace-nowrap px-4 py-3 text-slate-500">
                                    {{ $projects->firstItem() + $loop->index }}</td>
                                <td class="whitespace-nowrap px-4 py-3 font-medium text-slate-900">{{ $project->hull_no }}
                                </td>
                                <td class="px-4 py-3">{{ $project->ukuran_kapal }}</td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    {{ $project->jenisKapal?->nama_jenis_kapal ?? '-' }}</td>
                                <td class="whitespace-nowrap px-4 py-3">{{ $project->lokasi?->nama_lokasi ?? '-' }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-center">{{ $project->mto_revisions_count }}
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-center">{{ $project->material_requests_count }}
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-right">
                                    <button type="button"
                                        @click="openEdit({{ $project->id }}, @js($project->hull_no), @js($project->ukuran_kapal), @js($project->lokasi_id), @js($project->jenis_kapal_id))"
                                        class="inline-grid size-8 place-items-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"
                                        title="Edit">
                                        <i class="bi bi-pencil-square"></i>
                                    </button>
                                    <form method="POST" action="{{ url('/projects/' . $project->id) }}" class="inline"
                                        onsubmit="return confirm('Hapus project hull {{ $project->hull_no }}?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit"
                                            class="inline-grid size-8 place-items-center rounded-lg text-slate-500 hover:bg-red-50 hover:text-red-600"
                                            title="Hapus">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-4 py-10 text-center text-slate-400">Belum ada project.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($projects->hasPages())
                <div class="border-t border-slate-200 px-4 py-3">
                    {{ $projects->links() }}
                </div>
            @endif
        </div>

        {{-- Modal tambah/edit --}}
        <x-modal>
            <x-slot:title>
                <span x-text="mode === 'create' ? 'Tambah Project' : 'Edit Project'"></span>
            </x-slot:title>

            <form method="POST" :action="action" class="space-y-5">
                @csrf
                <input type="hidden" name="_method" value="PUT" :disabled="mode === 'create'">
                <input type="hidden" name="_mode" :value="mode">
                <input type="hidden" name="_action" :value="action">

                <div>
                    <label for="hull_no" class="mb-1 block text-sm font-medium text-slate-700">Hull</label>
                    <input id="hull_no" name="hull_no" type="text" required x-ref="hull" x-model="hull"
                        placeholder="Contoh: 1991"
                        class="block w-full rounded-lg border bg-white px-3 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 {{ $errors->has('hull_no') ? 'border-red-400 focus:ring-red-200' : 'border-slate-300 focus:border-brand-600 focus:ring-brand-600/20' }}">
                    @error('hull_no')
                        <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="ukuran_kapal" class="mb-1 block text-sm font-medium text-slate-700">Ukuran Kapal</label>
                    <input id="ukuran_kapal" name="ukuran_kapal" type="text" maxlength="100" required
                        x-model="ukuran" placeholder="Contoh: TANK BARGE 250'x64'x16'"
                        class="block w-full rounded-lg border bg-white px-3 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 {{ $errors->has('ukuran_kapal') ? 'border-red-400 focus:ring-red-200' : 'border-slate-300 focus:border-brand-600 focus:ring-brand-600/20' }}">
                    @error('ukuran_kapal')
                        <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Dropdown master data: Lokasi & Jenis Kapal --}}
                @foreach ($selects as $s)
                    @php $k = $s['name']; @endphp
                    <div class="relative"
                        @keydown.escape="if (dd === '{{ $k }}') { $event.stopPropagation(); dd = null; document.getElementById('dd-btn-{{ $k }}').focus(); }"
                        @click.outside="if (dd === '{{ $k }}') dd = null"
                        @keydown.arrow-down.prevent="dd === '{{ $k }}' ? move('{{ $k }}', 1) : toggle('{{ $k }}')"
                        @keydown.arrow-up.prevent="dd === '{{ $k }}' && move('{{ $k }}', -1)"
                        @keydown.enter="if (dd === '{{ $k }}') { $event.preventDefault(); choose('{{ $k }}'); }">

                        <label for="dd-btn-{{ $k }}"
                            class="mb-1 block text-sm font-medium text-slate-700">{{ $s['label'] }}</label>

                        <input type="hidden" name="{{ $k }}" :value="sel['{{ $k }}']">

                        {{-- Tombol --}}
                        <button type="button" id="dd-btn-{{ $k }}" @click="toggle('{{ $k }}')"
                            aria-haspopup="listbox" :aria-expanded="dd === '{{ $k }}'"
                            class="flex w-full items-center justify-between gap-2 rounded-lg border bg-white px-3 py-2.5 text-left text-sm focus:outline-none focus:ring-2 {{ $errors->has($k) ? 'border-red-400 focus:ring-red-200' : 'border-slate-300 focus:border-brand-600 focus:ring-brand-600/20' }}">
                            <span class="truncate"
                                :class="label('{{ $k }}') ? 'text-slate-900' : 'text-slate-400'"
                                x-text="label('{{ $k }}') || '{{ $s['placeholder'] }}'"></span>
                            <i class="bi bi-chevron-down shrink-0 text-xs text-slate-400 transition-transform"
                                :class="dd === '{{ $k }}' && 'rotate-180'"></i>
                        </button>

                        {{-- Panel pilihan --}}
                        <div id="dd-panel-{{ $k }}" tabindex="-1" x-show="dd === '{{ $k }}'"
                            x-cloak x-transition.opacity.duration.100ms
                            class="absolute z-30 mt-1 w-full overflow-hidden rounded-lg border border-slate-200 bg-white shadow-lg focus:outline-none">

                            {{-- Kolom cari: muncul otomatis kalau pilihan lebih dari 7 --}}
                            <div x-show="opts['{{ $k }}'].length > 7" class="border-b border-slate-100 p-2">
                                <div class="relative">
                                    <i
                                        class="bi bi-search absolute left-3 top-1/2 -translate-y-1/2 text-xs text-slate-400"></i>
                                    <input type="text" id="dd-search-{{ $k }}" x-model="q"
                                        @input="act = 0" placeholder="Cari..." autocomplete="off"
                                        class="block w-full rounded-md border border-slate-300 py-1.5 pl-8 pr-3 text-sm text-slate-900 placeholder:text-slate-400 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20">
                                </div>
                            </div>

                            <ul id="dd-list-{{ $k }}" role="listbox" class="max-h-56 overflow-y-auto py-1">
                                <template x-for="(item, i) in list('{{ $k }}')" :key="item.id">
                                    <li role="option" :aria-selected="item.id === sel['{{ $k }}']"
                                        :data-active="i === act" @click="pick('{{ $k }}', item)"
                                        @mouseenter="act = i"
                                        class="flex cursor-pointer items-center justify-between gap-2 px-3 py-2.5 text-sm"
                                        :class="i === act ? 'bg-slate-100 text-slate-900' : 'text-slate-700'">
                                        <span class="truncate" x-text="item.label"></span>
                                        <i x-show="item.id === sel['{{ $k }}']"
                                            class="bi bi-check-lg shrink-0 text-brand-700"></i>
                                    </li>
                                </template>
                            </ul>

                            <p x-show="list('{{ $k }}').length === 0"
                                class="px-3 py-4 text-center text-sm text-slate-400"
                                x-text="opts['{{ $k }}'].length === 0 ? 'Belum ada data. Tambahkan di Master Data.' : 'Tidak ditemukan.'">
                            </p>
                        </div>

                        @error($k)
                            <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                @endforeach

                <div class="flex flex-col-reverse gap-2 sm:flex-row sm:items-center sm:justify-end sm:gap-3">
                    <button type="button" @click="open = false"
                        class="w-full rounded-lg px-4 py-2.5 text-center text-sm font-medium text-slate-600 hover:bg-slate-100 sm:w-auto">Batal</button>
                    <button type="submit"
                        class="w-full rounded-lg bg-brand-700 px-4 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2 sm:w-auto">
                        Simpan
                    </button>
                </div>
            </form>
        </x-modal>
    </div>
@endsection
