<?php

namespace App\Support;

use ResourceBundle;

/**
 * Country list (ISO 3166-1 alpha-2 => English name) from the PHP intl extension.
 */
final class Countries
{
    /** Region codes in ICU data that are not countries. */
    private const NOT_COUNTRIES = ['AC', 'CP', 'DG', 'EA', 'EU', 'EZ', 'IC', 'QO', 'TA', 'UN', 'XA', 'XB', 'ZZ'];

    private static ?array $all = null;

    /**
     * @return array<string, string>
     */
    public static function all(): array
    {
        if (self::$all !== null) {
            return self::$all;
        }

        $list = [];
        foreach (ResourceBundle::create('en', 'ICUDATA-region')->get('Countries') as $code => $name) {
            if (preg_match('/^[A-Z]{2}$/', $code) && ! in_array($code, self::NOT_COUNTRIES, true)) {
                $list[$code] = $name;
            }
        }
        asort($list, SORT_NATURAL | SORT_FLAG_CASE);

        return self::$all = $list;
    }

    public static function name(?string $code): ?string
    {
        return $code ? (self::all()[$code] ?? null) : null;
    }

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_keys(self::all());
    }
}
