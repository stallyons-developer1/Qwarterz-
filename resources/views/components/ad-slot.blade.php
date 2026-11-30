{{-- One banner ad (Qwarterz.com only, hidden for No Ads subscribers). The impression counts on render. --}}
@php $ad = \App\Models\Ad::serve(auth()->user()); @endphp
@if ($ad)
    <aside {{ $attributes->merge(['class' => 'qz-ad']) }} aria-label="Advertisement">
        <span class="qz-ad-label">Ad</span>
        <a href="{{ route('ads.click', $ad) }}" target="_blank" rel="noopener sponsored">
            <img src="{{ $ad->imageUrl() }}" alt="{{ $ad->title }}" loading="lazy">
            <span class="qz-ad-title">{{ $ad->title }}</span>
        </a>
        @if ($edition->hasPaidFeatures() && Route::has('plans'))
            <a href="{{ route('plans') }}" class="qz-ad-remove">Remove ads</a>
        @endif
    </aside>
@endif
