@php use App\Support\Format; @endphp
<x-admin title="{{ $user->name }}">
    <div class="qz-panel flex flex-wrap items-center gap-4 p-5">
        <x-avatar :user="$user" class="size-16 text-2xl" />
        <div class="min-w-0 flex-1">
            <p class="text-xl font-extrabold">{{ $user->name }}
                @if ($user->is_admin)<span class="qz-badge ml-1 align-middle">Admin</span>@endif
            </p>
            <p class="text-sm text-slate-300">{{ $user->email }} · {{ $user->hasVerifiedEmail() ? 'email verified' : 'email not verified' }}</p>
            <p class="text-sm text-slate-400">
                {{ $user->countryName() ?? 'No country' }} · joined {{ $user->created_at->toFormattedDateString() }}
                · {{ $lastSeen ? 'last seen '.$lastSeen->diffForHumans() : 'not seen recently' }}
            </p>
        </div>
    </div>

    @if ($user->isBanned())
        <div class="qz-panel flex flex-wrap items-center justify-between gap-3 border-rose-300/40 p-5">
            <div>
                <p class="font-extrabold text-rose-200">Banned {{ $user->banned_at->diffForHumans() }}</p>
                <p class="text-sm text-slate-300">{{ $user->ban_reason ?: 'No reason given.' }}</p>
            </div>
            <form method="POST" action="{{ route('admin.users.unban', $user) }}">
                @csrf
                <button type="submit" class="qz-btn px-5 py-2 text-sm">Unban</button>
            </form>
        </div>
    @endif

    <div class="grid gap-3 sm:grid-cols-5">
        @foreach ($stats as $label => $value)
            <div class="qz-panel px-4 py-3">
                <p class="qz-stat-label">{{ $label }}</p>
                <p class="mt-1 text-xl font-extrabold">{{ $value }}</p>
            </div>
        @endforeach
    </div>

    <div class="grid gap-5 md:grid-cols-2">
        <div class="qz-panel divide-y divide-white/10">
            <h2 class="px-5 pb-2 pt-4 text-lg font-extrabold">Plans</h2>
            @foreach ($plans as $key => $plan)
                @php
                    $sub = $subscriptions->get($key);
                    $valid = $sub?->valid();
                    $comp = $sub && str_starts_with($sub->stripe_id, 'comp_');
                @endphp
                <div class="flex items-center justify-between gap-3 px-5 py-3">
                    <span class="font-bold">{{ $plan['name'] }}</span>
                    <span class="text-right text-sm text-slate-300">
                        @if ($valid && $comp)
                            Free until {{ $sub->ends_at->toFormattedDateString() }}
                        @elseif ($valid && $sub->onGracePeriod())
                            Cancelled · active until {{ $sub->ends_at->toFormattedDateString() }}
                        @elseif ($valid)
                            Active since {{ $sub->created_at->toFormattedDateString() }}
                        @elseif ($sub)
                            Ended ({{ $sub->stripe_status }})
                        @else
                            —
                        @endif
                    </span>
                </div>
            @endforeach
            @if ($user->hasStripeId())
                <p class="px-5 py-3 text-xs text-slate-400">Stripe customer: {{ $user->stripe_id }} (refunds and invoices are in the Stripe dashboard).</p>
            @endif
        </div>

        <div class="qz-panel divide-y divide-white/10">
            <h2 class="px-5 pb-2 pt-4 text-lg font-extrabold">Best Solo times</h2>
            @foreach ($bestTimes as $level => $ms)
                <div class="flex items-center justify-between px-5 py-3">
                    <span>{{ $level }}</span>
                    <span class="font-extrabold">{{ Format::time($ms) }}</span>
                </div>
            @endforeach
        </div>
    </div>

    @if (! $user->isBanned() && ! $user->is_admin)
        <form method="POST" action="{{ route('admin.users.ban', $user) }}" class="qz-panel flex flex-col gap-3 p-5"
              onsubmit="return confirm(@js('Ban '.$user->name.'? They are logged out and can no longer log in, play or chat.'))">
            @csrf
            <h2 class="text-lg font-extrabold">Ban this player</h2>
            <div>
                <label class="qz-label" for="ban-reason">Reason (only admins see it)</label>
                <input id="ban-reason" name="reason" maxlength="255" class="qz-input" placeholder="e.g. abusive chat">
            </div>
            <button type="submit" class="qz-btn is-danger self-start px-5 py-2 text-sm">Ban player</button>
        </form>
    @endif
</x-admin>
