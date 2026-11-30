@php use App\Models\Ad; @endphp
<x-admin title="Ads">
    <nav class="flex flex-wrap gap-2" aria-label="Ad status">
        @foreach ($filters as $key => $label)
            <a href="{{ route('admin.ads.index', ['status' => $key]) }}"
               @class(['qz-btn px-4 py-1.5 text-sm' => $filter === $key, 'qz-btn-ghost px-4 py-1.5 text-sm' => $filter !== $key])>
                {{ $label }}@if ($key !== 'all') ({{ $counts[$key] ?? 0 }})@endif
            </a>
        @endforeach
    </nav>

    @forelse ($ads as $ad)
        <article class="qz-panel flex flex-col gap-4 p-5 md:flex-row md:items-start">
            <a href="{{ $ad->imageUrl() }}" target="_blank" rel="noopener" class="shrink-0">
                <img src="{{ $ad->imageUrl() }}" alt="{{ $ad->title }}" class="max-h-32 w-full rounded-xl bg-black/30 object-contain md:w-72">
            </a>
            <div class="min-w-0 flex-1 text-sm">
                <p class="text-base font-extrabold">{{ $ad->title }}</p>
                <p class="truncate"><a href="{{ $ad->link_url }}" target="_blank" rel="noopener nofollow" class="qz-link">{{ $ad->link_url }}</a></p>
                <p class="mt-1 text-slate-300">
                    By <a href="{{ route('admin.users.show', $ad->user) }}" class="font-bold hover:underline">{{ $ad->user->name }}</a>
                    · {{ $ad->statusLabel() }} · sent {{ $ad->created_at->diffForHumans() }}
                    @unless ($ad->user->canUse('upload_ads')) · <span class="text-amber-200">Advertiser plan not active (not shown)</span>@endunless
                </p>
                <p class="text-slate-400">{{ number_format($ad->impressions) }} views · {{ number_format($ad->clicks) }} clicks</p>
                @if ($ad->rejection_reason)
                    <p class="text-rose-200">Rejected: {{ $ad->rejection_reason }}</p>
                @endif
            </div>
            <div class="flex flex-col gap-2 md:w-64">
                @if ($ad->status !== Ad::APPROVED)
                    <form method="POST" action="{{ route('admin.ads.approve', $ad) }}">
                        @csrf
                        <button type="submit" class="qz-btn w-full px-4 py-1.5 text-sm">Approve</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('admin.ads.pause', $ad) }}">
                        @csrf
                        <button type="submit" class="qz-btn-ghost w-full px-4 py-1.5 text-sm">Pause</button>
                    </form>
                @endif
                @if ($ad->status !== Ad::REJECTED)
                    <form method="POST" action="{{ route('admin.ads.reject', $ad) }}" class="flex gap-2">
                        @csrf
                        <input name="reason" required maxlength="255" class="qz-input py-1.5 text-sm" placeholder="Reason" aria-label="Reason for rejecting">
                        <button type="submit" class="qz-btn is-danger px-3 py-1.5 text-xs">Reject</button>
                    </form>
                @endif
            </div>
        </article>
    @empty
        <p class="qz-panel p-6 text-center text-slate-300">No ads here.</p>
    @endforelse

    <x-admin-pager :paginator="$ads" />
</x-admin>
