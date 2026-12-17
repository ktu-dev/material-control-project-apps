@extends('layouts.app')

@section('title', 'Summary')

@section('content')
    @php
        $fmt = fn($n) => rtrim(rtrim(number_format((float) $n, 3, ',', '.'), '0'), ',');
        $pct = fn($r) => $r->persen === null ? '-' : $fmt($r->persen) . '%';

        // Label tab MR: tanggal + jam, atau "ke-N" kalau jam 00:00 dan ada beberapa MR sehari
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
        $mrLabel = fn($mr) => trim($lblDate($mr) . ' ' . $lblTime($mr));

        // Label remark: "MR 17 DEC" (tanpa jam)
        $label = fn($tanggal) => 'MR ' . strtoupper($tanggal->format('d M'));

        $count = fn($s) => $rows->where('status', $s)->count();
        $status = request('status');
        // Kolom Rev selalu tampil, walaupun baru ada Rev 0
        $showRevs = $revisions->isNotEmpty();
        $base = [
            'lokasi' => $lokasiId,
            'project' => $project->id ?? null,
            'mr' => $selectedMr->id ?? null,
            'hull_status' => $hullStatus,
        ];
        // Link dari badge status ke halaman Material Request (hull + material yang diklik)
        $mrUrl = fn($r) => url(
            '/material-requests?' .
                http_build_query([
                    'project' => $project->id,
                    'material' => $r->material_id,
                ]),
        );
        // Hanya role production yang boleh ubah status hull
        $canEdit = auth()->user()->role === 'production';

        // Warna badge status hull: open hijau, ongoing kuning, closed abu-abu
        $hullStyle = [
            'open' => 'background:#bbf7d0;color:#14532d;',
            'ongoing' => 'background:#fde68a;color:#78350f;',
            'closed' => 'background:#cbd5e1;color:#1e293b;',
        ];

        // Warna hanya untuk badge Status (inline style supaya tidak tergantung build Tailwind)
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
        $check =
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="inline-block h-3.5 w-3.5"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 010 1.4l-7.5 7.5a1 1 0 01-1.4 0L3.3 9.7a1 1 0 111.4-1.4l3.8 3.8 6.8-6.8a1 1 0 011.4 0z" clip-rule="evenodd"/></svg>';
    @endphp

    {{-- Filter: HP tersusun ke bawah (1 kolom), web tetap satu baris (sama seperti halaman MTO) --}}
    <style>
        .sum-filter {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.5rem;
        }

        .sum-filter>div,
        .sum-filter>a {
            flex: 1 1 0%;
            min-width: 7.5rem;
        }

        .sum-filter select,
        .sum-filter>a {
            height: 2.25rem;
            box-sizing: border-box;
        }

        @media (max-width: 639px) {
            .sum-filter {
                flex-direction: column;
                align-items: stretch;
                flex-wrap: nowrap;
            }

            .sum-filter>div,
            .sum-filter>a {
                flex: none;
                width: 100%;
                min-width: 0;
            }

            .sum-filter select {
                width: 100%;
                min-width: 0;
            }
        }
    </style>

    {{-- min-w-0: supaya baris tab MR di bawah bisa digeser di HP (bukan melebarkan halaman) --}}
    <div class="mx-auto min-w-0 max-w-7xl">
        {{-- Header + tombol Print --}}
        <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="min-w-0">
                <h1 class="text-xl font-semibold tracking-tight text-slate-900 sm:text-2xl">Summary</h1>
                <p class="mt-1 text-sm text-slate-500">MTO aktif dibandingkan total request per material, lengkap dengan
                    riwayat tiap MR.</p>
            </div>

            @if ($project && $revision && $allMrs->isNotEmpty())
                <a href="{{ url('/summary/' . $project->id . '/print?' . http_build_query(array_filter(['mr' => $selectedMr->id ?? null, 'status' => $status, 'material' => request('material')]))) }}"
                    target="_blank"
                    class="inline-flex w-full items-center justify-center gap-2 rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition-colors hover:bg-slate-100 sm:w-auto">
                    <i class="bi bi-printer"></i> Print
                </a>
            @endif
        </div>

        {{-- Filter: Lokasi -> Hull -> Status hull -> Reset -> Badge status (selalu tampil) --}}
        <form method="GET" action="{{ url('/summary') }}" class="sum-filter mb-4">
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

            {{-- Filter status hull: default Open & Ongoing, Closed hanya kalau dipilih --}}
            <div class="{{ $cell }}">
                <select name="hull_status" aria-label="Filter status hull"
                    onchange="this.form.project.value=''; this.form.submit()" class="{{ $ctl }}">
                    <option value="" @selected(!$hullStatus)>Open &amp; Ongoing</option>
                    @foreach ($statuses as $k => $v)
                        <option value="{{ $k }}" @selected($hullStatus === $k)>{{ $v }}</option>
                    @endforeach
                </select>
            </div>

            <a href="{{ url('/summary') }}"
                class="{{ $cell }} inline-flex h-9 items-center justify-center rounded-md border px-3 text-xs font-semibold transition-colors {{ $lokasiId || $hullStatus ? 'border-red-200 text-red-600 hover:bg-red-50' : 'border-slate-300 text-slate-500 hover:bg-slate-100' }}">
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
                            {{ $statuses[$cur] ?? 'Open' }} <span class="text-xs opacity-70">&#9998;</span>
                        </button>
                    @else
                        <span
                            class="inline-flex h-9 w-full items-center justify-center whitespace-nowrap rounded-md px-3 text-sm font-bold"
                            style="{{ $hullStyle[$cur] ?? $hullStyle['open'] }}">
                            {{ $statuses[$cur] ?? 'Open' }}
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
                        @foreach ($statuses as $k => $v)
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
        @elseif (!$revision)
            <div class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center">
                <p class="text-sm text-slate-500">Hull {{ $project->hull_no }} belum punya revisi MTO.</p>
                <a href="{{ url('/mto?project=' . $project->id) }}"
                    class="mt-2 inline-block text-sm font-medium text-slate-900 underline">Buka halaman MTO</a>
            </div>
        @elseif ($allMrs->isEmpty())
            <div class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500">
                Hull {{ $project->hull_no }} belum punya Material Request.</div>
        @else
            {{-- Tab MR: "Semua MR" (default) lalu satu tab per MR --}}
            <div id="mrTabs"
                class="mb-4 flex w-full max-w-full gap-1.5 overflow-x-auto overscroll-x-contain px-0.5 pb-2 [-webkit-overflow-scrolling:touch]"
                style="touch-action: pan-x pan-y;">
                @php $allOn = !$selectedMr; @endphp
                <a href="{{ url('/summary?' . http_build_query(['lokasi' => $lokasiId, 'project' => $project->id, 'status' => $status, 'hull_status' => $hullStatus])) }}"
                    @if ($allOn) data-mr-active @endif
                    class="shrink-0 whitespace-nowrap rounded-lg px-3.5 py-1.5 text-center leading-tight {{ $allOn ? 'bg-slate-900 text-white' : 'border border-slate-300 bg-white text-slate-700 hover:bg-slate-100' }}">
                    <span class="block text-sm font-semibold">SEMUA MR</span>
                    <span class="block text-[11px] font-medium opacity-70">{{ $allMrs->count() }} request</span>
                </a>

                @foreach ($allMrs as $m)
                    @php $on = $selectedMr && $selectedMr->id === $m->id; @endphp
                    <a href="{{ url('/summary?' . http_build_query(['lokasi' => $lokasiId, 'project' => $project->id, 'mr' => $m->id, 'status' => $status, 'hull_status' => $hullStatus])) }}"
                        @if ($on) data-mr-active @endif
                        class="shrink-0 whitespace-nowrap rounded-lg px-3.5 py-1.5 text-center leading-tight {{ $on ? 'bg-slate-900 text-white' : 'border border-slate-300 bg-white text-slate-700 hover:bg-slate-100' }}">
                        <span class="block text-sm font-semibold">MR {{ $lblDate($m) }}</span>
                        <span class="block text-[11px] font-medium opacity-70">{{ $lblTime($m) }}</span>
                    </a>
                @endforeach
            </div>

            {{-- Kartu status (klik untuk filter) --}}
            <div class="mb-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <p class="text-sm font-semibold text-slate-900">
                    Hull {{ $project->hull_no }} &middot; MTO Rev {{ $revision->revisi }}
                    <span class="block font-normal text-slate-500 sm:inline">
                        @if ($selectedMr)
                            &middot; akumulasi sampai MR {{ $mrLabel($selectedMr) }}
                        @else
                            &middot; akumulasi semua request ({{ $allMrs->count() }} MR)
                        @endif
                    </span>
                </p>
                <div class="mt-3 grid grid-cols-3 gap-2 text-center">
                    @foreach ($tiles as $key => [$name, $color])
                        <a href="{{ url('/summary?' . http_build_query($base + ['status' => $status === $key ? null : $key])) }}"
                            class="rounded-lg border px-2 py-2.5 {{ $status === $key ? 'border-slate-900 ring-1 ring-slate-900' : 'border-slate-200 hover:bg-slate-50' }}">
                            <p class="text-xl font-bold" style="color: {{ $color }}">{{ $count($key) }}</p>
                            <p class="text-[11px] font-semibold uppercase text-slate-600">{{ $name }}</p>
                        </a>
                    @endforeach
                </div>
                @if ($status)
                    <a href="{{ url('/summary?' . http_build_query($base)) }}"
                        class="mt-3 inline-block text-xs font-medium text-slate-900 underline">Hapus filter status</a>
                @endif
            </div>

            @if ($list->isEmpty())
                <div
                    class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-400">
                    Tidak ada data yang cocok.</div>
            @else
                {{-- HP & tablet: kartu --}}
                <ul class="space-y-2.5 lg:hidden">
                    @foreach ($list as $r)
                        <li class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                            <div class="p-3.5">
                                {{-- Kode + badge status (badge: klik untuk lihat request material ini) --}}
                                <div class="flex items-center justify-between gap-2">
                                    <p class="min-w-0 truncate text-xs font-semibold tracking-wide text-slate-500">
                                        {{ $r->item_code }}</p>
                                    <a href="{{ $mrUrl($r) }}" title="Lihat request material ini"
                                        class="shrink-0 whitespace-nowrap rounded px-2 py-0.5 text-[11px] font-bold uppercase hover:underline"
                                        style="{{ $statStyle[$r->status] }}">{{ $r->status }} &rsaquo;</a>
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
                                                @php $x = $r->revs[$rv->id]; @endphp
                                                <span
                                                    class="inline-flex max-w-full items-center gap-1 whitespace-nowrap rounded-md border border-slate-200 px-2 py-1 font-semibold text-slate-700"
                                                    style="{{ $rv->id === $revision->id ? 'box-shadow: inset 0 -2px 0 #059669;' : '' }}">
                                                    @if ($rv->id === $revision->id)
                                                        <span class="text-emerald-700">{!! $check !!}</span>
                                                    @endif
                                                    Rev {{ $rv->revisi }}: {{ $fmt($x['mto']) }}
                                                </span>
                                            @endforeach
                                        </div>
                                    </div>
                                @endif
                            </div>

                            {{-- Riwayat request (Remark): hanya tanggal --}}
                            @php $hist = $remarks[$r->material_id] ?? collect(); @endphp
                            @if ($hist->isNotEmpty())
                                <details class="group border-t border-slate-100 text-xs">
                                    <summary
                                        class="flex cursor-pointer list-none items-center justify-between gap-2 bg-slate-50 px-3.5 py-2.5 font-semibold text-slate-900">
                                        <span>Remark ({{ $hist->count() }} hari)</span>
                                        <i
                                            class="bi bi-chevron-down text-slate-400 transition-transform group-open:rotate-180"></i>
                                    </summary>
                                    <div class="divide-y divide-slate-100 px-3.5">
                                        @foreach ($hist as $h)
                                            <div class="py-2 text-slate-700">{{ $label($h['tanggal']) }}</div>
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
                                <th
                                    class="sticky left-0 z-10 min-w-[6rem] border-b border-slate-200 bg-slate-50 px-4 py-3 text-left">
                                    Item Code</th>
                                <th
                                    class="sticky left-24 z-10 min-w-[18rem] border-b border-r border-slate-200 bg-slate-50 px-4 py-3 text-left">
                                    Material</th>
                                @if ($showRevs)
                                    @foreach ($revisions as $rv)
                                        @php $act = $rv->id === $revision->id; @endphp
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
                                @php $hist = $remarks[$r->material_id] ?? collect(); @endphp
                                <tr class="group">
                                    <td
                                        class="sticky left-0 whitespace-nowrap border-b border-slate-100 bg-white px-4 py-2.5 align-top font-medium text-slate-900 group-hover:bg-slate-50">
                                        {{ $r->item_code }}</td>
                                    <td
                                        class="sticky left-24 border-b border-r border-slate-100 bg-white px-4 py-2.5 align-top text-slate-800 group-hover:bg-slate-50">
                                        {{ $r->deskripsi }}</td>
                                    @if ($showRevs)
                                        @foreach ($revisions as $rv)
                                            @php $x = $r->revs[$rv->id]; @endphp
                                            <td
                                                class="w-px whitespace-nowrap border-b border-slate-100 px-1.5 py-2.5 text-center align-top text-[11px] text-slate-500 group-hover:bg-slate-50">
                                                {{ $fmt($x['mto']) }}
                                            </td>
                                        @endforeach
                                    @endif
                                    <td
                                        class="whitespace-nowrap border-b border-slate-100 px-4 py-2.5 text-right align-top font-bold text-slate-900 group-hover:bg-slate-50">
                                        {{ $fmt($r->qty_mto) }}</td>
                                    <td
                                        class="whitespace-nowrap border-b border-slate-100 px-4 py-2.5 text-right align-top text-slate-700 group-hover:bg-slate-50">
                                        {{ $fmt($r->qty_req) }}</td>
                                    <td
                                        class="whitespace-nowrap border-b border-slate-100 px-4 py-2.5 text-right align-top font-bold group-hover:bg-slate-50 {{ $r->sisa < 0 ? 'text-red-600' : 'text-slate-900' }}">
                                        {{ $fmt($r->sisa) }}</td>
                                    <td
                                        class="whitespace-nowrap border-b border-slate-100 px-4 py-2.5 text-right align-top font-semibold group-hover:bg-slate-50 {{ $r->persen !== null && $r->persen > 100 ? 'text-red-600' : 'text-slate-700' }}">
                                        {{ $pct($r) }}</td>
                                    <td
                                        class="whitespace-nowrap border-b border-slate-100 px-4 py-2.5 text-center align-top group-hover:bg-slate-50">
                                        {{-- Badge status: klik untuk lihat request material ini --}}
                                        <a href="{{ $mrUrl($r) }}" title="Lihat request material ini"
                                            class="inline-block rounded px-2 py-0.5 text-[11px] font-bold uppercase hover:underline"
                                            style="{{ $statStyle[$r->status] }}">{{ $r->status }} &rsaquo;</a>
                                    </td>
                                    <td
                                        class="border-b border-slate-100 px-4 py-2.5 align-top text-xs text-slate-600 group-hover:bg-slate-50">
                                        @forelse ($hist as $h)
                                            <div class="whitespace-nowrap">{{ $label($h['tanggal']) }}</div>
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
                    </p>
                @endif
            @endif
        @endif
    </div>

    <script>
        // Tab MR yang sedang dipilih diposisikan di tengah baris tab (geser mendatar saja)
        (function() {
            const box = document.getElementById('mrTabs');
            const on = box && box.querySelector('[data-mr-active]');
            if (on) box.scrollLeft = on.offsetLeft - (box.clientWidth - on.offsetWidth) / 2;
        })();
    </script>
@endsection
