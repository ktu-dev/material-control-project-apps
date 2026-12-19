@extends('layouts.app')

@section('title', 'Material')

@section('content')
    <div x-data="{
        open: {{ $errors->any() ? 'true' : 'false' }},
        mode: @js(old('_mode', 'create')),
        action: @js(old('_action', url('/materials/bulk'))),
        code: @js(old('_code', '')),
        deskripsi: @js(old('deskripsi', '')),
        rows: @js(old('items') ? array_values(old('items')) : [['deskripsi' => '']]),
        openCreate() {
            this.mode = 'create';
            this.action = '{{ url('/materials/bulk') }}';
            this.code = '';
            this.deskripsi = '';
            this.rows = [{ deskripsi: '' }];
            this.open = true;
        },
        openEdit(id, code, deskripsi) {
            this.mode = 'edit';
            this.action = '{{ url('/materials') }}/' + id;
            this.code = code;
            this.deskripsi = deskripsi;
            this.open = true;
        },
        addRow() {
            if (this.rows.length >= 100) return;
            this.rows.push({ deskripsi: '' });
            this.$nextTick(() => {
                const inputs = this.$refs.rowsBox.querySelectorAll('input');
                inputs[inputs.length - 1]?.focus();
            });
        },
        removeRow(i) {
            if (this.rows.length > 1) this.rows.splice(i, 1);
        }
    }" x-init="$watch('open', v => v && $nextTick(() => {
        const el = mode === 'edit' ? $refs.deskripsi : $refs.rowsBox?.querySelector('input');
        el && el.focus();
    }))" @keydown.escape.window="open = false">

        {{-- Header halaman --}}
        <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="min-w-0">
                <h1 class="text-xl font-semibold tracking-tight text-slate-900 sm:text-2xl">Material</h1>
                <p class="mt-1 text-sm text-slate-500">Master data material. Item code dibuat otomatis.</p>
            </div>
            <button type="button" @click="openCreate()"
                class="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-brand-700 px-4 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-brand-600 sm:w-auto">
                <i class="bi bi-plus-lg"></i> Tambah Material
            </button>
        </div>

        <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            {{-- Pencarian --}}
            <form method="GET" action="{{ url('/materials') }}"
                class="flex flex-col gap-2 border-b border-slate-200 p-3 sm:flex-row sm:items-center sm:justify-between sm:p-4">
                <div class="relative w-full sm:max-w-sm">
                    <i class="bi bi-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"></i>
                    <input type="text" name="q" value="{{ request('q') }}"
                        placeholder="Cari item code / deskripsi"
                        class="block w-full rounded-lg border border-slate-300 bg-white py-2 pl-9 pr-3 text-sm text-slate-900 placeholder:text-slate-400 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20">
                </div>
                <p class="text-xs text-slate-500">
                    {{ $materials->total() }} material
                    @if (request('q'))
                        &middot; <a href="{{ url('/materials') }}" class="text-brand-700 hover:underline">Reset</a>
                    @endif
                </p>
            </form>

            {{-- Tampilan HP: kartu --}}
            <ul class="divide-y divide-slate-100 md:hidden">
                @forelse ($materials as $material)
                    <li class="flex items-start justify-between gap-3 p-4">
                        <div class="min-w-0">
                            <p class="text-xs font-semibold text-slate-500">{{ $material->item_code }}</p>
                            <p class="mt-0.5 break-words text-sm font-medium text-slate-900">{{ $material->deskripsi }}</p>
                        </div>
                        <div class="flex shrink-0 items-center">
                            <button type="button"
                                @click="openEdit({{ $material->id }}, @js($material->item_code), @js($material->deskripsi))"
                                class="grid size-9 place-items-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"
                                aria-label="Edit">
                                <i class="bi bi-pencil-square"></i>
                            </button>
                            <form method="POST" action="{{ url('/materials/' . $material->id) }}"
                                onsubmit="return confirm('Hapus material {{ $material->item_code }}?')">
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
                    <li class="px-4 py-10 text-center text-sm text-slate-400">Belum ada material.</li>
                @endforelse
            </ul>

            {{-- Tampilan tablet/desktop: tabel --}}
            <div class="hidden overflow-x-auto md:block">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-4 py-3">Item Code</th>
                            <th class="px-4 py-3">Deskripsi</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($materials as $material)
                            <tr class="hover:bg-slate-50">
                                <td class="whitespace-nowrap px-4 py-3 font-medium text-slate-900">
                                    {{ $material->item_code }}</td>
                                <td class="px-4 py-3">{{ $material->deskripsi }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right">
                                    <button type="button"
                                        @click="openEdit({{ $material->id }}, @js($material->item_code), @js($material->deskripsi))"
                                        class="inline-grid size-8 place-items-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"
                                        title="Edit">
                                        <i class="bi bi-pencil-square"></i>
                                    </button>
                                    <form method="POST" action="{{ url('/materials/' . $material->id) }}" class="inline"
                                        onsubmit="return confirm('Hapus material {{ $material->item_code }}?')">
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
                                <td colspan="3" class="px-4 py-10 text-center text-slate-400">Belum ada material.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($materials->hasPages())
                <div class="border-t border-slate-200 px-4 py-3">
                    {{ $materials->links() }}
                </div>
            @endif
        </div>

        {{-- Modal tambah/edit --}}
        <x-modal>
            <x-slot:title>
                <span x-text="mode === 'create' ? 'Tambah Material' : 'Edit Material'"></span>
            </x-slot:title>

            <form method="POST" :action="action" class="space-y-5">
                @csrf
                <input type="hidden" name="_method" value="PUT" :disabled="mode === 'create'">
                <input type="hidden" name="_mode" :value="mode">
                <input type="hidden" name="_action" :value="action">
                <input type="hidden" name="_code" :value="code">

                {{-- Item code: hanya tampil saat edit --}}
                <div x-show="mode === 'edit'">
                    <label class="mb-1 block text-sm font-medium text-slate-700">Item Code</label>
                    <input type="text" :value="code" disabled
                        class="block w-full cursor-not-allowed rounded-lg border border-slate-200 bg-slate-100 px-3 py-2.5 text-sm text-slate-500">
                    <p class="mt-1 text-xs text-slate-400">Tidak bisa diubah karena dipakai sebagai acuan di MTO dan
                        request.</p>
                </div>

                {{-- EDIT: satu deskripsi --}}
                <div x-show="mode === 'edit'">
                    <label for="deskripsi" class="mb-1 block text-sm font-medium text-slate-700">Deskripsi</label>
                    <input id="deskripsi" name="deskripsi" type="text" x-ref="deskripsi" x-model="deskripsi"
                        :disabled="mode === 'create'" :required="mode === 'edit'"
                        placeholder="Contoh: Plate 8 mm x 2438,4 x 9144 mm (M2S)"
                        class="block w-full rounded-lg border bg-white px-3 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 {{ $errors->has('deskripsi') ? 'border-red-400 focus:ring-red-200' : 'border-slate-300 focus:border-brand-600 focus:ring-brand-600/20' }}">
                    @error('deskripsi')
                        <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                {{-- TAMBAH: banyak baris --}}
                <template x-if="mode === 'create'">
                    <div class="space-y-3">
                        <label class="block text-sm font-medium text-slate-700">Deskripsi</label>

                        <div x-ref="rowsBox" class="max-h-[45vh] space-y-2 overflow-y-auto pr-1">
                            <template x-for="(row, i) in rows" :key="i">
                                <div class="flex items-start gap-2">
                                    <input type="text" :name="`items[${i}][deskripsi]`" x-model="row.deskripsi"
                                        required @keydown.enter.prevent="addRow()"
                                        placeholder="Contoh: Plate 8 mm x 2438,4 x 9144 mm (M2S)"
                                        class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20">
                                    <button type="button" @click="removeRow(i)" x-show="rows.length > 1"
                                        class="grid size-10 shrink-0 place-items-center rounded-lg text-slate-400 hover:bg-red-50 hover:text-red-600"
                                        aria-label="Hapus baris">
                                        <i class="bi bi-x-lg"></i>
                                    </button>
                                </div>
                            </template>
                        </div>

                        <button type="button" @click="addRow()"
                            class="text-sm font-medium text-brand-700 hover:underline">
                            <i class="bi bi-plus-lg"></i> Tambah baris
                        </button>

                        @if ($errors->any() && old('_mode') === 'create')
                            <ul class="list-inside list-disc text-sm text-red-600">
                                @foreach ($errors->all() as $e)
                                    <li>{{ $e }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </template>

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
