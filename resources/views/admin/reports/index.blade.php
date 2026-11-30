@php use App\Models\Report; @endphp
<x-admin title="Reports" heading="Chat reports">
    <nav class="flex flex-wrap gap-2" aria-label="Report status">
        <a href="{{ route('admin.reports.index') }}" @class(['qz-btn px-4 py-1.5 text-sm' => $status === Report::OPEN, 'qz-btn-ghost px-4 py-1.5 text-sm' => $status !== Report::OPEN])>Open ({{ $openCount }})</a>
        <a href="{{ route('admin.reports.index', ['status' => Report::RESOLVED]) }}" @class(['qz-btn px-4 py-1.5 text-sm' => $status === Report::RESOLVED, 'qz-btn-ghost px-4 py-1.5 text-sm' => $status !== Report::RESOLVED])>Resolved</a>
    </nav>

    @forelse ($reports as $report)
        <article class="qz-panel flex flex-col gap-4 p-5 md:flex-row md:items-start">
            <div class="min-w-0 flex-1 text-sm">
                <p class="text-slate-400">
                    <a href="{{ route('admin.users.show', $report->reportedUser) }}" class="font-bold text-slate-100 hover:underline">{{ $report->reportedUser->name }}</a>
                    wrote{{ $report->message?->battle_id ? ' in a game chat' : ' in a direct message' }}:
                </p>
                <blockquote class="mt-2 whitespace-pre-line rounded-xl bg-white/5 px-4 py-3 text-base text-slate-100">{{ $report->body }}</blockquote>
                <p class="mt-2 text-slate-400">
                    Reported by <a href="{{ route('admin.users.show', $report->reporter) }}" class="hover:underline">{{ $report->reporter->name }}</a>
                    {{ $report->created_at->diffForHumans() }}{{ $report->reason ? ': “'.$report->reason.'”' : '' }}
                </p>
                @if ($report->reportedUser->isBanned())
                    <p class="text-rose-200">This player is banned.</p>
                @endif
                @if ($report->status === Report::RESOLVED)
                    <p class="text-emerald-200">{{ ['deleted' => 'Message deleted', 'banned' => 'Player banned', 'dismissed' => 'Dismissed'][$report->resolution] ?? $report->resolution }} {{ $report->resolved_at?->diffForHumans() }}</p>
                @endif
            </div>
            @if ($report->status === Report::OPEN)
                <div class="flex flex-col gap-2 md:w-52">
                    @if ($report->message)
                        <form method="POST" action="{{ route('admin.reports.delete-message', $report) }}">
                            @csrf
                            <button type="submit" class="qz-btn w-full px-4 py-1.5 text-sm">Delete message</button>
                        </form>
                    @endif
                    @unless ($report->reportedUser->isBanned() || $report->reportedUser->is_admin)
                        <form method="POST" action="{{ route('admin.reports.ban', $report) }}" onsubmit="return confirm(@js('Ban '.$report->reportedUser->name.' and delete this message?'))">
                            @csrf
                            <button type="submit" class="qz-btn is-danger w-full px-4 py-1.5 text-sm">Ban player</button>
                        </form>
                    @endunless
                    <form method="POST" action="{{ route('admin.reports.dismiss', $report) }}">
                        @csrf
                        <button type="submit" class="qz-btn-ghost w-full px-4 py-1.5 text-sm">Dismiss</button>
                    </form>
                </div>
            @endif
        </article>
    @empty
        <p class="qz-panel p-6 text-center text-slate-300">{{ $status === Report::OPEN ? 'No open reports. All calm!' : 'No resolved reports yet.' }}</p>
    @endforelse

    <x-admin-pager :paginator="$reports" />
</x-admin>
