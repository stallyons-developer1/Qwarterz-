<?php

/*
|--------------------------------------------------------------------------
| Profanity filter word list
|--------------------------------------------------------------------------
|
| Words (and their simple variants like "f*ck", "sh1t") are masked in chat and messages.
| Matching ignores case and catches common letter swaps (@=a, 0=o, 1=i, 3=e, $=s ...).
| These are the defaults: the admin can edit the list in Admin → Content.
|
*/

return [
    'words' => [
        'fuck', 'fucker', 'fucking', 'motherfucker', 'shit', 'shitty', 'bullshit', 'bitch', 'bitches',
        'bastard', 'asshole', 'ass', 'dick', 'dickhead', 'cock', 'pussy', 'cunt', 'twat', 'wanker',
        'prick', 'slut', 'whore', 'damn', 'goddamn', 'crap', 'piss', 'pissed', 'douche', 'douchebag',
        'retard', 'retarded', 'jackass', 'dumbass', 'bollocks', 'bugger', 'tits', 'boobs', 'porn',
        'nigger', 'nigga', 'faggot', 'fag', 'spic', 'chink', 'kike', 'dyke', 'tranny', 'rape',
        'wtf', 'stfu', 'milf', 'jerkoff', 'cum', 'blowjob', 'handjob', 'horny', 'sex',
    ],
];
