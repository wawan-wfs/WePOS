<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

class MobileApiTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPos();
    }

    public function test_login_profile_and_logout_revoke_only_the_current_token(): void
    {
        $session = $this->postJson('/api/v1/auth/login', ['email' => strtoupper($this->cashier->email), 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('user.id', $this->cashier->id)
            ->assertJsonPath('user.role', 'cashier')
            ->assertJsonPath('expires_in', 43200)
            ->assertJsonMissingPath('user.password');

        $token = $session->json('token');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $token);
        $this->assertDatabaseHas('mobile_tokens', ['token_hash' => hash('sha256', $token), 'user_id' => $this->cashier->id]);
        $otherToken = $this->tokenFor($this->cashier);

        $this->api('GET', '/auth/user', $token)->assertOk()->assertJsonPath('store_name', $this->store->name);
        $this->api('POST', '/auth/logout', $token)->assertNoContent();
        $this->api('GET', '/auth/user', $token)->assertUnauthorized();
        $this->api('GET', '/auth/user', $otherToken)->assertOk();
        $this->assertGuest('web');
    }

    public function test_requires_bearer_not_web_session_and_checks_permission(): void
    {
        $this->actingAs($this->owner, 'web')->get('/api/v1/products')->assertUnauthorized()
            ->assertJsonStructure(['message']);
        $noPermission = User::factory()->create(['store_id' => $this->store->id]);
        $token = $this->tokenFor($noPermission);
        $this->api('GET', '/auth/user', $token)->assertOk();
        $this->api('GET', '/products', $token)->assertForbidden();
        $this->api('GET', '/categories', $token)->assertForbidden();
        $this->api('GET', '/store/settings', $token)->assertForbidden();
    }

    public function test_catalog_uses_only_the_authenticated_store_and_does_not_return_cost_or_internal_settings(): void
    {
        $other = Store::create(['name' => 'Toko Kedua', 'slug' => 'toko-kedua']);
        $otherCashier = User::factory()->create(['store_id' => $other->id]);
        $otherCashier->assignRole('cashier');
        $ownCategory = Category::create(['store_id' => $this->store->id, 'name' => 'Menu Phase Dua']);
        $otherCategory = Category::create(['store_id' => $other->id, 'name' => 'Menu Toko Kedua']);
        $own = Product::create([
            'store_id' => $this->store->id, 'category_id' => $ownCategory->id, 'name' => 'Kopi Phase Dua',
            'price' => 18000, 'cost_price' => 9000, 'stock_quantity' => 4,
        ]);
        Product::create(['store_id' => $this->store->id, 'category_id' => $ownCategory->id, 'name' => 'Tidak Aktif', 'is_active' => false]);
        $foreign = Product::create(['store_id' => $other->id, 'category_id' => $otherCategory->id, 'name' => 'Kopi Toko Kedua']);
        $this->configureStore(['private_integration_config' => 'private-value']);
        $token = $this->tokenFor($this->cashier);
        $otherToken = $this->tokenFor($otherCashier);

        $this->api('GET', "/products?category_id={$ownCategory->id}&store_id={$other->id}", $token)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $own->id)
            ->assertJsonPath('data.0.stock', 4)->assertJsonPath('data.0.price', '18000.00')
            ->assertJsonMissingPath('data.0.cost_price');
        $this->api('GET', "/products?category_id={$otherCategory->id}", $token)->assertOk()->assertJsonCount(0, 'data');
        $this->api('GET', '/categories', $token)->assertOk()
            ->assertJsonFragment(['id' => $ownCategory->id, 'products_count' => 1])
            ->assertJsonMissing(['name' => $otherCategory->name]);
        $this->api('GET', "/store/settings?store_id={$other->id}", $token)
            ->assertOk()->assertJsonPath('id', $this->store->id)
            ->assertJsonMissingPath('settings.private_integration_config');
        $this->api('GET', '/products', $otherToken)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $foreign->id);
        $this->api('GET', '/store/settings', $otherToken)->assertOk()->assertJsonPath('id', $other->id);
        $this->api('GET', '/products?page=0', $token)->assertUnprocessable()->assertJsonValidationErrors('page');
    }

    public function test_bad_credentials_inactive_account_and_validation_are_handled(): void
    {
        $login = '/api/v1/auth/login';
        $this->postJson($login, ['email' => ['invalid']])->assertUnprocessable()->assertJsonValidationErrors(['email', 'password']);
        $invalid = $this->postJson($login, ['email' => 'invalid@wepos.test', 'password' => 'password'])->assertUnauthorized()->json();
        $this->cashier->update(['is_active' => false]);
        $this->postJson($login, ['email' => $this->cashier->email, 'password' => 'password'])->assertUnauthorized()->assertExactJson($invalid);
        $this->assertDatabaseCount('mobile_tokens', 0);
    }

    public function test_login_is_throttled_using_the_normalized_account(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => $this->cashier->email, 'password' => 'incorrect'])->assertUnauthorized();
        }

        $this->postJson('/api/v1/auth/login', ['email' => strtoupper($this->cashier->email), 'password' => 'password'])
            ->assertStatus(429)->assertHeader('Retry-After');
        $this->assertDatabaseCount('mobile_tokens', 0);
    }

    public function test_expired_tokens_and_tokens_for_disabled_or_transferred_accounts_are_rejected(): void
    {
        $token = $this->tokenFor($this->cashier);
        $expires = $this->tokenFor($this->cashier);
        DB::table('mobile_tokens')->where('token_hash', hash('sha256', $expires))->update(['expires_at' => now()->subMinute()]);
        $this->api('GET', '/auth/user', $expires)->assertUnauthorized();
        $this->cashier->update(['is_active' => false]);
        $this->api('GET', '/auth/user', $token)->assertUnauthorized();
        $this->cashier->update(['is_active' => true]);
        $this->store->update(['is_active' => false]);
        $this->api('GET', '/auth/user', $token)->assertUnauthorized();
        $this->store->update(['is_active' => true]);
        $other = Store::create(['name' => 'Toko Baru', 'slug' => 'toko-baru']);
        $this->cashier->update(['store_id' => $other->id]);
        $this->api('GET', '/auth/user', $token)->assertUnauthorized();
    }

    private function tokenFor(User $user): string
    {
        return $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()->json('token');
    }

    private function api(string $method, string $path, string $token)
    {
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');

        return $this->json($method, '/api/v1'.$path, [], ['Authorization' => 'Bearer '.$token]);
    }
}
