@php
    $bottomMenus = [
        ['Beranda', '/dashboard', 'bi-grid-1x2'],
        ['Request', '/material-requests', 'bi-clipboard-check'],
        ['Summary', '/summary', 'bi-bar-chart-line'],
        ['Breakdown', '/breakdown', 'bi-table'],
    ];
@endphp

<nav
    class="fixed inset-x-0 bottom-0 z-30 border-t border-slate-200 bg-white/95 pb-[env(safe-area-inset-bottom)] backdrop-blur-md lg:hidden">
    <ul class="grid grid-cols-5 px-1">
        @foreach ($bottomMenus as [$label, $path, $icon])
            @php $active = request()->is(ltrim($path, '/') . '*'); @endphp
            <li>
                <a href="{{ url($path) }}"
                    class="flex h-16 flex-col items-center justify-center gap-1 text-[11px] font-medium transition-colors {{ $active ? 'text-brand-700' : 'text-slate-500' }}">
                    <span
                        class="grid h-7 w-12 place-items-center rounded-full transition-colors {{ $active ? 'bg-brand-100' : '' }}">
                        <i class="bi {{ $icon }} text-xl"></i>
                    </span>
                    <span>{{ $label }}</span>
                </a>
            </li>
        @endforeach
        <li>
            <button type="button" @click="sidebarOpen = true"
                class="flex h-16 w-full flex-col items-center justify-center gap-1 text-[11px] font-medium text-slate-500">
                <span class="grid h-7 w-12 place-items-center rounded-full"><i class="bi bi-list text-xl"></i></span>
                <span>Menu</span>
            </button>
        </li>
    </ul>
</nav>
