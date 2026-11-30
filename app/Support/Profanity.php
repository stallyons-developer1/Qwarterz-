<?php

namespace App\Support;

/**
 * "No profanity allowed": masks bad words in chat and messages (first letter kept, rest *).
 */
final class Profanity
{
    private const SWAPS = ['@' => 'a', '4' => 'a', '0' => 'o', '1' => 'i', '!' => 'i', '3' => 'e', '$' => 's', '5' => 's', '7' => 't', '*' => '', '.' => '', '-' => '', '_' => ''];

    public static function clean(string $text): string
    {
        $words = array_flip(array_map('strtolower', (array) Content::get('profanity_words')));

        // Each "token" is a run of letters, digits and the swap symbols, e.g. "sh1t" or "f*ck".
        return (string) preg_replace_callback('/[\p{L}\p{N}@$!*._-]+/u', function (array $m) use ($words) {
            $token = $m[0];
            $plain = strtr(mb_strtolower($token), self::SWAPS);
            $plain = (string) preg_replace('/(.)\1{2,}/u', '$1$1', $plain); // "fuuuuck" → "fuuck"

            $hit = isset($words[$plain]) || isset($words[(string) preg_replace('/(.)\1+/u', '$1', $plain)])
                || (str_contains($token, '*') && self::matchesWithStars(mb_strtolower($token), $words));
            if (! $hit) {
                return $token;
            }

            $length = mb_strlen($token);

            return mb_substr($token, 0, 1).str_repeat('*', max(1, $length - 1));
        }, $text);
    }

    /** "f*ck", "sh*t": each * stands for one hidden letter. */
    private static function matchesWithStars(string $token, array $words): bool
    {
        $pattern = '/^'.str_replace('\*', '\p{L}', preg_quote(strtr($token, array_diff_key(self::SWAPS, ['*' => ''])), '/')).'$/u';
        foreach (array_keys($words) as $word) {
            if (preg_match($pattern, (string) $word)) {
                return true;
            }
        }

        return false;
    }

    public static function contains(string $text): bool
    {
        return self::clean($text) !== $text;
    }
}
