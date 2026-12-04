@extends('layouts.app')

@section('title', 'Request Material Baru')

@section('content')
    @php
        $rows = old('items') ?: [['material_id' => '', 'qty' => '', 'panel_id' => '', 'remark' => '']];
        $field =
            'block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20';
        $labelCls = 'mb-1 block text-xs font-semibold uppercase tracking-wider text-slate-500';
    @endphp

    {{-- HP: tabel item berubah jadi kartu per item (tanpa geser samping). Web tetap tabel. --}}
    <style>
        .rq-item-word {
            display: none;
        }

        @media (max-width: 767px) {
            .rq-table {
                display: block;
                min-width: 0 !important;
                width: 100% !important;
            }

            .rq-table thead {
                display: none;
            }

            .rq-table tbody {
                display: block;
            }

            .rq-table tbody tr {
                display: block;
                position: relative;
                padding: 0.75rem;
                border-bottom: 1px solid #e2e8f0;
            }

            .rq-table tbody tr:last-child {
                border-bottom: 0;
            }

            .rq-table td {
                display: block;
                width: auto !important;
                padding: 0.25rem 0 !important;
            }

            .rq-table td[data-label]::before {
                content: attr(data-label);
                display: block;
                margin-bottom: 2px;
                font-size: 10px;
                font-weight: 600;
                letter-spacing: 0.05em;
                text-transform: uppercase;
                color: #94a3b8;
            }

            .rq-table td.rq-no {
                font-size: 12px;
                font-weight: 700;
                color: #475569;
                padding-bottom: 0.25rem !important;
            }

            .rq-item-word {
                display: inline;
            }

            .rq-table td.rq-del {
                position: absolute;
                top: 0.35rem;
                right: 0.5rem;
                padding: 0 !important;
            }
        }
    </style>

    <div class="mb-5">
        <a href="{{ url('/material-requests') }}" class="text-sm text-slate-500 hover:text-slate-700">
            <i class="bi bi-arrow-left"></i> Kembali
        </a>
        <h1 class="mt-2 text-xl font-semibold tracking-tight text-slate-900 sm:text-2xl">Request Material Baru</h1>
        <p class="mt-1 text-sm text-slate-500">Isi material, qty, dan lokasi/panel. Klik Tambah Item untuk baris berikutnya.
        </p>
    </div>

    @if ($all->isEmpty())
        <div class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500">
            Belum ada project.
        </div>
    @else
        {{-- Pilih lokasi lalu hull (pilih dulu sebelum mengisi item) --}}
        <form method="GET" action="{{ url('/material-requests/create') }}"
            class="mb-4 grid gap-3 sm:max-w-xl sm:grid-cols-2">
            <div>
                <label for="lokasi" class="{{ $labelCls }}">Lokasi</label>
                <select id="lokasi" name="lokasi" onchange="this.form.project.value=''; this.form.submit()"
                    class="{{ $field }}">
                    @foreach ($lokasis as $l)
                        <option value="{{ $l->id }}" @selected($l->id === $lokasiId)>{{ $l->nama_lokasi }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="project" class="{{ $labelCls }}">Project</label>
                <select id="project" name="project" onchange="this.form.submit()" class="{{ $field }}">
                    @forelse ($projects as $p)
                        <option value="{{ $p->id }}" @selected($project && $p->id === $project->id)>
                            Hull {{ $p->hull_no }} ({{ $p->ukuran_kapal }} Ft)
                        </option>
                    @empty
                        <option value="">Tidak ada hull di lokasi ini</option>
                    @endforelse
                </select>
            </div>
        </form>

        @if (!$project)
            <div class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500">
                Belum ada hull di lokasi ini.
            </div>
        @else
            @if ($errors->any())
                <div class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                    <ul class="list-inside list-disc space-y-0.5">
                        @foreach ($errors->all() as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ url('/material-requests') }}" class="space-y-4">
                @csrf
                <input type="hidden" name="project_id" value="{{ $project->id }}">

                {{-- Tombol default untuk tombol Enter: selalu "Kirim", bukan tambah/hapus baris --}}
                <button type="submit" class="sr-only" tabindex="-1" aria-hidden="true">Kirim</button>

                {{-- Info project + tanggal & jam --}}
                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                    <p class="text-sm font-semibold text-slate-900">
                        Hull {{ $project->hull_no }} &middot; {{ $project->ukuran_kapal }} Ft
                    </p>
                    <div class="mt-3 sm:max-w-xs">
                        <label for="tanggal_request" class="mb-1 block text-sm font-medium text-slate-700">Tanggal &amp;
                            Jam</label>
                        <input id="tanggal_request" name="tanggal_request" type="datetime-local" required
                            value="{{ old('tanggal_request', now()->format('Y-m-d\TH:i')) }}" class="{{ $field }}">
                    </div>
                </div>

                {{-- Tabel item (HP: kartu per item) --}}
                <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="overflow-x-auto">
                        <table class="rq-table w-full min-w-[760px] divide-y divide-slate-200 text-sm">
                            <thead
                                class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                                <tr>
                                    <th class="w-10 px-3 py-2.5">#</th>
                                    <th class="px-3 py-2.5">Material</th>
                                    <th class="w-28 px-3 py-2.5">Qty</th>
                                    <th class="w-56 px-3 py-2.5">Lokasi / Panel</th>
                                    <th class="w-48 px-3 py-2.5">Remark</th>
                                    <th class="w-12 px-3 py-2.5"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($rows as $i => $row)
                                    <tr class="align-top">
                                        <td class="rq-no px-3 py-3 text-slate-500">
                                            <span class="rq-item-word">Item </span>{{ $loop->iteration }}
                                        </td>

                                        <td class="px-3 py-2" data-label="Material">
                                            <select name="items[{{ $i }}][material_id]"
                                                class="{{ $field }}">
                                                <option value="">Pilih material</option>
                                                @foreach ($materials as $m)
                                                    <option value="{{ $m->id }}" @selected((string) ($row['material_id'] ?? '') === (string) $m->id)>
                                                        {{ $m->item_code }} &mdash; {{ $m->deskripsi }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </td>

                                        <td class="px-3 py-2" data-label="Qty">
                                            <input type="number" step="1" min="1" inputmode="numeric"
                                                name="items[{{ $i }}][qty]" value="{{ $row['qty'] ?? '' }}"
                                                placeholder="0" class="{{ $field }}">
                                        </td>

                                        <td class="px-3 py-2" data-label="Lokasi / Panel">
                                            <select name="items[{{ $i }}][panel_id]"
                                                class="{{ $field }}">
                                                <option value="">Pilih panel</option>
                                                @foreach ($panels as $pn)
                                                    <option value="{{ $pn->id }}" @selected((string) ($row['panel_id'] ?? '') === (string) $pn->id)>
                                                        {{ $pn->nama_panel }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </td>

                                        <td class="px-3 py-2" data-label="Remark">
                                            <input type="text" maxlength="255" name="items[{{ $i }}][remark]"
                                                value="{{ $row['remark'] ?? '' }}" placeholder="Opsional"
                                                class="{{ $field }}">
                                        </td>

                                        <td class="rq-del px-3 py-2 text-right">
                                            @if (count($rows) > 1)
                                                <button type="submit" name="remove" value="{{ $i }}"
                                                    class="grid size-9 place-items-center rounded-lg text-slate-400 hover:bg-red-50 hover:text-red-600"
                                                    aria-label="Hapus baris">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="border-t border-slate-200 bg-slate-50 px-3 py-3">
                        <button type="submit" name="action" value="add"
                            class="inline-flex w-full items-center justify-center gap-2 rounded-lg border border-dashed border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-100 sm:w-auto">
                            <i class="bi bi-plus-lg"></i> Tambah Item
                        </button>
                    </div>
                </div>

                <div class="flex flex-col-reverse gap-2 sm:flex-row sm:items-center sm:justify-end sm:gap-3">
                    <a href="{{ url('/material-requests') }}"
                        class="w-full rounded-lg px-4 py-2.5 text-center text-sm font-medium text-slate-600 hover:bg-slate-100 sm:w-auto">Batal</a>
                    <button type="submit"
                        class="w-full rounded-lg bg-brand-700 px-4 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2 sm:w-auto">
                        Kirim Request
                    </button>
                </div>
            </form>
        @endif
    @endif
@endsection
