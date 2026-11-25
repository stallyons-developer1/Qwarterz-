@push('head')
    @vite('resources/js/pages/group.js')
@endpush

<x-layout title="Group">
    <section class="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-5 px-4 py-6" data-qz-group-lobby
             data-rooms-url="{{ route('group.rooms') }}" data-create-url="{{ route('battles.group') }}">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="qz-stat-label">Group</p>
                <h1 class="mt-1 text-3xl font-extrabold">Play together</h1>
                <p class="mt-1 text-sm text-slate-300">{{ $min }} to {{ $max }} players, one board. First to solve it wins, everyone is ranked 1st to last. Group games are not part of the national ranking.</p>
            </div>
            <button type="button" class="qz-btn-ghost" data-qz-open-invite>Invite friends</button>
        </div>

        <div class="grid items-start gap-5 lg:grid-cols-[1fr_320px]">
            <div class="qz-panel p-4 sm:p-5">
                <h2 class="text-lg font-extrabold">Open groups</h2>
                <div class="mt-4 flex flex-col gap-2" data-qz-rooms>
                    <p class="text-sm text-slate-400" data-qz-rooms-empty @if (count($rooms)) hidden @endif>No open groups right now. Create one!</p>
                </div>
                <script type="application/json" id="qz-rooms">@json($rooms)</script>
            </div>

            <aside class="flex flex-col gap-5">
                <form class="qz-panel flex flex-col gap-3 p-4 sm:p-5" data-qz-create-group>
                    <h2 class="text-lg font-extrabold">Create a group</h2>
                    <label class="text-sm font-bold">Level
                        <select class="qz-input mt-1" name="level">
                            @foreach ($levels as $level)
                                <option value="{{ $level->value }}">{{ $level->label() }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="text-sm font-bold">Players (most)
                        <input class="qz-input mt-1" type="number" name="max_players" min="{{ $min }}" max="{{ $max }}" value="8" required>
                    </label>
                    <button type="submit" class="qz-btn">Create group</button>
                </form>

                <div class="qz-panel p-4 sm:p-5">
                    <h2 class="text-lg font-extrabold">Your recent groups</h2>
                    <div class="mt-3 flex flex-col gap-2 text-sm">
                        @forelse ($recent as $row)
                            <a href="{{ route('battles.show', $row->battle) }}" class="qz-player-row">
                                <span class="w-12 font-extrabold">#{{ $row->place }}</span>
                                <span class="flex-1">{{ $row->battle->level->label() }}</span>
                                <span class="text-xs text-slate-400">{{ $row->battle->finished_at?->diffForHumans() }}</span>
                            </a>
                        @empty
                            <p class="text-slate-400">No group games yet.</p>
                        @endforelse
                    </div>
                </div>
            </aside>
        </div>
    </section>

    <x-invite-dialog />
</x-layout>
