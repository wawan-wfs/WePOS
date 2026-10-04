<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

/** People & role management must not become a privilege-escalation or lock-out path. */
class TeamSecurityTest extends TestCase
{
    use PosFixtures;
    use RefreshDatabase;

    private User $hr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPos();

        $role = Role::create(['name' => 'hr', 'guard_name' => 'web']);
        $role->givePermissionTo(['manage_users', 'manage_roles', 'view_dashboard']);
        $this->hr = User::factory()->create(['store_id' => $this->store->id, 'is_active' => true]);
        $this->hr->assignRole('hr');
    }

    private function payload(User $u, string $role, array $extra = []): array
    {
        return array_merge(['name' => $u->name, 'email' => $u->email, 'role' => $role, 'is_active' => true], $extra);
    }

    public function test_non_owner_cannot_create_an_owner_account(): void
    {
        $this->actingAs($this->hr)->post('/employees', ['name' => 'Sneaky', 'email' => 'sneaky@example.com', 'password' => 'Password123!', 'role' => 'owner'])
            ->assertSessionHasErrors('role');

        $this->assertDatabaseMissing('users', ['email' => 'sneaky@example.com']);
    }

    public function test_non_owner_cannot_edit_deactivate_or_delete_an_owner(): void
    {
        $this->actingAs($this->hr)->put("/employees/{$this->owner->id}", $this->payload($this->owner, 'owner', ['password' => 'NewPassword123!']))
            ->assertSessionHas('error');
        $this->actingAs($this->hr)->post("/employees/{$this->owner->id}/toggle-status")->assertSessionHas('error');
        $this->actingAs($this->hr)->delete("/employees/{$this->owner->id}")->assertSessionHas('error');

        $this->assertTrue((bool) $this->owner->fresh()->is_active);
        $this->assertTrue($this->owner->fresh()->hasRole('owner'));
    }

    public function test_non_owner_cannot_promote_someone_to_owner(): void
    {
        $this->actingAs($this->hr)->put("/employees/{$this->cashier->id}", $this->payload($this->cashier, 'owner'))
            ->assertSessionHas('error');

        $this->assertTrue($this->cashier->fresh()->hasRole('cashier'));
    }

    public function test_nobody_can_deactivate_or_demote_themselves_and_the_last_owner_is_protected(): void
    {
        $this->actingAs($this->owner)->post("/employees/{$this->owner->id}/toggle-status")->assertSessionHas('error');
        $this->actingAs($this->owner)->delete("/employees/{$this->owner->id}")->assertSessionHas('error');
        $this->actingAs($this->owner)->put("/employees/{$this->owner->id}", $this->payload($this->owner, 'manager'))->assertSessionHas('error');

        $this->assertTrue($this->owner->fresh()->hasRole('owner'));
        $this->assertTrue((bool) $this->owner->fresh()->is_active);

        // a second owner can demote the first (an owner remains), but not the other way round afterwards
        $second = User::factory()->create(['store_id' => $this->store->id, 'is_active' => true]);
        $second->assignRole('owner');
        $this->actingAs($second)->put("/employees/{$this->owner->id}", $this->payload($this->owner, 'manager'))->assertSessionDoesntHaveErrors();
        $this->assertTrue($this->owner->fresh()->hasRole('manager'));
    }

    public function test_built_in_roles_keep_their_names_and_privileged_permissions_are_owner_only(): void
    {
        $manager = Role::findByName('manager', 'web');

        $this->actingAs($this->owner)->put("/roles/{$manager->id}", ['name' => 'boss', 'permissions' => ['view_dashboard']])
            ->assertSessionHasErrors('name');

        $this->actingAs($this->hr)->put("/roles/{$manager->id}", ['name' => 'manager', 'permissions' => ['view_dashboard', 'manage_roles']])
            ->assertSessionHasErrors('permissions');
        $this->assertFalse($manager->fresh()->hasPermissionTo('manage_roles'));

        $this->actingAs($this->owner)->put("/roles/{$manager->id}", ['name' => 'manager', 'permissions' => ['view_dashboard', 'view_reports']])
            ->assertSessionDoesntHaveErrors();
        $this->assertTrue($manager->fresh()->hasPermissionTo('view_reports'));
    }
}
