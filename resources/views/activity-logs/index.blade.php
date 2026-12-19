@extends('layouts.app')

@section('title', 'Log Aktivitas')

@section('content')
    @php
        $ctl =
            'h-9 w-full rounded-md border border-slate-300 bg-white px-2.5 text-xs text-slate-900 focus:border-slate-900 focus:outline-none focus:ring-2 focus:ring-slate-900/10';
        $badge = [
            'Tambah' => 'background:#bbf7d0;color:#14532d;',
            'Ajukan Edit' => 'background:#fde68a;color:#78350f;',
            'Setujui' => 'background:#a7f3d0;color:#064e3b;',
            'Tolak' => 'background:#fda4af;color:#881337;',
            'Aktifkan' => 'background:#bae6fd;color:#0c4a6e;',
            'Ubah Status' => 'background:#ddd6fe;color:#4c1d95;',
            'Hapus' => 'background:#fecaca;color:#7f1d1d;',
        ];
        $filterAktif = $hull || $modul || $user || $q !== '';

        $grouped = $logs->getCollection()->groupBy(fn($l) => $l->created_at->format('Y-m-d'));
        $terbaruId = $logs->currentPage() === 1 ? optional($logs->first())->id : null;
    @endphp

    <div class="mx-auto max-w-6xl">
        {{-- Header --}}
        <div class="mb-4 flex flex-wrap items-baseline justify-between gap-x-3">
            <h1 class="text-lg font-semibold tracking-tight text-slate-900 sm:text-xl">Log Aktivitas</h1>
            <p class="text-xs text-slate-500">
                @if ($hull)
                    Hull {{ $hull }} ·
                @endif
                {{ $logs->total() }} aktivitas
            </p>
        </div>

        {{-- Filter --}}
        <form method="GET" action="{{ url('/activity-logs') }}"
            class="mb-5 grid grid-cols-2 gap-2.5 lg:grid-cols-[repeat(3,minmax(0,1fr))_minmax(0,1.4fr)_auto]">
            <select name="hull" onchange="this.form.submit()" class="{{ $ctl }}">
                <option value="">Semua hull</option>
                @foreach ($hulls as $h)
                    <option value="{{ $h }}" @selected($hull === (string) $h)>Hull {{ $h }}</option>
                @endforeach
            </select>

            <select name="user_name" onchange="this.form.submit()" class="{{ $ctl }}">
                <option value="">Semua user</option>
                @foreach ($users as $u)
                    <option value="{{ $u }}" @selected($user === $u)>{{ $u }}</option>
                @endforeach
            </select>

            <select name="modul" onchange="this.form.submit()" class="{{ $ctl }}">
                <option value="">Semua modul</option>
                @foreach ($moduls as $m)
                    <option value="{{ $m }}" @selected($modul === $m)>{{ $m }}</option>
                @endforeach
            </select>

            <input type="text" name="q" value="{{ $q }}" placeholder="Cari keterangan"
                class="{{ $ctl }}">

            <div class="col-span-2 flex gap-2.5 lg:col-span-1">
                <button type="submit"
                    class="h-9 flex-1 rounded-md bg-slate-900 px-4 text-xs font-semibold text-white hover:bg-slate-700">Cari</button>
                @if ($filterAktif)
                    <a href="{{ url('/activity-logs') }}"
                        class="inline-flex h-9 flex-1 items-center justify-center rounded-md border border-slate-300 px-4 text-xs font-semibold text-slate-600 hover:bg-slate-100">Reset</a>
                @endif
            </div>
        </form>

        {{-- Timeline --}}
        @forelse ($grouped as $tanggal => $items)
            @php
                $tgl = \Illuminate\Support\Carbon::parse($tanggal);
                $labelTgl = $tgl->isToday() ? 'Hari ini' : ($tgl->isYesterday() ? 'Kemarin' : $tgl->format('d M Y'));
            @endphp

            <div class="mb-2.5 mt-6 flex items-center gap-3 first:mt-0">
                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-500">{{ $labelTgl }}</h2>
                <div class="h-px flex-1 bg-slate-200"></div>
            </div>

            <ol class="ml-2 space-y-2 border-l-2 border-slate-200 pl-5">
                @foreach ($items as $log)
                    @php $baru = $log->id === $terbaruId; @endphp
                    <li class="relative">
                        {{-- Titik di garis --}}
                        <span
                            class="absolute -left-[27px] top-1/2 h-2.5 w-2.5 -translate-y-1/2 rounded-full ring-4 ring-white {{ $baru ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>

                        {{-- Satu baris --}}
                        <div
                            class="flex items-center gap-3 rounded-lg border px-3.5 py-2.5 text-[13px] shadow-sm {{ $baru ? 'border-emerald-300 bg-emerald-50' : 'border-slate-200 bg-white' }}">
                            <span
                                class="w-[3.75rem] shrink-0 tabular-nums text-slate-500">{{ $log->created_at->format('H:i:s') }}</span>

                            <span class="shrink-0 rounded px-2 py-0.5 text-[10px] font-bold uppercase leading-4"
                                style="{{ $badge[$log->aksi] ?? 'background:#e2e8f0;color:#334155;' }}">{{ $log->aksi }}</span>

                            @if ($baru)
                                <span
                                    class="shrink-0 rounded bg-emerald-600 px-2 py-0.5 text-[10px] font-bold uppercase leading-4 text-white">Terbaru</span>
                            @endif

                            <span class="shrink-0 font-medium text-slate-900">{{ $log->username }}</span>

                            <span class="hidden shrink-0 text-slate-500 md:inline">{{ $log->modul }}</span>

                            @if ($log->hull_no)
                                <span class="shrink-0 font-medium text-slate-700">H{{ $log->hull_no }}</span>
                            @endif

                            <span class="min-w-0 flex-1 truncate text-slate-700"
                                title="{{ $log->modul }} · {{ $log->keterangan }}">{{ $log->keterangan }}</span>
                        </div>
                    </li>
                @endforeach
            </ol>
        @empty
            <div class="rounded-lg border border-dashed border-slate-300 py-10 text-center text-xs text-slate-400">
                Belum ada aktivitas.
            </div>
        @endforelse

        <div class="mt-6">{{ $logs->links() }}</div>
    </div>
@endsection
