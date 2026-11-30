<x-admin title="Dashboard">
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
        @foreach ($players as $label => $value)
            <div class="qz-panel px-4 py-3">
                <p class="qz-stat-label">{{ $label }}</p>
                <p class="mt-1 text-2xl font-extrabold">{{ number_format($value) }}</p>
            </div>
        @endforeach
    </div>

    <div class="grid gap-3 sm:grid-cols-3">
        @foreach ($activity as $label => $value)
            <div class="qz-panel px-4 py-3">
                <p class="qz-stat-label">{{ $label }}</p>
                <p class="mt-1 text-2xl font-extrabold">{{ number_format($value) }}</p>
            </div>
        @endforeach
    </div>

    @isset($operations)
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            @foreach ($operations as $item)
                <a href="{{ $item['url'] }}" class="qz-panel px-4 py-3 transition hover:border-white/30">
                    <p class="qz-stat-label">{{ $item['label'] }}</p>
                    <p class="mt-1 text-2xl font-extrabold">{{ number_format($item['value']) }}</p>
                </a>
            @endforeach
        </div>
    @endisset

    <div class="qz-panel overflow-x-auto p-2 sm:p-4">
        <h2 class="px-2 pb-2 text-lg font-extrabold">Active plans</h2>
        <table class="qz-table">
            <thead>
                <tr>
                    <th>Plan</th>
                    <th class="text-right">Paying</th>
                    <th class="text-right">Free (given)</th>
                    <th class="text-right">Per month</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($plans as $plan)
                    <tr>
                        <td class="font-bold">{{ $plan['name'] }} <span class="text-slate-400">${{ number_format($plan['amount'], 2) }}</span></td>
                        <td class="text-right">{{ $plan['paid'] }}</td>
                        <td class="text-right text-slate-400">{{ $plan['free'] }}</td>
                        <td class="text-right font-extrabold">${{ number_format($plan['paid'] * $plan['amount'], 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="px-2 pt-2 text-xs text-slate-400">About ${{ number_format($monthly, 2) }} a month from paying plans. Exact amounts, refunds and taxes are in the Stripe dashboard.</p>
    </div>

    <div class="qz-panel p-2 sm:p-4">
        <div class="flex items-center justify-between px-2 pb-2">
            <h2 class="text-lg font-extrabold">Newest players</h2>
            <a href="{{ route('admin.users.index') }}" class="qz-link text-sm">All players</a>
        </div>
        <ul class="divide-y divide-white/10">
            @foreach ($recent as $user)
                <li>
                    <a href="{{ route('admin.users.show', $user) }}" class="flex items-center gap-3 px-2 py-2 hover:bg-white/5">
                        <x-avatar :user="$user" class="size-8 text-sm" />
                        <span class="min-w-0 flex-1 truncate"><strong>{{ $user->name }}</strong> <span class="text-slate-400">{{ $user->email }}</span></span>
                        <span class="text-xs text-slate-400">{{ $user->created_at->diffForHumans() }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </div>
</x-admin>
