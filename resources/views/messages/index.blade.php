<x-layout title="Messages">
    <section class="mx-auto flex w-full max-w-2xl flex-1 flex-col gap-5 px-4 py-6">
        <div>
            <p class="qz-stat-label">Messages</p>
            <h1 class="mt-1 text-3xl font-extrabold">Your conversations</h1>
            <p class="mt-1 text-sm text-slate-300">Be kind. Bad words are hidden automatically.</p>
        </div>

        <div class="qz-panel flex flex-col gap-2 p-3">
            @forelse ($conversations as $c)
                <a href="{{ route('messages.show', $c['user']) }}" class="qz-player-row">
                    <x-avatar :user="$c['user']" class="size-10 text-base" />
                    <span class="min-w-0 flex-1">
                        <span class="block truncate font-bold">{{ $c['user']->name }}</span>
                        <span class="block truncate text-sm text-slate-400">{{ $c['last']->sender_id === auth()->id() ? 'You: ' : '' }}{{ $c['last']->body }}</span>
                    </span>
                    @if ($c['unread'])
                        <span class="qz-badge">{{ $c['unread'] }}</span>
                    @endif
                </a>
            @empty
                <p class="p-4 text-center text-slate-300">No messages yet. Find players in the <a href="{{ route('multiplayer') }}" class="qz-link">Multiplayer lobby</a>.</p>
            @endforelse
        </div>
    </section>
</x-layout>
