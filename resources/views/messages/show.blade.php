@push('head')
    @vite('resources/js/pages/messages.js')
@endpush

<x-layout :title="'Messages · '.$other->name">
    <section class="mx-auto flex w-full max-w-2xl flex-1 flex-col gap-4 px-4 py-6"
             data-qz-thread="{{ $other->id }}"
             data-send-url="{{ route('messages.store', $other) }}"
             data-me="{{ auth()->id() }}">
        <script type="application/json" id="qz-thread">@json($thread)</script>

        <div class="flex items-center gap-3">
            <a href="{{ route('messages.index') }}" class="qz-icon-btn" aria-label="Back to conversations">
                <svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg>
            </a>
            <x-avatar :user="$other" class="size-11 text-lg" />
            <div>
                <h1 class="text-xl font-extrabold">{{ $other->name }}</h1>
                @if ($other->countryName())
                    <p class="text-xs text-slate-400">{{ $other->countryName() }}</p>
                @endif
            </div>
        </div>

        <div class="qz-panel flex min-h-[50dvh] flex-1 flex-col p-4">
            <div class="qz-chat flex-1" data-qz-chat style="max-height: 60dvh"></div>
            @if ($canReply)
                <form class="mt-3 flex gap-2" data-qz-chat-form>
                    <input type="text" class="qz-input" maxlength="500" placeholder="Write a message…" aria-label="Message" required autofocus>
                    <button type="submit" class="qz-btn">Send</button>
                </form>
            @else
                <p class="mt-3 text-sm text-slate-400">{{ $other->name }} can't receive messages right now.</p>
            @endif
        </div>
    </section>
</x-layout>
