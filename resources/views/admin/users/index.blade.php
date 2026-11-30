<x-admin title="Players">
    <form method="GET" action="{{ route('admin.users.index') }}" class="flex flex-wrap items-center gap-2">
        <label class="sr-only" for="admin-search">Search</label>
        <input id="admin-search" type="search" name="q" value="{{ $search }}" placeholder="Name or email" class="qz-input w-full sm:w-72">
        <label class="sr-only" for="admin-filter">Show</label>
        <select id="admin-filter" name="filter" class="qz-input w-auto">
            @foreach ($filters as $key => $label)
                <option value="{{ $key }}" @selected($filter === $key)>{{ $label }}</option>
            @endforeach
        </select>
        <button type="submit" class="qz-btn px-5 py-2 text-sm">Search</button>
    </form>

    <div class="qz-panel overflow-x-auto p-2 sm:p-4">
        @if ($users->isEmpty())
            <p class="p-6 text-center text-slate-300">No players found.</p>
        @else
            <table class="qz-table">
                <thead>
                    <tr>
                        <th>Player</th>
                        <th class="max-sm:hidden">Country</th>
                        <th>Plans</th>
                        <th class="max-sm:hidden">Joined</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($users as $user)
                        <tr>
                            <td>
                                <a href="{{ route('admin.users.show', $user) }}" class="flex items-center gap-2">
                                    <x-avatar :user="$user" class="size-8 text-sm" />
                                    <span class="min-w-0">
                                        <span class="block font-bold">{{ $user->name }}</span>
                                        <span class="block truncate text-xs text-slate-400">{{ $user->email }}</span>
                                    </span>
                                </a>
                            </td>
                            <td class="text-slate-300 max-sm:hidden">{{ $user->country ?? '—' }}</td>
                            <td>
                                @forelse ($user->subscriptions->unique('type') as $sub)
                                    <span class="qz-badge">{{ config("qwarterz.plans.{$sub->type}.name", $sub->type) }}</span>
                                @empty
                                    <span class="text-slate-500">—</span>
                                @endforelse
                            </td>
                            <td class="text-slate-400 max-sm:hidden">{{ $user->created_at->toFormattedDateString() }}</td>
                            <td>
                                @if ($user->isBanned())
                                    <span class="font-bold text-rose-300">Banned</span>
                                @elseif ($user->is_admin)
                                    <span class="font-bold text-sky-200">Admin</span>
                                @elseif (! $user->hasVerifiedEmail())
                                    <span class="text-slate-400">Email not verified</span>
                                @else
                                    <span class="text-emerald-200">Active</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <x-admin-pager :paginator="$users" />
</x-admin>
