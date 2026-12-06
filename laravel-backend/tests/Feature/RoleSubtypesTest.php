<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RoleSubtypesTest extends TestCase
{
    private function subtypes(User $user): array
    {
        return [
            'admin' => DB::table('admins')->where('user_id', $user->user_id)->count(),
            'staff' => DB::table('staff')->where('user_id', $user->user_id)->count(),
        ];
    }

    public function test_new_accounts_get_the_subtype_row_for_their_role(): void
    {
        $this->assertSame(['admin' => 0, 'staff' => 0], $this->subtypes(User::factory()->create()));
        $this->assertSame(['admin' => 0, 'staff' => 1], $this->subtypes(User::factory()->staff()->create()));
        $this->assertSame(['admin' => 1, 'staff' => 0], $this->subtypes(User::factory()->admin()->create()));
    }

    public function test_registering_creates_a_customer_with_no_subtype_row(): void
    {
        $this->postJson('/api/auth/register', [
            'full_name' => 'New Customer',
            'email' => 'new.customer@example.com',
            'password' => 'Str0ng!Passw0rd',
        ])->assertStatus(201);

        $user = User::where('email', 'new.customer@example.com')->firstOrFail();
        $this->assertSame(['admin' => 0, 'staff' => 0], $this->subtypes($user));
    }

    public function test_role_changes_in_the_admin_panel_move_the_subtype_row(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();

        $this->actingAs($admin, 'sanctum')->patchJson("/api/admin/users/{$user->user_id}/role", ['role' => 'staff'])->assertOk();
        $this->assertSame(['admin' => 0, 'staff' => 1], $this->subtypes($user));

        $this->actingAs($admin, 'sanctum')->patchJson("/api/admin/users/{$user->user_id}/role", ['role' => 'admin'])->assertOk();
        $this->assertSame(['admin' => 1, 'staff' => 0], $this->subtypes($user));

        $this->actingAs($admin, 'sanctum')->patchJson("/api/admin/users/{$user->user_id}/role", ['role' => 'customer'])->assertOk();
        $this->assertSame(['admin' => 0, 'staff' => 0], $this->subtypes($user));
    }

    public function test_saving_without_a_role_change_keeps_existing_staff_details(): void
    {
        $staff = User::factory()->staff()->create();
        DB::table('staff')->where('user_id', $staff->user_id)->update(['job_title' => 'Head Chef']);

        $staff->update(['full_name' => 'Renamed Staff']);
        $staff->update(['role' => 'staff']);

        $this->assertSame('Head Chef', DB::table('staff')->where('user_id', $staff->user_id)->value('job_title'));
    }

    public function test_deleting_a_user_removes_their_subtype_row(): void
    {
        $admin = User::factory()->admin()->create();
        $staff = User::factory()->staff()->create();

        $this->actingAs($admin, 'sanctum')->deleteJson("/api/admin/users/{$staff->user_id}")->assertOk();

        $this->assertSame(0, DB::table('staff')->where('user_id', $staff->user_id)->count());
    }
}
