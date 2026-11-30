<?php

namespace Tests\Feature;

use App\Support\Edition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EditionTest extends TestCase
{
    use RefreshDatabase; // pages look up an ad to show

    public function test_home_page_loads_as_qwarterz_by_default(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('<title>Qwarterz</title>', false);

        $this->assertSame(Edition::Qwarterz, Edition::current());
    }

    public function test_breeze_domain_serves_the_breeze_edition(): void
    {
        config(['qwarterz.breeze_domains' => ['breezeqwarterz.com']]);

        $this->get('http://breezeqwarterz.com/')
            ->assertOk()
            ->assertSee('Breeze Qwarterz');

        $this->assertTrue(Edition::current()->isBreeze());
        $this->assertFalse(Edition::current()->hasPaidFeatures());
    }

    public function test_edition_can_be_forced_by_config(): void
    {
        config(['qwarterz.edition' => 'breeze']);

        $this->get('/')->assertOk()->assertSee('Breeze Qwarterz');
    }
}
