@extends('layouts.app')

@section('title', 'Berita Acara')

@section('content')
    @php
        // Warna badge (inline style supaya tidak tergantung build Tailwind)
        $statStyle = [
            'BOROS' => 'background:#dc2626;color:#fff;',
            'KURANG REQ' => 'background:#fde047;color:#0f172a;',
        ];
        $ctl =
            'h-9 w-full min-w-0 rounded-md border border-slate-300 bg-white px-2 text-xs text-slate-900 focus:border-slate-900 focus:outline-none focus:ring-2 focus:ring-slate-900/10';
        $cell = 'min-w-[7.5rem] flex-1';
        $filtered = (bool) ($lokasiId || $jenisKapalId || $projectId || $panelId || $status || $q !== '');
        $isSuperadmin = auth()->user()->role === 'superadmin';

        // Filter aktif (dipakai kotak cari dan tombol Print)
        $filterAktif = array_filter([
            'lokasi' => $lokasiId,
            'jenis_kapal' => $jenisKapalId,
            'project' => $projectId,
            'panel' => $panelId,
            'status' => $status,
            'tampil' => $riwayat ? 'riwayat' : null,
        ]);

        // Tab Aktif / Riwayat: filter dan pencarian ikut terbawa
        $tabUrl = fn(bool $r) => url('/berita-acara') .
            '?' .
            http_build_query(['tampil' => $r ? 'riwayat' : null] + $filterAktif + ($q !== '' ? ['q' => $q] : []));

        // Keterangan arsip di Riwayat, mis. "Diganti oleh budi, 26 Dec 2026 08:47"
        $arsipInfo = fn($ba) => $ba->trashed()
            ? ($ba->diganti_oleh_id ? 'Diganti' : 'Dihapus') .
                ' oleh ' .
                ($ba->pengarsip->username ?? '-') .
                ', ' .
                $ba->deleted_at->format('d M Y H:i')
            : null;

        // Tombol Print: semua BA sesuai filter yang sedang aktif (semua halaman)
        $printUrl =
            url('/berita-acara/print-banyak') . '?' . http_build_query($filterAktif + ($q !== '' ? ['q' => $q] : []));

        // Material per BA, urut item code
        $materialsOf = fn($ba) => $ba->materials->sortBy('item_code')->values();

        // Jumlah material yang langsung tampil di tabel; sisanya lihat di popup
        $maksTampil = 5;

        // Data untuk popup detail
        $payload = fn($ba) => [
            'id' => $ba->id,
            'judul' => 'Berita Acara Hull ' . ($ba->project->hull_no ?? '-'),
            'status' => $ba->status,
            'keterangan' => $ba->keterangan,
            // "Ft" hanya ditambahkan kalau ukurannya angka
            'ukuran' => is_numeric($ba->project->ukuran_kapal ?? null)
                ? $ba->project->ukuran_kapal . ' Ft'
                : $ba->project->ukuran_kapal ?? '-',
            'jenisKapal' => $ba->project->jenisKapal->nama_jenis_kapal ?? '-',
            'lokasi' => $lokasis->firstWhere('id', $ba->project->lokasi_id)?->nama_lokasi ?? '-',
            'panel' => $ba->panel->nama_panel ?? 'Semua panel',
            'oleh' => $ba->creator->username ?? '-',
            'tanggal' => $ba->created_at->format('d M Y H:i'),
            'fileName' => $ba->file_name,
            'pdf' => $ba->fileUrl(),
            'hapus' => url('/berita-acara/' . $ba->id),
            'summary' => url(
                '/summary?' . http_build_query(['lokasi' => $ba->project->lokasi_id, 'project' => $ba->project_id]),
            ),
            'breakdown' => url(
                '/breakdown?' .
                    http_build_query(
                        array_filter([
                            'lokasi' => $ba->project->lokasi_id,
                            'project' => $ba->project_id,
                            'panel' => $ba->panel_id,
                        ]),
                    ),
            ),
            'materials' => $materialsOf($ba)
                ->map(fn($m) => ['id' => (string) $m->id, 'code' => $m->item_code, 'desc' => $m->deskripsi])
                ->all(),
            // Riwayat: arsip null = BA masih aktif
            'arsip' => $ba->labelArsip(),
            'arsipInfo' => $arsipInfo($ba),
            'pengganti' => $ba->pengganti ? url('/berita-acara?ba=' . $ba->pengganti->id) : null,
            'pendahulu' => $ba->pendahulu ? url('/berita-acara?ba=' . $ba->pendahulu->id) : null,
            'projectId' => $ba->project_id,
            'panelId' => $ba->panel_id,
        ];

        $items = $list->getCollection();
        if ($openBa && !$items->contains('id', $openBa->id)) {
            $items = $items->push($openBa);
        }
        $data = $items->mapWithKeys(fn($b) => [$b->id => $payload($b)])->all();
    @endphp

    <style>
        /* Link kecil "Buka BA" di kolom File: biru + garis bawah, tanpa background */
        .ba-buka {
            display: inline-flex;
            flex-direction: column;
            align-items: center;
            gap: 2px;
            color: #1d4ed8;
            font-size: 11px;
            line-height: 1.1;
            cursor: pointer;
        }

        .ba-buka i {
            font-size: 13px;
            line-height: 1;
        }

        .ba-buka span {
            text-decoration: underline;
            text-underline-offset: 2px;
        }

        .ba-buka:hover {
            color: #1e3a8a;
        }

        .ba-filter {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.5rem;
        }

        .ba-filter>div,
        .ba-filter>a {
            flex: 1 1 0%;
            min-width: 7.5rem;
        }

        .ba-filter select,
        .ba-filter>a {
            height: 2.25rem;
            box-sizing: border-box;
        }

        @media (max-width: 639px) {
            .ba-filter {
                flex-direction: column;
                align-items: stretch;
                flex-wrap: nowrap;
            }

            .ba-filter>div,
            .ba-filter>a {
                flex: none;
                width: 100%;
                min-width: 0;
            }

            .ba-filter select {
                width: 100%;
                min-width: 0;
            }
        }
    </style>

    <div class="mx-auto min-w-0 max-w-7xl" x-data="baPopup({{ \Illuminate\Support\Js::from($data) }}, {{ $openBa?->id ?? 'null' }})">
        {{-- Header + tombol Print & Buat BA --}}
        <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="min-w-0">
                <h1 class="text-xl font-semibold tracking-tight text-slate-900 sm:text-2xl">Berita Acara</h1>
                <p class="mt-1 text-sm text-slate-500">Dokumen BA untuk material yang boros atau kurang request, lengkap
                    dengan keterangan dan file PDF.</p>
            </div>

            <div class="grid grid-cols-2 gap-2 sm:flex">
                {{-- Print semua BA sesuai filter (satu BA per halaman kertas) --}}
                @if ($list->isNotEmpty())
                    <a href="{{ $printUrl }}" target="_blank"
                        class="inline-flex items-center justify-center gap-2 rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition-colors hover:bg-slate-100">
                        <i class="bi bi-printer"></i> Print ({{ $list->total() }})
                    </a>
                @endif

                {{-- Log Activity: siapa menambah / mengubah / menghapus BA --}}
                @include('log-activity._tombol', ['modul' => 'Berita Acara'])

                {{-- Buka modal Buat BA; hull ikut filter yang sedang dipilih --}}
                <button type="button" @click="$dispatch('buat-ba', { project: {{ $projectId ?? 'null' }} })"
                    class="{{ $list->isEmpty() ? '' : 'col-span-2' }} inline-flex items-center justify-center gap-2 rounded-lg bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-slate-700">
                    <i class="bi bi-plus-lg"></i> Buat BA
                </button>
            </div>
        </div>

        {{-- Tab: BA aktif / Riwayat (BA yang sudah dihapus atau diganti) --}}
        <div class="mb-4 flex gap-2 border-b border-slate-200">
            @foreach ([[false, 'Aktif'], [true, 'Riwayat']] as [$r, $label])
                <a href="{{ $tabUrl($r) }}" class="px-3 py-2 text-sm font-semibold"
                    style="margin-bottom:-1px; border-bottom:2px solid {{ $riwayat === $r ? '#0f172a' : 'transparent' }}; color:{{ $riwayat === $r ? '#0f172a' : '#64748b' }};">
                    {{ $label }}</a>
            @endforeach
        </div>

        {{-- Filter: Lokasi -> Jenis Kapal -> Hull -> Panel -> Jenis BA -> Reset --}}
        <form method="GET" action="{{ url('/berita-acara') }}" class="ba-filter mb-4">
            @if ($riwayat)
                <input type="hidden" name="tampil" value="riwayat">
            @endif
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
                <select name="jenis_kapal" aria-label="Jenis kapal"
                    onchange="this.form.project.value=''; this.form.submit()" class="{{ $ctl }}">
                    <option value="">Semua jenis kapal</option>
                    @foreach ($jenisKapals as $jk)
                        <option value="{{ $jk->id }}" @selected($jk->id === $jenisKapalId)>{{ $jk->nama_jenis_kapal }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="{{ $cell }}">
                <select name="project" aria-label="Hull" onchange="this.form.submit()" class="{{ $ctl }}">
                    <option value="">Semua hull</option>
                    @foreach ($projects as $p)
                        <option value="{{ $p->id }}" @selected($p->id === $projectId)>
                            Hull {{ $p->hull_no }} ({{ $p->ukuran_kapal }} Ft)</option>
                    @endforeach
                </select>
            </div>

            <div class="{{ $cell }}">
                <select name="panel" aria-label="Panel" onchange="this.form.submit()" class="{{ $ctl }}">
                    <option value="">Semua panel</option>
                    @foreach ($panels as $pn)
                        <option value="{{ $pn->id }}" @selected($pn->id === $panelId)>{{ $pn->nama_panel }}</option>
                    @endforeach
                </select>
            </div>

            <div class="{{ $cell }}">
                <select name="status" aria-label="Jenis BA" onchange="this.form.submit()" class="{{ $ctl }}">
                    <option value="">Semua jenis BA</option>
                    @foreach ($statuses as $s)
                        <option value="{{ $s }}" @selected($status === $s)>{{ $s }}</option>
                    @endforeach
                </select>
            </div>

            <a href="{{ url('/berita-acara') . ($riwayat ? '?tampil=riwayat' : '') }}"
                class="{{ $cell }} inline-flex h-9 items-center justify-center rounded-md border px-3 text-xs font-semibold transition-colors {{ $filtered ? 'border-red-200 text-red-600 hover:bg-red-50' : 'border-slate-300 text-slate-500 hover:bg-slate-100' }}">
                Reset
            </a>

            <noscript><button type="submit"
                    class="h-9 rounded-md bg-slate-900 px-3 text-xs text-white">OK</button></noscript>
        </form>

        {{-- Cari --}}
        <form method="GET" action="{{ url('/berita-acara') }}" class="mb-4 w-full sm:max-w-sm">
            @foreach ($filterAktif as $k => $v)
                <input type="hidden" name="{{ $k }}" value="{{ $v }}">
            @endforeach
            <div class="relative">
                <i class="bi bi-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"></i>
                <input type="text" name="q" value="{{ $q }}" placeholder="Cari material / keterangan"
                    class="block w-full rounded-lg border border-slate-300 bg-white py-2 pl-9 pr-3 text-sm text-slate-900 placeholder:text-slate-400 focus:border-slate-900 focus:outline-none focus:ring-2 focus:ring-slate-900/10">
            </div>
        </form>

        @if ($list->isEmpty())
            <div class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center">
                <p class="text-sm text-slate-400">
                    {{ $filtered ? 'Tidak ada BA yang cocok dengan filter.' : ($riwayat ? 'Belum ada BA yang dihapus atau diganti.' : 'Belum ada Berita Acara.') }}
                </p>
                @unless ($filtered || $riwayat)
                    <button type="button" @click="$dispatch('buat-ba', {})"
                        class="mt-2 inline-block text-sm font-medium text-slate-900 underline">Buat BA pertama</button>
                @endunless
            </div>
        @else
            {{-- HP & tablet: kartu (klik untuk lihat detail) --}}
            <ul class="space-y-2.5 lg:hidden">
                @foreach ($list as $ba)
                    @php $mats = $materialsOf($ba); @endphp
                    <li class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                        <button type="button" @click="open({{ $ba->id }})" class="block w-full p-3.5 text-left">
                            {{-- Tanggal + jenis kapal + status --}}
                            <div class="flex items-center justify-between gap-2">
                                <p class="min-w-0 truncate text-xs text-slate-500">
                                    {{ $ba->created_at->format('d M Y') }}
                                    &middot; {{ $ba->project->jenisKapal->nama_jenis_kapal ?? '-' }}
                                </p>
                                <span class="shrink-0 whitespace-nowrap rounded px-2 py-0.5 text-[11px] font-bold uppercase"
                                    style="{{ $statStyle[$ba->status] ?? '' }}">{{ $ba->status }}</span>
                            </div>

                            @if ($ba->trashed())
                                <p class="mt-1 text-xs text-slate-500">{{ $arsipInfo($ba) }}</p>
                            @endif

                            {{-- Material (1 BA bisa banyak material) --}}
                            <p class="mt-2 text-[11px] font-semibold uppercase tracking-wide text-slate-400">
                                Material ({{ $mats->count() }})</p>
                            <ul class="mt-1 space-y-0.5">
                                @foreach ($mats->take($maksTampil) as $m)
                                    <li class="break-words text-sm leading-snug text-slate-800">
                                        <span class="font-semibold">{{ $m->item_code }}</span>
                                        <span class="text-slate-500">&middot; {{ $m->deskripsi }}</span>
                                    </li>
                                @endforeach
                                @if ($mats->count() > $maksTampil)
                                    <li class="text-xs font-medium text-slate-500">
                                        +{{ $mats->count() - $maksTampil }} material lainnya</li>
                                @endif
                            </ul>

                            {{-- Keterangan --}}
                            <p class="mt-2 break-words text-sm leading-snug text-slate-700">
                                {{ \Illuminate\Support\Str::limit($ba->keterangan, 120) }}</p>

                            <p class="mt-2 text-[11px] text-slate-400">Dibuat oleh
                                {{ $ba->creator->username ?? '-' }}</p>
                        </button>

                        <a href="{{ $ba->fileUrl() }}" target="_blank"
                            class="block border-t border-slate-100 py-2.5 text-center text-xs font-semibold text-slate-700 hover:bg-slate-50">
                            <i class="bi bi-file-earmark-pdf"></i> Buka PDF
                        </a>
                    </li>
                @endforeach
            </ul>

            {{-- Desktop: tabel --}}
            <div class="hidden overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm lg:block">
                <table class="min-w-full border-separate border-spacing-0 text-sm">
                    <thead class="text-xs font-semibold uppercase tracking-wider text-slate-600">
                        <tr>
                            <th class="border-b border-slate-200 bg-slate-50 px-4 py-3 text-left">Tanggal</th>
                            <th class="border-b border-slate-200 bg-slate-50 px-4 py-3 text-left">Jenis Kapal</th>
                            <th class="min-w-[18rem] border-b border-slate-200 bg-slate-50 px-4 py-3 text-left">Material
                            </th>
                            <th class="border-b border-slate-200 bg-slate-50 px-4 py-3 text-center">Status</th>
                            <th class="min-w-[14rem] border-b border-slate-200 bg-slate-50 px-4 py-3 text-left">
                                Keterangan</th>
                            <th class="border-b border-slate-200 bg-slate-50 px-4 py-3 text-left">Dibuat oleh</th>
                            <th class="border-b border-slate-200 bg-slate-50 px-4 py-3 text-center">File</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($list as $ba)
                            @php $mats = $materialsOf($ba); @endphp
                            <tr class="cursor-pointer hover:bg-slate-50" @click="open({{ $ba->id }})">
                                <td
                                    class="whitespace-nowrap border-b border-slate-100 px-4 py-2.5 align-top text-slate-600">
                                    {{ $ba->created_at->format('d M Y') }}</td>
                                <td
                                    class="whitespace-nowrap border-b border-slate-100 px-4 py-2.5 align-top text-slate-800">
                                    {{ $ba->project->jenisKapal->nama_jenis_kapal ?? '-' }}</td>
                                {{-- Material (1 BA bisa banyak material) --}}
                                <td class="border-b border-slate-100 px-4 py-2.5 align-top">
                                    <ul class="space-y-0.5">
                                        @foreach ($mats->take($maksTampil) as $m)
                                            <li class="text-xs leading-snug text-slate-800">
                                                <span class="font-semibold">{{ $m->item_code }}</span>
                                                <span class="text-slate-500">&middot; {{ $m->deskripsi }}</span>
                                            </li>
                                        @endforeach
                                        @if ($mats->count() > $maksTampil)
                                            <li class="text-xs font-medium text-slate-500">
                                                +{{ $mats->count() - $maksTampil }} material lainnya</li>
                                        @endif
                                    </ul>
                                </td>
                                <td class="whitespace-nowrap border-b border-slate-100 px-4 py-2.5 text-center align-top">
                                    <span class="inline-block rounded px-2 py-0.5 text-[11px] font-bold uppercase"
                                        style="{{ $statStyle[$ba->status] ?? '' }}">{{ $ba->status }}</span>
                                    @if ($ba->trashed())
                                        <div class="mt-1 text-xs text-slate-500" title="{{ $arsipInfo($ba) }}">
                                            {{ $ba->diganti_oleh_id ? 'Diganti' : 'Dihapus' }}</div>
                                    @endif
                                </td>
                                <td class="border-b border-slate-100 px-4 py-2.5 align-top text-slate-700">
                                    {{ \Illuminate\Support\Str::limit($ba->keterangan, 100) }}</td>
                                <td
                                    class="whitespace-nowrap border-b border-slate-100 px-4 py-2.5 align-top text-slate-600">
                                    {{ $ba->creator->username ?? '-' }}</td>
                                <td @click.stop
                                    class="whitespace-nowrap border-b border-slate-100 px-4 py-2.5 text-center align-top text-xs font-semibold">
                                    <a href="{{ $ba->fileUrl() }}" target="_blank" title="Buka file PDF BA"
                                        class="ba-buka">
                                        <i class="bi bi-file-earmark-pdf"></i>
                                        <span>Buka BA</span>
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $list->links() }}</div>
        @endif

        {{-- Popup detail BA --}}
        <dialog x-ref="dlg" @click="if ($event.target === $refs.dlg) close()" @close="onClosed()"
            class="w-[calc(100%-1.5rem)] max-w-xl rounded-xl p-0 shadow-xl backdrop:bg-black/40"
            style="border:0; position:fixed; top:50%; left:50%; margin:0; transform:translate(-50%,-50%); max-height:88vh; overflow:hidden;">
            <template x-if="cur">
                <div class="flex max-h-[88vh] flex-col">
                    {{-- Kepala --}}
                    <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-4 py-3">
                        <div class="min-w-0">
                            <p class="break-words text-base font-semibold text-slate-900" x-text="cur.judul"></p>
                            <p class="mt-0.5 text-xs text-slate-500">
                                <span x-text="cur.oleh"></span> &middot; <span x-text="cur.tanggal"></span>
                            </p>
                        </div>
                        <div class="flex shrink-0 items-center gap-2">
                            <span class="rounded px-2 py-0.5 text-[11px] font-bold uppercase"
                                :style="statStyle[cur.status] || ''" x-text="cur.status"></span>
                            <button type="button" @click="close()" aria-label="Tutup"
                                class="grid size-8 place-items-center rounded-md text-slate-400 hover:bg-slate-100 hover:text-slate-700">
                                <i class="bi bi-x-lg"></i>
                            </button>
                        </div>
                    </div>

                    {{-- Isi --}}
                    <div class="space-y-4 overflow-y-auto px-4 py-4">
                        {{-- Info riwayat --}}
                        <div x-show="cur.arsip || cur.pendahulu"
                            class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-600">
                            <p x-show="cur.arsip">
                                <span x-text="cur.arsipInfo"></span>
                                <a x-show="cur.pengganti" :href="cur.pengganti"
                                    class="font-semibold text-slate-900 underline">Lihat BA penggantinya</a>
                            </p>
                            <p x-show="!cur.arsip && cur.pendahulu">
                                BA ini hasil update.
                                <a :href="cur.pendahulu" class="font-semibold text-slate-900 underline">Lihat BA
                                    sebelumnya</a>
                            </p>
                        </div>

                        <dl class="grid grid-cols-2 gap-x-4 gap-y-3 text-sm">
                            <div class="min-w-0">
                                <dt class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Ukuran Kapal
                                </dt>
                                <dd class="mt-0.5 break-words font-medium text-slate-900" x-text="cur.ukuran"></dd>
                            </div>
                            <div class="min-w-0">
                                <dt class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Jenis Kapal
                                </dt>
                                <dd class="mt-0.5 break-words font-medium text-slate-900" x-text="cur.jenisKapal"></dd>
                            </div>
                            <div class="min-w-0">
                                <dt class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Lokasi</dt>
                                <dd class="mt-0.5 break-words font-medium text-slate-900" x-text="cur.lokasi"></dd>
                            </div>
                            <div class="min-w-0">
                                <dt class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Panel</dt>
                                <dd class="mt-0.5 break-words font-medium text-slate-900" x-text="cur.panel"></dd>
                            </div>
                        </dl>

                        <div>
                            <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Keterangan</p>
                            <p class="mt-1 whitespace-pre-line break-words text-sm leading-relaxed text-slate-800"
                                x-text="cur.keterangan"></p>
                        </div>

                        <div class="overflow-hidden rounded-lg border border-slate-200">
                            <div class="bg-slate-50 px-3 py-2">
                                <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-600">Material</p>
                            </div>
                            <ul class="max-h-56 divide-y divide-slate-100 overflow-y-auto">
                                <template x-for="(m, i) in cur.materials" :key="i">
                                    <li class="flex items-start gap-2.5 px-3 py-2">
                                        <span class="w-5 shrink-0 pt-0.5 text-xs text-slate-400"
                                            x-text="(i + 1) + '.'"></span>
                                        <div class="min-w-0">
                                            <p class="text-sm font-semibold text-slate-900" x-text="m.code"></p>
                                            <p class="break-words text-xs text-slate-600" x-text="m.desc"></p>
                                        </div>
                                    </li>
                                </template>
                            </ul>
                        </div>

                        <p class="truncate text-xs text-slate-500">File: <span x-text="cur.fileName"></span></p>
                    </div>

                    {{-- Aksi --}}
                    <div class="space-y-2 border-t border-slate-200 bg-slate-50 px-4 py-3">
                        <a :href="cur.pdf" target="_blank"
                            class="flex items-center justify-center gap-2 rounded-lg bg-slate-900 px-3 py-2.5 text-sm font-semibold text-white hover:bg-slate-700">
                            <i class="bi bi-file-earmark-pdf"></i> Buka PDF
                        </a>
                        <div class="grid grid-cols-2 gap-2">
                            <a :href="cur.summary"
                                class="inline-flex items-center justify-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100">
                                <i class="bi bi-bar-chart-line"></i> Lihat Summary
                            </a>
                            <a :href="cur.breakdown"
                                class="inline-flex items-center justify-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100">
                                <i class="bi bi-table"></i> Lihat Breakdown
                            </a>
                        </div>

                        {{-- BA di Riwayat hanya bisa dilihat --}}
                        <div x-show="!cur.arsip" class="flex items-center justify-between gap-2">
                            <button type="button" @click="update()"
                                class="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100">
                                <i class="bi bi-pencil"></i> Update BA
                            </button>
                            @if ($isSuperadmin)
                                <button type="button" @click="$refs.hapusDialog.showModal()"
                                    class="inline-flex items-center gap-2 rounded-lg border border-red-200 bg-white px-3 py-1.5 text-xs font-semibold text-red-600 hover:bg-red-50">
                                    <i class="bi bi-trash"></i> Hapus BA
                                </button>
                            @endif
                        </div>
                    </div>
                </div>
            </template>
        </dialog>

        @if ($isSuperadmin)
            {{-- Konfirmasi hapus: hanya bisa ditutup lewat tombol Batal / Ya, hapus --}}
            <dialog x-ref="hapusDialog" closedby="none"
                @cancel.prevent @keydown.escape.prevent
                class="rounded-xl p-0 shadow-xl backdrop:bg-black/40"
                style="border:0; position:fixed; top:50%; left:50%; margin:0; transform:translate(-50%,-50%); width:calc(100% - 2rem); max-width:24rem;">
                <form method="POST" :action="cur ? cur.hapus : ''" @submit="$refs.hapusTombol.disabled = true"
                    class="p-5 text-center">
                    @csrf
                    @method('DELETE')
                    <div class="mx-auto grid place-items-center rounded-full bg-red-50 text-red-600"
                        style="width:3rem; height:3rem; font-size:1.5rem;">
                        <i class="bi bi-trash"></i>
                    </div>
                    <h3 class="mt-3 text-base font-semibold text-slate-900">Hapus Berita Acara ini?</h3>
                    <p class="mt-1 break-words text-sm font-medium text-slate-700" x-text="cur ? cur.judul : ''"></p>
                    <p class="mt-1 text-sm text-slate-500">
                        Material di BA ini jadi tidak punya BA lagi di Summary dan Breakdown. BA dan PDF-nya tetap bisa
                        dilihat di tab Riwayat.
                    </p>
                    <div class="mt-5 grid grid-cols-2 gap-2">
                        <button type="button" @click="$refs.hapusDialog.close()"
                            class="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-100">
                            Batal
                        </button>
                        <button type="submit" x-ref="hapusTombol"
                            class="rounded-lg px-4 py-2.5 text-sm font-semibold text-white" style="background:#dc2626;">
                            Ya, hapus
                        </button>
                    </div>
                </form>
            </dialog> @endif
                </div>

                {{-- Modal Buat Berita Acara (setelah simpan, popup detail BA baru langsung terbuka) --}}
                @include('berita-acara._modal', ['after' => 'detail'])

                <script>
                    function baPopup(data, openId) {
                        return {
                            data: data,
                            cur: null,
                            statStyle: {
                                'BOROS': 'background:#dc2626;color:#fff;',
                                'KURANG REQ': 'background:#fde047;color:#0f172a;',
                            },

                            init() {
                                // Dibuka otomatis kalau ada ?ba=ID (setelah simpan, atau dari link Summary/Breakdown)
                                if (openId && this.data[openId]) {
                                    this.$nextTick(() => this.open(openId));
                                }
                            },

                            open(id) {
                                this.cur = this.data[id] || null;
                                if (this.cur && !this.$refs.dlg.open) {
                                    this.$nextTick(() => this.$refs.dlg.showModal());
                                }
                            },

                            close() {
                                this.$refs.dlg.close();
                            },

                            // Buka modal Buat BA dalam mode Update, terisi data BA ini
                            update() {
                                const c = this.cur;
                                this.close();
                                this.$dispatch('buat-ba', {
                                    project: c.projectId,
                                    ganti: {
                                        id: c.id,
                                        status: c.status,
                                        keterangan: c.keterangan,
                                        fileName: c.fileName,
                                        panel: c.panelId,
                                        materials: c.materials,
                                    },
                                });
                            },

                            // Parameter ?ba dibuang dari alamat supaya refresh tidak membuka popup lagi
                            onClosed() {
                                const u = new URL(window.location.href);
                                if (u.searchParams.has('ba')) {
                                    u.searchParams.delete('ba');
                                    window.history.replaceState(null, '', u.pathname + u.search);
                                }
                            },
                        };
                    }
                </script>
            @endsection
