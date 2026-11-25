<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Plans, Stripe Checkout and the Stripe Billing Portal (Laravel Cashier). Qwarterz.com only.
 */
class BillingController extends Controller
{
    public function plans(Request $request): View
    {
        return view('billing.plans', [
            'plans' => config('qwarterz.plans'),
            'user' => $request->user(),
        ]);
    }

    /**
     * Sends the player to Stripe Checkout for one monthly plan.
     */
    public function checkout(Request $request, string $plan): Response
    {
        $config = config("qwarterz.plans.$plan") ?? abort(404);
        $user = $request->user();

        if ($user->subscribed($plan)) {
            return redirect()->route('billing')->with('status', "You already have the {$config['name']} plan.");
        }

        if (! config('cashier.secret') || ! $config['price_id']) {
            return back()->with('error', 'Payments are not set up yet. Please try again later.');
        }

        try {
            return $user->newSubscription($plan, $config['price_id'])->checkout([
                'success_url' => route('billing', ['checkout' => 'success']),
                'cancel_url' => route('plans'),
            ]);
        } catch (Throwable $e) {
            Log::error('Stripe checkout failed', ['plan' => $plan, 'user' => $user->id, 'error' => $e->getMessage()]);

            return back()->with('error', 'We could not open the payment page. Please try again.');
        }
    }

    public function show(Request $request): View
    {
        $user = $request->user();

        return view('billing.show', [
            'user' => $user,
            'plans' => config('qwarterz.plans'),
            'subscriptions' => $user->subscriptions()->latest()->get()->keyBy('type'),
            'checkout' => $request->query('checkout'),
        ]);
    }

    /**
     * Stripe Billing Portal: change card, cancel, see invoices.
     */
    public function portal(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! $user->hasStripeId() || ! config('cashier.secret')) {
            return redirect()->route('billing')->with('error', 'There is no billing account to manage yet.');
        }

        try {
            return $user->redirectToBillingPortal(route('billing'));
        } catch (Throwable $e) {
            Log::error('Stripe billing portal failed', ['user' => $user->id, 'error' => $e->getMessage()]);

            return redirect()->route('billing')->with('error', 'We could not open the billing page. Please try again.');
        }
    }
}
