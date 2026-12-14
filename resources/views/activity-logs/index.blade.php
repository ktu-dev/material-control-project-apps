@extends('layouts.app')

@section('title', 'Log Aktivitas')

@section('content')
    @php
        $ctl =
            'h-9 w-full rounded-md border border-slate-300 bg-white px-2 text-xs text-slate-900 focus:border-slate-900 focus:outline-none focus:ring-2 focus:ring-slate-900/10';
        $badge = [
            'Tambah' => 'background:#bbf7d0;color:#14532d;',
            'Ajukan Edit' => 'background:#fde68a;color:#78350f;',
            'Setujui' => 'background:#a7f3d0;color:#064e3b;',
            'Tolak' => 'background:#fda4af;color:#881337;',
            'Aktifkan' => 'background:#bae6fd;color:#0c4a6e;',
            'Ubah Status' => 'background:#ddd6fe;color:#4c1d95;',
            'Hapus' => 'background:#fecaca;color:#7f1d1d;',
        ];
    @endphp

    <div class="mx-auto max-w-7xl">
        <div class="mb-4">
            <h1 class="text-xl font-semibold tracking-tight text-slate-900 sm:text-2xl">Log Aktivitas</h1>
            <p class="mt-1 text-sm text-slate-500">Siapa melakukan apa dan kapan. {{ $logs->total() }} aktivitas.</p>
        </div>

        <form method="GET" action="{{ url('/activity-logs') }}" class="mb-4 grid gap-2 sm:grid-cols-4">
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

            <a href="{{ url('/activity-logs') }}"
                class="inline-flex h-9 items-center justify-center rounded-md border border-slate-300 px-3 text-xs font-semibold text-slate-500 hover:bg-slate-100">Reset</a>
        </form>

        <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="whitespace-nowrap px-4 py-3">Waktu</th>
                        <th class="px-4 py-3">User</th>
                        <th class="px-4 py-3">Modul</th>
                        <th class="px-4 py-3">Aksi</th>
                        <th class="px-4 py-3">Hull</th>
                        <th class="px-4 py-3">Keterangan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($logs as $log)
                        <tr class="hover:bg-slate-50">
                            <td class="whitespace-nowrap px-4 py-2.5 text-slate-600">
                                {{ $log->created_at->format('d M Y H:i:s') }}</td>
                            <td class="whitespace-nowrap px-4 py-2.5 font-medium text-slate-900">{{ $log->username }}</td>
                            <td class="whitespace-nowrap px-4 py-2.5 text-slate-600">{{ $log->modul }}</td>
                            <td class="whitespace-nowrap px-4 py-2.5">
                                <span class="rounded px-2 py-0.5 text-[11px] font-bold uppercase"
                                    style="{{ $badge[$log->aksi] ?? 'background:#e2e8f0;color:#334155;' }}">{{ $log->aksi }}</span>
                            </td>
                            <td class="whitespace-nowrap px-4 py-2.5 text-slate-600">{{ $log->hull_no ?? '-' }}</td>
                            <td class="min-w-[16rem] px-4 py-2.5 text-slate-800">{{ $log->keterangan }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center text-slate-400">Belum ada aktivitas.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $logs->links() }}</div>
    </div>
@endsection
