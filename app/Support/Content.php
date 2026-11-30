<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Site content the admin can edit (Admin → Content). Stored as key → JSON in the `contents` table;
 * a key that was never changed uses the default from the code.
 */
final class Content
{
    /** Text lists edited as "one per line". */
    public const LISTS = [
        'affirmations' => 'Affirmation phrases',
        'failure_messages' => 'Failure messages',
        'profanity_words' => 'Profanity words',
    ];

    private const CACHE_KEY = 'site-content';

    public static function default(string $key): mixed
    {
        return match ($key) {
            'affirmations' => config('content.affirmations'),
            'failure_messages' => config('content.failure_messages'),
            'profanity_words' => config('profanity.words'),
            'hidden_backgrounds', 'uploaded_backgrounds' => [],
            'music_track' => null,
            default => null,
        };
    }

    public static function get(string $key): mixed
    {
        $stored = self::all();

        return array_key_exists($key, $stored) ? $stored[$key] : self::default($key);
    }

    public static function isCustom(string $key): bool
    {
        return array_key_exists($key, self::all());
    }

    public static function put(string $key, mixed $value): void
    {
        DB::table('contents')->updateOrInsert(
            ['key' => $key],
            ['value' => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'updated_at' => now(), 'created_at' => now()],
        );
        Cache::memo()->forget(self::CACHE_KEY);
    }

    /** Back to the default from the code. */
    public static function reset(string $key): void
    {
        DB::table('contents')->where('key', $key)->delete();
        Cache::memo()->forget(self::CACHE_KEY);
    }

    /**
     * Turns textarea input into a clean list: one item per line, trimmed, no blanks or repeats.
     *
     * @return list<string>
     */
    public static function lines(string $text, bool $lowercase = false): array
    {
        $items = preg_split('/\R/u', $text) ?: [];
        $items = array_map(fn ($line) => trim(preg_replace('/\s+/u', ' ', $line)), $items);
        if ($lowercase) {
            $items = array_map('mb_strtolower', $items);
        }

        return array_values(array_unique(array_filter($items, fn ($line) => $line !== '')));
    }

    /** @return array<string, mixed> */
    private static function all(): array
    {
        return Cache::memo()->rememberForever(self::CACHE_KEY, fn () => DB::table('contents')->pluck('value', 'key')
            ->map(fn ($json) => json_decode($json, true))
            ->all());
    }
}
