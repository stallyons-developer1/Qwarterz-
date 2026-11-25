{{-- "Qwarterz" in the logo's letter colors. Final brand files (Q14) may replace this. --}}
@php
    $letters = [
        ['Q', '#e0287f'], ['w', '#1788c2'], ['a', '#3caa4a'], ['r', '#f08a2c'],
        ['t', '#e64c53'], ['e', '#e0287f'], ['r', '#e64c53'], ['z', '#1788c2'],
    ];
@endphp
<span {{ $attributes->merge(['class' => 'qz-wordmark']) }}>@foreach ($letters as [$letter, $color])<span style="color: {{ $color }}">{{ $letter }}</span>@endforeach</span>
