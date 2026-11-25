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

    /*
    |--------------------------------------------------------------------------
    | Subscription plans (Qwarterz.com only — Breeze is all free)
    |--------------------------------------------------------------------------
    |
    | Each plan is its own Stripe subscription ("type" in Cashier = the key here),
    | so a player can hold several at once. "features" unlock app features.
    |
    */

    'plans' => [
        'ranked' => [
            'name' => 'Ranked',
            'amount' => 4.99,
            'price_id' => env('STRIPE_PRICE_RANKED'),
            'features' => ['ranking', 'multiplayer', 'group', 'messaging'],
            'perks' => ['National ranking', 'Multiplayer battles', 'Group games (3 to 21 players)', 'Messaging'],
        ],
        'no_ads' => [
            'name' => 'No Ads',
            'amount' => 6.99,
            'price_id' => env('STRIPE_PRICE_NO_ADS'),
            'features' => ['no_ads'],
            'perks' => ['No ads anywhere on Qwarterz.com'],
        ],
        'advertiser' => [
            'name' => 'Advertiser',
            'amount' => 11.99,
            'price_id' => env('STRIPE_PRICE_ADVERTISER'),
            'features' => ['upload_ads'],
            'perks' => ['Upload your own ads', 'Shown to Qwarterz players after approval'],
        ],
    ],

    /*
    | Features that are free for everyone on the Breeze edition.
    */
    'breeze_free_features' => ['multiplayer', 'group', 'messaging'],

];
