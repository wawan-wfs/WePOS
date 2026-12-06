<?php

namespace Tests\Feature;

use App\Models\StaffAttendance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

class Phase8FaceAttendanceKioskTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    private string $tinyPngDataUrl;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPos();
        Storage::fake('public');

        // Valid 1x1 PNG encoded as base64 data URI
        $this->tinyPngDataUrl = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';
    }

    /** @return float[] */
    private function sampleDescriptor(float $primaryBias = 1.0, float $secondaryBias = 0.0): array
    {
        $vec = array_fill(0, 64, 0.05);
        $vec[0] = $primaryBias;
        $vec[1] = $secondaryBias;

        return $vec;
    }

    public function test_kiosk_page_renders_with_staff_roster_and_recent_records(): void
    {
        $this->actingAs($this->owner)
            ->get('/attendance/kiosk')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Attendance/Kiosk')
                ->has('staffList')
                ->has('recentRecords')
                ->where('canManageUsers', true)
            );
    }

    public function test_manager_and_staff_can_enroll_face_and_clock_in_out_with_selfie(): void
    {
        // Ensure cashier has a known 6-digit PIN
        $this->cashier->update(['pin_hash' => Hash::make('654321')]);

        $descriptor = $this->sampleDescriptor(0.95, 0.15);

        // Manager enrolls cashier's face via user_id
        $this->actingAs($this->owner)
            ->postJson('/attendance/enroll-face', [
                'user_id' => $this->cashier->id,
                'descriptor' => $descriptor,
                'photo' => $this->tinyPngDataUrl,
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('staff.id', $this->cashier->id)
            ->assertJsonPath('staff.has_face', true);

        $this->cashier->refresh();
        $this->assertTrue($this->cashier->hasFace());
        $this->assertNotNull($this->cashier->face_photo);

        // Invalid PIN during self-enrollment is rejected
        $this->actingAs($this->cashier)
            ->postJson('/attendance/enroll-face', [
                'pin' => '000000',
                'descriptor' => $descriptor,
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        // Staff enrolls own face using 6-digit PIN
        $this->actingAs($this->cashier)
            ->postJson('/attendance/enroll-face', [
                'pin' => '654321',
                'descriptor' => $descriptor,
            ])
            ->assertOk()
            ->assertJsonPath('staff.id', $this->cashier->id);

        // Clock-in via face descriptor + selfie snapshot
        $clockIn = $this->actingAs($this->cashier)
            ->postJson('/attendance/face', [
                'mode' => 'in',
                'descriptor' => $descriptor,
                'photo' => $this->tinyPngDataUrl,
                'notes' => 'Shift pagi kiosk',
            ])
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('staff.id', $this->cashier->id)
            ->assertJsonPath('attendance.method', 'face');

        $score = $clockIn->json('match_score');
        $this->assertGreaterThan(0.95, $score);

        $attendance = StaffAttendance::latest('id')->firstOrFail();
        $this->assertSame('face', $attendance->method);
        $this->assertNotNull($attendance->photo_path);
        $relativePhoto = ltrim(str_replace('/storage/', '', $attendance->photo_path), '/');
        Storage::disk('public')->assertExists($relativePhoto);

        // Duplicate clock-in without clocking out first returns 422
        $this->actingAs($this->cashier)
            ->postJson('/attendance/face', [
                'mode' => 'in',
                'descriptor' => $descriptor,
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        // Clock-out via face match succeeds
        $this->actingAs($this->cashier)
            ->postJson('/attendance/face', [
                'mode' => 'out',
                'descriptor' => $descriptor,
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('attendance.user_id', $this->cashier->id);

        $attendance->refresh();
        $this->assertNotNull($attendance->clock_out_at);
    }

    public function test_unrecognized_face_descriptor_is_rejected(): void
    {
        $this->cashier->forceFill([
            'face_descriptor' => $this->sampleDescriptor(1.0, 0.0),
        ])->save();

        // Orthogonal / inverted vector should fail similarity check
        $otherVec = array_fill(0, 64, -0.5);
        $otherVec[0] = -1.0;

        $this->actingAs($this->cashier)
            ->postJson('/attendance/face', [
                'mode' => 'in',
                'descriptor' => $otherVec,
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_mobile_employees_and_face_attendance_endpoints(): void
    {
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $this->cashier->email,
            'password' => 'password',
        ])->assertOk()->json('token');

        $headers = ['Authorization' => 'Bearer '.$token];
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');

        // 1. Fetch active employees
        $this->getJson('/api/v1/employees', $headers)
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    '*' => ['id', 'name', 'has_pin', 'has_face', 'face_photo', 'is_clocked_in'],
                ],
            ]);

        // 2. Enroll face on mobile
        $descriptor = $this->sampleDescriptor(0.88, 0.25);
        $this->postJson('/api/v1/attendance/enroll-face', [
            'employee_id' => $this->cashier->id,
            'descriptor' => $descriptor,
        ], $headers)
            ->assertOk()
            ->assertJsonPath('data.id', $this->cashier->id)
            ->assertJsonPath('data.has_face', true);

        // 3. Mobile face check-in by employee_id
        $this->postJson('/api/v1/attendance/face', [
            'employee_id' => $this->cashier->id,
            'mode' => 'in',
            'match_score' => 0.99,
            'notes' => 'Mobile app check-in',
        ], $headers)
            ->assertCreated()
            ->assertJsonPath('data.user_id', $this->cashier->id)
            ->assertJsonPath('data.method', 'face');

        // 4. Mobile roster reflects clocked-in state
        $employees = $this->getJson('/api/v1/employees', $headers)->assertOk()->json('data');
        $me = collect($employees)->firstWhere('id', $this->cashier->id);
        $this->assertTrue($me['is_clocked_in']);

        // 5. Mobile face check-out using descriptor matching
        $this->postJson('/api/v1/attendance/face', [
            'descriptor' => $descriptor,
            'mode' => 'out',
        ], $headers)
            ->assertOk()
            ->assertJsonPath('data.user_id', $this->cashier->id)
            ->assertJsonPath('data.method', 'face');
    }
}
