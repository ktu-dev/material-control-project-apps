@extends('layouts.app')

@section('title', 'Edit Request Material')

@section('content')
    @php
        $field =
            'block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20';
        $isSuper = auth()->user()->role === 'superadmin';
    @endphp

    <div class="mb-5">
        <a href="{{ url('/material-requests') }}" class="text-sm text-slate-500 hover:text-slate-700">
            <i class="bi bi-arrow-left"></i> Kembali
        </a>
        <h1 class="mt-2 text-xl font-semibold tracking-tight text-slate-900 sm:text-2xl">Edit {{ $mr->no_invoice }}</h1>
        <p class="mt-1 text-sm text-slate-500">
            @if ($isSuper)
                Perubahan langsung tersimpan.
            @else
                Perubahan tidak langsung berlaku. Harus disetujui superadmin dulu.
            @endif
        </p>
    </div>

    @if (!$hasMto)
        <div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            Hull {{ $project->hull_no }} tidak punya MTO Actual aktif, jadi perubahan belum bisa disimpan.
        </div>
    @endif

    @if ($pending && !$isSuper)
        <div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            Request ini masih punya pengajuan perubahan yang menunggu approval. Pengajuan baru belum bisa dikirim.
        </div>
    @endif

    @if ($errors->any())
        <div class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <ul class="list-inside list-disc space-y-0.5">
                @foreach ($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ url('/material-requests/' . $mr->id . '/edit') }}" class="space-y-4">
        @csrf
        <button type="submit" class="sr-only" tabindex="-1" aria-hidden="true">Kirim</button>

        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <p class="text-sm font-semibold text-slate-900">
                Hull {{ $project->hull_no }} &middot; {{ $project->ukuran_kapal }} Ft
            </p>
            <div class="mt-3 sm:max-w-xs">
                <label for="tanggal_request" class="mb-1 block text-sm font-medium text-slate-700">Tanggal &amp; Jam</label>
                <input id="tanggal_request" name="tanggal_request" type="datetime-local" required
                    value="{{ old('tanggal_request', $mr->tanggal_request->format('Y-m-d\TH:i')) }}"
                    class="{{ $field }}">
            </div>
        </div>

        @include('material-requests._items')

        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:items-center sm:justify-end sm:gap-3">
            <a href="{{ url('/material-requests') }}"
                class="w-full rounded-lg px-4 py-2.5 text-center text-sm font-medium text-slate-600 hover:bg-slate-100 sm:w-auto">Batal</a>
            <button type="submit" @disabled(($pending && !$isSuper) || !$hasMto)
                class="w-full rounded-lg bg-brand-700 px-4 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-brand-600 disabled:cursor-not-allowed disabled:opacity-50 sm:w-auto">
                {{ $isSuper ? 'Simpan Perubahan' : 'Ajukan Perubahan' }}
            </button>
        </div>
    </form>
@endsection
