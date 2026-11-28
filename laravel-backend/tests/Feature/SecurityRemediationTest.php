<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class SecurityRemediationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('auth');
    }

    public function test_auth_login_rate_limiting_blocks_after_six_attempts(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/api/auth/login', [
                'email' => 'unknown@example.com',
                'password' => 'WrongPassword123!',
            ]);
        }

        $blocked = $this->postJson('/api/auth/login', [
            'email' => 'unknown@example.com',
            'password' => 'WrongPassword123!',
        ]);

        $blocked->assertStatus(429);
    }

    public function test_sanctum_token_expiration_is_configured_to_twenty_four_hours(): void
    {
        $this->assertEquals(1440, config('sanctum.expiration'));
    }

    public function test_expired_token_is_rejected_by_sanctum_guard(): void
    {
        $user = User::create([
            'full_name' => 'Test User',
            'email' => 'test_expiry@example.com',
            'password_hash' => Hash::make('password123'),
            'role' => 'customer',
        ]);

        $tokenResult = $user->createToken('test_token');
        $plainToken = $tokenResult->plainTextToken;

        // Verify valid token works
        $validResponse = $this->withHeader('Authorization', "Bearer {$plainToken}")
            ->getJson('/api/auth/me');
        $validResponse->assertStatus(200);

        // Manually age the token created_at timestamp past 1440 minutes (e.g. 25 hours ago)
        DB::table('personal_access_tokens')
            ->where('id', $tokenResult->accessToken->id)
            ->update(['created_at' => now()->subMinutes(1500)]);

        // Clear in-memory auth guard cache so Sanctum re-verifies from DB
        $this->app['auth']->forgetGuards();

        // Verify expired token is rejected
        $expiredResponse = $this->withHeader('Authorization', "Bearer {$plainToken}")
            ->getJson('/api/auth/me');
        $expiredResponse->assertStatus(401);
    }

    public function test_deleting_user_purges_associated_personal_access_tokens(): void
    {
        $user = User::create([
            'full_name' => 'To Be Deleted',
            'email' => 'delete_me@example.com',
            'password_hash' => Hash::make('password123'),
            'role' => 'customer',
        ]);

        $tokenResult = $user->createToken('active_token');
        $tokenId = $tokenResult->accessToken->id;

        $this->assertDatabaseHas('personal_access_tokens', ['id' => $tokenId]);

        // Delete user
        $user->delete();

        // Verify tokens are purged
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $tokenId]);
    }

    public function test_destroy_user_endpoint_purges_tokens_via_model_hook(): void
    {
        $admin = User::create([
            'full_name' => 'Admin Actor',
            'email' => 'admin_actor@example.com',
            'password_hash' => Hash::make('password123'),
            'role' => 'admin',
        ]);
        $adminToken = $admin->createToken('admin_token')->plainTextToken;

        $targetUser = User::create([
            'full_name' => 'Target Customer',
            'email' => 'target_customer@example.com',
            'password_hash' => Hash::make('password123'),
            'role' => 'customer',
        ]);
        $targetToken = $targetUser->createToken('customer_token');
        $targetTokenId = $targetToken->accessToken->id;

        $this->assertDatabaseHas('personal_access_tokens', ['id' => $targetTokenId]);

        $response = $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->deleteJson("/api/admin/users/{$targetUser->user_id}");

        $response->assertStatus(200);
        $this->assertDatabaseMissing('users', ['user_id' => $targetUser->user_id]);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $targetTokenId]);
    }

    public function test_last_administrator_cannot_be_demoted(): void
    {
        // Ensure only 1 admin exists
        User::where('role', 'admin')->delete();

        $admin = User::create([
            'full_name' => 'Sole Admin',
            'email' => 'sole_admin@example.com',
            'password_hash' => Hash::make('password123'),
            'role' => 'admin',
        ]);

        $adminToken = $admin->createToken('admin_token')->plainTextToken;

        // Attempt to demote self or the sole admin
        $response = $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->patchJson("/api/admin/users/{$admin->user_id}/role", [
                'role' => 'staff',
            ]);

        $response->assertStatus(400);
        $this->assertEquals('admin', $admin->fresh()->role);
    }

    public function test_admin_cannot_be_deleted(): void
    {
        $admin = User::create([
            'full_name' => 'Super Admin',
            'email' => 'super_admin@example.com',
            'password_hash' => Hash::make('password123'),
            'role' => 'admin',
        ]);

        $adminToken = $admin->createToken('admin_token')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->deleteJson("/api/admin/users/{$admin->user_id}");

        $response->assertStatus(403);
        $this->assertDatabaseHas('users', ['user_id' => $admin->user_id]);
    }

    public function test_admin_can_be_demoted_if_another_admin_exists(): void
    {
        User::where('role', 'admin')->delete();

        $admin1 = User::create([
            'full_name' => 'Primary Admin',
            'email' => 'primary_admin@example.com',
            'password_hash' => Hash::make('password123'),
            'role' => 'admin',
        ]);

        $admin2 = User::create([
            'full_name' => 'Secondary Admin',
            'email' => 'secondary_admin@example.com',
            'password_hash' => Hash::make('password123'),
            'role' => 'admin',
        ]);

        $admin1Token = $admin1->createToken('admin1_token')->plainTextToken;

        // Admin 1 demotes Admin 2
        $response = $this->withHeader('Authorization', "Bearer {$admin1Token}")
            ->patchJson("/api/admin/users/{$admin2->user_id}/role", [
                'role' => 'staff',
            ]);

        $response->assertStatus(200);
        $this->assertEquals('staff', $admin2->fresh()->role);
        $this->assertEquals('admin', $admin1->fresh()->role);
    }

    public function test_self_demotion_is_blocked_with_proper_error(): void
    {
        $admin = User::create([
            'full_name' => 'Self Demoter',
            'email' => 'self_demote@example.com',
            'password_hash' => Hash::make('password123'),
            'role' => 'admin',
        ]);
        $adminToken = $admin->createToken('admin_token')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->patchJson("/api/admin/users/{$admin->user_id}/role", [
                'role' => 'customer',
            ]);

        $response->assertStatus(400)
            ->assertJson(['error' => 'You cannot demote yourself.']);
    }

    public function test_promotion_and_subsequent_demotion_maintains_last_admin_invariant(): void
    {
        User::where('role', 'admin')->delete();

        $primaryAdmin = User::create([
            'full_name' => 'Primary Admin',
            'email' => 'p_admin@example.com',
            'password_hash' => Hash::make('password123'),
            'role' => 'admin',
        ]);
        $primaryToken = $primaryAdmin->createToken('p_token')->plainTextToken;

        $customer = User::create([
            'full_name' => 'Candidate Admin',
            'email' => 'candidate@example.com',
            'password_hash' => Hash::make('password123'),
            'role' => 'customer',
        ]);

        // Step 1: Promote candidate to admin
        $promoteResponse = $this->withHeader('Authorization', "Bearer {$primaryToken}")
            ->patchJson("/api/admin/users/{$customer->user_id}/role", [
                'role' => 'admin',
            ]);
        $promoteResponse->assertStatus(200);
        $this->assertEquals('admin', $customer->fresh()->role);

        // Verify total admins is now 2
        $this->assertEquals(2, User::where('role', 'admin')->count());

        // Step 2: Demote the promoted admin back to customer
        $demoteResponse = $this->withHeader('Authorization', "Bearer {$primaryToken}")
            ->patchJson("/api/admin/users/{$customer->user_id}/role", [
                'role' => 'customer',
            ]);
        $demoteResponse->assertStatus(200);
        $this->assertEquals('customer', $customer->fresh()->role);

        // Step 3: Now that count is 1, another demotion must be blocked
        $blockedDemote = $this->withHeader('Authorization', "Bearer {$primaryToken}")
            ->patchJson("/api/admin/users/{$primaryAdmin->user_id}/role", [
                'role' => 'customer',
            ]);
        $blockedDemote->assertStatus(400)
            ->assertJson(['error' => 'You cannot demote yourself.']);
    }

    public function test_updating_role_of_nonexistent_user_returns_404(): void
    {
        $admin = User::create([
            'full_name' => 'Admin Checker',
            'email' => 'admin_chk@example.com',
            'password_hash' => Hash::make('password123'),
            'role' => 'admin',
        ]);
        $adminToken = $admin->createToken('admin_token')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->patchJson('/api/admin/users/999999/role', [
                'role' => 'staff',
            ]);

        $response->assertStatus(404)
            ->assertJson(['error' => 'User not found.']);
    }

    public function test_standard_registration_login_and_logout_workflow(): void
    {
        // 1. Registration
        $registerResponse = $this->postJson('/api/auth/register', [
            'full_name' => 'John Doe',
            'email' => 'johndoe@example.com',
            'password' => 'Password123!',
        ]);

        // Registration creates the account but does not sign the customer in.
        $registerResponse->assertStatus(201)
            ->assertJsonStructure(['message', 'user' => ['user_id', 'full_name', 'email', 'role']])
            ->assertJsonMissingPath('token');
        $this->assertDatabaseCount('personal_access_tokens', 0);

        // 2. Login with the new account
        $loginResponse = $this->postJson('/api/auth/login', [
            'email' => 'johndoe@example.com',
            'password' => 'Password123!',
        ]);

        $loginResponse->assertStatus(200)
            ->assertJsonStructure(['token', 'user']);

        $token = $loginResponse->json('token');

        // 3. /api/auth/me
        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/auth/me')
            ->assertStatus(200)
            ->assertJson([
                'email' => 'johndoe@example.com',
                'full_name' => 'John Doe',
                'role' => 'customer',
            ]);

        // 4. Logout
        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/auth/logout')
            ->assertStatus(200);
    }

    public function test_failed_registration_does_not_create_account(): void
    {
        $this->postJson('/api/auth/register', [
            'full_name' => 'J',
            'email' => 'not-an-email',
            'password' => 'short',
        ])->assertStatus(400);

        User::create([
            'full_name' => 'Existing',
            'email' => 'taken@example.com',
            'password_hash' => bcrypt('Password123!'),
            'role' => 'customer',
        ]);

        $this->postJson('/api/auth/register', [
            'full_name' => 'Someone Else',
            'email' => 'taken@example.com',
            'password' => 'Password123!',
        ])->assertStatus(409);

        $this->assertDatabaseCount('users', 1);
    }
}
