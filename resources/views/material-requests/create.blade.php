@extends('layouts.app')

@section('title', 'Request Material Baru')

@section('content')
    @php
        $rows = old('items') ?: [
            ['material_id' => '', 'qty' => '', 'panel_id' => '', 'jenis_mto_id' => '', 'remark' => ''],
        ];
        $field =
            'block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20';
        $labelCls = 'mb-1 block text-xs font-semibold uppercase tracking-wider text-slate-500';
    @endphp

    <div class="mb-5">
        <a href="{{ url('/material-requests') }}" class="text-sm text-slate-500 hover:text-slate-700">
            <i class="bi bi-arrow-left"></i> Kembali
        </a>
        <h1 class="mt-2 text-xl font-semibold tracking-tight text-slate-900 sm:text-2xl">Request Material Baru</h1>
        <p class="mt-1 text-sm text-slate-500">Isi material, panel, jenis MTO, dan qty. Material yang tersedia sesuai MTO
            hull yang dipilih. Klik Tambah Item untuk baris berikutnya.</p>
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
        @elseif (!$hasMto)
            <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-6 text-center text-sm text-amber-800">
                Hull {{ $project->hull_no }} belum punya MTO Actual aktif, jadi belum bisa request material.
                Buat dan aktifkan MTO Actual hull ini dulu.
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
                @include('material-requests._items')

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
