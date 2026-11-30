<?php

namespace App\Http\Controllers;

use App\Rankings\Leaderboard;
use App\Support\Countries;
use App\Support\Edition;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Profile page. The forms post to Fortify's profile-information and password routes.
     */
    public function __invoke(Request $request): View
    {
        $user = $request->user();

        // National ranking card (Qwarterz.com only)
        $ranking = null;
        if (Edition::current()->hasPaidFeatures()) {
            $ranking = ['ranked' => $user->canUse('ranking')];
            if ($ranking['ranked']) {
                $ranking += [
                    'national' => $user->country ? Leaderboard::rankOf($user, Leaderboard::RATING, $user->country) : null,
                    'world' => Leaderboard::rankOf($user, Leaderboard::RATING, null),
                ];
            }
        }

        return view('profile', [
            'user' => $user,
            'countries' => Countries::all(),
            'ranking' => $ranking,
        ]);
    }
}
