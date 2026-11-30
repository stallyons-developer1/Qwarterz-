<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Ad;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Ad review: approve or reject new banners, pause live ones.
 */
class AdController extends Controller
{
    public const FILTERS = [Ad::PENDING => 'Waiting for review', Ad::APPROVED => 'Live', Ad::PAUSED => 'Paused', Ad::REJECTED => 'Rejected', 'all' => 'All'];

    public function index(Request $request): View
    {
        $filter = array_key_exists($request->query('status'), self::FILTERS) ? $request->query('status') : Ad::PENDING;

        return view('admin.ads.index', [
            'ads' => Ad::with('user')
                ->when($filter !== 'all', fn ($q) => $q->where('status', $filter))
                ->latest()
                ->paginate(20)
                ->withQueryString(),
            'filter' => $filter,
            'filters' => self::FILTERS,
            'counts' => Ad::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    public function approve(Ad $ad): RedirectResponse
    {
        $ad->forceFill(['status' => Ad::APPROVED, 'rejection_reason' => null, 'reviewed_at' => now()])->save();

        return back()->with('status', "“{$ad->title}” is live.");
    }

    public function reject(Request $request, Ad $ad): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $ad->forceFill(['status' => Ad::REJECTED, 'rejection_reason' => $data['reason'], 'reviewed_at' => now()])->save();

        return back()->with('status', "“{$ad->title}” was rejected. The advertiser sees your reason.");
    }

    public function pause(Ad $ad): RedirectResponse
    {
        if ($ad->status === Ad::APPROVED) {
            $ad->forceFill(['status' => Ad::PAUSED])->save();
        }

        return back()->with('status', "“{$ad->title}” is paused.");
    }
}
