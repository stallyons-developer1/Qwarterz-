<?php

namespace Tests\Feature;

use App\Contests\ContestPayments;
use App\Contests\ContestService;
use App\Game\Game;
use App\Models\Contest;
use App\Models\ContestEntry;
use App\Models\ContestGame;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Laravel\Cashier\Events\WebhookReceived;
use Tests\Support\FakeContestPayments;
use Tests\TestCase;

class ContestTest extends TestCase
{
    use RefreshDatabase;

    private FakeContestPayments $payments;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-01 12:00:00'));

        $this->payments = new FakeContestPayments;
        $this->app->instance(ContestPayments::class, $this->payments);

        // Every board starts solved except Quarters 0 and 1 are swapped: one swap wins.
        Game::$scrambleUsing = function (int $n): array {
            $cells = Game::targetCells($n);
            $a = Game::quarterIndices($n, 0);
            $b = Game::quarterIndices($n, 1);
            foreach ($a as $k => $i) {
                [$cells[$i], $cells[$b[$k]]] = [$cells[$b[$k]], $cells[$i]];
            }

            return $cells;
        };
    }

    protected function tearDown(): void
    {
        Game::$scrambleUsing = null;
        parent::tearDown();
    }

    private function contest(array $overrides = []): Contest
    {
        return app(ContestService::class)->create([
            'title' => 'Friday Dash',
            'level' => 'beginner',
            'entry_fee' => 2500,
            'prizes' => [10000, 5000, 5000],
            'min_players' => 3,
            'starts_at' => now()->addHour(),
            'ends_at' => now()->addHours(4),
            ...$overrides,
        ]);
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        return $admin;
    }

    /** Enter through the payment page; pays and comes back unless $pay is false. */
    private function enter(Contest $contest, ?User $user = null, bool $pay = true): ContestEntry
    {
        $user ??= User::factory()->create();
        $this->actingAs($user)->post(route('contests.enter', $contest))->assertRedirect();
        $entry = $contest->entries()->where('user_id', $user->id)->sole();

        if ($pay) {
            $this->payments->pay($entry->checkout_session_id);
            $this->actingAs($user)->get(route('contests.paid', $contest).'?session_id='.$entry->checkout_session_id)->assertRedirect();
        }

        return $entry->refresh();
    }

    /** Start game N, wait 10 s, then send a winning swap at $ms (or give up with no moves when $ms is null). */
    private function play(User $user, Contest $contest, int $number, ?int $ms): TestResponse
    {
        $this->actingAs($user)->postJson(route('contests.games.start', [$contest, $number]))->assertOk();
        $this->travel(10)->seconds();

        return $this->actingAs($user)->postJson(route('contests.games.result', [$contest, $number]), [
            'moves' => $ms === null ? [] : [['t' => 'swap', 'a' => 0, 'b' => 1, 'ms' => $ms]],
            'gaveUp' => $ms === null,
        ]);
    }

    public function test_an_admin_creates_a_contest_in_their_own_time_zone(): void
    {
        $form = [
            'title' => 'New Year Dash', 'level' => 'intermediate', 'entry_fee' => '25', 'prizes' => ['100', '50', '50'],
            'min_players' => '10', 'starts_at' => '2026-12-31T18:00', 'ends_at' => '2026-12-31T21:30', 'timezone' => 'America/New_York',
        ];

        $this->actingAs(User::factory()->create())->post('/admin/contests', $form)->assertNotFound();
        $this->actingAs($this->admin())->post('/admin/contests', $form)->assertRedirect();

        $contest = Contest::sole();
        $this->assertSame('2026-12-31 23:00:00', $contest->starts_at->utc()->toDateTimeString());
        $this->assertSame('2027-01-01 02:30:00', $contest->ends_at->utc()->toDateTimeString());
        $this->assertSame([2500, [10000, 5000, 5000], 10, 3], [$contest->entry_fee, $contest->prizes, $contest->min_players, $contest->games()]);
        $this->assertSame(Contest::OPEN, $contest->status);

        $this->actingAs($this->admin())->post('/admin/contests', [...$form, 'starts_at' => '2026-12-01T07:00'])
            ->assertSessionHasErrors('starts_at');
    }

    public function test_contest_pages_are_public_hide_the_boards_and_exist_only_on_qwarterz(): void
    {
        $contest = $this->contest();

        $this->get('/contests')->assertOk()->assertSee('Friday Dash')->assertSee('0 of 3 players');
        $page = $this->get("/contests/{$contest->id}")->assertOk()->assertSee('$25')->assertSee('$100')->assertSee('Log in to enter')->getContent();
        foreach ($contest->seeds as $seed) {
            $this->assertStringNotContainsString((string) $seed, $page);
        }
        $this->get('/contests/rules')->assertOk()->assertSee('every entry fee is refunded in full');
        $this->get('/')->assertSee(route('contests.index'));

        $this->useEdition('breeze');
        $this->get('/contests')->assertNotFound();
        $this->get("/contests/{$contest->id}")->assertNotFound();
    }

    public function test_entering_pays_on_stripe_and_is_confirmed_on_return(): void
    {
        $contest = $this->contest();
        $player = User::factory()->create();

        $this->actingAs(User::factory()->unverified()->create())->post(route('contests.enter', $contest))
            ->assertRedirect(route('verification.notice'));

        $this->actingAs($player)->post(route('contests.enter', $contest))->assertRedirect('https://checkout.stripe.test/cs_test_1');
        $entry = $contest->entries()->sole();
        $this->assertSame([ContestEntry::PENDING, 'cs_test_1', 2500], [$entry->status, $entry->checkout_session_id, $entry->amount]);

        // back without paying
        $this->actingAs($player)->get(route('contests.paid', $contest).'?session_id=cs_test_1')
            ->assertRedirect(route('contests.show', $contest))->assertSessionHas('status', fn ($s) => str_contains($s, 'waiting for Stripe'));
        $this->assertSame(ContestEntry::PENDING, $entry->refresh()->status);

        $this->payments->pay('cs_test_1');
        $this->actingAs($player)->get(route('contests.paid', $contest).'?session_id=cs_test_1')
            ->assertSessionHas('status', fn ($s) => str_contains($s, 'You are in!'));
        $this->assertSame([ContestEntry::PAID, 'pi_test_'.$entry->id], [$entry->refresh()->status, $entry->payment_intent]);

        $this->actingAs($player)->post(route('contests.enter', $contest))->assertSessionHas('error', 'You are already entered in this contest.');
        $this->actingAs($player)->get(route('contests.show', $contest))->assertSee('You are in!');
    }

    public function test_the_stripe_webhook_also_confirms_a_payment(): void
    {
        $contest = $this->contest();
        $entry = $this->enter($contest, pay: false);

        event(new WebhookReceived(['type' => 'checkout.session.completed', 'data' => ['object' => [
            'id' => $entry->checkout_session_id, 'payment_status' => 'paid', 'payment_intent' => 'pi_from_webhook',
            'metadata' => ['contest_entry_id' => (string) $entry->id],
        ]]]));

        $this->assertSame([ContestEntry::PAID, 'pi_from_webhook'], [$entry->refresh()->status, $entry->payment_intent]);
    }

    public function test_too_few_players_cancels_the_contest_and_refunds_everyone(): void
    {
        $contest = $this->contest(['min_players' => 10]);
        $paid = collect(range(1, 9))->map(fn () => $this->enter($contest));
        $unpaid = $this->enter($contest, pay: false);
        $this->payments->failingRefunds = [$paid[0]->payment_intent];

        $this->travel(61)->minutes();
        $this->artisan('contests:tidy')->assertFailed(); // one refund failed

        $this->assertSame(Contest::CANCELLED, $contest->refresh()->status);
        $this->assertStringContainsString('Only 9 of the 10 players', $contest->cancel_reason);
        $this->assertCount(8, $this->payments->refunds);
        $this->assertSame(ContestEntry::EXPIRED, $unpaid->refresh()->status);
        $this->assertSame(ContestEntry::PAID, $paid[0]->refresh()->status);
        $this->assertNotNull($paid[0]->refund_error);

        // the next run retries the failed refund
        $this->payments->failingRefunds = [];
        $this->artisan('contests:tidy')->assertSuccessful();
        $this->assertSame(0, $contest->paidEntries()->count());
        $this->assertSame(9, $contest->entries()->where('status', ContestEntry::REFUNDED)->count());

        $this->actingAs($paid[1]->user)->get(route('contests.show', $contest))->assertSee('was refunded');
    }

    public function test_a_payment_that_arrives_after_registration_closed_is_refunded(): void
    {
        $contest = $this->contest(['min_players' => 2]);
        $this->enter($contest);
        $this->enter($contest);
        $late = $this->enter($contest, pay: false);

        $this->travel(61)->minutes();
        $this->artisan('contests:tidy')->assertSuccessful();
        $this->assertSame(Contest::RUNNING, $contest->refresh()->status);
        $this->assertSame(ContestEntry::EXPIRED, $late->refresh()->status);

        $this->payments->pay($late->checkout_session_id);
        $this->actingAs($late->user)->get(route('contests.paid', $contest).'?session_id='.$late->checkout_session_id)
            ->assertSessionHas('error', fn ($e) => str_contains($e, 'refunded in full'));
        $this->assertSame(ContestEntry::REFUNDED, $late->refresh()->status);
        $this->assertContains($late->payment_intent, $this->payments->refunds);
        $this->actingAs($late->user)->postJson(route('contests.games.start', [$contest, 1]))->assertForbidden();
    }

    public function test_a_full_contest_from_entry_to_prizes(): void
    {
        $contest = $this->contest();
        [$amy, $ben, $cat, $dan] = collect(['Amy', 'Ben', 'Cat', 'Dan'])->map(fn ($name) => User::factory()->create(['name' => $name]))->all();
        foreach ([$amy, $ben, $cat, $dan] as $player) {
            $this->enter($contest, $player);
        }

        // not started yet
        $this->actingAs($amy)->postJson(route('contests.games.start', [$contest, 1]))->assertStatus(422);
        $this->travel(61)->minutes();
        $this->artisan('contests:tidy')->assertSuccessful();
        $this->assertSame(Contest::RUNNING, $contest->refresh()->status);

        // the board page does not reveal the board until Start
        $page = $this->actingAs($amy)->get(route('contests.play', [$contest, 1]))->assertOk()->getContent();
        $this->assertStringNotContainsString((string) $contest->seedFor(1), $page);

        $start = $this->actingAs($amy)->postJson(route('contests.games.start', [$contest, 1]))->assertOk();
        $this->assertSame($contest->seedFor(1), $start->json('seed'));
        $this->actingAs($amy)->postJson(route('contests.games.start', [$contest, 2]))
            ->assertStatus(422)->assertJson(['message' => 'Finish game 1 first.']);
        // reloading keeps the same board and clock
        $this->assertSame($start->json('startedAt'), $this->actingAs($amy)->postJson(route('contests.games.start', [$contest, 1]))->json('startedAt'));

        $this->travel(10)->seconds();
        $this->actingAs($amy)->postJson(route('contests.games.result', [$contest, 1]), [
            'moves' => [['t' => 'swap', 'a' => 0, 'b' => 1, 'ms' => 4000]], 'gaveUp' => false,
        ])->assertOk()->assertJson(['status' => 'won', 'timeMs' => 4000, 'points' => 1600, 'totals' => ['solved' => 1]]);
        $this->actingAs($amy)->postJson(route('contests.games.start', [$contest, 1]))->assertStatus(422); // once only
        $this->play($amy, $contest, 2, 5000)->assertOk();
        $this->play($amy, $contest, 3, 6000)->assertOk()->assertJson(['totals' => ['solved' => 3, 'timeMs' => 15000]]);

        foreach ([1, 2, 3] as $n) {
            $this->play($ben, $contest, $n, 3000)->assertOk(); // fastest: 9 s in all
        }
        $this->play($cat, $contest, 1, 4000)->assertOk();
        $this->play($cat, $contest, 2, 4000)->assertOk();
        $this->play($cat, $contest, 3, null)->assertOk()->assertJson(['status' => 'gave_up', 'solved' => false]);
        $this->actingAs($dan)->postJson(route('contests.games.start', [$contest, 1]))->assertOk(); // never finishes

        $this->actingAs($amy)->get(route('contests.show', $contest))->assertOk()->assertSee('Standings so far')->assertSeeInOrder(['Ben', 'Amy (you)', 'Cat', 'Dan']);

        // window closes; results sent after the grace period don't count
        $this->travel(4)->hours();
        $this->actingAs($dan)->postJson(route('contests.games.result', [$contest, 1]), ['moves' => [], 'gaveUp' => true])
            ->assertStatus(422)->assertJson(['message' => 'The contest is over.']);
        $this->artisan('contests:tidy')->assertSuccessful();

        $contest->refresh();
        $this->assertSame(Contest::FINISHED, $contest->status);
        $results = $contest->paidEntries()->orderBy('place')->get();
        $this->assertSame([$ben->id, $amy->id, $cat->id, $dan->id], $results->pluck('user_id')->all());
        $this->assertSame([10000, 5000, 5000, null], $results->pluck('prize')->all());
        $this->assertSame(['pending', 'pending', 'pending', null], $results->pluck('payout_status')->all());
        $this->assertSame(ContestGame::EXPIRED, $results[3]->games()->sole()->status);

        $this->get(route('contests.show', $contest))->assertSee('Results')->assertSee('$100');
        $this->get(route('contests.index'))->assertSee('Past contests')->assertSee('Ben');
        $this->actingAs($ben)->get(route('contests.show', $contest))->assertSee('You finished #1 and won $100!');

        // the admin pays the prize and marks it paid
        $admin = $this->admin();
        $this->actingAs($admin)->get('/admin')->assertSee('Contest prizes to pay');
        $this->actingAs($admin)->get(route('admin.contests.show', $contest))->assertOk()->assertSee('Mark paid')->assertSee($ben->email);
        $this->actingAs($admin)->post(route('admin.contests.payout', $results[0]), ['note' => 'PayPal 12345'])->assertSessionHas('status');
        $this->assertSame(['paid', 'PayPal 12345'], [$results[0]->refresh()->payout_status, $results[0]->payout_note]);
        $this->actingAs($admin)->post(route('admin.contests.payout', $results[3]))->assertSessionHas('error');
    }

    public function test_results_that_fail_the_server_check_do_not_count(): void
    {
        $contest = $this->contest(['min_players' => 1]);
        $player = $this->enter($contest)->user;
        $this->travel(61)->minutes();
        $this->artisan('contests:tidy');

        // claims more time than really passed on the server clock
        $this->actingAs($player)->postJson(route('contests.games.start', [$contest, 1]))->assertOk();
        $this->travel(2)->seconds();
        $this->actingAs($player)->postJson(route('contests.games.result', [$contest, 1]), [
            'moves' => [['t' => 'swap', 'a' => 0, 'b' => 1, 'ms' => 60000]], 'gaveUp' => false,
        ])->assertOk()->assertJson(['status' => 'rejected', 'solved' => false]);

        // a board that is not solved can't be sent as a win
        $this->play($player, $contest, 2, null);
        $this->actingAs($player)->postJson(route('contests.games.start', [$contest, 3]))->assertOk();
        $this->travel(10)->seconds();
        $this->actingAs($player)->postJson(route('contests.games.result', [$contest, 3]), [
            'moves' => [['t' => 'swap', 'a' => 2, 'b' => 3, 'ms' => 4000]], 'gaveUp' => false,
        ])->assertOk()->assertJson(['status' => 'rejected', 'rejection' => 'The board is not solved']);

        $this->assertSame(0, $contest->paidEntries()->sole()->solved);
    }

    public function test_an_admin_can_cancel_a_running_contest_and_refund_everyone(): void
    {
        $contest = $this->contest(['min_players' => 2]);
        $this->enter($contest);
        $this->enter($contest);
        $this->travel(61)->minutes();
        $this->artisan('contests:tidy');

        $this->actingAs($this->admin())->post(route('admin.contests.cancel', $contest), ['reason' => 'Server trouble'])
            ->assertSessionHas('status', 'Contest cancelled and every entry fee refunded.');

        $this->assertSame([Contest::CANCELLED, 'Server trouble'], [$contest->refresh()->status, $contest->cancel_reason]);
        $this->assertCount(2, $this->payments->refunds);
        $this->actingAs($this->admin())->post(route('admin.contests.cancel', $contest))->assertSessionHas('error');
    }
}
