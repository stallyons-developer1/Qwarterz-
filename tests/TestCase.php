<?php

namespace Tests;

use App\Support\Edition;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Views must render without a Vite build or dev server.
        $this->withoutVite();
    }

    /** Switch site (qwarterz | breeze) in the middle of a test. */
    protected function useEdition(string $edition): void
    {
        config(['qwarterz.edition' => $edition]);
        $this->app->forgetInstance(Edition::class);
    }
}
