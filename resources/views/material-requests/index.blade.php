@extends('layouts.app')

@section('title', 'Request Material')

@section('content')
    @php
        $fmt = fn($n) => rtrim(rtrim(number_format((float) $n, 3, ',', '.'), '0'), ',');
        $me = auth()->user();
        $canCreate = in_array($me->role, ['superadmin', 'project', 'production']);
        $canEdit = fn($mr) => in_array($me->role, ['superadmin', 'project', 'production']);
        $showAksi = in_array($me->role, ['superadmin', 'project', 'production']);
        $ctl =
            'h-9 w-full min-w-0 rounded-md border border-slate-300 bg-white px-2 text-xs text-slate-900 focus:border-slate-900 focus:outline-none focus:ring-2 focus:ring-slate-900/10';
        $cell = 'min-w-[7.5rem] flex-1';
    @endphp

    {{-- Filter: HP tersusun ke bawah (1 kolom), web tetap satu baris --}}
    <style>
        .rq-filter {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.5rem;
        }

        .rq-filter>div,
        .rq-filter>a {
            flex: 1 1 0%;
            min-width: 7.5rem;
        }

        .rq-filter select,
        .rq-filter input[type="date"],
        .rq-filter>a {
            height: 2.25rem;
            box-sizing: border-box;
        }

        .rq-filter select,
        .rq-filter input[type="date"] {
            padding: 0 0.5rem;
            border: 1px solid #cbd5e1;
            border-radius: 0.375rem;
            background-color: #fff;
            font-size: 0.75rem;
        }

        @media (max-width: 639px) {
            .rq-filter {
                flex-direction: column;
                align-items: stretch;
                flex-wrap: nowrap;
            }

            .rq-filter>div,
            .rq-filter>a {
                flex: none;
                width: 100%;
                min-width: 0;
            }

            .rq-filter select,
            .rq-filter input {
                width: 100%;
                min-width: 0;
            }
        }
    </style>

    <div class="mx-auto max-w-7xl">
        {{-- Header --}}
        <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-xl font-semibold tracking-tight text-slate-900 sm:text-2xl">Request Material</h1>
                <p class="mt-1 text-sm text-slate-500">{{ $items->total() }} item request</p>
            </div>

            {{-- Sama seperti Berita Acara. HP: dua kolom, web: satu baris --}}
            <div class="grid grid-cols-2 gap-2 sm:flex">
                @if ($items->total() > 0)
                    <a href="{{ url('/material-requests/print?' . http_build_query(array_filter(['lokasi' => $lokasiId, 'project' => $projectId, 'panel' => $panelId, 'material' => $materialId, 'dari' => $dari, 'sampai' => $sampai]))) }}"
                        target="_blank"
                        class="inline-flex items-center justify-center gap-2 rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition-colors hover:bg-slate-100">
                        <i class="bi bi-printer"></i> Print
                    </a>
                @endif

                {{-- Log Activity: siapa menambah / mengubah request --}}
                @include('log-activity._tombol', ['modul' => 'Request Material'])

                @if ($canCreate)
                    <a href="{{ url('/material-requests/create' . ($projectId ? '?project=' . $projectId : '')) }}"
                        class="{{ $items->total() > 0 ? 'col-span-2' : '' }} inline-flex items-center justify-center gap-2 rounded-lg bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-slate-700">
                        <i class="bi bi-plus-lg"></i> Request Baru
                    </a>
                @endif
            </div>
        </div>

        @if (session('success'))
            <div class="mb-3 rounded-lg border border-green-200 bg-green-50 px-3 py-2 text-sm text-green-800">
                {{ session('success') }}
            </div>
        @endif

        {{-- Filter: web satu baris, HP tersusun ke bawah --}}
        <form method="GET" action="{{ url('/material-requests') }}" class="rq-filter mb-4">
            @if ($materialId)
                <input type="hidden" name="material" value="{{ $materialId }}">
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
                    <option value="">Semua hull</option>
                    @foreach ($projects as $p)
                        <option value="{{ $p->id }}" @selected($p->id === $projectId)>Hull {{ $p->hull_no }}</option>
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
                <input name="dari" type="date" value="{{ $dari }}" title="Dari tanggal"
                    aria-label="Dari tanggal" onchange="this.form.submit()" class="{{ $ctl }}">
            </div>

            <div class="{{ $cell }}">
                <input name="sampai" type="date" value="{{ $sampai }}" title="Sampai tanggal"
                    aria-label="Sampai tanggal" onchange="this.form.submit()" class="{{ $ctl }}">
            </div>

            <a href="{{ url('/material-requests') }}"
                class="{{ $cell }} inline-flex h-9 items-center justify-center gap-1 rounded-md border px-3 text-xs font-semibold transition-colors {{ $filtered ? 'border-red-200 text-red-600 hover:bg-red-50' : 'border-slate-300 text-slate-500 hover:bg-slate-100' }}">
                Reset
            </a>

            <noscript><button type="submit"
                    class="h-9 rounded-md bg-slate-900 px-3 text-xs text-white">OK</button></noscript>
        </form>

        {{-- Penanda filter material aktif --}}
        @if ($material)
            <div
                class="mb-3 flex items-start justify-between gap-3 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs text-slate-600 shadow-sm">
                <p class="min-w-0 break-words">
                    Material: <strong class="text-slate-900">{{ $material->item_code }}</strong>
                    &middot; {{ $material->deskripsi }}
                </p>
                <a href="{{ url('/material-requests?' . http_build_query(array_filter(['lokasi' => $lokasiId, 'project' => $projectId, 'panel' => $panelId, 'dari' => $dari, 'sampai' => $sampai]))) }}"
                    class="shrink-0 font-semibold text-red-600 hover:underline">Hapus</a>
            </div>
        @endif

        @if ($items->isEmpty())
            <div class="rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-400">
                {{ $filtered ? 'Tidak ada request yang cocok dengan filter.' : 'Belum ada request material.' }}
            </div>
        @else
            {{-- HP: kartu padat --}}
            <ul class="space-y-2 md:hidden">
                @foreach ($items as $item)
                    @php
                        $mr = $item->materialRequest;
                    @endphp
                    <li class="rounded-lg border border-slate-200 bg-white px-3 py-2.5 shadow-sm">
                        <div class="mb-1 flex items-center gap-2">
                            <p class="text-[11px] font-bold tracking-wide text-brand-700">{{ $mr->no_invoice ?? '-' }}</p>
                            @if ($canEdit($mr))
                                <a href="{{ url('/material-requests/' . $mr->id . '/edit') }}"
                                    class="ml-auto text-xs font-semibold text-slate-500 hover:text-slate-800">
                                    <i class="bi bi-pencil-square"></i> Edit
                                </a>
                            @endif
                        </div>
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-[11px] font-semibold text-slate-500">{{ $item->material->item_code ?? '-' }}
                                </p>
                                <p class="break-words text-sm font-medium leading-snug text-slate-900">
                                    {{ $item->material->deskripsi ?? '-' }}</p>
                            </div>
                            <span class="shrink-0 rounded-md bg-slate-900 px-2.5 py-1 text-sm font-bold text-white">
                                {{ $fmt($item->qty) }}</span>
                        </div>
                        <p class="mt-1.5 text-xs text-slate-500">
                            Hull {{ $mr->project->hull_no ?? '-' }} · {{ $item->panel->nama_panel ?? '-' }}
                            · {{ $item->jenisMto->nama_jenis_mto ?? '-' }}
                        </p>
                        <p class="mt-0.5 text-xs text-slate-500">
                            {{ $mr->tanggal_request->format('d M Y H:i') }} · {{ $mr->creator->username ?? '-' }}
                        </p>
                        @if ($item->remark)
                            <p class="mt-0.5 text-xs text-slate-400">{{ $item->remark }}</p>
                        @endif
                    </li>
                @endforeach
            </ul>

            {{-- Tablet & desktop: tabel --}}
            <div class="hidden overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm md:block">
                <div class="overflow-x-auto">
                    <table class="w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="whitespace-nowrap px-4 py-3">Invoice</th>
                                <th class="px-4 py-3">Material</th>
                                <th class="whitespace-nowrap px-4 py-3">Hull</th>
                                <th class="whitespace-nowrap px-4 py-3">Panel</th>
                                <th class="whitespace-nowrap px-4 py-3">Jenis MTO</th>
                                <th class="whitespace-nowrap px-4 py-3 text-right">Qty Request</th>
                                <th class="px-4 py-3">Remark</th>
                                <th class="whitespace-nowrap px-4 py-3">Tanggal</th>
                                <th class="whitespace-nowrap px-4 py-3">Oleh</th>
                                @if ($showAksi)
                                    <th class="whitespace-nowrap px-4 py-3">Aksi</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($items as $item)
                                @php
                                    $mr = $item->materialRequest;
                                @endphp
                                <tr class="hover:bg-slate-50">
                                    <td class="whitespace-nowrap px-4 py-3 text-xs font-bold text-brand-700">
                                        {{ $mr->no_invoice ?? '-' }}
                                    </td>
                                    <td class="px-4 py-3">
                                        <span
                                            class="font-medium text-slate-900">{{ $item->material->item_code ?? '-' }}</span>
                                        <span
                                            class="block text-xs text-slate-500">{{ $item->material->deskripsi ?? '' }}</span>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 font-medium text-slate-900">
                                        {{ $mr->project->hull_no ?? '-' }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-slate-700">
                                        {{ $item->panel->nama_panel ?? '-' }}</td>
                                    <td class="px-4 py-3 text-slate-700">{{ $item->jenisMto->nama_jenis_mto ?? '-' }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right font-semibold text-slate-900">
                                        {{ $fmt($item->qty) }}</td>
                                    <td class="px-4 py-3 text-slate-500">{{ $item->remark ?? '-' }}</td>
                                    <td class="whitespace-nowrap px-4 py-3">
                                        <span
                                            class="block font-medium text-slate-800">{{ $mr->tanggal_request->format('d M Y') }}</span>
                                        <span
                                            class="block text-xs text-slate-400">{{ $mr->tanggal_request->format('H:i') }}</span>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-slate-600">
                                        {{ $mr->creator->username ?? '-' }}</td>
                                    @if ($showAksi)
                                        <td class="whitespace-nowrap px-4 py-3">
                                            @if ($canEdit($mr))
                                                <a href="{{ url('/material-requests/' . $mr->id . '/edit') }}"
                                                    class="inline-flex items-center gap-1 text-xs font-semibold text-blue-600 hover:text-blue-800 hover:underline">
                                                    <i class="bi bi-pencil-square"></i> Edit
                                                </a>
                                            @endif
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <div class="mt-4">
            {{ $items->links() }}
        </div>
    </div>
@endsection
