{{-- Intro color wheel: 12 hues × 3 rings (deep, mid, soft), like the spec's "spinning color wheel". --}}
@php
    $cx = 100; $cy = 100;
    $rings = [[96, 72, 52, 40], [72, 50, 60, 55], [50, 31, 58, 73]]; // [outer r, inner r, saturation %, lightness %]
    $point = fn ($r, $deg) => [round($cx + $r * cos(deg2rad($deg - 90)), 3), round($cy + $r * sin(deg2rad($deg - 90)), 3)];
    $segment = function ($r1, $r2, $a1, $a2) use ($point) {
        [$x1, $y1] = $point($r1, $a1); [$x2, $y2] = $point($r1, $a2);
        [$x3, $y3] = $point($r2, $a2); [$x4, $y4] = $point($r2, $a1);
        return "M{$x1} {$y1} A{$r1} {$r1} 0 0 1 {$x2} {$y2} L{$x3} {$y3} A{$r2} {$r2} 0 0 0 {$x4} {$y4} Z";
    };
@endphp
<svg viewBox="0 0 200 200" {{ $attributes->merge(['aria-hidden' => 'true']) }}>
    @foreach ($rings as [$r1, $r2, $sat, $light])
        @for ($i = 0; $i < 12; $i++)
            <path d="{{ $segment($r1, $r2, $i * 30 + 0.8, ($i + 1) * 30 - 0.8) }}"
                  fill="hsl({{ ($i * 30 + 210) % 360 }} {{ $sat }}% {{ $light }}%)" />
        @endfor
    @endforeach
</svg>
