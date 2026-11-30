<?php

namespace App\Http\Controllers\Admin;

use App\Game\Level;
use App\Http\Controllers\Controller;
use App\Models\Battle;
use App\Models\BattlePlayer;
use App\Models\SoloGame;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class UserController extends Controller
{
    public const FILTERS = ['all' => 'Everyone', 'subscribers' => 'With a plan', 'banned' => 'Banned', 'admins' => 'Admins'];

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $filter = array_key_exists($request->query('filter'), self::FILTERS) ? $request->query('filter') : 'all';

        $users = User::query()
            ->with(['subscriptions' => fn ($q) => $q->active()])
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")))
            ->when($filter === 'subscribers', fn ($q) => $q->whereHas('subscriptions', fn ($q) => $q->active()))
            ->when($filter === 'banned', fn ($q) => $q->whereNotNull('banned_at'))
            ->when($filter === 'admins', fn ($q) => $q->where('is_admin', true))
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('admin.users.index', ['users' => $users, 'search' => $search, 'filter' => $filter, 'filters' => self::FILTERS]);
    }

    public function show(User $user): View
    {
        $user->load(['subscriptions' => fn ($q) => $q->latest()]);

        $lastSeen = DB::table('sessions')->where('user_id', $user->id)->max('last_activity');

        return view('admin.users.show', [
            'user' => $user,
            'plans' => config('qwarterz.plans'),
            'subscriptions' => $user->subscriptions->unique('type')->keyBy('type'),
            'lastSeen' => $lastSeen ? now()->setTimestamp((int) $lastSeen) : null,
            'stats' => [
                'Solo games' => $user->soloGames()->count(),
                'Solo wins' => $user->soloGames()->where('status', SoloGame::WON)->count(),
                'Battles played' => $user->battlePlayers()
                    ->whereIn('status', [BattlePlayer::JOINED, BattlePlayer::DONE])
                    ->whereHas('battle', fn ($q) => $q->where('status', Battle::FINISHED))
                    ->count(),
                'Rating' => $user->rating,
                'Ranked W · L · D' => "{$user->ranked_wins} · {$user->ranked_losses} · {$user->ranked_draws}",
            ],
            'bestTimes' => collect(Level::cases())->mapWithKeys(fn (Level $level) => [$level->label() => $user->bestTime($level)]),
        ]);
    }

    public function ban(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        if ($user->is($request->user()) || $user->is_admin) {
            return back()->with('error', 'Admins can\'t be banned. Remove admin rights first (php artisan admin:make email --remove).');
        }

        $user->ban($data['reason'] ?? null);
        DB::table('sessions')->where('user_id', $user->id)->delete(); // logged out everywhere right away

        return back()->with('status', "{$user->name} is banned and can no longer log in.");
    }

    public function unban(User $user): RedirectResponse
    {
        $user->unban();

        return back()->with('status', "{$user->name} can log in again.");
    }
}
