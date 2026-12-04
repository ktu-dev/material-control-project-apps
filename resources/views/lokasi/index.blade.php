@extends('layouts.app')

@section('title', 'Lokasi')

@section('content')
    <div x-data="{
        open: {{ $errors->any() ? 'true' : 'false' }},
        mode: @js(old('_mode', 'create')),
        action: @js(old('_action', url('/lokasi'))),
        nama: @js(old('nama_lokasi', '')),
        openCreate() {
            this.mode = 'create';
            this.action = '{{ url('/lokasi') }}';
            this.nama = '';
            this.open = true;
        },
        openEdit(id, nama) {
            this.mode = 'edit';
            this.action = '{{ url('/lokasi') }}/' + id;
            this.nama = nama;
            this.open = true;
        }
    }" x-init="$watch('open', v => v && $nextTick(() => $refs.nama.focus()))" @keydown.escape.window="open = false">

        {{-- Header halaman --}}
        <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="min-w-0">
                <h1 class="text-xl font-semibold tracking-tight text-slate-900 sm:text-2xl">Lokasi</h1>
                <p class="mt-1 text-sm text-slate-500">Master data lokasi yang dipakai di Project.</p>
            </div>
            <button type="button" @click="openCreate()"
                class="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-brand-700 px-4 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-brand-600 sm:w-auto">
                <i class="bi bi-plus-lg"></i> Tambah Lokasi
            </button>
        </div>

        <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            {{-- Pencarian --}}
            <form method="GET" action="{{ url('/lokasi') }}"
                class="flex flex-col gap-2 border-b border-slate-200 p-3 sm:flex-row sm:items-center sm:justify-between sm:p-4">
                <div class="relative w-full sm:max-w-sm">
                    <i class="bi bi-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"></i>
                    <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari lokasi"
                        class="block w-full rounded-lg border border-slate-300 bg-white py-2 pl-9 pr-3 text-sm text-slate-900 placeholder:text-slate-400 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20">
                </div>
                <p class="text-xs text-slate-500">
                    {{ $lokasis->total() }} lokasi
                    @if (request('q'))
                        &middot; <a href="{{ url('/lokasi') }}" class="text-brand-700 hover:underline">Reset</a>
                    @endif
                </p>
            </form>

            {{-- Tampilan HP: kartu --}}
            <ul class="divide-y divide-slate-100 md:hidden">
                @forelse ($lokasis as $lokasi)
                    <li class="flex items-center justify-between gap-3 p-4">
                        <p class="min-w-0 break-words text-sm font-medium text-slate-900">{{ $lokasi->nama_lokasi }}</p>
                        <div class="flex shrink-0 items-center">
                            <button type="button" @click="openEdit({{ $lokasi->id }}, @js($lokasi->nama_lokasi))"
                                class="grid size-9 place-items-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"
                                aria-label="Edit">
                                <i class="bi bi-pencil-square"></i>
                            </button>
                            <form method="POST" action="{{ url('/lokasi/' . $lokasi->id) }}"
                                onsubmit="return confirm('Hapus lokasi ini?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit"
                                    class="grid size-9 place-items-center rounded-lg text-slate-500 hover:bg-red-50 hover:text-red-600"
                                    aria-label="Hapus">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </form>
                        </div>
                    </li>
                @empty
                    <li class="px-4 py-10 text-center text-sm text-slate-400">Belum ada lokasi.</li>
                @endforelse
            </ul>

            {{-- Tampilan tablet/desktop: tabel --}}
            <div class="hidden overflow-x-auto md:block">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="w-16 px-4 py-3">No</th>
                            <th class="px-4 py-3">Lokasi</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($lokasis as $lokasi)
                            <tr class="hover:bg-slate-50">
                                <td class="whitespace-nowrap px-4 py-3 text-slate-500">
                                    {{ $lokasis->firstItem() + $loop->index }}</td>
                                <td class="px-4 py-3 font-medium text-slate-900">{{ $lokasi->nama_lokasi }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right">
                                    <button type="button"
                                        @click="openEdit({{ $lokasi->id }}, @js($lokasi->nama_lokasi))"
                                        class="inline-grid size-8 place-items-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"
                                        title="Edit">
                                        <i class="bi bi-pencil-square"></i>
                                    </button>
                                    <form method="POST" action="{{ url('/lokasi/' . $lokasi->id) }}" class="inline"
                                        onsubmit="return confirm('Hapus lokasi ini?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit"
                                            class="inline-grid size-8 place-items-center rounded-lg text-slate-500 hover:bg-red-50 hover:text-red-600"
                                            title="Hapus">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="px-4 py-10 text-center text-slate-400">Belum ada lokasi.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($lokasis->hasPages())
                <div class="border-t border-slate-200 px-4 py-3">
                    {{ $lokasis->links() }}
                </div>
            @endif
        </div>

        {{-- Modal tambah/edit --}}
        <x-modal>
            <x-slot:title>
                <span x-text="mode === 'create' ? 'Tambah Lokasi' : 'Edit Lokasi'"></span>
            </x-slot:title>

            <form method="POST" :action="action" class="space-y-5">
                @csrf
                <input type="hidden" name="_method" value="PUT" :disabled="mode === 'create'">
                <input type="hidden" name="_mode" :value="mode">
                <input type="hidden" name="_action" :value="action">

                <div>
                    <label for="nama_lokasi" class="mb-1 block text-sm font-medium text-slate-700">Lokasi</label>
                    <input id="nama_lokasi" name="nama_lokasi" type="text" required x-ref="nama" x-model="nama"
                        placeholder="Contoh: Yard Batam"
                        class="block w-full rounded-lg border bg-white px-3 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 {{ $errors->has('nama_lokasi') ? 'border-red-400 focus:ring-red-200' : 'border-slate-300 focus:border-brand-600 focus:ring-brand-600/20' }}">
                    @error('nama_lokasi')
                        <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex flex-col-reverse gap-2 sm:flex-row sm:items-center sm:justify-end sm:gap-3">
                    <button type="button" @click="open = false"
                        class="w-full rounded-lg px-4 py-2.5 text-center text-sm font-medium text-slate-600 hover:bg-slate-100 sm:w-auto">Batal</button>
                    <button type="submit"
                        class="w-full rounded-lg bg-brand-700 px-4 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2 sm:w-auto">
                        Simpan
                    </button>
                </div>
            </form>
        </x-modal>
    </div>
@endsection
