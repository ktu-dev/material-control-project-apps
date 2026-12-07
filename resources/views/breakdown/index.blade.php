@extends('layouts.app')

@section('title', 'Breakdown')

@section('content')
    @php
        $fmt = fn($n) => rtrim(rtrim(number_format((float) $n, 3, ',', '.'), '0'), ',');

        $base = [
            'lokasi' => $lokasiId,
            'project' => $project->id ?? null,
            'panel' => $panelId,
            'q' => $q !== '' ? $q : null,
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
        $filtered = (bool) ($lokasiId || $panelId || $status || $q !== '');

        // Satu daftar datar (urutan sudah panel -> item code dari controller)
        $rows = $groups->flatten(1);
    @endphp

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
                flex-direction: column;
                align-items: stretch;
                flex-wrap: nowrap;
            }

            .bd-filter>div,
            .bd-filter>a {
                flex: none;
                width: 100%;
                min-width: 0;
            }

            .bd-filter select {
                width: 100%;
                min-width: 0;
            }
        }
    </style>

    <div class="mx-auto max-w-7xl">
        {{-- Header --}}
        <div class="mb-4">
            <h1 class="text-xl font-semibold tracking-tight text-slate-900 sm:text-2xl">Breakdown</h1>
            <p class="mt-1 text-sm text-slate-500">MTO revisi aktif dibandingkan request, dipecah per panel.</p>
        </div>

        {{-- Filter --}}
        <form method="GET" action="{{ url('/breakdown') }}" class="bd-filter mb-4">
            @if ($status)
                <input type="hidden" name="status" value="{{ $status }}">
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
                <select name="project" aria-label="Hull" onchange="this.form.submit()" class="{{ $ctl }}">
                    @forelse ($projects as $p)
                        <option value="{{ $p->id }}" @selected($project && $p->id === $project->id)>
                            Hull {{ $p->hull_no }} ({{ $p->ukuran_kapal }} Ft)</option>
                    @empty
                        <option value="">Tidak ada hull</option>
                    @endforelse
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

            <a href="{{ url('/breakdown') }}"
                class="{{ $cell }} inline-flex h-9 items-center justify-center rounded-md border px-3 text-xs font-semibold transition-colors {{ $filtered ? 'border-red-200 text-red-600 hover:bg-red-50' : 'border-slate-300 text-slate-500 hover:bg-slate-100' }}">
                Reset
            </a>

            <noscript><button type="submit"
                    class="h-9 rounded-md bg-slate-900 px-3 text-xs text-white">OK</button></noscript>
        </form>

        @if (!$project)
            <div class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500">
                Belum ada project{{ $lokasiId ? ' di lokasi ini' : '' }}.</div>
        @elseif (!$revision)
            <div class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center">
                <p class="text-sm text-slate-500">Hull {{ $project->hull_no }} belum punya revisi MTO aktif.</p>
                <a href="{{ url('/mto?project=' . $project->id) }}"
                    class="mt-2 inline-block text-sm font-medium text-slate-900 underline">Buka halaman MTO</a>
            </div>
        @else
            {{-- Kartu status (klik untuk filter) --}}
            <div class="mb-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <p class="text-sm font-semibold text-slate-900">
                    Hull {{ $project->hull_no }} &middot; MTO Rev {{ $revision->revisi }}
                    <span class="block font-normal text-slate-500 sm:inline">&middot; semua request sampai saat ini</span>
                </p>
                <div class="mt-3 grid grid-cols-3 gap-2 text-center">
                    @foreach ($tiles as $key => [$name, $color])
                        <a href="{{ url('/breakdown?' . http_build_query($base + ['status' => $status === $key ? null : $key])) }}"
                            class="rounded-lg border px-2 py-2.5 {{ $status === $key ? 'border-slate-900 ring-1 ring-slate-900' : 'border-slate-200 hover:bg-slate-50' }}">
                            <p class="text-xl font-bold" style="color: {{ $color }}">{{ $counts[$key] }}</p>
                            <p class="text-[11px] font-semibold uppercase text-slate-600">{{ $name }}</p>
                        </a>
                    @endforeach
                </div>
                @if ($status)
                    <a href="{{ url('/breakdown?' . http_build_query($base)) }}"
                        class="mt-3 inline-block text-xs font-medium text-slate-900 underline">Hapus filter status</a>
                @endif
            </div>

            {{-- Cari --}}
            <form method="GET" action="{{ url('/breakdown') }}" class="mb-4 w-full sm:max-w-sm">
                @foreach (array_filter(['lokasi' => $lokasiId, 'project' => $project->id, 'panel' => $panelId, 'status' => $status]) as $k => $v)
                    <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                @endforeach
                <div class="relative">
                    <i class="bi bi-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"></i>
                    <input type="text" name="q" value="{{ $q }}"
                        placeholder="Cari item code / material"
                        class="block w-full rounded-lg border border-slate-300 bg-white py-2 pl-9 pr-3 text-sm text-slate-900 placeholder:text-slate-400 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20">
                </div>
            </form>

            @if ($rows->isEmpty())
                <div
                    class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-400">
                    Tidak ada data yang cocok.</div>
            @else
                <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex items-center justify-between border-b border-slate-200 bg-slate-50 px-3 py-2">
                        <span class="text-xs font-semibold text-slate-700">Daftar material</span>
                        <span class="text-xs text-slate-500">{{ $rows->count() }} baris</span>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-200 text-xs">
                            <thead class="bg-white text-left font-semibold uppercase tracking-wider text-slate-500">
                                <tr>
                                    <th class="px-3 py-2">Item Code</th>
                                    <th class="px-3 py-2">Panel</th>
                                    <th class="px-3 py-2">Material</th>
                                    <th class="px-3 py-2 text-right">MTO</th>
                                    <th class="px-3 py-2 text-right">Req</th>
                                    <th class="px-3 py-2 text-center">Status</th>
                                    <th class="px-3 py-2">Tanggal MR</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($rows as $r)
                                    <tr class="hover:bg-slate-50">
                                        <td class="whitespace-nowrap px-3 py-1.5 font-medium text-slate-900">
                                            {{ $r->item_code }}</td>
                                        <td class="whitespace-nowrap px-3 py-1.5 text-slate-600">{{ $r->panel }}</td>
                                        <td class="min-w-[12rem] px-3 py-1.5 text-slate-800">{{ $r->deskripsi }}</td>
                                        <td class="whitespace-nowrap px-3 py-1.5 text-right font-bold text-slate-900">
                                            {{ $fmt($r->qty_mto) }}</td>
                                        <td
                                            class="whitespace-nowrap px-3 py-1.5 text-right font-bold {{ $r->sisa < 0 ? 'text-red-600' : 'text-slate-700' }}">
                                            {{ $fmt($r->qty_req) }}</td>
                                        <td class="whitespace-nowrap px-3 py-1.5 text-center">
                                            <span class="inline-block rounded px-2 py-0.5 text-[10px] font-bold uppercase"
                                                style="{{ $statStyle[$r->status] ?? '' }}">{{ $r->status }}</span>
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-1.5 text-slate-500">
                                            {{ !empty($r->mr) ? implode(', ', $r->mr) : '-' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        @endif
    </div>
@endsection
