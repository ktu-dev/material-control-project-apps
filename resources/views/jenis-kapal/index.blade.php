@extends('layouts.app')

@section('title', 'Jenis Kapal')

@section('content')
    <div x-data="{
        open: {{ $errors->any() ? 'true' : 'false' }},
        mode: @js(old('_mode', 'create')),
        action: @js(old('_action', url('/jenis-kapal'))),
        nama: @js(old('nama_jenis_kapal', '')),
        openCreate() {
            this.mode = 'create';
            this.action = '{{ url('/jenis-kapal') }}';
            this.nama = '';
            this.open = true;
        },
        openEdit(id, nama) {
            this.mode = 'edit';
            this.action = '{{ url('/jenis-kapal') }}/' + id;
            this.nama = nama;
            this.open = true;
        }
    }" x-init="$watch('open', v => v && $nextTick(() => $refs.nama.focus()))" @keydown.escape.window="open = false">

        {{-- Header halaman --}}
        <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="min-w-0">
                <h1 class="text-xl font-semibold tracking-tight text-slate-900 sm:text-2xl">Jenis Kapal</h1>
                <p class="mt-1 text-sm text-slate-500">Master data jenis kapal yang dipakai di Project.</p>
            </div>
            <button type="button" @click="openCreate()"
                class="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-brand-700 px-4 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-brand-600 sm:w-auto">
                <i class="bi bi-plus-lg"></i> Tambah Jenis Kapal
            </button>
        </div>

        <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            {{-- Pencarian --}}
            <form method="GET" action="{{ url('/jenis-kapal') }}"
                class="flex flex-col gap-2 border-b border-slate-200 p-3 sm:flex-row sm:items-center sm:justify-between sm:p-4">
                <div class="relative w-full sm:max-w-sm">
                    <i class="bi bi-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"></i>
                    <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari jenis kapal"
                        class="block w-full rounded-lg border border-slate-300 bg-white py-2 pl-9 pr-3 text-sm text-slate-900 placeholder:text-slate-400 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20">
                </div>
                <p class="text-xs text-slate-500">
                    {{ $jenisKapals->total() }} jenis kapal
                    @if (request('q'))
                        &middot; <a href="{{ url('/jenis-kapal') }}" class="text-brand-700 hover:underline">Reset</a>
                    @endif
                </p>
            </form>

            {{-- Tampilan HP: kartu --}}
            <ul class="divide-y divide-slate-100 md:hidden">
                @forelse ($jenisKapals as $jenisKapal)
                    <li class="flex items-center justify-between gap-3 p-4">
                        <p class="min-w-0 break-words text-sm font-medium text-slate-900">
                            {{ $jenisKapal->nama_jenis_kapal }}</p>
                        <div class="flex shrink-0 items-center">
                            <button type="button" @click="openEdit({{ $jenisKapal->id }}, @js($jenisKapal->nama_jenis_kapal))"
                                class="grid size-9 place-items-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"
                                aria-label="Edit">
                                <i class="bi bi-pencil-square"></i>
                            </button>
                            <form method="POST" action="{{ url('/jenis-kapal/' . $jenisKapal->id) }}"
                                onsubmit="return confirm('Hapus jenis kapal ini?')">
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
                    <li class="px-4 py-10 text-center text-sm text-slate-400">Belum ada jenis kapal.</li>
                @endforelse
            </ul>

            {{-- Tampilan tablet/desktop: tabel --}}
            <div class="hidden overflow-x-auto md:block">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="w-16 px-4 py-3">No</th>
                            <th class="px-4 py-3">Jenis Kapal</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($jenisKapals as $jenisKapal)
                            <tr class="hover:bg-slate-50">
                                <td class="whitespace-nowrap px-4 py-3 text-slate-500">
                                    {{ $jenisKapals->firstItem() + $loop->index }}</td>
                                <td class="px-4 py-3 font-medium text-slate-900">{{ $jenisKapal->nama_jenis_kapal }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right">
                                    <button type="button"
                                        @click="openEdit({{ $jenisKapal->id }}, @js($jenisKapal->nama_jenis_kapal))"
                                        class="inline-grid size-8 place-items-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"
                                        title="Edit">
                                        <i class="bi bi-pencil-square"></i>
                                    </button>
                                    <form method="POST" action="{{ url('/jenis-kapal/' . $jenisKapal->id) }}"
                                        class="inline" onsubmit="return confirm('Hapus jenis kapal ini?')">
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
                                <td colspan="3" class="px-4 py-10 text-center text-slate-400">Belum ada jenis kapal.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($jenisKapals->hasPages())
                <div class="border-t border-slate-200 px-4 py-3">
                    {{ $jenisKapals->links() }}
                </div>
            @endif
        </div>

        {{-- Modal tambah/edit --}}
        <x-modal>
            <x-slot:title>
                <span x-text="mode === 'create' ? 'Tambah Jenis Kapal' : 'Edit Jenis Kapal'"></span>
            </x-slot:title>

            <form method="POST" :action="action" class="space-y-5">
                @csrf
                <input type="hidden" name="_method" value="PUT" :disabled="mode === 'create'">
                <input type="hidden" name="_mode" :value="mode">
                <input type="hidden" name="_action" :value="action">

                <div>
                    <label for="nama_jenis_kapal" class="mb-1 block text-sm font-medium text-slate-700">Jenis
                        Kapal</label>
                    <input id="nama_jenis_kapal" name="nama_jenis_kapal" type="text" required x-ref="nama"
                        x-model="nama" placeholder="Contoh: Tugboat"
                        class="block w-full rounded-lg border bg-white px-3 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 {{ $errors->has('nama_jenis_kapal') ? 'border-red-400 focus:ring-red-200' : 'border-slate-300 focus:border-brand-600 focus:ring-brand-600/20' }}">
                    @error('nama_jenis_kapal')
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
