<?php

namespace Tests\Feature;

use App\Game\Level;
use Tests\TestCase;

class PlayPageTest extends TestCase
{
    public function test_home_lists_all_levels(): void
    {
        $response = $this->get('/')->assertOk();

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
