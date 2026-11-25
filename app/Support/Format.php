<?php

namespace App\Support;

final class Format
{
    /** Milliseconds as m:ss or h:mm:ss (same as the game clock). */
    public static function time(?int $ms): string
    {
        if ($ms === null) {
            return '--:--';
        }
        $total = intdiv($ms, 1000);
        $h = intdiv($total, 3600);
        $m = intdiv($total % 3600, 60);
        $s = $total % 60;

        return $h > 0 ? sprintf('%d:%02d:%02d', $h, $m, $s) : sprintf('%02d:%02d', $m, $s);
    }
}
