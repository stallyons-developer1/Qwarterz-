@props(['title', 'heading' => null])
@php
    // Sections appear as their pages are built (routes registered).
    $sections = [
        'admin.dashboard' => 'Dashboard',
        'admin.users.index' => 'Players',
        'admin.contests.index' => 'Contests',
        'admin.ads.index' => 'Ads',
        'admin.reports.index' => 'Reports',
        'admin.content.index' => 'Content',
    ];
@endphp
<x-layout :title="'Admin · '.$title">
    <section class="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-5 px-4 py-6">
        <nav class="flex flex-wrap items-center gap-2" aria-label="Admin">
            <span class="qz-stat-label mr-2">Admin</span>
            @foreach ($sections as $route => $label)
                @continue(! Route::has($route))
                @php $active = request()->routeIs(Str::beforeLast($route, '.index').'*') || request()->routeIs($route); @endphp
                <a href="{{ route($route) }}"
                   @class(['qz-btn px-4 py-1.5 text-sm' => $active, 'qz-btn-ghost px-4 py-1.5 text-sm' => ! $active])
                   @if ($active) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>

        <h1 class="text-3xl font-extrabold">{{ $heading ?? $title }}</h1>
        <x-flash />

        {{ $slot }}
    </section>
</x-layout>
