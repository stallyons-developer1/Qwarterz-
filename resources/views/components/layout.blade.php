@props(['title' => null, 'bodyClass' => ''])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#05060f">
    <title>{{ $title ? $title.' · '.$edition->siteName() : $edition->siteName() }}</title>

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=nunito:400,600,700,800" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('head')
</head>
<body class="min-h-dvh font-sans antialiased text-slate-100 edition-{{ $edition->value }} {{ $bodyClass }}">
    <div class="starfield" aria-hidden="true"></div>

    <div class="relative z-10 flex min-h-dvh flex-col">
        <header class="flex items-center justify-between px-4 py-3 sm:px-6">
            <a href="{{ url('/') }}" class="flex items-center gap-2 font-extrabold tracking-wide">
                <x-logo-mark class="size-8" />
                <span class="text-lg">{{ $edition->siteName() }}</span>
            </a>
            {{ $header ?? '' }}
        </header>

        <main class="flex flex-1 flex-col">
            {{ $slot }}
        </main>

        <footer class="px-4 py-4 text-center text-xs text-slate-400">
            &copy; {{ date('Y') }} {{ $edition->siteName() }}
        </footer>
    </div>

    @stack('scripts')
</body>
</html>
