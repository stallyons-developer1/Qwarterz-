@props(['user'])
<span {{ $attributes->merge(['class' => 'qz-avatar']) }}>
    @if ($url = $user->avatarUrl())
        <img src="{{ $url }}" alt="">
    @else
        {{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}
    @endif
</span>
