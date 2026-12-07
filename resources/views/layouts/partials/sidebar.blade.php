@php
    $all = ['superadmin', 'project', 'production', 'store'];
    $admin = ['superadmin', 'project'];

    $menus = [
        'Utama' => [['Dashboard', '/dashboard', 'bi-grid-1x2', $all], ['Project', '/projects', 'bi-folder2', $admin]],
        'Material' => [
            ['MTO', '/mto', 'bi-file-earmark-text', $admin],
            ['Material Request', '/material-requests', 'bi-clipboard-check', $all],
            ['Summary', '/summary', 'bi-bar-chart-line', $all],
            ['Breakdown', '/breakdown', 'bi-table', $all],
        ],
        'Master Data' => [
            ['Material', '/materials', 'bi-box-seam', $admin],
            ['Panel', '/panels', 'bi-layers', $admin],
            ['Jenis Kapal', '/jenis-kapal', 'bi-tags', $admin],
            ['Jenis MTO', '/jenis-mto', 'bi-diagram-3', $admin],
            ['Lokasi', '/lokasi', 'bi-geo-alt', $admin],
            ['User', '/users', 'bi-people', ['superadmin']],
        ],
    ];

    $role = auth()->user()->role;
    $menus = collect($menus)
        ->map(fn($items) => collect($items)->filter(fn($m) => in_array($role, $m[3], true))->values()->all())
        ->filter()
        ->all();
@endphp

{{-- Overlay (HP) --}}
<div x-show="sidebarOpen" x-cloak x-transition.opacity.duration.300ms @click="sidebarOpen = false"
    class="fixed inset-0 z-40 bg-slate-900/60 backdrop-blur-sm lg:hidden"></div>

<aside class="fixed inset-y-0 left-0 z-50 flex w-64 flex-col overflow-hidden bg-ktu-navy shadow-xl lg:shadow-none"
    :class="[
        sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0',
        collapsed ? 'lg:w-[4.75rem]' : 'lg:w-64',
        ready ? 'transition-all duration-300 ease-in-out' : ''
    ]">

    {{-- Logo --}}
    <div class="flex h-16 shrink-0 items-center justify-between border-b border-white/10 px-4">
        <a href="{{ url('/dashboard') }}" class="flex min-w-0 items-center">
            {{-- Logo lengkap (sidebar lebar) --}}
            <img src="{{ asset('images/logo-ktu.png') }}" alt="PT. Karya Teknik Utama" class="h-9 w-auto object-contain"
                :class="collapsed && 'lg:hidden'">
            {{-- Ikon saja (sidebar kecil, desktop) --}}
            <img src="{{ asset('images/ktu.png') }}" alt="KTU" class="hidden size-9 object-contain"
                :class="collapsed && 'lg:block'">
        </a>
        <button type="button"
            class="grid size-9 place-items-center rounded-lg text-xl text-slate-300 hover:bg-white/10 hover:text-white lg:hidden"
            @click="sidebarOpen = false" aria-label="Tutup menu">
            <i class="bi bi-x-lg"></i>
        </button>
    </div>

    {{-- Menu --}}
    <nav
        class="flex-1 overflow-y-auto overflow-x-hidden px-3 py-4 [scrollbar-width:none] [-ms-overflow-style:none] [&::-webkit-scrollbar]:hidden">
        @foreach ($menus as $group => $items)
            {{-- Judul grup (desktop kecil: diganti garis pemisah) --}}
            @unless ($loop->first)
                <div class="mx-2 my-3 hidden border-t border-white/10" :class="collapsed && 'lg:block'"></div>
            @endunless
            <p class="px-3.5 pb-2 pt-1 text-[11px] font-semibold uppercase tracking-wider text-slate-400 transition-opacity duration-200"
                :class="collapsed && 'lg:hidden'">{{ $group }}</p>

            <div class="space-y-1">
                @foreach ($items as [$label, $path, $icon])
                    @php $active = request()->is(ltrim($path, '/') . '*'); @endphp
                    <a href="{{ url($path) }}" :title="collapsed ? '{{ $label }}' : ''"
                        class="relative flex items-center gap-3 rounded-lg px-3.5 py-2.5 text-sm font-medium transition-colors
                               {{ $active ? 'bg-white/10 text-white' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">
                        @if ($active)
                            <span
                                class="absolute -left-3 top-1/2 h-6 w-1 -translate-y-1/2 rounded-r-full bg-ktu-red"></span>
                        @endif
                        <i class="bi {{ $icon }} w-6 shrink-0 text-center text-xl"></i>
                        <span class="whitespace-nowrap transition-opacity duration-200"
                            :class="collapsed && 'lg:opacity-0'">{{ $label }}</span>
                    </a>
                @endforeach
            </div>
        @endforeach
    </nav>

    {{-- Info versi --}}
    <div class="shrink-0 border-t border-white/10 px-4 py-3 text-[11px] text-slate-400 whitespace-nowrap transition-opacity duration-200"
        :class="collapsed && 'lg:opacity-0'">
        Material Monitor &middot; v1.0
    </div>
</aside>
