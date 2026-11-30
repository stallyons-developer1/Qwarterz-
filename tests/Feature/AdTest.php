<?php

namespace Tests\Feature;

use App\Models\Ad;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    private function withPlan(string $plan, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $this->artisan('plans:grant', ['email' => $user->email, 'plan' => $plan]);

        return $user->refresh();
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        return $admin;
    }

    /** An advertiser uploads an ad; returns it (pending). */
    private function upload(User $advertiser, string $title = 'Fresh Coffee'): Ad
    {
        $this->actingAs($advertiser)->post('/ads', [
            'title' => $title,
            'link_url' => 'https://coffee.example.com/deal',
            'image' => UploadedFile::fake()->image('banner.png', 2400, 600),
        ])->assertRedirect('/ads');

        return $advertiser->ads()->latest('id')->firstOrFail();
    }

    private function liveAd(): Ad
    {
        $ad = $this->upload($this->withPlan('advertiser'));
        $this->actingAs($this->admin())->post(route('admin.ads.approve', $ad))->assertRedirect();
        auth()->logout();

        return $ad->refresh();
    }

    public function test_only_advertiser_plan_players_manage_ads(): void
    {
        $this->actingAs(User::factory()->create())->get('/ads')->assertForbidden()->assertSee('part of the Advertiser plan');
        $this->actingAs($this->withPlan('advertiser'))->get('/ads')->assertOk()->assertSee('New ad');

        $this->useEdition('breeze');
        $this->actingAs($this->withPlan('advertiser'))->get('/ads')->assertNotFound();
    }

    public function test_an_uploaded_ad_is_resized_and_waits_for_review(): void
    {
        $advertiser = $this->withPlan('advertiser');
        $ad = $this->upload($advertiser);

        $this->assertSame(Ad::PENDING, $ad->status);
        Storage::disk('public')->assertExists($ad->image_path);
        [$width, $height] = getimagesizefromstring(Storage::disk('public')->get($ad->image_path));
        $this->assertSame([1200, 300], [$width, $height]); // scaled down, shape kept

        $this->actingAs($advertiser)->get('/ads')->assertSee('Fresh Coffee')->assertSee('Waiting for review');

        // not live yet
        auth()->logout();
        $this->get('/')->assertDontSee('Fresh Coffee');

        // links must be web addresses
        $this->actingAs($advertiser)->post('/ads', [
            'title' => 'Bad', 'link_url' => 'javascript:alert(1)', 'image' => UploadedFile::fake()->image('b.png', 800, 200),
        ])->assertSessionHasErrors('link_url');
    }

    public function test_an_approved_ad_shows_on_home_and_solo_and_counts_views_and_clicks(): void
    {
        $ad = $this->liveAd();

        $this->get('/')->assertOk()->assertSee('Fresh Coffee')->assertSee(route('ads.click', $ad));
        $this->get('/solo')->assertOk()->assertSee('Fresh Coffee');
        $this->assertSame(2, $ad->refresh()->impressions);

        $this->get(route('ads.click', $ad))->assertRedirect('https://coffee.example.com/deal');
        $this->assertSame(1, $ad->refresh()->clicks);

        // result screens fetch one ad when they open
        $config = $this->get('/play/beginner')->getContent();
        $this->assertStringContainsString('"adUrl":', $config);
        $this->getJson('/ads/slot')->assertOk()->assertJson(['title' => 'Fresh Coffee', 'url' => route('ads.click', $ad)]);
        $this->assertSame(3, $ad->refresh()->impressions);
    }

    public function test_no_ads_subscribers_and_breeze_never_see_ads(): void
    {
        $this->liveAd();

        $noAds = $this->withPlan('no_ads');
        $this->actingAs($noAds)->get('/')->assertOk()->assertDontSee('Fresh Coffee');
        $this->actingAs($noAds)->get('/solo')->assertDontSee('Fresh Coffee');
        $this->actingAs($noAds)->getJson('/ads/slot')->assertNoContent();
        $this->assertStringContainsString('"adUrl":null', $this->actingAs($noAds)->get('/play/beginner')->getContent());

        // a regular player does see it
        $this->actingAs(User::factory()->create())->get('/')->assertSee('Fresh Coffee');

        $this->useEdition('breeze');
        auth()->logout();
        $this->get('/')->assertOk()->assertDontSee('Fresh Coffee');
        $this->get('/solo')->assertDontSee('Fresh Coffee');
    }

    public function test_ads_stop_when_the_advertiser_plan_ends_or_the_advertiser_is_banned(): void
    {
        $ad = $this->liveAd();
        $this->get('/')->assertSee('Fresh Coffee');

        $ad->user->ban('spam');
        $this->get('/')->assertDontSee('Fresh Coffee');
        $ad->user->unban();
        $this->get('/')->assertSee('Fresh Coffee');

        $this->travel(31)->days(); // the granted plan ran out
        $this->get('/')->assertDontSee('Fresh Coffee');
        $this->get(route('ads.click', $ad))->assertRedirect('https://coffee.example.com/deal'); // old links still work while approved
    }

    public function test_admins_approve_reject_and_pause_ads(): void
    {
        $advertiser = $this->withPlan('advertiser');
        $ad = $this->upload($advertiser);
        $admin = $this->admin();

        $this->actingAs($admin)->get('/admin')->assertSee('Ads waiting for review');
        $this->actingAs($admin)->get('/admin/ads')->assertOk()->assertSee('Fresh Coffee')->assertSee('Approve');
        $this->actingAs(User::factory()->create())->get('/admin/ads')->assertNotFound();

        $this->actingAs($admin)->post(route('admin.ads.reject', $ad), ['reason' => 'The link does not work'])->assertRedirect();
        $this->assertSame([Ad::REJECTED, 'The link does not work'], [$ad->refresh()->status, $ad->rejection_reason]);
        $this->actingAs($advertiser)->get('/ads')->assertSee('Not approved')->assertSee('The link does not work');

        $this->actingAs($admin)->post(route('admin.ads.approve', $ad));
        $this->actingAs($admin)->post(route('admin.ads.pause', $ad));
        $this->assertSame(Ad::PAUSED, $ad->refresh()->status);
    }

    public function test_advertisers_pause_resume_and_delete_only_their_own_ads(): void
    {
        $ad = $this->liveAd();
        $owner = $ad->user;
        $other = $this->withPlan('advertiser');

        $this->actingAs($other)->post(route('ads.pause', $ad))->assertNotFound();
        $this->actingAs($other)->delete(route('ads.destroy', $ad))->assertNotFound();

        $this->actingAs($owner)->post(route('ads.pause', $ad))->assertRedirect();
        $this->assertSame(Ad::PAUSED, $ad->refresh()->status);
        auth()->logout();
        $this->get('/')->assertDontSee('Fresh Coffee');

        $this->actingAs($owner)->post(route('ads.resume', $ad));
        $this->assertSame(Ad::APPROVED, $ad->refresh()->status);

        $this->actingAs($owner)->delete(route('ads.destroy', $ad))->assertRedirect();
        $this->assertModelMissing($ad);
        Storage::disk('public')->assertMissing($ad->image_path);
    }
}
