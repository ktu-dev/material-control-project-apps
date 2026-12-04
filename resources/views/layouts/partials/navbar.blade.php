<header
    class="sticky top-0 z-30 flex h-16 items-center gap-3 border-b border-slate-200 bg-white/80 px-4 backdrop-blur-md sm:px-6 lg:px-8">

    {{-- Tombol buka/tutup sidebar --}}
    <button type="button" @click="toggleSidebar()" aria-label="Buka atau tutup menu"
        class="grid size-10 shrink-0 place-items-center rounded-lg text-xl text-slate-600 transition-colors hover:bg-slate-100 hover:text-slate-900">
        <i class="bi bi-layout-sidebar-inset"></i>
    </button>

    {{-- Judul halaman --}}
    <div class="min-w-0 flex-1">
        <h1 class="truncate text-base font-semibold leading-tight text-slate-900 sm:text-lg">@yield('title', 'Dashboard')</h1>
        @hasSection('subtitle')
            <p class="hidden truncate text-xs text-slate-500 sm:block">@yield('subtitle')</p>
        @endif
    </div>

    {{-- Tombol aksi per halaman (opsional) --}}
    <div class="flex items-center gap-2">@yield('actions')</div>

    {{-- Menu user --}}
    <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
        <button type="button" @click="open = !open"
            class="flex items-center gap-2 rounded-full p-1 pr-2 transition-colors hover:bg-slate-100 sm:pr-3"
            aria-label="Menu akun">
            <span class="grid size-9 place-items-center rounded-full bg-ktu-navy text-sm font-semibold text-white">
                {{ strtoupper(substr(auth()->user()->username ?? 'U', 0, 1)) }}
            </span>
            <span class="hidden text-left leading-tight sm:block">
                <span class="block text-sm font-medium text-slate-900">{{ auth()->user()->username ?? 'User' }}</span>
                <span class="block text-xs capitalize text-slate-500">{{ auth()->user()->role ?? '-' }}</span>
            </span>
            <i class="bi bi-chevron-down hidden text-xs text-slate-400 transition-transform sm:block"
                :class="open && 'rotate-180'"></i>
        </button>

        <div x-show="open" x-cloak x-transition.origin.top.right.duration.150ms
            class="absolute right-0 mt-2 w-56 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-lg">
            <div class="border-b border-slate-100 px-4 py-3">
                <p class="truncate text-sm font-medium text-slate-900">{{ auth()->user()->username ?? 'User' }}</p>
                <p class="text-xs capitalize text-slate-500">{{ auth()->user()->role ?? '-' }}</p>
            </div>
            <form method="POST" action="{{ url('/logout') }}">
                @csrf
                <button type="submit"
                    class="flex w-full items-center gap-2 px-4 py-2.5 text-sm text-red-600 transition-colors hover:bg-red-50">
                    <i class="bi bi-box-arrow-right text-base"></i> Keluar
                </button>
            </form>
        </div>
    </div>
</header>
