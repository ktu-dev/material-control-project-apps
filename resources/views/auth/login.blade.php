<!DOCTYPE html>
<html lang="id" class="h-full">

<head>

    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Login &middot; {{ config('app.name') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('images/ktu.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/ktu.png') }}">


    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="h-full bg-ktu-navy font-sans text-slate-700 antialiased">

    {{-- Background foto + lapisan gelap tipis --}}
    <div class="relative flex min-h-screen items-center justify-center bg-cover bg-center bg-no-repeat px-4 py-8"
        style="background-image: url('{{ asset('images/background.png') }}')">
        <div class="absolute inset-0 bg-ktu-navy/50"></div>

        {{-- Kotak utama: 2 kolom di desktop, bertumpuk di HP --}}
        <div
            class="relative flex w-full max-w-4xl flex-col overflow-hidden rounded-md bg-white shadow-2xl md:min-h-[480px] md:flex-row">

            {{-- Panel brand (kiri) --}}
            <div class="flex flex-col justify-center bg-ktu-navy px-6 py-6 md:w-1/2 md:px-10 md:py-0">
                <img src="{{ asset('images/logo-ktu.png') }}" alt="TIM IT PT. Karya Teknik Utama"
                    class="h-12 w-auto self-center object-contain sm:h-14 md:h-14 md:self-start">

                <div class="mt-8 hidden md:block">
                    <div class="mb-5 h-1 w-14 rounded-full bg-ktu-red"></div>
                    <h2 class="text-2xl font-semibold tracking-tight text-white">Material Request Monitoring</h2>
                    <p class="mt-3 text-sm leading-relaxed text-slate-300">
                        Pantau MTO, request harian, summary, dan breakdown material per project dalam satu tempat.
                    </p>
                </div>
            </div>

            {{-- Form (kanan) --}}
            <div class="flex flex-1 items-center px-6 py-8 sm:px-10">
                <div class="w-full">
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-900">Masuk</h1>
                    <p class="mt-1 text-sm text-slate-500">Gunakan akun yang diberikan administrator.</p>

                    <form method="POST" action="{{ url('/login') }}" class="mt-7 space-y-5" x-data="{ show: false }">
                        @csrf

                        <div>
                            <label for="username" class="mb-1 block text-sm font-medium text-slate-700">Username</label>
                            <div class="relative">
                                <i
                                    class="bi bi-person absolute left-3 top-1/2 -translate-y-1/2 text-lg text-slate-400"></i>
                                <input id="username" name="username" type="text" value="{{ old('username') }}"
                                    required autofocus autocomplete="username" placeholder="Masukkan username"
                                    class="block w-full rounded-lg border bg-white py-2.5 pl-10 pr-3 text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2
                                          {{ $errors->has('username') ? 'border-red-400 focus:ring-red-200' : 'border-slate-300 focus:border-brand-600 focus:ring-brand-600/20' }}">
                            </div>
                            @error('username')
                                <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="password" class="mb-1 block text-sm font-medium text-slate-700">Password</label>
                            <div class="relative">
                                <i
                                    class="bi bi-lock absolute left-3 top-1/2 -translate-y-1/2 text-lg text-slate-400"></i>
                                <input id="password" name="password" :type="show ? 'text' : 'password'" required
                                    autocomplete="current-password" placeholder="Masukkan password"
                                    class="block w-full rounded-lg border border-slate-300 bg-white py-2.5 pl-10 pr-11 text-sm text-slate-900 placeholder:text-slate-400 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20">
                                <button type="button" @click="show = !show"
                                    class="absolute right-2 top-1/2 grid size-8 -translate-y-1/2 place-items-center text-lg text-slate-400 hover:text-slate-700"
                                    :aria-label="show ? 'Sembunyikan password' : 'Tampilkan password'">
                                    <i class="bi" :class="show ? 'bi-eye-slash' : 'bi-eye'"></i>
                                </button>
                            </div>
                        </div>

                        <label class="flex items-center gap-2 text-sm text-slate-600">
                            <input type="checkbox" name="remember"
                                class="size-4 rounded border-slate-300 text-brand-700 focus:ring-brand-600">
                            Ingat saya
                        </label>

                        <button type="submit"
                            class="w-full rounded-lg bg-brand-700 px-4 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2">
                            Masuk
                        </button>
                    </form>

                    <p class="mt-8 text-center text-xs text-slate-400">&copy; {{ date('Y') }} TIM IT PT. Karya Teknik Utama
                    </p>
                </div>
            </div>
        </div>
    </div>

</body>

</html>
