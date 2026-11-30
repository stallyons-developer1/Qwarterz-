@props(['title' => null, 'bodyClass' => ''])
@php
    $backgrounds = \App\Support\Backgrounds::all();
    $musicTrack = \App\Support\Content::get('music_track');
    $pageContent = [
        'affirmations' => \App\Support\Content::get('affirmations'),
        'failureMessages' => \App\Support\Content::get('failure_messages'),
        'musicUrl' => $musicTrack ? Storage::disk('public')->url($musicTrack['path']) : null,
    ];
    $me = auth()->user();
    $realtime = $me ? \App\Support\Realtime::clientConfig() : null;
    if ($realtime) {
        $realtime += [
            'userId' => $me->id,
            'edition' => $edition->value,
            'online' => $me->canUse('multiplayer') || $me->canUse('group'),
            'messaging' => $me->canUse('messaging'),
        ];
    }
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#05060f">
    <title>{{ $title ? $title.' · '.$edition->siteName() : $edition->siteName() }}</title>

    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/png" href="{{ asset('images/brand/favicon-32.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/brand/apple-touch-icon.png') }}">

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=nunito:400,600,700,800,900&display=swap" rel="stylesheet">

    <script>
        // Settings shared with the page scripts, plus the space background chosen before first paint.
        window.QZ = {
            base: @json(request()->getBaseUrl()), // folder the site runs in ("" or e.g. "/qwarterz/public")
            backgrounds: @json(array_map(fn ($b) => $b['url'], $backgrounds)),
            serverSettings: @json(auth()->user()?->settings),
            settingsUrl: @json(auth()->check() ? route('settings.update') : null),
            realtime: @json($realtime),
            // editable in Admin → Content
            content: @json($pageContent),
        };
        (function () {
            var s = window.QZ.serverSettings || {};
            try { s = Object.assign({}, JSON.parse(localStorage.getItem('qz.settings') || '{}'), s); } catch (e) {}
            var urls = window.QZ.backgrounds, keys = Object.keys(urls);
            var bg = keys.indexOf(s.background) >= 0 ? s.background : keys[Math.floor(Math.random() * keys.length)];
            document.documentElement.style.setProperty('--qz-bg', 'url("' + urls[bg] + '")');
            document.documentElement.dataset.bg = bg;
        })();
    </script>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('head')
</head>
<body class="min-h-dvh font-sans antialiased text-slate-100 edition-{{ $edition->value }} {{ $bodyClass }}">
    <div class="space-backdrop" aria-hidden="true"></div>
    <div class="starfield" aria-hidden="true"></div>

    <div class="relative z-10 flex min-h-dvh flex-col">
        <header class="flex items-center justify-between gap-2 px-4 py-3 sm:gap-3 sm:px-6">
            <a href="{{ url('/') }}" class="flex items-center gap-2" aria-label="{{ $edition->siteName() }} home">
                <img src="{{ asset('images/brand/qwarterz-mark.png') }}" alt="" class="size-9 drop-shadow-[0_0_10px_rgba(255,255,255,.25)]">
                <x-wordmark class="text-xl max-sm:hidden" />
            </a>
            <div class="flex items-center gap-1.5 sm:gap-2">
                {{ $header ?? '' }}
                <button type="button" class="qz-icon-btn max-sm:hidden" data-qz-mute aria-pressed="false" aria-label="Mute all sound">
                    <svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M11 5 6 9H3v6h3l5 4V5Z"/>
                        <path data-qz-sound-waves d="M15.5 8.5a5 5 0 0 1 0 7M18.5 5.5a9 9 0 0 1 0 13"/>
                        <path data-qz-sound-off d="m16 9 6 6m0-6-6 6" hidden/>
                    </svg>
                </button>
                <button type="button" class="qz-icon-btn" data-qz-open-settings aria-label="Settings">
                    <svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z"/>
                        <path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 0 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 0 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 0 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 0 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1Z"/>
                    </svg>
                </button>
                @auth
                    <details class="relative" data-qz-user-menu>
                        <summary class="list-none cursor-pointer" aria-label="Account menu">
                            <x-avatar :user="auth()->user()" class="size-10 border border-white/30 text-base" />
                        </summary>
                        <nav class="qz-menu">
                            <p class="truncate px-3 pb-1 pt-2 text-xs text-slate-400">{{ auth()->user()->name }}</p>
                            <a href="{{ route('profile') }}">Profile</a>
                            <a href="{{ route('history') }}">History &amp; best times</a>
                            @if ($me->canUse('multiplayer'))
                                <a href="{{ route('multiplayer') }}">Multiplayer</a>
                            @endif
                            @if ($me->canUse('messaging'))
                                <a href="{{ route('messages.index') }}">Messages</a>
                            @endif
                            @if ($edition->hasPaidFeatures())
                                <a href="{{ route('rankings') }}">Rankings</a>
                                <a href="{{ route('contests.index') }}">Dash Contests</a>
                                @if ($me->canUse('upload_ads'))
                                    <a href="{{ route('ads.index') }}">My ads</a>
                                @endif
                                <a href="{{ route('billing') }}">Plans &amp; billing</a>
                            @endif
                            @if ($me->is_admin)
                                <a href="{{ route('admin.dashboard') }}">Admin</a>
                            @endif
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit">Log out</button>
                            </form>
                        </nav>
                    </details>
                @else
                    <a href="{{ route('login') }}" class="qz-btn-ghost text-sm">Log in</a>
                @endauth
            </div>
        </header>

        <main class="flex flex-1 flex-col">
            {{ $slot }}
        </main>

        <footer class="flex flex-col items-center gap-2 px-4 py-5 text-center text-xs text-slate-400">
            <div class="flex items-center gap-2">
                <span>Powered by</span>
                <img src="{{ asset('images/brand/powered-by.png') }}" alt="Powered by logo" class="h-7 w-auto rounded">
            </div>
            <p>{{ config('qwarterz.background_credit') }}</p>
            <p>&copy; {{ date('Y') }} {{ $edition->siteName() }}</p>
        </footer>
    </div>

    <x-settings-dialog :backgrounds="$backgrounds" />

    @if ($realtime)
        {{-- Incoming duel challenge (any page) --}}
        <dialog class="qz-dialog" data-qz-challenge aria-labelledby="qz-challenge-title">
            <div class="flex flex-col items-center gap-3">
                <span class="qz-avatar size-16 text-2xl" data-qz-challenge-avatar></span>
                <h2 id="qz-challenge-title" class="text-xl font-extrabold" data-qz-challenge-title></h2>
                <p class="text-sm text-slate-300">Same board for both of you. First to solve it wins.</p>
                <p class="text-xs text-slate-400" data-qz-challenge-timer></p>
                <div class="mt-2 flex gap-3">
                    <button type="button" class="qz-btn" data-qz-challenge-accept>Accept</button>
                    <button type="button" class="qz-btn-ghost" data-qz-challenge-decline>Decline</button>
                </div>
            </div>
        </dialog>
    @endif

    <div class="qz-toasts" data-qz-toasts aria-live="polite"></div>

    @stack('scripts')
</body>
</html>
