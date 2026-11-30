@php use App\Models\Contest; @endphp
<x-admin title="Contests" heading="Dash Contests">
    <div>
        <a href="{{ route('admin.contests.create') }}" class="qz-btn px-5 py-2 text-sm">New contest</a>
    </div>

    <div class="qz-panel overflow-x-auto p-2 sm:p-4">
        @if ($contests->isEmpty())
            <p class="p-6 text-center text-slate-300">No contests yet.</p>
        @else
            <table class="qz-table">
                <thead>
                    <tr>
                        <th>Contest</th>
                        <th>Status</th>
                        <th class="max-sm:hidden">Entries close</th>
                        <th class="text-right">Players</th>
                        <th class="text-right">Prizes to pay</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($contests as $contest)
                        <tr>
                            <td>
                                <a href="{{ route('admin.contests.show', $contest) }}" class="font-bold hover:underline">{{ $contest->title }}</a>
                                <span class="block text-xs text-slate-400">{{ $contest->level->label() }} · {{ Contest::money($contest->entry_fee) }} entry</span>
                            </td>
                            <td>{{ $contest->statusLabel() }}</td>
                            <td class="text-slate-400 max-sm:hidden"><x-local-time :at="$contest->starts_at" /></td>
                            <td class="text-right">{{ $contest->paid_entries_count }} / {{ $contest->min_players }}</td>
                            <td class="text-right {{ $contest->payouts_due ? 'font-extrabold text-amber-200' : 'text-slate-500' }}">{{ $contest->payouts_due ?: '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <x-admin-pager :paginator="$contests" />
</x-admin>
