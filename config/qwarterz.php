<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Edition
    |--------------------------------------------------------------------------
    |
    | One codebase serves two sites:
    |   - "qwarterz" (Qwarterz.com): subscriptions, ranking, ads, contests.
    |   - "breeze"   (breezeqwarterz.com): everything free, no ranking, no ads.
    |
    | The edition is detected from the request domain. Set EDITION to force
    | one (useful for local development).
    |
    */

    'edition' => env('EDITION') ?: null,

    'breeze_domains' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('BREEZE_DOMAINS', 'breezeqwarterz.com,www.breezeqwarterz.com'))
    ))),

];
