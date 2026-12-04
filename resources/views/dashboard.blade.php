@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    @php
        $fmt = fn($n) => rtrim(rtrim(number_format((float) $n, 3, ',', '.'), '0'), ',');
        $total = $boros + $kurang + $sesuai;
        $pctOf = fn($n) => $total ? round(($n / $total) * 100) : 0;
        $d1 = $total ? ($kurang / $total) * 360 : 0;
        $d2 = $total ? $d1 + ($sesuai / $total) * 360 : 0;
        $ctl =
            'h-9 w-full min-w-0 rounded-md border border-slate-300 bg-white px-2 text-xs text-slate-900 focus:border-slate-900 focus:outline-none focus:ring-2 focus:ring-slate-900/10';
        $cell = 'min-w-[7.5rem] flex-1';

        // Query filter yang dibawa ke halaman lain
        $base = array_filter([
            'lokasi' => $lokasiId,
            'jenis' => $jenisId,
            'project' => $projectId,
            'dari' => $dari,
            'sampai' => $sampai,
        ]);
        $statusUrl = fn($s) => url('/dashboard?' . http_build_query(array_filter($base + ['status' => $s])));
    @endphp

    {{-- Filter: HP tersusun ke bawah (1 kolom), web tetap satu baris (sama seperti halaman lain) --}}
    <style>
        .dash-filter {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.5rem;
        }

        .dash-filter>div,
        .dash-filter>a {
            flex: 1 1 0%;
            min-width: 7.5rem;
        }

        .dash-filter select,
        .dash-filter input[type="date"],
        .dash-filter>a {
            height: 2.25rem;
            box-sizing: border-box;
        }

        .dash-filter select,
        .dash-filter input[type="date"] {
            padding: 0 0.5rem;
            border: 1px solid #cbd5e1;
            border-radius: 0.375rem;
            background-color: #fff;
            font-size: 0.75rem;
        }

        @media (max-width: 639px) {
            .dash-filter {
                flex-direction: column;
                align-items: stretch;
                flex-wrap: nowrap;
            }

            .dash-filter>div,
            .dash-filter>a {
                flex: none;
                width: 100%;
                min-width: 0;
            }

            .dash-filter select,
            .dash-filter input {
                width: 100%;
                min-width: 0;
            }
        }
    </style>

    <div class="-m-4 min-h-full bg-gradient-to-br from-slate-50 via-white to-sky-50/60 p-4 sm:-m-6 sm:p-6">
        {{-- Header --}}
        <div class="mb-5">
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">Dashboard</h1>
            <p class="mt-1 text-xs text-slate-500">
                Menampilkan material yang boros atau kurang request terhadap MTO aktif
                @if (!$filtered)
                    &middot; semua hull
                @endif
            </p>
        </div>

        {{-- Filter --}}
        <form method="GET" action="{{ url('/dashboard') }}" class="dash-filter mb-4">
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
                <select name="jenis" aria-label="Jenis kapal" onchange="this.form.project.value=''; this.form.submit()"
                    class="{{ $ctl }}">
                    <option value="">Semua jenis</option>
                    @foreach ($jenisKapals as $j)
                        <option value="{{ $j->id }}" @selected($j->id === $jenisId)>{{ $j->nama_jenis_kapal }}</option>
                    @endforeach
                </select>
            </div>

            <div class="{{ $cell }}">
                <select name="project" aria-label="Hull" onchange="this.form.submit()" class="{{ $ctl }}">
                    <option value="">Semua hull</option>
                    @foreach ($projects as $p)
                        <option value="{{ $p->id }}" @selected($p->id === $projectId)>Hull {{ $p->hull_no }}</option>
                    @endforeach
                </select>
            </div>

            <div class="{{ $cell }}">
                <input name="dari" type="date" value="{{ $dari }}" title="Dari tanggal"
                    aria-label="Dari tanggal" onchange="this.form.submit()" class="{{ $ctl }}">
            </div>

            <div class="{{ $cell }}">
                <input name="sampai" type="date" value="{{ $sampai }}" title="Sampai tanggal"
                    aria-label="Sampai tanggal" onchange="this.form.submit()" class="{{ $ctl }}">
            </div>

            <a href="{{ url('/dashboard') }}"
                class="{{ $cell }} inline-flex h-9 items-center justify-center rounded-md border px-3 text-xs font-semibold transition-colors {{ $filtered ? 'border-red-200 text-red-600 hover:bg-red-50' : 'border-slate-300 text-slate-500 hover:bg-slate-100' }}">
                Reset
            </a>

            @if ($status)
                <input type="hidden" name="status" value="{{ $status }}">
            @endif
            <noscript><button type="submit"
                    class="h-9 rounded-md bg-slate-900 px-3 text-xs text-white">OK</button></noscript>
        </form>

        {{-- Ringkasan --}}
        <div class="grid gap-4 lg:grid-cols-3">
            <div class="rounded-2xl border border-slate-200/70 bg-white p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Total MTO</p>
                <p class="mt-4 text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl">{{ $fmt($totalMto) }}</p>
            </div>
            <div class="rounded-2xl border border-slate-200/70 bg-white p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Total Request</p>
                <p class="mt-4 text-3xl font-bold tracking-tight text-sky-600 sm:text-4xl">{{ $fmt($totalReq) }}</p>
            </div>
            <div
                class="relative overflow-hidden rounded-2xl bg-gradient-to-br from-brand-700 to-brand-600 p-5 text-white shadow-md">
                <div class="pointer-events-none absolute -right-8 -top-8 size-32 rounded-full bg-white/10"></div>
                <div class="relative">
                    <p class="text-xs font-semibold uppercase tracking-wider text-white/80">Request terhadap MTO</p>
                    <p class="mt-4 text-3xl font-bold tracking-tight sm:text-4xl">{{ $fmt($progress) }}%</p>
                    <div class="mt-3 h-2.5 overflow-hidden rounded-full bg-white/25">
                        <div class="h-full rounded-full bg-white" style="width: {{ min($progress, 100) }}%"></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="mt-4 grid gap-4 lg:grid-cols-3">
            {{-- Daftar bermasalah --}}
            <div class="overflow-hidden rounded-2xl border border-slate-200/70 bg-white shadow-sm lg:col-span-2">
                <div class="flex items-center justify-between border-b border-slate-100 bg-slate-50/60 px-5 py-4">
                    <div>
                        <h2 class="text-sm font-semibold text-slate-900">Plate bermasalah</h2>
                        <p class="mt-0.5 text-xs text-slate-500">
                            {{ $list->total() }} item &middot; klik item untuk lihat di Summary, klik panel untuk lihat
                            request panel itu
                        </p>
                    </div>
                    @if ($status)
                        <a href="{{ url('/dashboard?' . http_build_query($base)) }}"
                            class="rounded-lg px-2.5 py-1.5 text-xs font-medium text-brand-700 hover:bg-brand-50">Semua
                            status</a>
                    @endif
                </div>

                <ul class="divide-y divide-slate-100">
                    @forelse ($list as $r)
                        @php
                            $boroslah = $r->status === 'BOROS';
                            $pct = $r->qty_mto > 0 ? round(($r->qty_req / $r->qty_mto) * 100) : 100;
                            $summaryUrl = url(
                                '/summary?' .
                                    http_build_query([
                                        'project' => $r->project_id,
                                        'material' => $r->material_id,
                                    ]),
                            );
                        @endphp
                        <li class="px-5 py-4 transition hover:bg-slate-50/70">
                            <a href="{{ $summaryUrl }}" class="block">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-400">
                                            Hull {{ $r->hull_no }} &middot; {{ $r->item_code }}
                                        </p>
                                        <p class="mt-0.5 break-words text-sm font-medium text-slate-900">
                                            {{ $r->deskripsi }}</p>
                                    </div>
                                    @if ($boroslah)
                                        <span
                                            class="shrink-0 rounded-full bg-red-50 px-2.5 py-1 text-xs font-semibold text-red-600 ring-1 ring-inset ring-red-200">
                                            Boros {{ $fmt(abs($r->sisa)) }}</span>
                                    @else
                                        <span
                                            class="shrink-0 rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-600 ring-1 ring-inset ring-amber-200">
                                            Kurang {{ $fmt($r->sisa) }}</span>
                                    @endif
                                </div>
                                <div class="mt-3 flex items-center gap-3">
                                    <div class="h-2 flex-1 overflow-hidden rounded-full bg-slate-100">
                                        <div class="h-full rounded-full {{ $boroslah ? 'bg-red-500' : 'bg-amber-500' }}"
                                            style="width: {{ min($pct, 100) }}%"></div>
                                    </div>
                                    <span
                                        class="w-12 text-right text-xs font-semibold text-slate-600">{{ $pct }}%</span>
                                </div>
                                <p class="mt-1.5 text-xs text-slate-500">
                                    Diminta <b class="text-slate-700">{{ $fmt($r->qty_req) }}</b>
                                    dari MTO <b class="text-slate-700">{{ $fmt($r->qty_mto) }}</b>
                                </p>
                            </a>

                            {{-- Per panel --}}
                            @if ($r->panels->isNotEmpty())
                                <div class="mt-2 flex flex-wrap gap-1.5">
                                    @foreach ($r->panels as $pn)
                                        <a href="{{ url(
                                            '/material-requests?' .
                                                http_build_query(
                                                    array_filter([
                                                        'project' => $r->project_id,
                                                        'panel' => $pn->id,
                                                        'dari' => $dari,
                                                        'sampai' => $sampai,
                                                    ]),
                                                ),
                                        ) }}"
                                            class="rounded-md bg-slate-100 px-2 py-1 text-[11px] font-medium text-slate-600 hover:bg-brand-50 hover:text-brand-700">
                                            {{ $pn->nama }}: <b>{{ $fmt($pn->qty) }}</b>
                                        </a>
                                    @endforeach
                                </div>
                            @endif
                        </li>
                    @empty
                        <li class="px-5 py-14 text-center text-sm text-slate-400">
                            Tidak ada plate yang boros atau kurang request.
                        </li>
                    @endforelse
                </ul>

                @if ($list->hasPages())
                    <div class="border-t border-slate-100 px-5 py-3">{{ $list->links() }}</div>
                @endif
            </div>

            {{-- Status item --}}
            <div class="rounded-2xl border border-slate-200/70 bg-white p-5 shadow-sm">
                <h2 class="text-sm font-semibold text-slate-900">Status item</h2>
                <p class="mt-0.5 text-xs text-slate-500">Klik untuk filter daftar</p>

                <div class="mx-auto mt-6 w-fit rounded-full bg-gradient-to-b from-slate-50 to-slate-100 p-3 shadow-inner">
                    <div class="relative size-44 rounded-full shadow-lg"
                        style="background: {{ $total ? "conic-gradient(#f59e0b 0deg {$d1}deg, #10b981 {$d1}deg {$d2}deg, #ef4444 {$d2}deg 360deg)" : '#e2e8f0' }}">
                        <div
                            class="absolute inset-[22px] flex flex-col items-center justify-center rounded-full bg-white shadow-md">
                            <p class="text-3xl font-bold text-slate-900">{{ $total }}</p>
                            <p class="text-[11px] font-medium uppercase tracking-wider text-slate-400">total item</p>
                        </div>
                    </div>
                </div>

                <ul class="mt-6 space-y-2">
                    @foreach ([['KURANG REQ', 'Kurang Req', 'bg-amber-500', 'text-amber-600', $kurang, true], ['SESUAI MTO', 'Sesuai MTO', 'bg-emerald-500', 'text-emerald-600', $sesuai, false], ['BOROS', 'Boros', 'bg-red-500', 'text-red-600', $boros, true]] as [$key, $name, $dot, $txt, $n, $clickable])
                        <li>
                            @if ($clickable)
                                <a href="{{ $statusUrl($key) }}"
                                    class="block rounded-xl border p-3 transition hover:bg-slate-50 {{ $status === $key ? 'border-slate-300 bg-slate-50' : 'border-slate-100' }}">
                                @else
                                    <div class="block rounded-xl border border-slate-100 p-3">
                            @endif
                            <div class="flex items-center justify-between">
                                <span class="flex items-center gap-2 text-sm font-medium text-slate-700">
                                    <span class="size-2.5 rounded-full {{ $dot }}"></span>{{ $name }}
                                </span>
                                <span class="flex items-baseline gap-1.5">
                                    <span class="text-xl font-bold {{ $txt }}">{{ $n }}</span>
                                    <span class="text-xs text-slate-400">{{ $pctOf($n) }}%</span>
                                </span>
                            </div>
                            @if ($clickable)
                                </a>
                            @else
            </div>
            @endif
            </li>
            @endforeach
            </ul>
        </div>
    </div>
    </div>
@endsection
