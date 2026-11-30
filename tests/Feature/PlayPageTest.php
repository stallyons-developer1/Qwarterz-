<?php

namespace Tests\Feature;

use App\Game\Level;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlayPageTest extends TestCase
{
    use RefreshDatabase; // pages look up an ad to show

    public function test_home_shows_the_modes(): void
    {
        $this->get('/')->assertOk()->assertSee('Spin to')->assertSee(route('solo'), false)->assertSee('Dash Contests');
    }

    public function test_breeze_home_has_no_dash_contests(): void
    {
        config(['qwarterz.edition' => 'breeze']);

        $this->get('/')->assertOk()->assertSee('Multiplayer + Messaging')->assertDontSee('Dash Contests');
    }

    public function test_solo_page_lists_all_levels(): void
    {
        $response = $this->get('/solo')->assertOk();

        foreach (Level::cases() as $level) {
            $response->assertSee(route('play', $level), false);
        }
    }

    public function test_each_level_has_a_play_page_with_a_server_seed(): void
    {
        foreach (Level::cases() as $level) {
            $response = $this->get(route('play', $level))->assertOk();
            $response->assertSee('data-qz-board', false);

            preg_match('/<script type="application\/json" id="qz-config">(.*?)<\/script>/s', $response->getContent(), $m);
            $config = json_decode($m[1], true);
            $this->assertSame($level->value, $config['level']);
            $this->assertIsInt($config['seed']);
            $this->assertGreaterThan(0, $config['seed']);
        }
    }

    public function test_unknown_level_is_not_found(): void
    {
        $this->get('/play/expert')->assertNotFound();
    }
}
