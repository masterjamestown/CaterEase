<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserStatusTest extends TestCase
{
    private function as(User $user)
    {
        $this->app['auth']->forgetGuards();
        return $this->actingAs($user, 'sanctum');
    }

    private function customer(): User
    {
        return User::factory()->create([
            'email' => 'maria@example.com',
            'password_hash' => Hash::make('Secret123!'),
        ]);
    }

    public function test_new_accounts_start_active(): void
    {
        $user = User::factory()->create()->fresh();

        $this->assertSame('active', $user->status);
        $this->assertNull($user->deactivated_at);
        $this->assertNull($user->deactivated_by);
    }

    public function test_admin_deactivates_and_reactivates_an_account_and_the_row_records_it(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = $this->customer();

        $this->as($admin)->patchJson("/api/admin/users/{$customer->user_id}/status", ['status' => 'deactivated'])
            ->assertOk()
            ->assertJsonPath('status', 'deactivated');

        $this->assertDatabaseHas('users', [
            'user_id' => $customer->user_id,
            'status' => 'deactivated',
            'deactivated_by' => $admin->user_id,
        ]);
        $this->assertNotNull($customer->fresh()->deactivated_at);

        $this->as($admin)->getJson('/api/admin/users')
            ->assertOk()
            ->assertJsonFragment(['user_id' => $customer->user_id, 'status' => 'deactivated', 'account_status' => 'deactivated']);

        $this->as($admin)->patchJson("/api/admin/users/{$customer->user_id}/status", ['status' => 'active'])
            ->assertOk()
            ->assertJsonPath('status', 'active');

        $this->assertDatabaseHas('users', [
            'user_id' => $customer->user_id,
            'status' => 'active',
            'deactivated_at' => null,
            'deactivated_by' => null,
        ]);
    }

    public function test_deactivated_account_cannot_log_in_until_reactivated(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = $this->customer();
        $login = ['email' => 'maria@example.com', 'password' => 'Secret123!'];

        $this->postJson('/api/auth/login', $login)->assertOk();

        $this->as($admin)->patchJson("/api/admin/users/{$customer->user_id}/status", ['status' => 'deactivated'])->assertOk();
        $this->app['auth']->forgetGuards();

        $this->postJson('/api/auth/login', $login)
            ->assertStatus(403)
            ->assertJsonPath('error', fn ($message) => str_contains($message, 'deactivated'));

        $this->as($admin)->patchJson("/api/admin/users/{$customer->user_id}/status", ['status' => 'active'])->assertOk();
        $this->app['auth']->forgetGuards();

        $this->postJson('/api/auth/login', $login)->assertOk();
    }

    public function test_deactivating_signs_the_account_out_everywhere(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = $this->customer();
        $customer->createToken('caterease_token');
        $this->assertSame(1, $customer->tokens()->count());

        $this->as($admin)->patchJson("/api/admin/users/{$customer->user_id}/status", ['status' => 'deactivated'])->assertOk();

        $this->assertSame(0, $customer->tokens()->count());
    }

    public function test_admins_and_yourself_cannot_be_deactivated(): void
    {
        $admin = User::factory()->admin()->create();
        $otherAdmin = User::factory()->admin()->create();

        $this->as($admin)->patchJson("/api/admin/users/{$admin->user_id}/status", ['status' => 'deactivated'])->assertStatus(400);
        $this->as($admin)->patchJson("/api/admin/users/{$otherAdmin->user_id}/status", ['status' => 'deactivated'])->assertStatus(403);

        $this->assertSame('active', $admin->fresh()->status);
        $this->assertSame('active', $otherAdmin->fresh()->status);
    }

    public function test_staff_can_be_deactivated(): void
    {
        $admin = User::factory()->admin()->create();
        $staff = User::factory()->staff()->create();

        $this->as($admin)->patchJson("/api/admin/users/{$staff->user_id}/status", ['status' => 'deactivated'])->assertOk();

        $this->assertSame('deactivated', $staff->fresh()->status);
    }

    public function test_a_deactivated_account_cannot_be_made_an_admin(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = $this->customer();
        $this->as($admin)->patchJson("/api/admin/users/{$customer->user_id}/status", ['status' => 'deactivated'])->assertOk();

        $this->as($admin)->patchJson("/api/admin/users/{$customer->user_id}/role", ['role' => 'admin'])->assertStatus(400);

        $this->assertSame('customer', $customer->fresh()->role);
    }

    public function test_invalid_status_and_unknown_user_are_rejected(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = $this->customer();

        foreach (['banned', '', null, ['deactivated'], true] as $bad) {
            $this->as($admin)->patchJson("/api/admin/users/{$customer->user_id}/status", ['status' => $bad])->assertStatus(400);
        }
        $this->as($admin)->patchJson('/api/admin/users/999999/status', ['status' => 'deactivated'])->assertNotFound();

        $this->assertSame('active', $customer->fresh()->status);
    }

    public function test_only_admins_can_change_account_status(): void
    {
        $customer = $this->customer();
        $staff = User::factory()->staff()->create();
        $other = User::factory()->create();

        $this->as($staff)->patchJson("/api/admin/users/{$other->user_id}/status", ['status' => 'deactivated'])->assertForbidden();
        $this->as($customer)->patchJson("/api/admin/users/{$other->user_id}/status", ['status' => 'deactivated'])->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->patchJson("/api/admin/users/{$other->user_id}/status", ['status' => 'deactivated'])->assertUnauthorized();

        $this->assertSame('active', $other->fresh()->status);
    }
}
