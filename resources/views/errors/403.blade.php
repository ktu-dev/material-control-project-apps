@extends('layouts.app')

@section('title', 'Akses ditolak')

@section('content')
    <div class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center">
        <p class="text-4xl font-semibold text-slate-900">403</p>
        <p class="mt-2 text-sm text-slate-500">
            {{ $exception->getMessage() ?: 'Anda tidak punya akses ke halaman ini.' }}
        </p>
        <a href="{{ url('/dashboard') }}" class="mt-4 inline-block text-sm font-medium text-brand-700 hover:underline">Kembali
            ke Dashboard</a>
    </div>
@endsection
