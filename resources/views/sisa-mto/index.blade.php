@extends('layouts.app')

@section('title', 'Sisa MTO')

@section('content')
    @php
        $fmt = fn($n) => rtrim(rtrim(number_format((float) $n, 3, ',', '.'), '0'), ',') ?: '0';
        $ctl = 'h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm';
        $base = array_filter(['lokasi' => $lokasiId, 'hull' => $hullIds, 'q' => $q]);
        $badge = [
            'SISA' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            'KURANG' => 'bg-red-50 text-red-700 border-red-200',
        ];
        $label = ['SISA' => 'Sisa', 'KURANG' => 'Kurang'];
    @endphp

    <div class="mx-auto max-w-7xl">
        <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="min-w-0">
                <h1 class="text-xl font-semibold text-slate-900 sm:text-2xl">Sisa MTO</h1>
                <p class="mt-1 text-sm text-slate-500">Sisa atau kurang material per lokasi (MTO Plan aktif dikurangi total
                    request). Pilih hull untuk membatasi hull mana yang ikut dihitung.</p>
            </div>

            {{-- Print semua baris sesuai filter yang sedang aktif --}}
            @if ($list->total() > 0)
                <a href="{{ url('/sisa-mto/print?' . http_build_query($base + array_filter(['status' => $status]))) }}"
                    target="_blank"
                    class="inline-flex shrink-0 items-center justify-center gap-2 rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition-colors hover:bg-slate-100">
                    <i class="bi bi-printer"></i> Print
                </a>
            @endif
        </div>

        {{-- Filter --}}
        <form method="GET" action="{{ url('/sisa-mto') }}" class="mb-4 grid gap-2 sm:grid-cols-3">
            <select name="lokasi" aria-label="Lokasi" class="{{ $ctl }}"
                onchange="this.form.querySelectorAll('[name=&quot;hull[]&quot;]').forEach(c => c.checked = false); this.form.submit()">
                <option value="">Semua lokasi</option>
                @foreach ($lokasis as $l)
                    <option value="{{ $l->id }}" @selected($l->id === $lokasiId)>{{ $l->nama_lokasi }}</option>
                @endforeach
            </select>

            {{-- Hull: dropdown, boleh pilih banyak; kosong = semua hull. Diterapkan saat dropdown ditutup --}}
            <div class="relative" x-data="{
                open: false,
                awal: '',
                pilihan() {
                    return [...this.$root.querySelectorAll('input:checked')].map(c => c.value).join();
                },
                buka() {
                    this.awal = this.pilihan();
                    this.open = true;
                },
                tutup() {
                    if (!this.open) return;
                    this.open = false;
                    if (this.pilihan() !== this.awal) this.$root.closest('form').submit();
                },
            }" @click.outside="tutup()" @keydown.escape="tutup()">
                <button type="button" @click="open ? tutup() : buka()" :aria-expanded="open" aria-label="Hull"
                    @disabled($projects->isEmpty())
                    class="{{ $ctl }} flex items-center justify-between gap-2 text-left disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-400">
                    <span class="truncate">
                        @if ($projects->isEmpty())
                            Tidak ada hull
                        @elseif (count($hullIds) > 1)
                            {{ count($hullIds) }} hull dipilih
                        @elseif ($hullIds)
                            Hull {{ $projects->firstWhere('id', $hullIds[0])?->hull_no }}
                        @else
                            Semua hull
                        @endif
                    </span>
                    <i class="bi bi-chevron-down shrink-0 text-xs"></i>
                </button>

                <div x-show="open" x-cloak
                    class="absolute z-30 mt-1 w-full overflow-hidden rounded-lg border border-slate-200 bg-white shadow-lg">
                    <div class="max-h-56 overflow-y-auto py-1">
                        @foreach ($projects as $p)
                            <label
                                class="flex cursor-pointer items-center gap-2 px-3 py-2 text-sm text-slate-700 hover:bg-slate-100">
                                <input type="checkbox" name="hull[]" value="{{ $p->id }}"
                                    @checked(in_array($p->id, $hullIds)) class="rounded border-slate-300">
                                Hull {{ $p->hull_no }}
                            </label>
                        @endforeach
                    </div>
                    <div class="flex items-center justify-between gap-2 border-t border-slate-100 px-3 py-2 text-sm">
                        <button type="button"
                            @click="$root.querySelectorAll('input').forEach(c => c.checked = false); tutup()"
                            class="text-slate-500 hover:underline">Semua hull</button>
                        <button type="button" @click="tutup()"
                            class="font-semibold text-slate-900 hover:underline">Terapkan</button>
                    </div>
                </div>
            </div>

            <input type="text" name="q" value="{{ $q }}" placeholder="Cari item code / material"
                class="{{ $ctl }}">

            @if ($status)
                <input type="hidden" name="status" value="{{ $status }}">
            @endif
        </form>

        {{-- Filter status --}}
        <div class="mb-4 flex flex-wrap items-center gap-2">
            <a href="{{ url('/sisa-mto?' . http_build_query($base)) }}"
                class="rounded-lg border px-3 py-1.5 text-sm font-medium {{ !$status ? 'border-slate-900 bg-slate-900 text-white' : 'border-slate-300 bg-white text-slate-700' }}">
                Semua ({{ array_sum($counts) }})
            </a>
            @foreach ($statuses as $s)
                <a href="{{ url('/sisa-mto?' . http_build_query($base + ['status' => $s])) }}"
                    class="rounded-lg border px-3 py-1.5 text-sm font-medium {{ $status === $s ? 'border-slate-900 bg-slate-900 text-white' : 'border-slate-300 bg-white text-slate-700' }}">
                    {{ $label[$s] }} ({{ $counts[$s] }})
                </a>
            @endforeach
        </div>

        @if ($tanpaMto->isNotEmpty())
            <div class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">
                Belum punya MTO Plan aktif, tidak ikut dihitung: Hull {{ $tanpaMto->implode(', ') }}.
            </div>
        @endif

        @if ($list->isEmpty())
            <div class="rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-400">
                Tidak ada data.
            </div>
        @else
            {{-- HP: kartu per baris (tanpa geser samping) --}}
            <ul class="space-y-2 md:hidden">
                @foreach ($list as $row)
                    <li class="rounded-lg border border-slate-200 bg-white px-3 py-2.5 shadow-sm">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-[11px] font-semibold text-slate-500">{{ $row->lokasi }}</p>
                                <p class="mt-0.5 text-[11px] font-bold tracking-wide text-brand-700">{{ $row->item_code }}
                                </p>
                                <p class="break-words text-sm font-medium leading-snug text-slate-900">
                                    {{ $row->deskripsi }}</p>
                            </div>
                            <span
                                class="shrink-0 rounded-md border px-2 py-0.5 text-xs font-semibold {{ $badge[$row->status] }}">
                                {{ $label[$row->status] }}
                            </span>
                        </div>

                        <div class="mt-2 grid grid-cols-3 gap-2 border-t border-slate-100 pt-2 text-center">
                            <div>
                                <p class="text-[10px] font-semibold uppercase text-slate-400">MTO</p>
                                <p class="text-sm font-semibold text-slate-800">{{ $fmt($row->qty_mto) }}</p>
                            </div>
                            <div>
                                <p class="text-[10px] font-semibold uppercase text-slate-400">Request</p>
                                <p class="text-sm font-semibold text-slate-800">{{ $fmt($row->qty_req) }}</p>
                            </div>
                            <div>
                                <p class="text-[10px] font-semibold uppercase text-slate-400">
                                    {{ $row->status === 'KURANG' ? 'Kurang' : 'Sisa' }}</p>
                                <p
                                    class="text-sm font-bold {{ $row->status === 'KURANG' ? 'text-red-600' : 'text-emerald-700' }}">
                                    {{ $fmt(abs($row->sisa)) }}</p>
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>

            {{-- Tablet & desktop: tabel --}}
            <div class="hidden overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm md:block">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-4 py-2.5">Lokasi</th>
                            <th class="px-4 py-2.5">Item Code</th>
                            <th class="px-4 py-2.5">Material</th>
                            <th class="px-4 py-2.5 text-right">MTO</th>
                            <th class="px-4 py-2.5 text-right">Request</th>
                            <th class="px-4 py-2.5 text-right">Sisa / Kurang</th>
                            <th class="px-4 py-2.5">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($list as $row)
                            <tr class="hover:bg-slate-50">
                                <td class="whitespace-nowrap px-4 py-2.5">{{ $row->lokasi }}</td>
                                <td class="whitespace-nowrap px-4 py-2.5 font-medium">{{ $row->item_code }}</td>
                                <td class="px-4 py-2.5">{{ $row->deskripsi }}</td>
                                <td class="whitespace-nowrap px-4 py-2.5 text-right">{{ $fmt($row->qty_mto) }}</td>
                                <td class="whitespace-nowrap px-4 py-2.5 text-right">{{ $fmt($row->qty_req) }}</td>
                                <td
                                    class="whitespace-nowrap px-4 py-2.5 text-right font-semibold {{ $row->status === 'KURANG' ? 'text-red-600' : 'text-emerald-700' }}">
                                    {{ $row->status === 'KURANG' ? '-' . $fmt(abs($row->sisa)) : $fmt($row->sisa) }}
                                </td>
                                <td class="px-4 py-2.5">
                                    <span
                                        class="rounded-md border px-2 py-0.5 text-xs font-semibold {{ $badge[$row->status] }}">
                                        {{ $label[$row->status] }}
                                    </span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4 flex flex-col items-center gap-3 sm:flex-row sm:justify-between">
                <p class="text-xs text-slate-500">
                    Menampilkan {{ $list->firstItem() }}&ndash;{{ $list->lastItem() }} dari {{ $list->total() }} baris
                </p>
                <div class="max-w-full overflow-x-auto">{{ $list->onEachSide(1)->links() }}</div>
            </div>
        @endif
    </div>
@endsection
