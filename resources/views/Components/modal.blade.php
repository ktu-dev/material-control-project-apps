@props(['show' => 'open', 'size' => 'lg'])

@php
    // Kelas ditulis utuh supaya terbaca oleh Tailwind. Hanya berlaku di sm ke atas.
    $maxW = match ($size) {
        'xl' => 'sm:max-w-xl',
        '2xl' => 'sm:max-w-2xl',
        '3xl' => 'sm:max-w-3xl',
        '4xl' => 'sm:max-w-4xl',
        '5xl' => 'sm:max-w-5xl',
        default => 'sm:max-w-lg',
    };
@endphp

<div x-show="{{ $show }}" x-cloak
    class="fixed inset-0 z-[60] flex items-end justify-center sm:items-center sm:p-4" role="dialog" aria-modal="true">
    {{-- Latar gelap --}}
    <div x-show="{{ $show }}" x-transition.opacity.duration.200ms @click="{{ $show }} = false"
        class="absolute inset-0 bg-slate-900/60 backdrop-blur-sm"></div>

    {{-- Kotak modal: di HP muncul dari bawah, di desktop di tengah --}}
    <div x-show="{{ $show }}" x-transition.duration.200ms
        class="relative max-h-[90vh] w-full overflow-y-auto rounded-t-2xl bg-white shadow-2xl sm:rounded-xl {{ $maxW }}">
        <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
            <h2 class="text-base font-semibold text-slate-900">{{ $title }}</h2>
            <button type="button" @click="{{ $show }} = false"
                class="grid size-8 place-items-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                aria-label="Tutup">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>
        <div class="p-5">
            {{ $slot }}
        </div>
    </div>
</div>
