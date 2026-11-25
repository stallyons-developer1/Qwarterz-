<x-layout title="Billing">
    <section class="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-5 px-4 py-6">
        <div>
            <p class="qz-stat-label">Account</p>
            <h1 class="mt-1 text-3xl font-extrabold">Plans &amp; billing</h1>
        </div>

        @if ($checkout === 'success')
            <p class="qz-status">Thank you! Your plan turns on as soon as Stripe confirms the payment (usually a few seconds).</p>
        @endif
        <x-flash />

        <div class="qz-panel divide-y divide-white/10">
            @foreach ($plans as $key => $plan)
                @php
                    $sub = $subscriptions->get($key);
                    $valid = $sub?->valid();
                    $comp = $sub && str_starts_with($sub->stripe_id, 'comp_');
                @endphp
                <div class="flex flex-wrap items-center justify-between gap-3 p-5">
                    <div>
                        <p class="text-lg font-extrabold">{{ $plan['name'] }} <span class="text-sm font-semibold text-slate-400">${{ number_format($plan['amount'], 2) }}/mo</span></p>
                        <p class="text-sm text-slate-300">
                            @if ($valid && $comp)
                                Free until {{ $sub->ends_at->toFormattedDateString() }}
                            @elseif ($valid && $sub->onGracePeriod())
                                Cancelled · active until {{ $sub->ends_at->toFormattedDateString() }}
                            @elseif ($valid)
                                Active · renews monthly
                            @elseif ($sub && $sub->stripe_status === 'incomplete')
                                Waiting for payment
                            @else
                                Not subscribed
                            @endif
                        </p>
                    </div>
                    @if ($valid)
                        <span class="qz-badge">Active</span>
                    @else
                        <a href="{{ route('plans') }}" class="qz-btn-ghost text-sm">See plan</a>
                    @endif
                </div>
            @endforeach
        </div>

        @if ($user->hasStripeId())
            <div class="flex flex-wrap items-center gap-3">
                <a href="{{ route('billing.portal') }}" class="qz-btn">Manage billing</a>
                <span class="text-sm text-slate-400">Change your card, cancel a plan or download invoices on Stripe.</span>
            </div>
        @endif
    </section>
</x-layout>
