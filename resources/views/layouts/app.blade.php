<!DOCTYPE html>
<html lang="id" class="h-full">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') &middot; {{ config('app.name') }}</title>

    <link rel="icon" type="image/png" href="{{ asset('images/ktu.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/ktu.png') }}">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="h-full bg-slate-50 font-sans text-slate-700 antialiased" :class="{ 'overflow-hidden': sidebarOpen }"
    x-data="{
        sidebarOpen: false,
        ready: false,
        collapsed: localStorage.getItem('sidebar-collapsed') === '1',
        toggleSidebar() {
            if (window.innerWidth >= 1024) {
                this.collapsed = !this.collapsed;
                localStorage.setItem('sidebar-collapsed', this.collapsed ? '1' : '0');
            } else {
                this.sidebarOpen = !this.sidebarOpen;
            }
        }
    }"
    x-init="$nextTick(() => ready = true)" @keydown.escape.window="sidebarOpen = false">

    @include('layouts.partials.sidebar')

    {{-- Area konten: bergeser mengikuti lebar sidebar --}}
    <div class="flex min-h-full flex-col"
        :class="[collapsed ? 'lg:pl-[4.75rem]' : 'lg:pl-64', ready ? 'transition-[padding] duration-300 ease-in-out' : '']">

        @include('layouts.partials.navbar')

        <main class="mx-auto w-full max-w-7xl flex-1 px-4 py-6 pb-28 sm:px-6 lg:px-8 lg:pb-8">
            @if (session('success'))
                <div class="mb-5 flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                    <i class="bi bi-check-circle-fill"></i> {{ session('success') }}
                </div>
            @endif
            @if (session('error'))
                <div class="mb-5 flex items-center gap-2 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                    <i class="bi bi-exclamation-triangle-fill"></i> {{ session('error') }}
                </div>
            @endif

            @yield('content')
        </main>

        @include('layouts.partials.footer')
    </div>

    @include('layouts.partials.bottom-bar')
</body>

</html>
