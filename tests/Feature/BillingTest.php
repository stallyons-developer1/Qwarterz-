<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillingTest extends TestCase
{
    use RefreshDatabase;

    public function test_plans_page_lists_the_three_plans(): void
    {
        $this->get('/plans')
            ->assertOk()
            ->assertSee('Ranked')->assertSee('$4.99')
            ->assertSee('No Ads')->assertSee('$6.99')
            ->assertSee('Advertiser')->assertSee('$11.99')
            ->assertSee('Log in to subscribe');
    }

    public function test_breeze_has_no_plans_or_billing(): void
    {
        config(['qwarterz.edition' => 'breeze']);

        $this->get('/plans')->assertNotFound();
        $this->actingAs(User::factory()->create())->get('/billing')->assertNotFound();
    }

    public function test_checkout_needs_a_verified_email(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->post('/billing/checkout/ranked')->assertRedirect('/email/verify');
    }

    public function test_checkout_explains_when_stripe_is_not_set_up(): void
    {
        config(['cashier.secret' => null]);
        $user = User::factory()->create();

        $this->actingAs($user)->from('/plans')->post('/billing/checkout/ranked')
            ->assertRedirect('/plans')
            ->assertSessionHas('error', 'Payments are not set up yet. Please try again later.');
    }

    public function test_unknown_plan_is_not_found(): void
    {
        $this->actingAs(User::factory()->create())->post('/billing/checkout/gold')->assertNotFound();
    }

    public function test_a_granted_plan_unlocks_its_features_only(): void
    {
        $user = User::factory()->create();
        $this->assertFalse($user->canUse('multiplayer'));

        $this->artisan('plans:grant', ['email' => $user->email, 'plan' => 'ranked', '--days' => 7])->assertSuccessful();
        $user->refresh();

        foreach (['ranking', 'multiplayer', 'group', 'messaging'] as $feature) {
            $this->assertTrue($user->canUse($feature), $feature);
        }
        $this->assertFalse($user->canUse('no_ads'));
        $this->assertFalse($user->canUse('upload_ads'));

        $this->actingAs($user)->get('/billing')->assertOk()->assertSee('Free until');
        $this->actingAs($user)->get('/plans')->assertSee('Active · manage');
    }

    public function test_a_granted_plan_expires(): void
    {
        $user = User::factory()->create();
        $this->artisan('plans:grant', ['email' => $user->email, 'plan' => 'no_ads', '--days' => 1]);

        $this->assertTrue($user->refresh()->canUse('no_ads'));
        $this->travel(2)->days();
        $this->assertFalse($user->refresh()->canUse('no_ads'));
    }

    public function test_breeze_features_are_free_but_ranking_is_not_there(): void
    {
        config(['qwarterz.edition' => 'breeze']);
        $user = User::factory()->create();

        $this->assertTrue($user->canUse('multiplayer'));
        $this->assertTrue($user->canUse('group'));
        $this->assertTrue($user->canUse('messaging'));
        $this->assertFalse($user->canUse('ranking'));
        $this->assertFalse($user->canUse('no_ads'));
    }

    public function test_stripe_webhooks_skip_csrf(): void
    {
        config(['cashier.webhook.secret' => null]);

        $this->postJson('/stripe/webhook', ['type' => 'something.unhandled', 'data' => ['object' => []]])->assertOk();
    }
}
