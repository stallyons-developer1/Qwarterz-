@php use App\Models\Ad; @endphp
<x-layout title="My ads">
    <section class="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-5 px-4 py-6">
        <div>
            <p class="qz-stat-label">Advertiser</p>
            <h1 class="mt-1 text-3xl font-extrabold">My ads</h1>
            <p class="mt-1 max-w-2xl text-sm text-slate-300">
                Your banner shows on the Qwarterz.com home page, the Solo level page and Solo result screens, to players without the No Ads plan.
                Every new ad is checked by our team before it goes live.
            </p>
        </div>
        <x-flash />

        <form method="POST" action="{{ route('ads.store') }}" enctype="multipart/form-data" class="qz-panel flex flex-col gap-4 p-5 sm:p-6">
            @csrf
            <h2 class="text-lg font-extrabold">New ad</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="title" label="Title (shown under the banner)" required maxlength="80" placeholder="e.g. Fresh coffee near you" />
                <x-field name="link_url" label="Link (where a click goes)" type="url" required maxlength="500" placeholder="https://example.com" />
            </div>
            <x-field name="image" label="Banner image" type="file" accept="image/jpeg,image/png,image/webp,image/gif" required
                     hint="JPG, PNG, WebP or GIF up to 4 MB. Best size: 1200×300 (a wide banner). It is never cropped." />
            <button type="submit" class="qz-btn self-start">Send for review</button>
        </form>

        @forelse ($ads as $ad)
            <article class="qz-panel flex flex-col gap-4 p-5 sm:flex-row sm:items-center">
                <img src="{{ $ad->imageUrl() }}" alt="{{ $ad->title }}" class="max-h-28 w-full rounded-xl object-contain sm:w-64">
                <div class="min-w-0 flex-1">
                    <p class="font-extrabold">{{ $ad->title }}</p>
                    <p class="truncate text-sm text-slate-400">{{ $ad->link_url }}</p>
                    <p class="mt-1 text-sm">
                        <span @class([
                            'font-bold',
                            'text-emerald-200' => $ad->status === Ad::APPROVED,
                            'text-amber-200' => $ad->status === Ad::PENDING || $ad->status === Ad::PAUSED,
                            'text-rose-200' => $ad->status === Ad::REJECTED,
                        ])>{{ $ad->statusLabel() }}</span>
                        @if ($ad->status === Ad::REJECTED && $ad->rejection_reason)
                            <span class="text-slate-300">· {{ $ad->rejection_reason }}</span>
                        @endif
                    </p>
                    <p class="mt-1 text-sm text-slate-300">
                        {{ number_format($ad->impressions) }} views · {{ number_format($ad->clicks) }} clicks
                        @if ($ad->clickThroughRate() !== null) · {{ $ad->clickThroughRate() }}% click rate @endif
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    @if ($ad->status === Ad::APPROVED)
                        <form method="POST" action="{{ route('ads.pause', $ad) }}">@csrf<button type="submit" class="qz-btn-ghost px-4 py-1.5 text-sm">Pause</button></form>
                    @elseif ($ad->status === Ad::PAUSED)
                        <form method="POST" action="{{ route('ads.resume', $ad) }}">@csrf<button type="submit" class="qz-btn px-4 py-1.5 text-sm">Resume</button></form>
                    @endif
                    <form method="POST" action="{{ route('ads.destroy', $ad) }}" onsubmit="return confirm('Delete this ad?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="qz-btn-ghost px-4 py-1.5 text-sm">Delete</button>
                    </form>
                </div>
            </article>
        @empty
            <p class="qz-panel p-6 text-center text-slate-300">No ads yet. Create your first one above.</p>
        @endforelse
    </section>
</x-layout>
