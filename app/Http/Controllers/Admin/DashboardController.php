<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Ad;
use App\Models\Battle;
use App\Models\Contest;
use App\Models\ContestEntry;
use App\Models\Message;
use App\Models\Report;
use App\Models\SoloGame;
use App\Models\User;
use Illuminate\View\View;
use Laravel\Cashier\Subscription;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $today = now()->startOfDay();

        $plans = collect(config('qwarterz.plans'))->map(function (array $plan, string $key) {
            $active = Subscription::query()->where('type', $key)->active();
            $total = (clone $active)->count();
            $free = (clone $active)->where('stripe_id', 'like', 'comp\_%')->count();

            return ['name' => $plan['name'], 'amount' => $plan['amount'], 'total' => $total, 'free' => $free, 'paid' => $total - $free];
        });

        return view('admin.dashboard', [
            'players' => [
                'Players' => User::count(),
                'Verified email' => User::whereNotNull('email_verified_at')->count(),
                'New this week' => User::where('created_at', '>=', now()->subDays(7))->count(),
                'Banned' => User::whereNotNull('banned_at')->count(),
            ],
            'activity' => [
                'Solo games today' => SoloGame::where('created_at', '>=', $today)->count(),
                'Battles today' => Battle::where('created_at', '>=', $today)->count(),
                'Messages today' => Message::where('created_at', '>=', $today)->count(),
            ],
            'operations' => [
                ['label' => 'Open chat reports', 'url' => route('admin.reports.index'),
                    'value' => Report::where('status', Report::OPEN)->count()],
                ['label' => 'Ads waiting for review', 'url' => route('admin.ads.index'),
                    'value' => Ad::where('status', Ad::PENDING)->count()],
                ['label' => 'Contests open or playing', 'url' => route('admin.contests.index'),
                    'value' => Contest::whereIn('status', [Contest::OPEN, Contest::RUNNING])->count()],
                ['label' => 'Contest prizes to pay', 'url' => route('admin.contests.index'),
                    'value' => ContestEntry::where('payout_status', ContestEntry::PAYOUT_PENDING)->count()],
            ],
            'plans' => $plans,
            'monthly' => $plans->sum(fn (array $p) => $p['paid'] * $p['amount']),
            'recent' => User::latest()->limit(6)->get(),
        ]);
    }
}
