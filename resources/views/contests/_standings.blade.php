@php
    use App\Models\Contest;
    use App\Support\Format;
    $final = $contest->status === Contest::FINISHED;
@endphp
<div class="qz-panel overflow-x-auto p-2 sm:p-4">
    <h2 class="px-2 pb-2 text-lg font-extrabold">{{ $final ? 'Results' : 'Standings so far' }}</h2>
    @if ($standings->isEmpty())
        <p class="p-6 text-center text-slate-300">No players.</p>
    @else
        <table class="qz-table">
            <thead>
                <tr>
                    <th class="w-14">#</th>
                    <th>Player</th>
                    <th class="text-right">Solved</th>
                    <th class="text-right">Total time</th>
                    <th class="text-right max-sm:hidden">Points</th>
                    @if ($final)<th class="text-right">Prize</th>@endif
                </tr>
            </thead>
            <tbody>
                @foreach ($standings as $i => $row)
                    @php $place = $final ? $row->place : $i + 1; $isMe = auth()->id() === $row->user_id; @endphp
                    <tr @class(['bg-sky-300/10' => $isMe])>
                        <td class="font-black">{{ $final && $row->prize ? ['🥇', '🥈', '🥉'][$place - 1] ?? '#'.$place : '#'.$place }}</td>
                        <td>
                            <span class="flex items-center gap-2">
                                <x-avatar :user="$row->user" class="size-8 text-sm" />
                                <span class="font-bold">{{ $row->user->name }}{{ $isMe ? ' (you)' : '' }}</span>
                            </span>
                        </td>
                        <td class="text-right font-extrabold">{{ $row->solved }} / {{ $contest->games() }}</td>
                        <td class="text-right">{{ $row->solved ? Format::time($row->total_time_ms) : '—' }}</td>
                        <td class="text-right text-slate-300 max-sm:hidden">{{ number_format($row->total_points) }}</td>
                        @if ($final)
                            <td class="text-right font-extrabold text-amber-200">{{ $row->prize ? Contest::money($row->prize) : '' }}</td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
