@extends('layouts.app')

@section('title', 'Breakdown')

@section('content')
    @php
        $fmt = fn($n) => rtrim(rtrim(number_format((float) $n, 3, ',', '.'), '0'), ',');
        $pct = fn($r) => $r->persen === null ? '-' : $fmt($r->persen) . '%';

        // Label MR: tanggal + jam, atau "ke-N" kalau jam 00:00 dan ada beberapa MR sehari
        $lblDate = fn($mr) => strtoupper($mr->tanggal_request->format('d M Y'));
        $sameDay = $allMrs->groupBy(fn($m) => $m->tanggal_request->format('Y-m-d'));
        $lblTime = function ($mr) use ($sameDay) {
            $t = $mr->tanggal_request->format('H:i');
            if ($t !== '00:00') {
                return $t;
            }
            $g = $sameDay[$mr->tanggal_request->format('Y-m-d')];
            return $g->count() > 1 ? 'ke-' . ($g->search(fn($x) => $x->id === $mr->id) + 1) : '';
        };
        $label = fn($mr) => trim($lblDate($mr) . ' ' . $lblTime($mr));

        // Label remark: "MR 17 DEC" (tanpa jam)
        $dayLabel = fn($tanggal) => 'MR ' . strtoupper($tanggal->format('d M'));

        // Nama jenis yang sedang difilter (kosong = belum dipilih)
        $jenisNama = $jenisId ? $jenisMtos->firstWhere('id', $jenisId)?->nama_jenis_mto : null;

        // Jenis yang punya MTO di hull ini
        $jenisHull = $jenisPilihan->where('ada', true)->values();
        $base = [
            'lokasi' => $lokasiId,
            'project' => $project->id ?? null,
            'mr' => $selectedMr->id ?? null,
            'panel' => $panelId,
            'q' => $q !== '' ? $q : null,
            'hull_status' => $hullStatus,
            'jenis' => $jenisId,
        ];

        // Hanya role production yang boleh ubah status hull
        $canEdit = auth()->user()->role === 'production';

        // Warna badge status hull: open hijau, ongoing kuning, closed abu-abu
        $hullStyle = [
            'open' => 'background:#bbf7d0;color:#14532d;',
            'ongoing' => 'background:#fde68a;color:#78350f;',
            'closed' => 'background:#cbd5e1;color:#1e293b;',
        ];

        // Warna badge (inline style supaya tidak tergantung build Tailwind)
        $statStyle = [
            'BOROS' => 'background:#dc2626;color:#fff;',
            'KURANG REQ' => 'background:#fde047;color:#0f172a;',
            'SESUAI MTO' => 'color:#475569;',
        ];
        $tiles = [
            'KURANG REQ' => ['Kurang Req', '#d97706'],
            'SESUAI MTO' => ['Sesuai MTO', '#047857'],
            'BOROS' => ['Boros', '#dc2626'],
        ];

        $ctl =
            'h-9 w-full min-w-0 rounded-md border border-slate-300 bg-white px-2 text-xs text-slate-900 focus:border-slate-900 focus:outline-none focus:ring-2 focus:ring-slate-900/10';
        $cell = 'min-w-[7.5rem] flex-1';
        // Kolom Rev selalu tampil, walaupun baru ada Rev 0
        $showRevs = $revisions->isNotEmpty();
        $check =
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="inline-block h-3.5 w-3.5"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 010 1.4l-7.5 7.5a1 1 0 01-1.4 0L3.3 9.7a1 1 0 111.4-1.4l3.8 3.8 6.8-6.8a1 1 0 011.4 0z" clip-rule="evenodd"/></svg>';
        $filtered = (bool) ($lokasiId || $panelId || $status || $q !== '' || $hullStatus || $jenisId);

        // BA yang berlaku untuk satu baris: BA panel itu + BA "Semua panel" (panel_id kosong)
        $basFor = fn($r) => collect($baMap[$r->material_id] ?? [])
            ->filter(fn($b) => $b['panel_id'] === null || $b['panel_id'] === (int) $r->panel_id)
            ->values()
            ->all();
        // Kunci popup: material yang sama di panel berbeda punya popup sendiri
        $pk = fn($r) => (int) $r->panel_id . '-' . $r->material_id;

        // Link ke halaman Material Request (hull + material), dipakai di popup status
        $mrUrl = fn($r) => url(
            '/material-requests?' .
                http_build_query([
                    'project' => $project->id,
                    'material' => $r->material_id,
                ]),
        );

        // Data popup status per baris (panel + material): angka, link request, dan daftar Berita Acara-nya
        $popup = $list
            ->mapWithKeys(
                fn($r) => [
                    $pk($r) => [
                        'code' => $r->item_code,
                        'desc' => $r->deskripsi,
                        'panel' => $r->panel,
                        'status' => $r->status,
                        'mto' => $fmt($r->qty_mto),
                        'req' => $fmt($r->qty_req),
                        'sisa' => $fmt($r->sisa),
                        'persen' => $pct($r),
                        'minus' => $r->sisa < 0,
                        'over' => $r->persen !== null && $r->persen > 100,
                        'mr' => $mrUrl($r),
                        // Tombol "Buat BA" hanya untuk Boros / Kurang Req
                        'buat' => in_array($r->status, ['BOROS', 'KURANG REQ'], true)
                            ? url(
                                '/berita-acara/create?' .
                                    http_build_query(
                                        array_filter([
                                            'project' => $project->id,
                                            'panel' => $r->panel_id ?: null,
                                            'material' => $r->material_id,
                                            'status' => $r->status,
                                        ]),
                                    ),
                            )
                            : null,
                        'bas' => $basFor($r),
                    ],
                ],
            )
            ->all();
    @endphp

    {{-- Filter: HP dua kolom, web satu baris --}}
    <style>
        .bd-filter {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.5rem;
        }

        .bd-filter>div,
        .bd-filter>a {
            flex: 1 1 0%;
            min-width: 7.5rem;
        }

        .bd-filter select,
        .bd-filter>a {
            height: 2.25rem;
            box-sizing: border-box;
        }

        @media (max-width: 639px) {
            .bd-filter {
                display: grid;
                grid-template-columns: 1fr 1fr;
            }

            .bd-filter>div,
            .bd-filter>a {
                width: 100%;
                min-width: 0;
            }

            .bd-filter select {
                width: 100%;
                min-width: 0;
            }
        }
    </style>

    <div class="mx-auto min-w-0 max-w-7xl" x-data="statusPopup({{ \Illuminate\Support\Js::from($popup) }})">
        {{-- Header + tombol Print --}}
        <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="min-w-0">
                <h1 class="text-xl font-semibold tracking-tight text-slate-900 sm:text-2xl">Breakdown</h1>
            </div>

            @if ($project && $aktifIds)
                <a href="{{ url('/breakdown/' . $project->id . '/print?' . http_build_query(array_filter(['mr' => $selectedMr->id ?? null, 'panel' => $panelId, 'status' => $status, 'q' => $q !== '' ? $q : null, 'jenis' => $jenisId]))) }}"
                    target="_blank"
                    class="inline-flex w-full items-center justify-center gap-2 rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition-colors hover:bg-slate-100 sm:w-auto">
                    <i class="bi bi-printer"></i> Print
                </a>
            @endif
        </div>

        {{-- Filter --}}
        <form method="GET" action="{{ url('/breakdown') }}" class="bd-filter mb-3">
            @if ($status)
                <input type="hidden" name="status" value="{{ $status }}">
            @endif
            <div class="{{ $cell }}">
                <select name="lokasi" aria-label="Lokasi"
                    onchange="this.form.project.value=''; if (this.form.mr) this.form.mr.value=''; this.form.submit()"
                    class="{{ $ctl }}">
                    <option value="">Semua lokasi</option>
                    @foreach ($lokasis as $l)
                        <option value="{{ $l->id }}" @selected($l->id === $lokasiId)>{{ $l->nama_lokasi }}</option>
                    @endforeach
                </select>
            </div>

            <div class="{{ $cell }}">
                <select name="project" aria-label="Hull"
                    onchange="if (this.form.mr) this.form.mr.value=''; this.form.submit()" class="{{ $ctl }}">
                    @forelse ($projects as $p)
                        <option value="{{ $p->id }}" @selected($project && $p->id === $project->id)>
                            Hull {{ $p->hull_no }} ({{ $p->ukuran_kapal }} Ft)</option>
                    @empty
                        <option value="">Tidak ada hull</option>
                    @endforelse
                </select>
            </div>

            {{-- Filter status hull: default Open & Ongoing, Closed hanya kalau dipilih --}}
            <div class="{{ $cell }}">
                <select name="hull_status" aria-label="Filter status hull"
                    onchange="this.form.project.value=''; if (this.form.mr) this.form.mr.value=''; this.form.submit()"
                    class="{{ $ctl }}">
                    <option value="" @selected(!$hullStatus)>Open &amp; Ongoing</option>
                    @foreach ($hullStatuses as $k => $v)
                        <option value="{{ $k }}" @selected($hullStatus === $k)>{{ $v }}</option>
                    @endforeach
                </select>
            </div>

            {{-- Jenis MTO wajib dipilih. Tidak direset saat ganti hull (data master) --}}
            <div class="{{ $cell }}">
                <select name="jenis" aria-label="Jenis MTO"
                    onchange="if (this.form.mr) this.form.mr.value=''; this.form.submit()" class="{{ $ctl }}"
                    @if (!$jenisId) style="border-color:#d97706;" @endif>
                    <option value="">Pilih jenis MTO</option>
                    @foreach ($jenisPilihan as $j)
                        <option value="{{ $j['id'] }}" @selected((int) $j['id'] === $jenisId)>{{ $j['nama'] }}</option>
                    @endforeach
                </select>
            </div>

            {{-- MR: semua (default), atau akumulasi dari MR pertama sampai MR yang dipilih --}}
            @if ($allMrs->isNotEmpty())
                <div class="{{ $cell }}">
                    <select name="mr" aria-label="MR" onchange="this.form.submit()" class="{{ $ctl }}">
                        <option value="">Semua MR ({{ $allMrs->count() }})</option>
                        @foreach ($allMrs as $m)
                            <option value="{{ $m->id }}" @selected($selectedMr && $selectedMr->id === $m->id)>
                                Sampai MR {{ $label($m) }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div class="{{ $cell }}">
                <select name="panel" aria-label="Panel" onchange="this.form.submit()" class="{{ $ctl }}">
                    <option value="">Semua panel</option>
                    @foreach ($panels as $pn)
                        <option value="{{ $pn->id }}" @selected($pn->id === $panelId)>{{ $pn->nama_panel }}</option>
                    @endforeach
                </select>
            </div>

            <a href="{{ url('/breakdown') }}"
                class="{{ $cell }} inline-flex h-9 items-center justify-center rounded-md border px-3 text-xs font-semibold transition-colors {{ $filtered ? 'border-red-200 text-red-600 hover:bg-red-50' : 'border-slate-300 text-slate-500 hover:bg-slate-100' }}">
                Reset
            </a>

            {{-- Status hull terpilih: badge berwarna. Production bisa klik untuk ubah --}}
            @if ($project)
                @php $cur = $project->status ?? 'open'; @endphp
                <div class="{{ $cell }}">
                    @if ($canEdit)
                        <button type="button" onclick="document.getElementById('statusDialog').showModal()"
                            title="Klik untuk ubah status"
                            class="inline-flex h-9 w-full items-center justify-center gap-1.5 whitespace-nowrap rounded-md px-3 text-sm font-bold"
                            style="{{ $hullStyle[$cur] ?? $hullStyle['open'] }}">
                            {{ $hullStatuses[$cur] ?? 'Open' }} <span class="text-xs opacity-70">&#9998;</span>
                        </button>
                    @else
                        <span
                            class="inline-flex h-9 w-full items-center justify-center whitespace-nowrap rounded-md px-3 text-sm font-bold"
                            style="{{ $hullStyle[$cur] ?? $hullStyle['open'] }}">
                            {{ $hullStatuses[$cur] ?? 'Open' }}
                        </span>
                    @endif
                </div>
            @endif

            <noscript><button type="submit"
                    class="h-9 rounded-md bg-slate-900 px-3 text-xs text-white">OK</button></noscript>
        </form>

        {{-- Popup ubah status hull (hanya production) --}}
        @if ($project && $canEdit)
            <dialog id="statusDialog" class="w-64 rounded-lg p-0 shadow-xl backdrop:bg-black/40"
                style="border:0; position:fixed; top:50%; left:50%; margin:0; transform:translate(-50%,-50%);"
                onclick="if (event.target === this) this.close()">
                <form method="POST" action="{{ url('/summary/' . $project->id . '/status') }}" class="p-4">
                    @csrf
                    @method('PATCH')
                    <h3 class="text-sm font-semibold text-slate-900">Status Hull {{ $project->hull_no }}</h3>

                    <div class="mt-3 space-y-1.5">
                        @foreach ($hullStatuses as $k => $v)
                            <label
                                class="flex cursor-pointer items-center gap-2.5 rounded-md border border-slate-200 px-2.5 py-2 hover:bg-slate-50">
                                <input type="radio" name="status" value="{{ $k }}"
                                    @checked(($project->status ?? 'open') === $k)>
                                <span class="rounded px-2 py-0.5 text-sm font-bold"
                                    style="{{ $hullStyle[$k] }}">{{ $v }}</span>
                            </label>
                        @endforeach
                    </div>

                    <div class="mt-3 flex justify-end gap-2">
                        <button type="button" onclick="this.closest('dialog').close()"
                            class="h-8 rounded-md border border-slate-300 px-3 text-xs text-slate-600 hover:bg-slate-100">Batal</button>
                        <button type="submit"
                            class="h-8 rounded-md bg-slate-900 px-3 text-xs font-semibold text-white hover:bg-slate-700">Simpan</button>
                    </div>
                </form>
            </dialog>
        @endif

        @if (!$project)
            <div class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500">
                Belum ada project{{ $lokasiId ? ' di lokasi ini' : '' }}.</div>
        @elseif (!$aktifIds)
            {{-- Jenis belum dipilih, atau jenis itu belum punya MTO aktif di hull ini --}}
            <div class="rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center">
                <p class="text-sm font-semibold text-slate-900">
                    @if (!$jenisId)
                        Pilih jenis MTO untuk melihat Breakdown Hull {{ $project->hull_no }}
                    @else
                        Hull {{ $project->hull_no }} belum punya MTO Breakdown {{ $jenisNama }} yang aktif
                    @endif
                </p>

                @if ($jenisHull->isNotEmpty())
                    <p class="mt-1 text-sm text-slate-500">Jenis MTO yang ada di hull ini:</p>
                    <div class="mt-3 flex flex-wrap justify-center gap-2">
                        @foreach ($jenisHull->take(12) as $j)
                            <a href="{{ url('/breakdown?' . http_build_query(array_filter(['lokasi' => $lokasiId, 'project' => $project->id, 'hull_status' => $hullStatus, 'panel' => $panelId, 'jenis' => $j['id']]))) }}"
                                class="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-100">
                                {{ $j['nama'] }}
                                <span class="text-xs font-normal text-slate-500">{{ $j['info'] }}</span>
                            </a>
                        @endforeach
                    </div>
                    @if ($jenisHull->count() > 12)
                        <p class="mt-2 text-xs text-slate-500">dan {{ $jenisHull->count() - 12 }} jenis lainnya, pilih
                            lewat dropdown Jenis MTO di atas</p>
                    @endif
                @else
                    <a href="{{ url('/mto/breakdown?project=' . $project->id) }}"
                        class="mt-2 inline-block text-sm font-medium text-slate-900 underline">Buka halaman MTO</a>
                @endif
            </div>
        @else
            {{-- Satu baris: tab jenis MTO di kiri (2 sampai 6 jenis), cari dan jumlah per status di kanan (klik untuk filter) --}}
            @php $tampilTab = $jenisHull->count() > 1 && $jenisHull->count() <= 6; @endphp
            <div
                class="mb-3 flex flex-col gap-x-6 sm:flex-row sm:items-center sm:justify-between {{ $tampilTab ? 'border-b border-slate-200' : '' }}">
                @if ($tampilTab)
                    <div class="flex min-w-0 gap-4 overflow-x-auto overflow-y-hidden" x-init="$el.querySelector('[aria-current]')?.scrollIntoView({ block: 'nearest', inline: 'nearest' })">
                        @foreach ($jenisHull as $j)
                            @php $dipilih = (int) $j['id'] === $jenisId; @endphp
                            <a href="{{ url('/breakdown?' . http_build_query(array_filter(['lokasi' => $lokasiId, 'project' => $project->id, 'hull_status' => $hullStatus, 'panel' => $panelId, 'jenis' => $j['id']]))) }}"
                                @if ($dipilih) aria-current="page" @endif
                                class="shrink-0 whitespace-nowrap border-b-2 px-1 py-2 text-base {{ $dipilih ? 'border-brand-700 font-semibold text-brand-700' : 'border-transparent font-medium text-slate-700 hover:text-slate-900' }}">
                                {{ $j['nama'] }}
                            </a>
                        @endforeach
                    </div>
                @endif

                <div class="flex flex-wrap items-center gap-1.5 py-1.5">
                    <form method="GET" action="{{ url('/breakdown') }}" class="relative w-full sm:w-56">
                        @foreach (array_filter(['lokasi' => $lokasiId, 'project' => $project->id, 'mr' => $selectedMr->id ?? null, 'panel' => $panelId, 'status' => $status, 'hull_status' => $hullStatus, 'jenis' => $jenisId]) as $k => $v)
                            <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                        @endforeach
                        <i class="bi bi-search absolute left-2.5 top-1/2 -translate-y-1/2 text-xs text-slate-400"></i>
                        <input type="text" name="q" value="{{ $q }}"
                            placeholder="Cari kode / material" aria-label="Cari kode / material"
                            class="block w-full rounded-md border border-slate-300 bg-white py-1.5 pl-8 pr-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20">
                    </form>

                    @foreach ($tiles as $key => [$name, $color])
                        <a href="{{ url('/breakdown?' . http_build_query($base + ['status' => $status === $key ? null : $key])) }}"
                            @if ($status === $key) aria-pressed="true" title="Klik lagi untuk menampilkan semua" @endif
                            class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-md border px-2 py-1 text-xs text-slate-600 {{ $status === $key ? 'border-slate-900 bg-slate-100 font-semibold' : 'border-slate-300 bg-white hover:bg-slate-50' }}">
                            {{ $name }} <b style="color: {{ $color }}">{{ $counts[$key] }}</b>
                            @if ($status === $key)
                                <i class="bi bi-x-lg text-[10px]"></i>
                            @endif
                        </a>
                    @endforeach
                </div>
            </div>

            @if ($list->isEmpty())
                <div
                    class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-400">
                    Tidak ada data yang cocok.</div>
            @else
                {{-- HP & tablet: kartu --}}
                <ul class="space-y-2.5 lg:hidden">
                    @foreach ($list as $r)
                        @php $adaBa = count($basFor($r)) > 0; @endphp
                        <li class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                            <div class="p-3.5">
                                {{-- Kode + panel + badge status (klik untuk popup detail dan BA) --}}
                                <div class="flex items-center justify-between gap-2">
                                    <p class="min-w-0 truncate text-xs font-semibold tracking-wide text-slate-500">
                                        {{ $r->item_code }} &middot; {{ $r->panel }}</p>
                                    <button type="button" @click="open('{{ $pk($r) }}')"
                                        title="Lihat detail status"
                                        class="inline-flex shrink-0 items-center gap-1 whitespace-nowrap rounded px-2 py-0.5 text-[11px] font-bold uppercase hover:underline"
                                        style="{{ $statStyle[$r->status] }}">
                                        @if ($adaBa)
                                            <i class="bi bi-file-earmark-text"></i>
                                        @endif
                                        {{ $r->status }} &rsaquo;
                                    </button>
                                </div>

                                <p class="mt-1 break-words text-sm font-medium leading-snug text-slate-900">
                                    {{ $r->deskripsi }}</p>

                                {{-- MTO / Req / Sisa / Persentase --}}
                                <dl class="mt-3 grid grid-cols-4 divide-x divide-slate-200 rounded-lg bg-slate-50 py-2">
                                    <div class="min-w-0 px-1 text-center">
                                        <dt class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">MTO
                                        </dt>
                                        <dd class="break-words text-base font-bold leading-tight text-slate-900">
                                            {{ $fmt($r->qty_mto) }}</dd>
                                    </div>
                                    <div class="min-w-0 px-1 text-center">
                                        <dt class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">Req
                                        </dt>
                                        <dd class="break-words text-base font-bold leading-tight text-slate-900">
                                            {{ $fmt($r->qty_req) }}</dd>
                                    </div>
                                    <div class="min-w-0 px-1 text-center">
                                        <dt class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">Sisa
                                        </dt>
                                        <dd
                                            class="break-words text-base font-bold leading-tight {{ $r->sisa < 0 ? 'text-red-600' : 'text-slate-900' }}">
                                            {{ $fmt($r->sisa) }}</dd>
                                    </div>
                                    <div class="min-w-0 px-1 text-center">
                                        <dt class="text-[9px] font-semibold uppercase tracking-wide text-slate-500">
                                            Persentase</dt>
                                        <dd
                                            class="break-words text-base font-bold leading-tight {{ $r->persen !== null && $r->persen > 100 ? 'text-red-600' : 'text-slate-900' }}">
                                            {{ $pct($r) }}</dd>
                                    </div>
                                </dl>

                                {{-- MTO per revisi --}}
                                @if ($showRevs)
                                    <div class="mt-3">
                                        <p class="mb-1 text-[10px] font-semibold uppercase tracking-wide text-slate-400">
                                            MTO per revisi</p>
                                        <div class="flex flex-wrap items-center gap-1.5 text-xs">
                                            @foreach ($revisions as $rv)
                                                <span
                                                    class="inline-flex max-w-full items-center gap-1 whitespace-nowrap rounded-md border border-slate-200 px-2 py-1 font-semibold text-slate-700"
                                                    style="{{ in_array($rv->id, $aktifIds, true) ? 'box-shadow: inset 0 -2px 0 #059669;' : '' }}">
                                                    @if (in_array($rv->id, $aktifIds, true))
                                                        <span class="text-emerald-700">{!! $check !!}</span>
                                                    @endif
                                                    Rev {{ $rv->revisi }}: {{ $fmt($r->revs[$rv->id] ?? 0) }}
                                                </span>
                                            @endforeach
                                        </div>
                                    </div>
                                @endif
                            </div>

                            {{-- Remark: hari request (tanpa jam) --}}
                            @if (count($r->days) > 0)
                                <details class="group border-t border-slate-100 text-xs">
                                    <summary
                                        class="flex cursor-pointer list-none items-center justify-between gap-2 bg-slate-50 px-3.5 py-2.5 font-semibold text-slate-900">
                                        <span>Remark ({{ count($r->days) }} hari)</span>
                                        <i
                                            class="bi bi-chevron-down text-slate-400 transition-transform group-open:rotate-180"></i>
                                    </summary>
                                    <div class="divide-y divide-slate-100 px-3.5">
                                        @foreach ($r->days as $d)
                                            <div class="py-2 text-slate-700">{{ $dayLabel($d) }}</div>
                                        @endforeach
                                    </div>
                                </details>
                            @endif
                        </li>
                    @endforeach
                </ul>

                {{-- Desktop: tabel --}}
                <div class="hidden overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm lg:block">
                    <table class="min-w-full border-separate border-spacing-0 text-sm">
                        <thead class="text-xs font-semibold uppercase tracking-wider text-slate-600">
                            <tr>
                                <th class="border-b border-slate-200 bg-slate-50 px-4 py-3 text-left">Item Code</th>
                                <th class="border-b border-slate-200 bg-slate-50 px-4 py-3 text-left">Panel</th>
                                <th class="min-w-[16rem] border-b border-slate-200 bg-slate-50 px-4 py-3 text-left">
                                    Material</th>
                                @if ($showRevs)
                                    @foreach ($revisions as $rv)
                                        @php $act = in_array($rv->id, $aktifIds, true); @endphp
                                        <th title="Rev {{ $rv->revisi }}{{ $act ? ' (aktif)' : '' }}"
                                            class="w-px whitespace-nowrap bg-slate-50 px-1.5 py-3 text-center text-[10px] {{ $act ? 'text-emerald-700' : '' }}"
                                            style="border-bottom: {{ $act ? '3px solid #059669' : '1px solid #e2e8f0' }}">
                                            @if ($act)
                                                {!! $check !!}
                                            @endif
                                            Rev {{ $rv->revisi }}
                                        </th>
                                    @endforeach
                                @endif
                                <th class="border-b border-slate-200 bg-slate-50 px-4 py-3 text-right">MTO</th>
                                <th class="border-b border-slate-200 bg-slate-50 px-4 py-3 text-right">Request</th>
                                <th class="border-b border-slate-200 bg-slate-50 px-4 py-3 text-right">Sisa</th>
                                <th class="border-b border-slate-200 bg-slate-50 px-4 py-3 text-right">Persentase</th>
                                <th class="border-b border-slate-200 bg-slate-50 px-4 py-3 text-center">Status</th>
                                <th class="min-w-[6rem] border-b border-slate-200 bg-slate-50 px-4 py-3 text-left">Remark
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($list as $r)
                                @php $adaBa = count($basFor($r)) > 0; @endphp
                                <tr class="hover:bg-slate-50">
                                    <td
                                        class="whitespace-nowrap border-b border-slate-100 px-4 py-2.5 align-top font-medium text-slate-900">
                                        {{ $r->item_code }}</td>
                                    <td
                                        class="whitespace-nowrap border-b border-slate-100 px-4 py-2.5 align-top text-slate-600">
                                        {{ $r->panel }}</td>
                                    <td class="border-b border-slate-100 px-4 py-2.5 align-top text-slate-800">
                                        {{ $r->deskripsi }}</td>
                                    @if ($showRevs)
                                        @foreach ($revisions as $rv)
                                            <td
                                                class="w-px whitespace-nowrap border-b border-slate-100 px-1.5 py-2.5 text-center align-top text-[11px] text-slate-500">
                                                {{ $fmt($r->revs[$rv->id] ?? 0) }}
                                            </td>
                                        @endforeach
                                    @endif
                                    <td
                                        class="whitespace-nowrap border-b border-slate-100 px-4 py-2.5 text-right align-top font-bold text-slate-900">
                                        {{ $fmt($r->qty_mto) }}</td>
                                    <td
                                        class="whitespace-nowrap border-b border-slate-100 px-4 py-2.5 text-right align-top text-slate-700">
                                        {{ $fmt($r->qty_req) }}</td>
                                    <td
                                        class="whitespace-nowrap border-b border-slate-100 px-4 py-2.5 text-right align-top font-bold {{ $r->sisa < 0 ? 'text-red-600' : 'text-slate-900' }}">
                                        {{ $fmt($r->sisa) }}</td>
                                    <td
                                        class="whitespace-nowrap border-b border-slate-100 px-4 py-2.5 text-right align-top font-semibold {{ $r->persen !== null && $r->persen > 100 ? 'text-red-600' : 'text-slate-700' }}">
                                        {{ $pct($r) }}</td>
                                    <td
                                        class="whitespace-nowrap border-b border-slate-100 px-4 py-2.5 text-center align-top">
                                        {{-- Badge status: klik untuk popup detail dan BA --}}
                                        <button type="button" @click="open('{{ $pk($r) }}')"
                                            title="Lihat detail status"
                                            class="inline-flex items-center gap-1 rounded px-2 py-0.5 text-[11px] font-bold uppercase hover:underline"
                                            style="{{ $statStyle[$r->status] }}">
                                            @if ($adaBa)
                                                <i class="bi bi-file-earmark-text"></i>
                                            @endif
                                            {{ $r->status }} &rsaquo;
                                        </button>
                                    </td>
                                    <td class="border-b border-slate-100 px-4 py-2.5 align-top text-xs text-slate-600">
                                        @forelse ($r->days as $d)
                                            <div class="whitespace-nowrap">{{ $dayLabel($d) }}</div>
                                        @empty
                                            <span class="text-slate-300">-</span>
                                        @endforelse
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($showRevs)
                    <p class="mt-2 hidden text-xs text-slate-500 lg:block">
                        <span class="text-emerald-700">{!! $check !!}</span> Ceklis hijau = revisi aktif
                        (dipakai untuk status).
                        <i class="bi bi-file-earmark-text ml-2"></i> = sudah ada Berita Acara.
                    </p>
                @endif
            @endif
        @endif

        {{-- Popup detail status: angka, Berita Acara, dan aksi --}}
        <dialog x-ref="sdlg" @click="if ($event.target === $refs.sdlg) close()"
            class="w-[calc(100%-1.5rem)] max-w-md rounded-xl p-0 shadow-xl backdrop:bg-black/40"
            style="border:0; position:fixed; top:50%; left:50%; margin:0; transform:translate(-50%,-50%); max-height:88vh; overflow:hidden;">
            <template x-if="cur">
                <div class="flex max-h-[88vh] flex-col">
                    {{-- Kepala --}}
                    <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-4 py-3">
                        <div class="min-w-0">
                            <p class="text-xs font-semibold tracking-wide text-slate-500">
                                <span x-text="cur.code"></span> &middot; <span x-text="cur.panel"></span>
                            </p>
                            <p class="mt-0.5 break-words text-sm font-semibold leading-snug text-slate-900"
                                x-text="cur.desc"></p>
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
                        <dl class="grid grid-cols-4 divide-x divide-slate-200 rounded-lg bg-slate-50 py-2">
                            <div class="min-w-0 px-1 text-center">
                                <dt class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">MTO</dt>
                                <dd class="break-words text-base font-bold leading-tight text-slate-900" x-text="cur.mto">
                                </dd>
                            </div>
                            <div class="min-w-0 px-1 text-center">
                                <dt class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">Req</dt>
                                <dd class="break-words text-base font-bold leading-tight text-slate-900" x-text="cur.req">
                                </dd>
                            </div>
                            <div class="min-w-0 px-1 text-center">
                                <dt class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">Sisa</dt>
                                <dd class="break-words text-base font-bold leading-tight"
                                    :class="cur.minus ? 'text-red-600' : 'text-slate-900'" x-text="cur.sisa"></dd>
                            </div>
                            <div class="min-w-0 px-1 text-center">
                                <dt class="text-[9px] font-semibold uppercase tracking-wide text-slate-500">Persentase
                                </dt>
                                <dd class="break-words text-base font-bold leading-tight"
                                    :class="cur.over ? 'text-red-600' : 'text-slate-900'" x-text="cur.persen"></dd>
                            </div>
                        </dl>

                        {{-- Berita Acara --}}
                        <div>
                            <p class="mb-1.5 text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                                Berita Acara
                                <span x-show="cur.bas.length" x-text="'(' + cur.bas.length + ')'"></span>
                            </p>

                            <template x-if="cur.bas.length">
                                <ul class="space-y-2">
                                    <template x-for="b in cur.bas" :key="b.id">
                                        <li>
                                            <a :href="b.url"
                                                class="block rounded-lg border border-slate-200 p-3 hover:border-slate-400 hover:bg-slate-50">
                                                <div class="flex items-center justify-between gap-2">
                                                    <p class="min-w-0 truncate text-sm font-semibold text-slate-900"
                                                        x-text="b.nomor"></p>
                                                    <span
                                                        class="shrink-0 rounded px-2 py-0.5 text-[10px] font-bold uppercase"
                                                        :style="statStyle[b.status] || ''" x-text="b.status"></span>
                                                </div>
                                                <p class="mt-1 line-clamp-2 break-words text-xs leading-snug text-slate-700"
                                                    x-text="b.keterangan"></p>
                                                <p class="mt-1.5 text-[11px] text-slate-400">
                                                    <span x-text="b.panel"></span> &middot; <span x-text="b.oleh"></span>
                                                    &middot; <span x-text="b.tanggal"></span>
                                                    <span class="float-right font-semibold text-slate-600">Buka BA
                                                        &rsaquo;</span>
                                                </p>
                                            </a>
                                        </li>
                                    </template>
                                </ul>
                            </template>

                            <p x-show="!cur.bas.length"
                                class="rounded-lg border border-dashed border-slate-300 px-3 py-3 text-center text-xs text-slate-400">
                                Belum ada Berita Acara untuk material ini.
                            </p>
                        </div>
                    </div>

                    {{-- Aksi --}}
                    <div class="grid gap-2 border-t border-slate-200 bg-slate-50 px-4 py-3"
                        :class="cur.buat ? 'grid-cols-2' : 'grid-cols-1'">
                        <a x-show="cur.buat" :href="cur.buat"
                            class="inline-flex items-center justify-center gap-2 rounded-lg bg-slate-900 px-3 py-2.5 text-sm font-semibold text-white hover:bg-slate-700">
                            <i class="bi bi-plus-lg"></i> Buat BA
                        </a>
                        <a :href="cur.mr"
                            class="inline-flex items-center justify-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-100">
                            <i class="bi bi-clipboard-check"></i> Lihat Request
                        </a>
                    </div>
                </div>
            </template>
        </dialog>
    </div>

    <script>
        // Popup detail status per baris (panel + material)
        function statusPopup(data) {
            return {
                data: data,
                cur: null,
                statStyle: {
                    'BOROS': 'background:#dc2626;color:#fff;',
                    'KURANG REQ': 'background:#fde047;color:#0f172a;',
                    'SESUAI MTO': 'background:#e2e8f0;color:#475569;',
                },

                open(key) {
                    this.cur = this.data[key] || null;
                    if (this.cur && !this.$refs.sdlg.open) {
                        this.$nextTick(() => this.$refs.sdlg.showModal());
                    }
                },

                close() {
                    this.$refs.sdlg.close();
                },
            };
        }
    </script>
@endsection
