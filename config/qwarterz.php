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

    /*
    |--------------------------------------------------------------------------
    | Space backgrounds
    |--------------------------------------------------------------------------
    |
    | Files live in public/images/backgrounds/{key}.jpg (+ {key}-thumb.jpg).
    | A random one is used for each board unless the player picks one.
    |
    */

    'backgrounds' => [
        'cosmic-cliffs' => 'Cosmic Cliffs (Carina Nebula)',
        'pillars' => 'Pillars of Creation',
        'helix' => 'Helix Nebula',
        'crab' => 'Crab Nebula',
        'orion' => 'Orion Nebula',
        'tarantula' => 'Tarantula Nebula',
        'helix-infrared' => 'Helix Nebula (infrared)',
    ],

    'background_credit' => 'Space images: NASA, ESA, CSA, STScI and NASA/JPL-Caltech.',

];
