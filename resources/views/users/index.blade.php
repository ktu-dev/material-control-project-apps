@extends('layouts.app')

@section('title', 'User')

@section('content')
    @php
        $badge = [
            'superadmin' => 'bg-red-50 text-red-700 ring-red-200',
            'project' => 'bg-blue-50 text-blue-700 ring-blue-200',
            'production' => 'bg-amber-50 text-amber-700 ring-amber-200',
            'store' => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
        ];
    @endphp

    <div x-data="{
        open: {{ $errors->any() ? 'true' : 'false' }},
        mode: @js(old('_mode', 'create')),
        action: @js(old('_action', url('/users'))),
        username: @js(old('username', '')),
        role: @js(old('role', 'production')),
        openCreate() {
            this.mode = 'create';
            this.action = '{{ url('/users') }}';
            this.username = '';
            this.role = 'production';
            this.open = true;
        },
        openEdit(id, username, role) {
            this.mode = 'edit';
            this.action = '{{ url('/users') }}/' + id;
            this.username = username;
            this.role = role;
            this.open = true;
        }
    }" x-init="$watch('open', v => v && $nextTick(() => $refs.username.focus()))" @keydown.escape.window="open = false">

        {{-- Header halaman --}}
        <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="min-w-0">
                <h1 class="text-xl font-semibold tracking-tight text-slate-900 sm:text-2xl">User</h1>
                <p class="mt-1 text-sm text-slate-500">Kelola akun dan role pengguna aplikasi.</p>
            </div>
            <button type="button" @click="openCreate()"
                class="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-brand-700 px-4 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-brand-600 sm:w-auto">
                <i class="bi bi-plus-lg"></i> Tambah User
            </button>
        </div>

        <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            {{-- Pencarian --}}
            <form method="GET" action="{{ url('/users') }}"
                class="flex flex-col gap-2 border-b border-slate-200 p-3 sm:flex-row sm:items-center sm:justify-between sm:p-4">
                <div class="relative w-full sm:max-w-sm">
                    <i class="bi bi-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"></i>
                    <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari username"
                        class="block w-full rounded-lg border border-slate-300 bg-white py-2 pl-9 pr-3 text-sm text-slate-900 placeholder:text-slate-400 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20">
                </div>
                <p class="text-xs text-slate-500">
                    {{ $users->total() }} user
                    @if (request('q'))
                        &middot; <a href="{{ url('/users') }}" class="text-brand-700 hover:underline">Reset</a>
                    @endif
                </p>
            </form>

            {{-- Tampilan HP: kartu --}}
            <ul class="divide-y divide-slate-100 md:hidden">
                @forelse ($users as $user)
                    <li class="flex items-center justify-between gap-3 p-4">
                        <div class="min-w-0">
                            <p class="break-words text-sm font-medium text-slate-900">
                                {{ $user->username }}
                                @if ($user->id === auth()->id())
                                    <span class="text-xs font-normal text-slate-400">(Anda)</span>
                                @endif
                            </p>
                            <span
                                class="mt-1 inline-flex rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset {{ $badge[$user->role] ?? 'bg-slate-50 text-slate-700 ring-slate-200' }}">
                                {{ $roles[$user->role] ?? $user->role }}
                            </span>
                        </div>
                        <div class="flex shrink-0 items-center">
                            <button type="button"
                                @click="openEdit({{ $user->id }}, @js($user->username), @js($user->role))"
                                class="grid size-9 place-items-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"
                                aria-label="Edit">
                                <i class="bi bi-pencil-square"></i>
                            </button>
                            @if ($user->id !== auth()->id())
                                <form method="POST" action="{{ url('/users/' . $user->id) }}"
                                    onsubmit="return confirm('Hapus user {{ $user->username }}?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit"
                                        class="grid size-9 place-items-center rounded-lg text-slate-500 hover:bg-red-50 hover:text-red-600"
                                        aria-label="Hapus">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            @endif
                        </div>
                    </li>
                @empty
                    <li class="px-4 py-10 text-center text-sm text-slate-400">Belum ada user.</li>
                @endforelse
            </ul>

            {{-- Tampilan tablet/desktop: tabel --}}
            <div class="hidden overflow-x-auto md:block">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="w-16 px-4 py-3">No</th>
                            <th class="px-4 py-3">Username</th>
                            <th class="px-4 py-3">Role</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($users as $user)
                            <tr class="hover:bg-slate-50">
                                <td class="whitespace-nowrap px-4 py-3 text-slate-500">
                                    {{ $users->firstItem() + $loop->index }}</td>
                                <td class="px-4 py-3 font-medium text-slate-900">
                                    {{ $user->username }}
                                    @if ($user->id === auth()->id())
                                        <span class="text-xs font-normal text-slate-400">(Anda)</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    <span
                                        class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset {{ $badge[$user->role] ?? 'bg-slate-50 text-slate-700 ring-slate-200' }}">
                                        {{ $roles[$user->role] ?? $user->role }}
                                    </span>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-right">
                                    <button type="button"
                                        @click="openEdit({{ $user->id }}, @js($user->username), @js($user->role))"
                                        class="inline-grid size-8 place-items-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"
                                        title="Edit">
                                        <i class="bi bi-pencil-square"></i>
                                    </button>
                                    @if ($user->id !== auth()->id())
                                        <form method="POST" action="{{ url('/users/' . $user->id) }}" class="inline"
                                            onsubmit="return confirm('Hapus user {{ $user->username }}?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                class="inline-grid size-8 place-items-center rounded-lg text-slate-500 hover:bg-red-50 hover:text-red-600"
                                                title="Hapus">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-4 py-10 text-center text-slate-400">Belum ada user.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($users->hasPages())
                <div class="border-t border-slate-200 px-4 py-3">
                    {{ $users->links() }}
                </div>
            @endif
        </div>

        {{-- Modal tambah/edit --}}
        <x-modal>
            <x-slot:title>
                <span x-text="mode === 'create' ? 'Tambah User' : 'Edit User'"></span>
            </x-slot:title>

            <form method="POST" :action="action" class="space-y-5" autocomplete="off">
                @csrf
                <input type="hidden" name="_method" value="PUT" :disabled="mode === 'create'">
                <input type="hidden" name="_mode" :value="mode">
                <input type="hidden" name="_action" :value="action">

                {{-- Username --}}
                <div>
                    <label for="username" class="mb-1 block text-sm font-medium text-slate-700">Username</label>
                    <input id="username" name="username" type="text" required x-ref="username" x-model="username"
                        autocomplete="off" placeholder="Contoh: budi.production"
                        class="block w-full rounded-lg border bg-white px-3 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 {{ $errors->has('username') ? 'border-red-400 focus:ring-red-200' : 'border-slate-300 focus:border-brand-600 focus:ring-brand-600/20' }}">
                    @error('username')
                        <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Role --}}
                <div>
                    <label for="role" class="mb-1 block text-sm font-medium text-slate-700">Role</label>
                    <select id="role" name="role" required x-model="role"
                        class="block w-full rounded-lg border bg-white px-3 py-2.5 text-sm text-slate-900 focus:outline-none focus:ring-2 {{ $errors->has('role') ? 'border-red-400 focus:ring-red-200' : 'border-slate-300 focus:border-brand-600 focus:ring-brand-600/20' }}">
                        @foreach ($roles as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('role')
                        <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Password --}}
                <div x-data="{ show: false }">
                    <label for="password" class="mb-1 block text-sm font-medium text-slate-700">Password</label>
                    <div class="relative">
                        <input id="password" name="password" :type="show ? 'text' : 'password'"
                            :required="mode === 'create'" autocomplete="new-password"
                            :placeholder="mode === 'create' ? 'Minimal 8 karakter' : 'Kosongkan jika tidak diganti'"
                            class="block w-full rounded-lg border bg-white py-2.5 pl-3 pr-11 text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 {{ $errors->has('password') ? 'border-red-400 focus:ring-red-200' : 'border-slate-300 focus:border-brand-600 focus:ring-brand-600/20' }}">
                        <button type="button" @click="show = !show"
                            class="absolute right-2 top-1/2 grid size-8 -translate-y-1/2 place-items-center text-lg text-slate-400 hover:text-slate-700"
                            :aria-label="show ? 'Sembunyikan password' : 'Tampilkan password'">
                            <i class="bi" :class="show ? 'bi-eye-slash' : 'bi-eye'"></i>
                        </button>
                    </div>
                    @error('password')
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
