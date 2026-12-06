<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\InAppNotice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificationAudienceTest extends TestCase
{
    private function notice(string $kind): InAppNotice
    {
        return new InAppNotice(['kind' => $kind, 'title' => ucfirst($kind), 'message' => 'Test notice.']);
    }

    private function kinds(User $user): array
    {
        $this->app['auth']->forgetGuards();

        return collect($this->actingAs($user->fresh(), 'sanctum')->getJson('/api/notifications')->assertStatus(200)->json('notifications'))
            ->pluck('kind')->sort()->values()->all();
    }

    public function test_customer_notices_are_hidden_after_the_user_becomes_staff_and_return_if_switched_back(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();

        $user->notify($this->notice('booking_status'));
        $user->notify($this->notice('booking_payment'));
        $this->assertSame(['booking_payment', 'booking_status'], $this->kinds($user));

        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'sanctum')->patchJson("/api/admin/users/{$user->user_id}/role", ['role' => 'staff'])->assertStatus(200);

        $this->assertSame([], $this->kinds($user));
        $this->app['auth']->forgetGuards();
        $this->actingAs($user->fresh(), 'sanctum')->getJson('/api/notifications/unread-count')->assertJsonPath('unread_count', 0);

        // New team notices reach the user as staff.
        $user->fresh()->notify($this->notice('report_assigned'));
        $this->assertSame(['report_assigned'], $this->kinds($user));

        // Nothing was deleted: switching back shows the customer notices again.
        $this->assertSame(3, $user->notifications()->count());
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'sanctum')->patchJson("/api/admin/users/{$user->user_id}/role", ['role' => 'customer'])->assertStatus(200);
        $this->assertSame(['booking_payment', 'booking_status'], $this->kinds($user));
    }

    public function test_mark_all_read_only_touches_notices_for_the_current_role(): void
    {
        $user = User::factory()->create();
        $user->notify($this->notice('booking_status'));
        $user->forceFill(['role' => 'staff'])->save();
        $user->fresh()->notify($this->notice('report_assigned'));

        $this->actingAs($user->fresh(), 'sanctum')->patchJson('/api/notifications/read-all')->assertStatus(200);

        $unread = $user->notifications()->whereNull('read_at')->get()->pluck('data.kind')->all();
        $this->assertSame(['booking_status'], $unread);
    }

    public function test_older_notices_without_an_audience_are_grouped_by_kind(): void
    {
        $user = User::factory()->staff()->create();
        foreach (['booking_status', 'violation_confirmed', 'refund_needed', 'password_reset'] as $kind) {
            DB::table('notifications')->insert([
                'id' => (string) Str::uuid(),
                'type' => InAppNotice::class,
                'notifiable_type' => User::class,
                'notifiable_id' => $user->user_id,
                'data' => json_encode(['kind' => $kind, 'title' => $kind, 'message' => 'Old notice.']),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->assertSame(['password_reset', 'refund_needed'], $this->kinds($user));

        $user->forceFill(['role' => 'customer'])->save();
        $this->assertSame(['booking_status', 'password_reset', 'violation_confirmed'], $this->kinds($user));
    }
}
