<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Tests assert behaviour, not built assets: @vite must not need public/build/manifest.json
        $this->withoutVite();
    }
}
