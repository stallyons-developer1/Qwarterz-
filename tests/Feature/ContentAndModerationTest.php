<?php

namespace Tests\Feature;

use App\Http\Middleware\LogoutBanned;
use App\Models\Battle;
use App\Models\BattlePlayer;
use App\Models\Message;
use App\Models\Report;
use App\Models\User;
use App\Support\Backgrounds;
use App\Support\Content;
use App\Support\Profanity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ContentAndModerationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        return $admin;
    }

    /** window.QZ as the page hands it to the scripts. */
    private function pageConfig(string $html): array
    {
        preg_match('/\bcontent: (\{.*?\}),?\s*\};/s', $html, $m);

        return json_decode($m[1], true) ?? [];
    }

    // ------------------------------------------------------------------
    // Content
    // ------------------------------------------------------------------

    public function test_pages_get_the_default_lists_from_the_code(): void
    {
        $content = $this->pageConfig($this->get('/')->getContent());

        $this->assertSame(config('content.affirmations'), $content['affirmations']);
        $this->assertSame(config('content.failure_messages'), $content['failureMessages']);
        $this->assertNull($content['musicUrl']);
        $this->assertContains('Just breathe.', $content['affirmations']);
    }

    public function test_the_admin_edits_and_resets_the_text_lists(): void
    {
        $admin = $this->admin();
        $this->actingAs(User::factory()->create())->get('/admin/content')->assertNotFound();
        $this->actingAs($admin)->get('/admin/content')->assertOk()->assertSee('Just breathe.')->assertSee('Original');

        $this->actingAs($admin)->put('/admin/content/lists/affirmations', ['items' => "  You are doing great.  \n\nKeep going.\nKeep going.\n"])
            ->assertSessionHas('status', 'Affirmation phrases saved (2).');
        $this->assertSame(['You are doing great.', 'Keep going.'], Content::get('affirmations'));
        $this->assertSame(['You are doing great.', 'Keep going.'], $this->pageConfig($this->get('/')->getContent())['affirmations']);

        $this->actingAs($admin)->put('/admin/content/lists/failure_messages', ['items' => 'Breathe and try again']);
        $this->assertSame(['Breathe and try again'], $this->pageConfig($this->get('/solo')->getContent())['failureMessages']);

        $this->actingAs($admin)->put('/admin/content/lists/affirmations', ['items' => "\n  \n"])->assertSessionHasErrors('items');
        $this->actingAs($admin)->put('/admin/content/lists/nope', ['items' => 'x'])->assertNotFound();

        $this->actingAs($admin)->delete('/admin/content/lists/affirmations')->assertRedirect();
        $this->assertSame(config('content.affirmations'), Content::get('affirmations'));
    }

    public function test_the_profanity_word_list_is_editable(): void
    {
        $this->assertSame('what the f***', Profanity::clean('what the fuck'));
        $this->assertSame('you noob', Profanity::clean('you noob'));

        $this->actingAs($this->admin())->put('/admin/content/lists/profanity_words', ['items' => "NOOB\nfuck"]);

        $this->assertSame(['noob', 'fuck'], Content::get('profanity_words')); // stored lowercase
        $this->assertSame('you n***', Profanity::clean('you noob'));
        $this->assertSame('what the f***', Profanity::clean('what the fuck'));
        $this->assertSame('oh crap', Profanity::clean('oh crap')); // no longer on the list
    }

    public function test_backgrounds_can_be_uploaded_hidden_and_deleted(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/admin/content/backgrounds', [
            'name' => 'Andromeda', 'image' => UploadedFile::fake()->image('andromeda.jpg', 3200, 1800),
        ])->assertSessionHas('status');

        $key = collect(Backgrounds::all())->keys()->first(fn ($k) => str_starts_with($k, 'custom-'));
        $this->assertNotNull($key);
        Storage::disk('public')->assertExists("backgrounds/{$key}.jpg");
        [$width] = getimagesizefromstring(Storage::disk('public')->get("backgrounds/{$key}.jpg"));
        $this->assertSame(2560, $width);
        $this->assertSame([320, 200], array_slice(getimagesizefromstring(Storage::disk('public')->get("backgrounds/{$key}-thumb.jpg")), 0, 2));

        // offered to players (page script + settings picker), and their choice is accepted
        $page = $this->get('/')->getContent();
        $this->assertStringContainsString("backgrounds\/{$key}.jpg", $page);
        $this->assertStringContainsString('Andromeda', $page);
        $player = User::factory()->create();
        $settings = ['background' => $key, 'muted' => false, 'audio' => ['music' => ['on' => true, 'volume' => 0.5]]];
        $this->actingAs($player)->putJson('/settings', ['settings' => $settings])->assertOk();
        $this->assertSame($key, $player->refresh()->settings['background']);

        // hide a built-in one
        $this->actingAs($admin)->post('/admin/content/backgrounds/helix/toggle');
        $this->assertArrayNotHasKey('helix', Backgrounds::all());
        $this->assertStringNotContainsString('images\/backgrounds\/helix.jpg', $this->get('/')->getContent());
        $this->actingAs($admin)->post('/admin/content/backgrounds/helix/toggle');
        $this->assertArrayHasKey('helix', Backgrounds::all());

        // built-in images can't be deleted; uploaded ones can
        $this->actingAs($admin)->delete('/admin/content/backgrounds/helix')->assertNotFound();
        $this->actingAs($admin)->delete("/admin/content/backgrounds/{$key}")->assertSessionHas('status');
        $this->assertArrayNotHasKey($key, Backgrounds::all(withHidden: true));
        Storage::disk('public')->assertMissing("backgrounds/{$key}.jpg");

        // small images are refused
        $this->actingAs($admin)->post('/admin/content/backgrounds', ['name' => 'Tiny', 'image' => UploadedFile::fake()->image('t.jpg', 640, 360)])
            ->assertSessionHasErrors('image');
    }

    public function test_at_least_one_background_stays_on(): void
    {
        $admin = $this->admin();
        $keys = array_keys(config('qwarterz.backgrounds'));
        foreach (array_slice($keys, 1) as $key) {
            $this->actingAs($admin)->post("/admin/content/backgrounds/{$key}/toggle");
        }
        $this->assertSame([$keys[0]], Backgrounds::keys());

        $this->actingAs($admin)->post("/admin/content/backgrounds/{$keys[0]}/toggle")->assertSessionHas('error');
        $this->assertSame([$keys[0]], Backgrounds::keys());
    }

    public function test_an_uploaded_music_track_replaces_the_generated_music(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/admin/content/music', [
            'music' => UploadedFile::fake()->create('calm-waves.mp3', 900, 'audio/mpeg'),
        ])->assertSessionHas('status');

        $track = Content::get('music_track');
        $this->assertSame('calm-waves.mp3', $track['name']);
        Storage::disk('public')->assertExists($track['path']);
        $this->assertStringEndsWith($track['path'], $this->pageConfig($this->get('/')->getContent())['musicUrl']);
        $this->actingAs($admin)->get('/admin/content')->assertSee('calm-waves.mp3');

        $this->actingAs($admin)->post('/admin/content/music', ['music' => UploadedFile::fake()->create('notes.txt', 10, 'text/plain')])
            ->assertSessionHasErrors('music');

        $this->actingAs($admin)->delete('/admin/content/music')->assertSessionHas('status');
        $this->assertNull(Content::get('music_track'));
        Storage::disk('public')->assertMissing($track['path']);
        $this->assertNull($this->pageConfig($this->get('/')->getContent())['musicUrl']);
    }

    // ------------------------------------------------------------------
    // Reports
    // ------------------------------------------------------------------

    private function directMessage(User $from, User $to, string $body = 'you are terrible at this'): Message
    {
        return Message::create(['sender_id' => $from->id, 'recipient_id' => $to->id, 'body' => $body]);
    }

    public function test_players_report_messages_they_received_or_saw_in_their_game(): void
    {
        [$rude, $me, $stranger] = [User::factory()->create(), User::factory()->create(), User::factory()->create()];
        $dm = $this->directMessage($rude, $me);

        $this->postJson("/messages/{$dm->id}/report")->assertUnauthorized();
        $this->actingAs($stranger)->postJson("/messages/{$dm->id}/report")->assertNotFound(); // not theirs to see
        $this->actingAs($rude)->postJson("/messages/{$dm->id}/report")->assertNotFound();     // own message

        $this->actingAs($me)->postJson("/messages/{$dm->id}/report", ['reason' => 'rude'])->assertOk()->assertJson(['reported' => true]);
        $this->actingAs($me)->postJson("/messages/{$dm->id}/report")->assertOk(); // twice = still one report
        $this->assertSame(1, Report::count());
        $report = Report::sole();
        $this->assertSame([$rude->id, 'you are terrible at this', 'rude', Report::OPEN], [$report->reported_user_id, $report->body, $report->reason, $report->status]);

        // game chat: anyone in that battle can report
        $battle = Battle::create(['mode' => Battle::GROUP, 'edition' => 'qwarterz', 'level' => 'beginner', 'seed' => 1, 'status' => Battle::ACTIVE, 'host_id' => $rude->id, 'max_players' => 5]);
        foreach ([$rude, $stranger] as $player) {
            $battle->players()->create(['user_id' => $player->id, 'status' => BattlePlayer::JOINED]);
        }
        $chat = Message::create(['sender_id' => $rude->id, 'battle_id' => $battle->id, 'body' => 'losers']);
        $this->actingAs($stranger)->postJson("/messages/{$chat->id}/report")->assertOk();
        $this->actingAs($me)->postJson("/messages/{$chat->id}/report")->assertNotFound();
    }

    public function test_the_admin_deletes_bans_or_dismisses(): void
    {
        $admin = $this->admin();
        [$rude, $a, $b] = [User::factory()->create(['name' => 'Rude Rick']), User::factory()->create(), User::factory()->create()];

        // two players report the same message: one action closes both
        $first = $this->directMessage($rude, $a, 'first nasty message');
        $this->actingAs($a)->postJson("/messages/{$first->id}/report");
        $group = Message::create(['sender_id' => $rude->id, 'recipient_id' => $b->id, 'body' => 'second nasty message']);
        $this->actingAs($b)->postJson("/messages/{$group->id}/report");
        $mild = $this->directMessage($b, $a, 'you got lucky');
        $this->actingAs($a)->postJson("/messages/{$mild->id}/report");

        $this->actingAs($admin)->get('/admin')->assertSee('Open chat reports');
        $this->actingAs($admin)->get('/admin/reports')->assertOk()->assertSee('first nasty message')->assertSee('Rude Rick')->assertSee('Open (3)');

        $firstReport = Report::where('message_id', $first->id)->sole();
        $this->actingAs($admin)->post(route('admin.reports.delete-message', $firstReport))->assertSessionHas('status');
        $this->assertModelMissing($first);
        $this->assertSame(['resolved', 'deleted'], [$firstReport->refresh()->status, $firstReport->resolution]);

        $this->actingAs($admin)->post(route('admin.reports.dismiss', Report::where('body', 'you got lucky')->sole()));
        $this->assertModelExists($mild);

        $this->actingAs($admin)->post(route('admin.reports.ban', Report::where('message_id', $group->id)->sole()))->assertSessionHas('status');
        $this->assertTrue($rude->refresh()->isBanned());
        $this->assertModelMissing($group);
        $this->actingAs($rude)->get('/messages')->assertRedirect('/login')->assertSessionHas('error', LogoutBanned::MESSAGE);

        $this->assertSame(0, Report::where('status', Report::OPEN)->count());
        $this->actingAs($admin)->get('/admin/reports?status=resolved')->assertSee('Player banned')->assertSee('Dismissed');
    }
}
