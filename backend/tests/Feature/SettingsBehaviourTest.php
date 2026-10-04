<?php

namespace Tests\Feature;

use App\Models\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

/** Settings that used to be saved but ignored must actually change behaviour. */
class SettingsBehaviourTest extends TestCase
{
    use PosFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPos();
    }

    public function test_low_stock_alert_can_be_switched_off(): void
    {
        $this->configureStore(['notifications' => ['low_stock_alert' => false]]);
        $this->openShift($this->cashier);
        $teh = $this->product('Es Teh Manis');
        $teh->update(['stock_quantity' => 12, 'low_stock_threshold' => 10]);

        $this->sale($this->cashier, [$this->line($teh, 5)]);

        $this->assertSame(0, Notification::where('type', 'stock')->count());
    }

    public function test_daily_report_creates_a_notification_only_for_stores_that_enabled_it(): void
    {
        $this->openShift($this->cashier);
        $this->sale($this->cashier, [$this->line($this->product('Es Teh Manis'), 2)]);

        // off by default
        Artisan::call('wepos:daily-report', ['--date' => today()->toDateString()]);
        $this->assertSame(0, Notification::where('type', 'report')->count());

        $this->configureStore(['notifications' => ['daily_report' => true]]);
        Artisan::call('wepos:daily-report', ['--date' => today()->toDateString()]);

        $note = Notification::where('type', 'report')->firstOrFail();
        $this->assertStringContainsString('1 transaksi', $note->message);
        $this->assertStringContainsString('Es Teh Manis', $note->message);
    }

    public function test_daily_report_with_email_enabled_runs_cleanly_through_the_mailer(): void
    {
        config(['mail.default' => 'log']);
        $this->configureStore(['notifications' => ['daily_report' => true, 'email_notifications' => true]]);

        $this->assertSame(0, Artisan::call('wepos:daily-report'));
        $this->assertSame(1, Notification::where('type', 'report')->count());
    }

    public function test_shift_report_notification_is_optional(): void
    {
        $this->openShift($this->cashier, 100000);

        $this->actingAs($this->cashier)->postJson('/shifts/close', ['closing_cash' => 100000])->assertOk();
        $this->assertSame(0, Notification::where('title', 'Shift ditutup')->count());

        $this->openShift($this->cashier, 100000);
        $this->configureStore(['notifications' => ['shift_report' => true]]);
        $this->actingAs($this->cashier)->postJson('/shifts/close', ['closing_cash' => 100000])->assertOk();

        $this->assertSame(1, Notification::where('title', 'Shift ditutup')->count());
    }

    public function test_appearance_and_notification_settings_are_shared_with_the_frontend(): void
    {
        $this->actingAs($this->owner)->put('/settings/appearance', ['theme' => 'light', 'primary_color' => '#10b981', 'sidebar_compact' => true])->assertRedirect();

        $this->actingAs($this->owner)->get('/dashboard')->assertInertia(
            fn ($p) => $p->where('store.settings.appearance.primary_color', '#10b981')
                ->where('store.settings.appearance.theme', 'light')
                ->where('store.settings.appearance.sidebar_compact', true)
        );
    }

    public function test_settings_root_redirects_to_store_profile_and_validates_accent_color(): void
    {
        $this->actingAs($this->owner)->get('/settings')->assertRedirect('/storesetting');

        $this->actingAs($this->owner)->put('/settings/appearance', ['theme' => 'dark', 'primary_color' => 'red'])
            ->assertSessionHasErrors('primary_color');
        $this->actingAs($this->owner)->put('/settings/appearance', ['theme' => 'dark', 'primary_color' => '#FF0000'])
            ->assertSessionDoesntHaveErrors();
    }
}
