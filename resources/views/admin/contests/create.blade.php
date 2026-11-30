@php
    $dollars = fn (int $cents) => rtrim(rtrim(number_format($cents / 100, 2, '.', ''), '0'), '.');
    $start = now()->addDay()->setTime(18, 0);
@endphp
<x-admin title="New contest" heading="New Dash Contest">
    <form method="POST" action="{{ route('admin.contests.store') }}" class="qz-panel flex flex-col gap-4 p-5 sm:p-6">
        @csrf
        <input type="hidden" name="timezone" value="{{ old('timezone') }}" data-qz-timezone>

        <x-field name="title" label="Title" required maxlength="120" placeholder="e.g. Friday Night Dash" />

        <div>
            <label class="qz-label" for="f-description">Description (optional)</label>
            <textarea id="f-description" name="description" rows="3" maxlength="2000" class="qz-input">{{ old('description') }}</textarea>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="qz-label" for="f-level">Level</label>
                <select id="f-level" name="level" class="qz-input">
                    @foreach ($levels as $level)
                        <option value="{{ $level->value }}" @selected(old('level', 'intermediate') === $level->value)>{{ $level->label() }}</option>
                    @endforeach
                </select>
            </div>
            <x-field name="min_players" label="Minimum players (else refund everyone)" type="number" min="2" :value="old('min_players', $defaults['min_players'])" required />
        </div>

        <div class="grid gap-4 sm:grid-cols-4">
            <x-field name="entry_fee" label="Entry fee ($)" type="number" step="0.01" min="1" :value="old('entry_fee', $dollars($defaults['entry_fee']))" required />
            @foreach (['1st prize ($)', '2nd prize ($)', '3rd prize ($)'] as $i => $label)
                <div>
                    <label class="qz-label" for="f-prize-{{ $i }}">{{ $label }}</label>
                    <input id="f-prize-{{ $i }}" type="number" step="0.01" min="0" name="prizes[]" class="qz-input" required
                           value="{{ old("prizes.$i", $dollars($defaults['prizes'][$i])) }}">
                </div>
            @endforeach
        </div>
        @error('prizes.*')<p class="qz-error">{{ $message }}</p>@enderror

        <div class="grid gap-4 sm:grid-cols-2">
            <x-field name="starts_at" label="Entries close and play starts" type="datetime-local" :value="old('starts_at', $start->format('Y-m-d\TH:i'))" required />
            <x-field name="ends_at" label="Play window closes" type="datetime-local" :value="old('ends_at', $start->copy()->addHours(3)->format('Y-m-d\TH:i'))" required />
        </div>
        <p class="-mt-2 text-xs text-slate-400">Times are in your time zone (<span data-qz-timezone-label>UTC</span>). Players see them in theirs.
            Each player plays {{ $defaults['games'] }} boards, one after another, any time inside the play window.</p>

        <button type="submit" class="qz-btn self-start">Create contest</button>
    </form>
</x-admin>
