<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    use PosFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPos();
    }

    public function test_unknown_pages_render_the_branded_404(): void
    {
        $this->actingAs($this->owner)->get('/definitely-not-a-page')->assertNotFound()->assertInertia(
            fn ($p) => $p->component('Error')->where('status', 404)
        );
    }

    public function test_missing_permission_renders_the_branded_403(): void
    {
        $this->actingAs($this->cashier)->get('/backup')->assertForbidden()->assertInertia(
            fn ($p) => $p->component('Error')->where('status', 403)
        );
    }

    public function test_json_callers_keep_json_errors(): void
    {
        $this->actingAs($this->owner)->getJson('/pos/orders/999999')->assertNotFound()->assertJsonMissingPath('component');
    }
}
