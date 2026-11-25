<?php

namespace App\Support;

use Illuminate\Http\Request;

enum Edition: string
{
    case Qwarterz = 'qwarterz';
    case Breeze = 'breeze';

    /**
     * The edition for the current request.
     */
    public static function current(): self
    {
        return app(self::class);
    }

    public static function detect(?Request $request): self
    {
        $forced = config('qwarterz.edition');

        if ($forced !== null) {
            return self::from($forced);
        }

        $host = strtolower((string) $request?->getHost());

        return in_array($host, config('qwarterz.breeze_domains', []), true)
            ? self::Breeze
            : self::Qwarterz;
    }

    public function isBreeze(): bool
    {
        return $this === self::Breeze;
    }

    /**
     * Subscriptions, national ranking, ads and Dash Contests exist only on Qwarterz.com.
     */
    public function hasPaidFeatures(): bool
    {
        return $this === self::Qwarterz;
    }

    public function siteName(): string
    {
        return match ($this) {
            self::Qwarterz => 'Qwarterz',
            self::Breeze => 'Breeze Qwarterz',
        };
    }
}
