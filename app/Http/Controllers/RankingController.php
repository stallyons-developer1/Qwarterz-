<?php

namespace App\Http\Controllers;

use App\Rankings\Leaderboard;
use App\Support\Countries;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * National rankings (Qwarterz.com only). Anyone can look; only Ranked-plan players are listed.
 */
class RankingController extends Controller
{
    public function index(Request $request): View
    {
        $data = $request->validate([
            'board' => ['nullable', Rule::in(Leaderboard::boards())],
            'scope' => ['nullable', Rule::in(['country', 'world'])],
            'country' => ['nullable', Rule::in(Countries::codes())],
        ]);

        $user = $request->user();
        $board = $data['board'] ?? Leaderboard::RATING;
        $scope = $data['scope'] ?? 'country';
        // national view: the chosen country, else the player's own, else the US first (Q10 default)
        $country = $scope === 'world' ? null : ($data['country'] ?? $user?->country ?? 'US');

        $rows = Leaderboard::top($board, $country);
        $myRank = $user ? Leaderboard::rankOf($user, $board, $country) : null;

        return view('rankings', [
            'board' => $board,
            'boards' => Leaderboard::boards(),
            'scope' => $scope,
            'country' => $country,
            'countries' => Countries::all(),
            'rows' => $rows,
            'total' => Leaderboard::count($board, $country),
            'myRank' => $myRank,
            'isRanked' => $user?->canUse('ranking') ?? false,
        ]);
    }
}
