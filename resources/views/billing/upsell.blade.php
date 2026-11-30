@php
    $names = ['multiplayer' => 'Multiplayer', 'group' => 'Group games', 'messaging' => 'Messaging', 'ranking' => 'National ranking', 'upload_ads' => 'Advertising'];
    $planKey = collect(config('qwarterz.plans'))->search(fn ($p) => in_array($feature, $p['features'], true)) ?: 'ranked';
    $plan = config("qwarterz.plans.$planKey");
@endphp
<x-layout :title="$names[$feature] ?? $plan['name'].' plan'">
    <section class="mx-auto flex w-full max-w-lg flex-1 flex-col items-center justify-center gap-5 px-4 py-10 text-center">
        <img src="{{ asset('images/brand/mascot-jay.webp') }}" alt="" class="w-32">
        <h1 class="text-3xl font-extrabold">{{ $names[$feature] ?? 'This feature' }} is part of the {{ $plan['name'] }} plan</h1>
        <p class="text-slate-300">
            For ${{ number_format($plan['amount'], 2) }} a month you get {{ strtolower(implode(', ', $plan['perks'])) }}.
        </p>
        <div class="flex flex-wrap justify-center gap-3">
            <a href="{{ route('plans') }}" class="qz-btn">See plans</a>
            <a href="{{ route('solo') }}" class="qz-btn-ghost">Play Solo for free</a>
        </div>
    </section>
</x-layout>
