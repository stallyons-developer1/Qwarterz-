<?php

namespace Tests\Feature;

use App\Events\MessagePosted;
use App\Models\User;
use App\Support\Profanity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class MessagingTest extends TestCase
{
    use RefreshDatabase;

    private function ranked(): User
    {
        $user = User::factory()->create();
        $this->artisan('plans:grant', ['email' => $user->email, 'plan' => 'ranked']);

        return $user->refresh();
    }

    public function test_players_can_message_each_other(): void
    {
        Event::fake([MessagePosted::class]);
        [$a, $b] = [$this->ranked(), $this->ranked()];

        $this->actingAs($a)->postJson("/messages/{$b->id}", ['body' => 'Hi! Rematch later?'])
            ->assertCreated()->assertJsonPath('body', 'Hi! Rematch later?');
        Event::assertDispatched(MessagePosted::class, fn ($e) => $e->message->recipient_id === $b->id);

        $this->actingAs($b)->get('/messages')->assertOk()->assertSee($a->name)->assertSee('Rematch later?');
        $this->actingAs($b)->get("/messages/{$a->id}")->assertOk()->assertSee('Rematch later?');
        $this->assertNotNull($a->refresh()->id);
    }

    public function test_messages_need_the_plan_on_both_sides(): void
    {
        [$a, $free] = [$this->ranked(), User::factory()->create()];

        $this->actingAs($free)->get('/messages')->assertForbidden();
        $this->actingAs($a)->postJson("/messages/{$free->id}", ['body' => 'hello'])->assertUnprocessable();
    }

    public function test_bad_words_are_hidden(): void
    {
        Event::fake([MessagePosted::class]);
        [$a, $b] = [$this->ranked(), $this->ranked()];

        $this->actingAs($a)->postJson("/messages/{$b->id}", ['body' => 'what the F*CK man'])
            ->assertJsonPath('body', 'what the F*** man');
    }

    public function test_profanity_filter(): void
    {
        $this->assertSame('a b**** move', Profanity::clean('a bitch move'));
        $this->assertSame('s***', Profanity::clean('sh*t'));
        $this->assertSame('S*** happens', Profanity::clean('Sh1t happens'));
        $this->assertSame('f******', Profanity::clean('fuuuuck'));
        $this->assertSame('a classic assessment, pass the glass', Profanity::clean('a classic assessment, pass the glass'));
        $this->assertSame('Sussex is lovely', Profanity::clean('Sussex is lovely'));
        $this->assertFalse(Profanity::contains('Calm and kind'));
    }
}
