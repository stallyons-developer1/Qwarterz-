<?php

namespace App\Http\Controllers;

use App\Models\Ad;
use App\Support\AdImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Throwable;

/**
 * Advertisers manage their banners (Advertiser plan); everyone else just sees and clicks them.
 */
class AdController extends Controller
{
    /** Ads an advertiser may have at once (rejected ones don't count). */
    public const MAX_ADS = 10;

    public function index(Request $request): View
    {
        return view('ads.index', ['ads' => $request->user()->ads()->latest()->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:80'],
            'link_url' => ['required', 'string', 'max:500', 'url:http,https'],
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:4096', 'dimensions:min_width=300,min_height=60'],
        ], [], ['link_url' => 'link', 'image' => 'banner image']);

        $user = $request->user();
        if ($user->ads()->where('status', '!=', Ad::REJECTED)->count() >= self::MAX_ADS) {
            return back()->withInput()->with('error', 'You can have up to '.self::MAX_ADS.' ads. Delete one to add another.');
        }

        try {
            $path = AdImage::store($data['image']);
        } catch (Throwable) {
            return back()->withInput()->withErrors(['image' => 'We could not read that image. Try a JPG or PNG.']);
        }

        $user->ads()->create(['title' => $data['title'], 'link_url' => $data['link_url'], 'image_path' => $path]);

        return redirect()->route('ads.index')->with('status', 'Thanks! Your ad goes live as soon as our team approves it (usually within a day).');
    }

    public function pause(Request $request, Ad $ad): RedirectResponse
    {
        $this->own($request, $ad);
        if ($ad->status === Ad::APPROVED) {
            $ad->forceFill(['status' => Ad::PAUSED])->save();
        }

        return back()->with('status', 'Ad paused.');
    }

    public function resume(Request $request, Ad $ad): RedirectResponse
    {
        $this->own($request, $ad);
        // only ads an admin already approved can go live again without a new review
        if ($ad->status === Ad::PAUSED && $ad->reviewed_at) {
            $ad->forceFill(['status' => Ad::APPROVED])->save();
        }

        return back()->with('status', 'Ad is live again.');
    }

    public function destroy(Request $request, Ad $ad): RedirectResponse
    {
        $this->own($request, $ad);
        Storage::disk('public')->delete($ad->image_path);
        $ad->delete();

        return back()->with('status', 'Ad deleted.');
    }

    /** Counts the click and goes to the advertiser's site. */
    public function click(Ad $ad): RedirectResponse
    {
        if ($ad->status !== Ad::APPROVED) {
            return redirect()->route('home');
        }
        $ad->increment('clicks');

        return redirect()->away($ad->link_url);
    }

    /** One ad for a result screen (loaded when the dialog opens, so the impression is real). */
    public function slot(Request $request): JsonResponse|Response
    {
        $ad = Ad::serve($request->user());

        return $ad ? response()->json($ad->toSlot()) : response()->noContent();
    }

    private function own(Request $request, Ad $ad): void
    {
        abort_unless($ad->user_id === $request->user()->id, 404);
    }
}
