@props(['title', 'subtitle' => null])
<x-layout :title="$title">
    <section class="mx-auto flex w-full max-w-md flex-1 flex-col justify-center px-4 py-8">
        <div class="qz-panel p-6 sm:p-8">
            <div class="mb-6 text-center">
                <img src="{{ asset('images/brand/qwarterz-mark.png') }}" alt="" class="mx-auto size-14">
                <h1 class="mt-3 text-2xl font-extrabold">{{ $title }}</h1>
                @if ($subtitle)
                    <p class="mt-1 text-sm text-slate-300">{{ $subtitle }}</p>
                @endif
            </div>

            @if (session('status') && session('status') !== 'verification-link-sent')
                <p class="qz-status mb-4">{{ session('status') }}</p>
            @endif
            @if (session('error'))
                <p class="mb-4 rounded-xl border border-rose-300/30 bg-rose-500/15 px-4 py-3 text-sm text-rose-100" role="alert">{{ session('error') }}</p>
            @endif

            {{ $slot }}
        </div>
    </section>
</x-layout>
