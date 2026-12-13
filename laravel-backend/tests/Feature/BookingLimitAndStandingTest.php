<?php

namespace Tests\Feature;

use App\Models\AccountViolation;
use App\Models\Booking;
use App\Models\Package;
use App\Models\User;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class BookingLimitAndStandingTest extends TestCase
{
    private Package $package;
    private int $dateOffset = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->package = Package::create([
            'name' => 'Limit Test Package',
            'description' => 'Package for booking limit tests.',
            'price_per_guest' => 400,
            'minimum_guests' => 20,
            'is_active' => true,
        ]);
    }

    private function customer(string $email = 'limit@example.com'): User
    {
        return User::factory()->create(['email' => $email]);
    }

    private function admin(): User
    {
        return User::factory()->admin()->create(['email' => 'admin-' . uniqid() . '@example.com']);
    }

    private function nextEventDate(): string
    {
        // Far-future weekdays so they never collide or fall in the past.
        return Carbon::create(2027, 3, 1)->addWeekdays($this->dateOffset++)->format('Y-m-d');
    }

    private function book(User $user, ?string $date = null)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'sanctum')->postJson('/api/bookings', [
            'package_id' => $this->package->package_id,
            'event_date' => $date ?? $this->nextEventDate(),
            'event_time' => '11:00',
            'guest_count' => 20,
            'venue' => 'Limit Test Hall',
            'barangay_id' => 1,
            'street_address' => '12 Pilar Street',
            'contact_number' => '09170000000',
        ]);
    }

    /** Confirms all pending bookings so the separate 3-pending cap does not interfere. */
    private function confirmAll(User $user): void
    {
        Booking::where('customer_id', $user->user_id)->where('status', 'pending')->update(['status' => 'confirmed']);
    }

    private function travelToManila(string $datetime): void
    {
        $this->travelTo(Carbon::parse($datetime, 'Asia/Manila'));
    }

    // ---- Daily limit --------------------------------------------------------

    public function test_three_bookings_allowed_and_fourth_blocked_on_same_day(): void
    {
        $this->travelToManila('2026-12-01 09:00:00');
        $user = $this->customer();

        foreach ([2, 1, 0] as $remaining) {
            $this->book($user)->assertStatus(201)->assertJsonPath('allowance.remaining', $remaining);
            $this->confirmAll($user);
        }

        $this->book($user)
            ->assertStatus(429)
            ->assertJsonPath('allowance.remaining', 0)
            ->assertJsonFragment(['error' => 'You have reached the limit of 3 bookings per day. You can book again after midnight (Philippine time).']);

        $this->assertSame(3, Booking::where('customer_id', $user->user_id)->count());
    }

    public function test_cancelled_bookings_still_count_toward_daily_limit(): void
    {
        $this->travelToManila('2026-12-01 10:00:00');
        $user = $this->customer();

        for ($i = 0; $i < 3; $i++) {
            $this->book($user)->assertStatus(201);
        }

        $first = Booking::where('customer_id', $user->user_id)->orderBy('booking_id')->first();
        $this->actingAs($user, 'sanctum')->patchJson("/api/bookings/{$first->booking_id}/cancel")->assertStatus(200);

        $this->book($user)->assertStatus(429);
    }

    public function test_limit_resets_at_midnight_philippine_time(): void
    {
        $user = $this->customer();

        $this->travelToManila('2026-12-01 23:58:00');
        for ($i = 0; $i < 3; $i++) {
            $this->book($user)->assertStatus(201);
            $this->confirmAll($user);
        }
        $this->book($user)->assertStatus(429);

        $this->travelToManila('2026-12-02 00:00:01');
        $this->book($user)->assertStatus(201)->assertJsonPath('allowance.used', 1);
    }

    public function test_day_boundary_uses_manila_not_utc(): void
    {
        $user = $this->customer();

        // 15:00 UTC = 23:00 Manila on Dec 1.
        $this->travelTo(Carbon::parse('2026-12-01 15:00:00', 'UTC'));
        for ($i = 0; $i < 3; $i++) {
            $this->book($user)->assertStatus(201);
            $this->confirmAll($user);
        }

        // 16:30 UTC is still Dec 1 in UTC, but already Dec 2 00:30 in Manila: allowed.
        $this->travelTo(Carbon::parse('2026-12-01 16:30:00', 'UTC'));
        $this->book($user)->assertStatus(201);
    }

    public function test_failed_submissions_do_not_count_toward_limit(): void
    {
        $this->travelToManila('2026-12-01 12:00:00');
        $user = $this->customer();

        $this->actingAs($user, 'sanctum')->postJson('/api/bookings', ['package_id' => $this->package->package_id])->assertStatus(400);
        $this->actingAs($user, 'sanctum')->postJson('/api/bookings', [
            'package_id' => $this->package->package_id, 'event_date' => '2027-03-03', 'event_time' => '11:00',
            'guest_count' => 5, 'venue' => 'Too small', 'barangay_id' => 1, 'street_address' => '12 Pilar Street', 'contact_number' => '09170000000',
        ])->assertStatus(400);

        $this->actingAs($user, 'sanctum')->getJson('/api/bookings/allowance')
            ->assertStatus(200)
            ->assertJsonPath('allowance.used', 0)
            ->assertJsonPath('allowance.remaining', 3)
            ->assertJsonPath('allowance.timezone', 'Asia/Manila');
    }

    public function test_allowance_is_per_customer_account(): void
    {
        $this->travelToManila('2026-12-01 12:00:00');
        $first = $this->customer('first@example.com');
        $second = $this->customer('second@example.com');

        for ($i = 0; $i < 3; $i++) {
            $this->book($first)->assertStatus(201);
            $this->confirmAll($first);
        }

        $this->book($second)->assertStatus(201)->assertJsonPath('allowance.remaining', 2);
    }

    public function test_limit_does_not_block_staff_operations(): void
    {
        $this->travelToManila('2026-12-01 12:00:00');
        $user = $this->customer();
        for ($i = 0; $i < 3; $i++) {
            $this->book($user)->assertStatus(201);
        }

        $staff = User::factory()->staff()->create();
        $booking = Booking::where('customer_id', $user->user_id)->first();

        $this->app['auth']->forgetGuards();
        $this->actingAs($staff, 'sanctum')
            ->patchJson("/api/staff/bookings/{$booking->booking_id}/status", ['status' => 'confirmed'])
            ->assertStatus(200);
    }

    // ---- Automated detection -----------------------------------------------

    public function test_repeated_attempts_after_limit_record_a_suspected_notice_once(): void
    {
        $this->travelToManila('2026-12-01 12:00:00');
        $user = $this->customer();
        for ($i = 0; $i < 3; $i++) {
            $this->book($user)->assertStatus(201);
            $this->confirmAll($user);
        }

        for ($i = 0; $i < 4; $i++) {
            $this->book($user)->assertStatus(429);
        }
        $this->assertSame(0, AccountViolation::count(), 'Four blocked attempts stay below the threshold.');

        for ($i = 0; $i < 3; $i++) {
            $this->book($user)->assertStatus(429);
        }

        $violation = AccountViolation::sole();
        $this->assertSame('excessive_attempts', $violation->category);
        $this->assertSame('suspected', $violation->status);
        $this->assertSame('automated', $violation->source);
        $this->assertSame(1, $violation->level);
        $this->assertSame('none', $violation->action);
        $this->assertNotNull($violation->notification_id);

        $notification = $user->notifications()->sole();
        $this->assertSame('violation_suspected', $notification->data['kind']);
        $this->assertSame(1, $notification->data['level']);
        $this->assertArrayHasKey('guidance', $notification->data);
        $this->assertArrayHasKey('appeal', $notification->data);
    }

    public function test_repeated_duplicate_date_submissions_record_suspected_notice(): void
    {
        $this->travelToManila('2026-12-01 12:00:00');
        $user = $this->customer();
        $date = $this->nextEventDate();

        $this->book($user, $date)->assertStatus(201);
        $this->book($user, $date)->assertStatus(400);
        $this->book($user, $date)->assertStatus(400);
        $this->assertSame(0, AccountViolation::count());

        $this->book($user, $date)->assertStatus(400);
        $this->assertSame('duplicate_submission', AccountViolation::sole()->category);
        $this->assertSame(1, Booking::count(), 'Duplicate submissions never create extra bookings.');
    }

    public function test_single_failed_booking_is_not_a_violation(): void
    {
        $this->travelToManila('2026-12-01 12:00:00');
        $user = $this->customer();
        $date = $this->nextEventDate();

        $this->book($user, $date)->assertStatus(201);
        $this->book($user, $date)->assertStatus(400);

        $this->assertSame(0, AccountViolation::count());
        $this->assertSame(0, $user->notifications()->count());
    }

    // ---- Restrictions and admin controls ------------------------------------

    public function test_level_one_warning_notifies_but_does_not_restrict(): void
    {
        $user = $this->customer();
        $admin = $this->admin();

        $this->actingAs($admin, 'sanctum')->postJson('/api/admin/violations', [
            'user_id' => $user->user_id, 'category' => 'policy_violation', 'severity' => 'low',
            'description' => 'Repeatedly booked and cancelled the same date.', 'level' => 1,
            'reason' => 'First reminder of the booking policy.',
        ])->assertStatus(201)->assertJsonPath('violation.status', 'confirmed');

        $this->book($user)->assertStatus(201);
        $this->assertSame('violation_confirmed', $user->notifications()->first()->data['kind']);
    }

    public function test_temporary_restriction_blocks_booking_until_lifted(): void
    {
        $user = $this->customer();
        $admin = $this->admin();

        $id = $this->actingAs($admin, 'sanctum')->postJson('/api/admin/violations', [
            'user_id' => $user->user_id, 'category' => 'booking_abuse', 'severity' => 'medium',
            'description' => 'Placed bookings with false venue details.', 'level' => 2,
            'reason' => 'Temporary restriction after review.', 'restriction_days' => 2,
        ])->assertStatus(201)->json('violation.violation_id');

        $this->book($user)->assertStatus(403)->assertJsonPath('restriction.action', 'temporary_restriction');

        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'sanctum')->patchJson("/api/admin/violations/{$id}/lift", ['reason' => 'Customer explained the issue.'])
            ->assertStatus(200);

        $this->book($user)->assertStatus(201);
    }

    public function test_temporary_restriction_expires_automatically(): void
    {
        $this->travelToManila('2026-12-01 12:00:00');
        $user = $this->customer();
        $admin = $this->admin();

        $this->actingAs($admin, 'sanctum')->postJson('/api/admin/violations', [
            'user_id' => $user->user_id, 'category' => 'booking_abuse', 'severity' => 'medium',
            'description' => 'Spam bookings.', 'level' => 2, 'reason' => 'Two-day restriction.', 'restriction_days' => 2,
        ])->assertStatus(201);

        $this->book($user)->assertStatus(403);

        $this->travelToManila('2026-12-03 12:00:01');
        $this->book($user)->assertStatus(201);
    }

    public function test_suspension_blocks_login_and_revokes_tokens(): void
    {
        $user = User::factory()->create(['email' => 'suspend@example.com', 'password_hash' => bcrypt('Password123!')]);
        $user->createToken('old');
        $admin = $this->admin();

        $this->actingAs($admin, 'sanctum')->postJson('/api/admin/violations', [
            'user_id' => $user->user_id, 'category' => 'booking_abuse', 'severity' => 'high',
            'description' => 'Fraudulent bookings.', 'level' => 4, 'reason' => 'Suspended after investigation.',
        ])->assertStatus(201);

        $this->assertSame(0, $user->tokens()->count());

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/auth/login', ['email' => 'suspend@example.com', 'password' => 'Password123!'])
            ->assertStatus(403);
    }

    public function test_automated_detection_never_suspends(): void
    {
        $this->travelToManila('2026-12-01 12:00:00');
        $user = User::factory()->create(['email' => 'auto@example.com', 'password_hash' => bcrypt('Password123!')]);
        for ($i = 0; $i < 3; $i++) {
            $this->book($user)->assertStatus(201);
            $this->confirmAll($user);
        }
        for ($i = 0; $i < 20; $i++) {
            $this->book($user);
        }

        $this->assertSame(1, AccountViolation::count());
        $this->assertSame(0, AccountViolation::activeRestriction()->count());

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/auth/login', ['email' => 'auto@example.com', 'password' => 'Password123!'])->assertStatus(200);
    }

    public function test_admin_confirms_or_dismisses_suspected_violation(): void
    {
        $user = $this->customer();
        $admin = $this->admin();
        $suspected = AccountViolation::create([
            'user_id' => $user->user_id, 'category' => 'excessive_attempts', 'description' => 'Auto',
            'severity' => 'low', 'level' => 1, 'source' => 'automated', 'status' => 'suspected', 'action' => 'none',
        ]);

        $this->actingAs($admin, 'sanctum')->patchJson("/api/admin/violations/{$suspected->violation_id}/review", [
            'decision' => 'confirm', 'level' => 3, 'reason' => 'Confirmed after checking the logs.',
        ])->assertStatus(200)->assertJsonPath('violation.action', 'extended_restriction');

        $this->assertNull($suspected->fresh()->restriction_expires_at, 'Level 3 lasts until an admin lifts it.');
        $this->book($user)->assertStatus(403);

        $other = AccountViolation::create([
            'user_id' => $user->user_id, 'category' => 'duplicate_submission', 'description' => 'Auto',
            'severity' => 'low', 'level' => 1, 'source' => 'automated', 'status' => 'suspected', 'action' => 'none',
        ]);
        $this->actingAs($admin, 'sanctum')->patchJson("/api/admin/violations/{$other->violation_id}/review", [
            'decision' => 'dismiss', 'reason' => 'False positive: slow connection.',
        ])->assertStatus(200)->assertJsonPath('violation.status', 'dismissed');
    }

    public function test_dismissing_an_appealed_violation_accepts_the_appeal(): void
    {
        $user = $this->customer();
        $admin = $this->admin();
        $suspected = AccountViolation::create([
            'user_id' => $user->user_id, 'category' => 'excessive_attempts', 'description' => 'Auto',
            'severity' => 'low', 'level' => 1, 'source' => 'automated', 'status' => 'suspected', 'action' => 'none',
        ]);

        $this->actingAs($user, 'sanctum')->postJson("/api/account/violations/{$suspected->violation_id}/appeal", [
            'message' => 'The page was slow, so I tried again.',
        ])->assertStatus(200);
        $this->app['auth']->forgetGuards();

        $this->actingAs($admin, 'sanctum')->patchJson("/api/admin/violations/{$suspected->violation_id}/review", [
            'decision' => 'dismiss', 'reason' => 'False positive: slow connection.',
        ])->assertStatus(200);

        // 'accepted' is one of the values the chk_violations_appeal CHECK allows in MySQL.
        $fresh = $suspected->fresh();
        $this->assertSame('dismissed', $fresh->status);
        $this->assertSame('accepted', $fresh->appeal_status);
        $this->assertSame($admin->user_id, $fresh->appeal_reviewed_by);
    }

    public function test_customer_appeal_and_admin_acceptance_lifts_restriction(): void
    {
        $user = $this->customer();
        $admin = $this->admin();

        $id = $this->actingAs($admin, 'sanctum')->postJson('/api/admin/violations', [
            'user_id' => $user->user_id, 'category' => 'booking_abuse', 'severity' => 'medium',
            'description' => 'Suspicious bookings.', 'level' => 3, 'reason' => 'Pending investigation.',
        ])->json('violation.violation_id');

        $this->app['auth']->forgetGuards();
        $this->actingAs($user, 'sanctum')->postJson("/api/account/violations/{$id}/appeal", ['message' => 'These were real events for my family.'])
            ->assertStatus(200);
        $this->actingAs($user, 'sanctum')->postJson("/api/account/violations/{$id}/appeal", ['message' => 'Appealing a second time.'])
            ->assertStatus(400);

        $this->assertSame('appeal_submitted', $admin->notifications()->first()->data['kind']);

        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'sanctum')->patchJson("/api/admin/violations/{$id}/appeal", [
            'decision' => 'accept', 'response' => 'Verified with the venue. Thank you.',
        ])->assertStatus(200)->assertJsonPath('violation.status', 'dismissed');

        $this->book($user)->assertStatus(201);
    }

    public function test_customer_cannot_appeal_someone_elses_violation(): void
    {
        $owner = $this->customer('owner@example.com');
        $other = $this->customer('other@example.com');
        $violation = AccountViolation::create([
            'user_id' => $owner->user_id, 'category' => 'other', 'description' => 'x', 'severity' => 'low',
            'level' => 1, 'source' => 'admin', 'status' => 'confirmed', 'action' => 'warning',
        ]);

        $this->actingAs($other, 'sanctum')->postJson("/api/account/violations/{$violation->violation_id}/appeal", ['message' => 'Not mine but trying anyway.'])
            ->assertStatus(404);
    }

    public function test_only_admins_manage_violations(): void
    {
        $customer = $this->customer();
        $staff = User::factory()->staff()->create();

        $this->actingAs($customer, 'sanctum')->getJson('/api/admin/violations')->assertStatus(403);
        $this->app['auth']->forgetGuards();
        $this->actingAs($staff, 'sanctum')->postJson('/api/admin/violations', [])->assertStatus(403);
    }

    // ---- Notifications ------------------------------------------------------

    public function test_notifications_persist_and_can_be_marked_read(): void
    {
        $user = $this->customer();
        $admin = $this->admin();

        $id = $this->actingAs($admin, 'sanctum')->postJson('/api/admin/violations', [
            'user_id' => $user->user_id, 'category' => 'other', 'severity' => 'low',
            'description' => 'Reminder about booking etiquette.', 'level' => 1, 'reason' => 'Friendly reminder.',
        ])->json('violation.violation_id');

        $this->app['auth']->forgetGuards();
        $list = $this->actingAs($user, 'sanctum')->getJson('/api/notifications')
            ->assertStatus(200)
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('notifications.0.kind', 'violation_confirmed')
            ->assertJsonPath('notifications.0.data.level', 1);

        $notificationId = $list->json('notifications.0.id');

        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'sanctum')->getJson('/api/admin/violations')->assertJsonPath('violations.0.notification_read', false);

        $this->app['auth']->forgetGuards();
        $this->actingAs($user, 'sanctum')->patchJson("/api/notifications/{$notificationId}/read")->assertStatus(200);
        $this->actingAs($user, 'sanctum')->getJson('/api/notifications/unread-count')->assertJsonPath('unread_count', 0);

        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'sanctum')->getJson('/api/admin/violations')
            ->assertJsonPath('violations.0.violation_id', $id)
            ->assertJsonPath('violations.0.notification_read', true);
    }

    public function test_users_cannot_read_other_users_notifications(): void
    {
        $owner = $this->customer('n-owner@example.com');
        $other = $this->customer('n-other@example.com');
        AccountViolation::create([
            'user_id' => $owner->user_id, 'category' => 'other', 'description' => 'x', 'severity' => 'low',
            'level' => 1, 'source' => 'admin', 'status' => 'confirmed', 'action' => 'warning',
        ]);
        \App\Services\AccountStanding::notify(AccountViolation::first(), 'confirmed');
        $notificationId = $owner->notifications()->first()->id;

        $this->actingAs($other, 'sanctum')->patchJson("/api/notifications/{$notificationId}/read")->assertStatus(404);
        $this->actingAs($other, 'sanctum')->getJson('/api/notifications')->assertJsonPath('unread_count', 0);
    }

    public function test_account_status_reports_restriction_to_customer(): void
    {
        $user = $this->customer();
        $admin = $this->admin();

        $this->actingAs($admin, 'sanctum')->postJson('/api/admin/violations', [
            'user_id' => $user->user_id, 'category' => 'booking_abuse', 'severity' => 'medium',
            'description' => 'Spam.', 'level' => 2, 'reason' => 'Short restriction.', 'restriction_days' => 1,
        ]);

        $this->app['auth']->forgetGuards();
        $this->actingAs($user, 'sanctum')->getJson('/api/account/status')
            ->assertStatus(200)
            ->assertJsonPath('standing.state', 'restricted')
            ->assertJsonPath('standing.restriction.level', 2)
            ->assertJsonPath('violations.0.can_appeal', true);
    }
}
