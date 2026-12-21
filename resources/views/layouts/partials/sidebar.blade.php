@php
    $all = ['superadmin', 'project', 'production', 'store'];
    $admin = ['superadmin', 'project'];

    // Format: [label, path, icon, role, submenu (opsional)]
    // Format submenu: [label, path, icon, role (opsional, default ikut menu induk)]
    $menus = [
        'Utama' => [['Dashboard', '/dashboard', 'bi-grid-1x2', $all]],
        'Material' => [
            [
                'MTO Control',
                '/mto-control',
                'bi-stack',
                $all,
                [
                    ['Project', '/projects', 'bi-folder2', $admin],
                    ['MTO Plan', '/mto/actual', 'bi-check2-square'],
                    ['MTO Breakdown', '/mto/breakdown', 'bi-diagram-2'],
                    ['Material Request', '/material-requests', 'bi-clipboard-check'],
                    ['Summary', '/summary', 'bi-bar-chart-line'],
                    ['Breakdown', '/breakdown', 'bi-table'],
                    ['Berita Acara', '/berita-acara', 'bi-file-earmark-text'],
                    ['Sisa MTO', '/sisa-mto', 'bi-clipboard-data'],
                ],
            ],
        ],
        'Pengaturan' => [
            [
                'Master Data',
                '/master-data',
                'bi-database',
                ['superadmin'],
                [
                    ['Material', '/materials', 'bi-box-seam'],
                    ['Panel', '/panels', 'bi-layers'],
                    ['Jenis Kapal', '/jenis-kapal', 'bi-tags'],
                    ['Jenis MTO', '/jenis-mto', 'bi-diagram-3'],
                    ['Lokasi', '/lokasi', 'bi-geo-alt'],
                    ['User', '/users', 'bi-people', ['superadmin']],
                ],
            ],
            ['Log Aktivitas', '/activity-logs', 'bi-clock-history', ['superadmin']],
        ],
    ];

    $role = auth()->user()->role;
    $menus = collect($menus)
        ->map(
            fn($items) => collect($items)
                ->filter(fn($m) => in_array($role, $m[3], true))
                ->map(function ($m) use ($role) {
                    // Submenu juga disaring per role (kalau tidak diisi, ikut role menu induk)
                    if (isset($m[4])) {
                        $m[4] = array_values(array_filter($m[4], fn($c) => in_array($role, $c[3] ?? $m[3], true)));
                    }

                    return $m;
                })
                ->values()
                ->all(),
        )
        ->filter()
        ->all();

    // Lokasi dan hull yang sedang dipilih ikut terbawa saat pindah Actual <-> Breakdown
    $mtoQuery = request()->is('mto*') ? http_build_query(array_filter(request()->only(['lokasi', 'project']))) : '';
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
                @foreach ($items as $item)
                    @php
                        [$label, $path, $icon] = $item;
                        $children = $item[4] ?? [];
                        // Menu dengan submenu aktif kalau salah satu submenunya sedang dibuka
                        $active = $children
                            ? collect($children)->contains(fn($c) => request()->is(ltrim($c[1], '/') . '*'))
                            : request()->is(ltrim($path, '/') . '*');
                        $itemClass =
                            'relative flex w-full items-center gap-3 rounded-lg px-3.5 py-2.5 text-[13px] font-medium transition-colors ' .
                            ($active ? 'bg-white/10 text-white' : 'text-slate-300 hover:bg-white/5 hover:text-white');
                    @endphp

                    @if ($children)
                        {{-- Menu dengan submenu --}}
                        <div x-data="{ open: {{ $active ? 'true' : 'false' }} }">
                            <button type="button" :title="collapsed ? '{{ $label }}' : ''"
                                :aria-expanded="open"
                                @click="if (collapsed && window.innerWidth >= 1024) { toggleSidebar(); open = true } else { open = !open }"
                                class="{{ $itemClass }}">
                                @if ($active)
                                    <span
                                        class="absolute -left-3 top-1/2 h-6 w-1 -translate-y-1/2 rounded-r-full bg-ktu-red"></span>
                                @endif
                                <i class="bi {{ $icon }} w-6 shrink-0 text-center text-lg"></i>
                                <span class="flex-1 whitespace-nowrap text-left transition-opacity duration-200"
                                    :class="collapsed && 'lg:opacity-0'">{{ $label }}</span>
                                <i class="bi bi-chevron-down text-xs transition-transform duration-200"
                                    :class="[open && 'rotate-180', collapsed && 'lg:hidden']"></i>
                            </button>

                            <div x-show="open" x-cloak x-transition class="mt-1 space-y-1"
                                :class="collapsed && 'lg:hidden'">
                                {{-- Garis penanda sub bab --}}
                                <div class="ml-[1.65rem] space-y-1 border-l border-white/10 pl-3">
                                    @foreach ($children as $child)
                                        @php
                                            [$childLabel, $childPath, $childIcon] = $child;
                                            $childActive = request()->is(ltrim($childPath, '/') . '*');
                                            // Filter lokasi/hull hanya dibawa ke submenu MTO
                                            $childQuery =
                                                $mtoQuery && str_starts_with($childPath, '/mto') ? '?' . $mtoQuery : '';
                                        @endphp
                                        <a href="{{ url($childPath) . $childQuery }}"
                                            @if ($childActive) aria-current="page" @endif
                                            class="relative flex items-center gap-2.5 whitespace-nowrap rounded-lg py-2 pl-3 pr-3 text-[13px] transition-colors
                                                {{ $childActive ? 'bg-white/10 font-semibold text-white' : 'text-slate-400 hover:bg-white/5 hover:text-white' }}">
                                            @if ($childActive)
                                                <span
                                                    class="absolute -left-[0.8rem] top-1/2 h-5 w-0.5 -translate-y-1/2 rounded-full bg-ktu-red"></span>
                                            @endif
                                            <i class="bi {{ $childIcon }} w-5 shrink-0 text-center text-base"></i>
                                            <span>{{ $childLabel }}</span>
                                        </a>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    @else
                        <a href="{{ url($path) }}" :title="collapsed ? '{{ $label }}' : ''"
                            class="{{ $itemClass }}">
                            @if ($active)
                                <span
                                    class="absolute -left-3 top-1/2 h-6 w-1 -translate-y-1/2 rounded-r-full bg-ktu-red"></span>
                            @endif
                            <i class="bi {{ $icon }} w-6 shrink-0 text-center text-lg"></i>
                            <span class="whitespace-nowrap transition-opacity duration-200"
                                :class="collapsed && 'lg:opacity-0'">{{ $label }}</span>
                        </a>
                    @endif
                @endforeach
            </div>
        @endforeach
    </nav>

    {{-- Info versi --}}
    <div class="shrink-0 border-t border-white/10 px-4 py-3 text-[11px] text-slate-400 whitespace-nowrap transition-opacity duration-200"
        :class="collapsed && 'lg:opacity-0'">
        Project Monitoring &middot; v1.0
    </div>
</aside>
