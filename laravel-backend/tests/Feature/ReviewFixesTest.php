<?php

namespace Tests\Feature;

use App\Models\AccountViolation;
use App\Models\Booking;
use App\Models\FeedbackReport;
use App\Models\Package;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ReviewFixesTest extends TestCase
{
    private Package $package;

    protected function setUp(): void
    {
        parent::setUp();
        // Tuesday, Dec 1 2026, 10:00 Manila. Notice period 3 days -> earliest Dec 4.
        $this->travelTo(Carbon::parse('2026-12-01 10:00:00', 'Asia/Manila'));
        $this->package = Package::create([
            'name' => 'Review Package', 'description' => 'Package for review fixes.',
            'price_per_guest' => 500, 'minimum_guests' => 20, 'maximum_guests' => 150, 'is_active' => true,
        ]);
    }

    private function as(User $user)
    {
        $this->app['auth']->forgetGuards();
        return $this->actingAs($user, 'sanctum');
    }

    private function payload(array $over = []): array
    {
        return array_merge([
            'package_id' => $this->package->package_id,
            'event_date' => '2026-12-10',
            'event_time' => '12:00',
            'guest_count' => 30,
            'venue' => 'Review Hall',
            'barangay_id' => 1,
            'street_address' => '12 Pilar Street',
            'contact_number' => '09171234567',
        ], $over);
    }

    // ---- Booking validation ----------------------------------------------------

    public function test_invalid_phone_numbers_are_rejected_and_valid_ones_normalized(): void
    {
        $customer = User::factory()->create();

        foreach (['call me!', '12345', '0917123456', '08171234567'] as $bad) {
            $this->as($customer)->postJson('/api/bookings', $this->payload(['contact_number' => $bad]))
                ->assertStatus(400)
                ->assertJsonPath('error', 'Enter a valid Philippine mobile number, for example 09171234567.');
        }

        $id = $this->as($customer)->postJson('/api/bookings', $this->payload(['contact_number' => '+63 917-123-4567']))
            ->assertStatus(201)->json('booking_id');
        $this->assertSame('09171234567', Booking::find($id)->contact_number);
    }

    public function test_bookings_need_the_notice_period_and_a_real_date(): void
    {
        $customer = User::factory()->create();

        $this->as($customer)->postJson('/api/bookings', $this->payload(['event_date' => '2026-12-01', 'event_time' => '09:00']))
            ->assertStatus(400)->assertJsonPath('error', "Bookings need at least 3 days' notice. The earliest date you can book is Dec 4, 2026.");
        $this->as($customer)->postJson('/api/bookings', $this->payload(['event_date' => '2026-12-03']))->assertStatus(400);
        $this->as($customer)->postJson('/api/bookings', $this->payload(['event_date' => '2027-02-30']))
            ->assertStatus(400)->assertJsonPath('error', 'Please choose a real calendar date.');
        $this->as($customer)->postJson('/api/bookings', $this->payload(['event_date' => '2028-01-01']))->assertStatus(400);

        $this->as($customer)->postJson('/api/bookings', $this->payload(['event_date' => '2026-12-04']))->assertStatus(201);
    }

    public function test_event_time_must_be_within_service_hours(): void
    {
        $customer = User::factory()->create();

        $this->as($customer)->postJson('/api/bookings', $this->payload(['event_time' => '05:30']))->assertStatus(400)
            ->assertJsonPath('error', 'Events must start between 6:00 AM and 10:00 PM.');
        $this->as($customer)->postJson('/api/bookings', $this->payload(['event_time' => '22:30']))->assertStatus(400);
        $this->as($customer)->postJson('/api/bookings', $this->payload(['event_time' => '22:00']))->assertStatus(201);
    }

    public function test_guest_count_respects_global_and_package_maximums(): void
    {
        $customer = User::factory()->create();

        $this->as($customer)->postJson('/api/bookings', $this->payload(['guest_count' => 100000]))->assertStatus(400);
        $this->as($customer)->postJson('/api/bookings', $this->payload(['guest_count' => 151]))->assertStatus(400)
            ->assertJsonPath('error', 'This package serves at most 150 guests.');
        $this->as($customer)->postJson('/api/bookings', $this->payload(['guest_count' => 150]))->assertStatus(201);
    }

    public function test_different_customers_can_book_the_same_event_date(): void
    {
        // There is no system-wide cap per event date; only per-customer limits apply.
        for ($i = 0; $i < 6; $i++) {
            $this->as(User::factory()->create())->postJson('/api/bookings', $this->payload())->assertStatus(201);
        }

        $this->assertSame(6, Booking::where('event_date', '2026-12-10')->where('status', 'pending')->count());
    }

    public function test_booking_rules_endpoint_reports_limits(): void
    {
        $this->as(User::factory()->create())->getJson('/api/bookings/rules')
            ->assertStatus(200)
            ->assertJsonPath('earliest_date', '2026-12-04')
            ->assertJsonPath('earliest_time', '06:00')
            ->assertJsonPath('cancellation_cutoff_days', 3);
    }

    // ---- Editing pending bookings ----------------------------------------------

    public function test_customer_can_edit_a_pending_unpaid_booking_and_quote_is_recalculated(): void
    {
        $customer = User::factory()->create();
        $id = $this->as($customer)->postJson('/api/bookings', $this->payload())->json('booking_id');

        $this->as($customer)->patchJson("/api/bookings/{$id}", $this->payload([
            'event_date' => '2026-12-12', 'guest_count' => 40, 'venue' => 'New Hall',
        ]))->assertStatus(200)->assertJsonPath('booking.quoted_total', '23000.00');

        $booking = Booking::find($id);
        $this->assertSame(40, (int) $booking->guest_count);
        $this->assertSame('New Hall', $booking->venue);

        $this->as($customer)->getJson('/api/bookings/allowance')->assertJsonPath('allowance.used', 1);
    }

    public function test_confirmed_paid_or_foreign_bookings_cannot_be_edited(): void
    {
        $customer = User::factory()->create();
        $other = User::factory()->create();
        $id = $this->as($customer)->postJson('/api/bookings', $this->payload())->json('booking_id');

        $this->as($other)->patchJson("/api/bookings/{$id}", $this->payload())->assertStatus(404);

        Payment::create(['booking_id' => $id, 'amount' => 15000, 'payment_method' => 'Online', 'status' => 'paid', 'paid_at' => now()]);
        $this->as($customer)->patchJson("/api/bookings/{$id}", $this->payload(['guest_count' => 40]))->assertStatus(400);

        Booking::find($id)->update(['status' => 'confirmed']);
        $this->as($customer)->patchJson("/api/bookings/{$id}", $this->payload(['guest_count' => 40]))->assertStatus(400);
    }

    public function test_same_date_edits_are_allowed_inside_the_notice_window_until_the_day_before(): void
    {
        $customer = User::factory()->create();
        $id = $this->as($customer)->postJson('/api/bookings', $this->payload(['event_date' => '2026-12-04']))->json('booking_id');

        // Dec 2: two days before the Friday Dec 4 event, inside the 3-day notice window.
        $this->travelTo(Carbon::parse('2026-12-02 09:00:00', 'Asia/Manila'));
        $this->as($customer)->patchJson("/api/bookings/{$id}", $this->payload([
            'event_date' => '2026-12-04', 'event_time' => '15:00', 'guest_count' => 40, 'venue' => 'Closer Hall',
        ]))->assertStatus(200)->assertJsonPath('booking.quoted_total', '20000.00')->assertJsonPath('booking.event_time', '15:00');

        // Dec 3: the day before is the last day for online edits; moving the date still needs 3 days' notice.
        $this->travelTo(Carbon::parse('2026-12-03 18:00:00', 'Asia/Manila'));
        $this->as($customer)->patchJson("/api/bookings/{$id}", $this->payload(['event_date' => '2026-12-04', 'venue' => 'Final Hall']))
            ->assertStatus(200);
        $this->as($customer)->patchJson("/api/bookings/{$id}", $this->payload(['event_date' => '2026-12-05']))
            ->assertStatus(400)->assertJsonPath('error', "Bookings need at least 3 days' notice. The earliest date you can book is Dec 6, 2026.");

        // Dec 4: on the event day nothing can be changed online, including the date.
        $this->travelTo(Carbon::parse('2026-12-04 08:00:00', 'Asia/Manila'));
        foreach (['2026-12-04', '2026-12-20'] as $date) {
            $this->as($customer)->patchJson("/api/bookings/{$id}", $this->payload(['event_date' => $date]))
                ->assertStatus(400)
                ->assertJsonPath('error', 'Bookings can only be changed online until the day before the event. Please submit a booking problem report.');
        }

        $booking = Booking::find($id);
        $this->assertSame('Final Hall', $booking->venue);
        $this->assertSame('2026-12-04', substr((string) $booking->event_date, 0, 10));
    }

    public function test_another_customers_booking_is_reported_as_not_found(): void
    {
        $customer = User::factory()->create();
        $other = User::factory()->create();
        $id = $this->as($customer)->postJson('/api/bookings', $this->payload())->json('booking_id');

        $this->as($other)->patchJson("/api/bookings/{$id}/cancel")->assertStatus(404)->assertJsonPath('error', 'Booking not found.');
        $this->as($other)->postJson("/api/bookings/{$id}/pay-online")->assertStatus(404)->assertJsonPath('error', 'Booking not found.');

        $this->assertSame('pending', Booking::find($id)->status);
        $this->assertSame(0, Payment::where('booking_id', $id)->count());
    }

    public function test_guest_count_and_package_must_be_whole_numbers(): void
    {
        $customer = User::factory()->create();

        foreach (['35abc', '35.5', '1e2', true] as $bad) {
            $this->as($customer)->postJson('/api/bookings', $this->payload(['guest_count' => $bad]))
                ->assertStatus(400)->assertJsonPath('error', 'Please provide valid event details.');
        }
        $this->as($customer)->postJson('/api/bookings', $this->payload(['package_id' => $this->package->package_id . 'abc']))
            ->assertStatus(400);

        $this->as($customer)->postJson('/api/bookings', $this->payload(['guest_count' => '35']))->assertStatus(201);
        $this->assertSame(1, Booking::count());
    }

    public function test_non_text_values_are_rejected_without_a_server_error(): void
    {
        $customer = User::factory()->create();

        foreach (['venue' => [], 'contact_number' => ['0917'], 'special_requests' => ['a' => 1], 'event_date' => ['2026-12-10']] as $field => $value) {
            $this->as($customer)->postJson('/api/bookings', $this->payload([$field => $value]))
                ->assertStatus(400)->assertJsonPath('error', 'Please provide valid event details.');
        }
        $this->assertSame(0, Booking::count());
    }

    public function test_text_limits_count_characters_not_bytes(): void
    {
        $customer = User::factory()->create();

        // Two characters (four bytes) is still too short for a venue.
        $this->as($customer)->postJson('/api/bookings', $this->payload(['venue' => 'Ññ']))->assertStatus(400);

        // 200 accented characters (400 bytes) fit the 255-character venue limit,
        // and 600 accented characters (1,200 bytes) fit the 1,000-character requests limit.
        $this->as($customer)->postJson('/api/bookings', $this->payload([
            'venue' => str_repeat('ñ', 200), 'special_requests' => str_repeat('é', 600),
        ]))->assertStatus(201);
    }

    public function test_booking_actions_are_rate_limited_per_customer(): void
    {
        $customer = User::factory()->create();

        for ($i = 0; $i < 10; $i++) {
            $this->as($customer)->postJson('/api/bookings', $this->payload(['guest_count' => 0]))->assertStatus(400);
        }
        $this->as($customer)->postJson('/api/bookings', $this->payload())->assertStatus(429);
        $this->as($customer)->patchJson('/api/bookings/999/cancel')->assertStatus(429);

        // The limit is per customer, not shared.
        $this->as(User::factory()->create())->postJson('/api/bookings', $this->payload())->assertStatus(201);
    }

    // ---- Cancellation policy ---------------------------------------------------

    public function test_confirmed_booking_cannot_be_cancelled_online_inside_cutoff(): void
    {
        $customer = User::factory()->create();
        $id = $this->as($customer)->postJson('/api/bookings', $this->payload(['event_date' => '2026-12-04']))->json('booking_id');
        Booking::find($id)->update(['status' => 'confirmed']);

        // Dec 2: two days before the Dec 4 event, inside the 3-day cutoff.
        $this->travelTo(Carbon::parse('2026-12-02 09:00:00', 'Asia/Manila'));
        $this->as($customer)->patchJson("/api/bookings/{$id}/cancel")->assertStatus(400);
        $this->assertSame('confirmed', Booking::find($id)->status);

        // Exactly 3 days before the event is still allowed.
        $this->travelTo(Carbon::parse('2026-12-01 10:00:00', 'Asia/Manila'));
        $third = $this->as($customer)->postJson('/api/bookings', $this->payload(['event_date' => '2026-12-05']))->json('booking_id');
        Booking::find($third)->update(['status' => 'confirmed']);
        $this->travelTo(Carbon::parse('2026-12-02 09:00:00', 'Asia/Manila'));
        $this->as($customer)->patchJson("/api/bookings/{$third}/cancel")->assertStatus(200);
    }

    public function test_pending_booking_can_be_cancelled_any_time_before_the_event(): void
    {
        $customer = User::factory()->create();
        $id = $this->as($customer)->postJson('/api/bookings', $this->payload(['event_date' => '2026-12-04']))->json('booking_id');

        $this->as($customer)->patchJson("/api/bookings/{$id}/cancel")->assertStatus(200)->assertJsonPath('refund_pending', false);
    }

    public function test_cancelling_a_paid_booking_flags_refund_to_staff_and_admins(): void
    {
        $customer = User::factory()->create();
        $staff = User::factory()->staff()->create();
        $admin = User::factory()->admin()->create();
        $id = $this->as($customer)->postJson('/api/bookings', $this->payload())->json('booking_id');
        $this->as($customer)->postJson("/api/bookings/{$id}/pay-online")->assertStatus(200);

        $this->as($customer)->patchJson("/api/bookings/{$id}/cancel")
            ->assertStatus(200)->assertJsonPath('refund_pending', true);

        $this->assertSame('refund_needed', $staff->notifications()->first()->data['kind']);
        $this->assertSame('refund_needed', $admin->notifications()->first()->data['kind']);
    }

    // ---- Notifications for booking changes ------------------------------------

    public function test_customer_is_notified_of_payment_status_changes_and_refund(): void
    {
        $customer = User::factory()->create();
        $staff = User::factory()->staff()->create();
        $id = $this->as($customer)->postJson('/api/bookings', $this->payload())->json('booking_id');

        $this->as($customer)->postJson("/api/bookings/{$id}/pay-online")->assertStatus(200);
        $this->assertSame('pending', Booking::find($id)->status, 'Paying online must not skip staff review.');

        $this->as($staff)->patchJson("/api/staff/bookings/{$id}/status", ['status' => 'confirmed'])->assertStatus(200);
        $this->as($staff)->patchJson("/api/staff/bookings/{$id}/status", ['status' => 'cancelled'])->assertStatus(200);
        $this->as($staff)->postJson("/api/staff/bookings/{$id}/refund")->assertStatus(200);

        $kinds = $customer->notifications()->get()->pluck('data.kind')->all();
        $this->assertContains('booking_payment', $kinds);
        $this->assertContains('booking_refund', $kinds);
        $titles = $customer->notifications()->get()->pluck('data.title')->all();
        $this->assertContains("Booking #{$id} confirmed", $titles);
        $this->assertContains("Booking #{$id} was cancelled", $titles);
    }

    public function test_cash_payment_notifies_customer(): void
    {
        $customer = User::factory()->create();
        $staff = User::factory()->staff()->create();
        $id = $this->as($customer)->postJson('/api/bookings', $this->payload())->json('booking_id');

        $this->as($staff)->postJson("/api/staff/bookings/{$id}/pay")->assertStatus(200);
        $this->assertSame('booking_payment', $customer->notifications()->first()->data['kind']);
    }

    // ---- Account self-service --------------------------------------------------

    public function test_user_can_update_name_and_change_password(): void
    {
        $user = User::factory()->create(['password_hash' => bcrypt('OldPass123')]);
        $current = $user->createToken('current');
        $user->createToken('other-device');

        $this->withHeader('Authorization', "Bearer {$current->plainTextToken}")
            ->patchJson('/api/account/profile', ['full_name' => 'Renamed Customer'])
            ->assertStatus(200)->assertJsonPath('user.full_name', 'Renamed Customer');

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', "Bearer {$current->plainTextToken}")
            ->patchJson('/api/account/password', ['current_password' => 'wrong', 'new_password' => 'NewPass123'])
            ->assertStatus(400);
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', "Bearer {$current->plainTextToken}")
            ->patchJson('/api/account/password', ['current_password' => 'OldPass123', 'new_password' => 'onlyletters'])
            ->assertStatus(400);
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', "Bearer {$current->plainTextToken}")
            ->patchJson('/api/account/password', ['current_password' => 'OldPass123', 'new_password' => 'NewPass123'])
            ->assertStatus(200);

        $this->assertSame(1, $user->tokens()->count(), 'Other sessions are signed out; this one stays.');
        $this->assertTrue(password_verify('NewPass123', $user->fresh()->password_hash));
    }

    public function test_staff_can_also_change_their_own_password(): void
    {
        $staff = User::factory()->staff()->create(['password_hash' => bcrypt('StaffPass1')]);
        $this->as($staff)->patchJson('/api/account/password', ['current_password' => 'StaffPass1', 'new_password' => 'StaffPass2'])
            ->assertStatus(200);
    }

    public function test_admin_resets_a_forgotten_password(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = User::factory()->create(['email' => 'forgot@example.com']);
        $customer->createToken('stale');

        $temporary = $this->as($admin)->postJson("/api/admin/users/{$customer->user_id}/reset-password")
            ->assertStatus(200)->json('temporary_password');

        $this->assertSame(0, $customer->tokens()->count());
        $this->assertSame('password_reset', $customer->notifications()->first()->data['kind']);

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/auth/login', ['email' => 'forgot@example.com', 'password' => $temporary])->assertStatus(200);

        $this->as($admin)->postJson("/api/admin/users/{$admin->user_id}/reset-password")->assertStatus(400);
        $this->as($customer)->postJson("/api/admin/users/{$admin->user_id}/reset-password")->assertStatus(403);
    }

    public function test_invalid_token_returns_401_even_without_json_accept_header(): void
    {
        // Browsers' fetch() does not send Accept: application/json by default.
        $this->get('/api/auth/me', ['Authorization' => 'Bearer 99|not-a-real-token'])
            ->assertStatus(401)
            ->assertJsonPath('message', 'Unauthenticated.');

        $this->get('/api/account/status')->assertStatus(401);
    }

    public function test_admin_can_set_package_maximum_guests(): void
    {
        $admin = User::factory()->admin()->create();

        $this->as($admin)->putJson("/api/admin/packages/{$this->package->package_id}", [
            'name' => 'Review Package', 'description' => 'Updated description.', 'price_per_guest' => 500,
            'minimum_guests' => 20, 'maximum_guests' => 10,
        ])->assertStatus(400);

        $this->as($admin)->putJson("/api/admin/packages/{$this->package->package_id}", [
            'name' => 'Review Package', 'description' => 'Updated description.', 'price_per_guest' => 500,
            'minimum_guests' => 20, 'maximum_guests' => 80,
        ])->assertStatus(200);

        $this->assertSame(80, $this->package->fresh()->maximum_guests);
    }

    public function test_package_minimum_guests_cannot_exceed_the_booking_limit(): void
    {
        $admin = User::factory()->admin()->create();
        $details = ['description' => 'Large event package.', 'price_per_guest' => 500];

        $this->as($admin)->postJson('/api/admin/packages', $details + ['name' => 'Too Large', 'minimum_guests' => 2001])
            ->assertStatus(400)->assertJsonPath('error', 'Minimum guests cannot be more than 2000.');
        $this->assertFalse(Package::where('name', 'Too Large')->exists());

        $this->as($admin)->putJson("/api/admin/packages/{$this->package->package_id}", $details + [
            'name' => 'Review Package', 'minimum_guests' => 2001,
        ])->assertStatus(400)->assertJsonPath('error', 'Minimum guests cannot be more than 2000.');
        $this->assertSame(20, $this->package->fresh()->minimum_guests);

        $this->as($admin)->postJson('/api/admin/packages', $details + ['name' => 'Grand Hall', 'minimum_guests' => 2000])
            ->assertStatus(201);
    }

    // ---- Staff completion rule and feedback rate limit -------------------------

    public function test_booking_can_be_marked_completed_only_from_the_event_day(): void
    {
        $customer = User::factory()->create();
        $staff = User::factory()->staff()->create();
        $id = $this->as($customer)->postJson('/api/bookings', $this->payload(['event_date' => '2026-12-04']))->json('booking_id');

        foreach (['confirmed', 'in_preparation'] as $status) {
            $this->as($staff)->patchJson("/api/staff/bookings/{$id}/status", ['status' => $status])->assertStatus(200);
        }

        // Dec 3: the day before the event.
        $this->travelTo(Carbon::parse('2026-12-03 20:00:00', 'Asia/Manila'));
        $this->as($staff)->patchJson("/api/staff/bookings/{$id}/status", ['status' => 'completed'])
            ->assertStatus(400)->assertJsonPath('error', 'A booking can be marked completed on or after its event date.');
        $this->assertSame('in_preparation', Booking::find($id)->status);
        $this->assertSame(0, $customer->notifications()->where('data->kind', 'booking_status')->where('data->status', 'completed')->count());

        // Dec 4: the event day.
        $this->travelTo(Carbon::parse('2026-12-04 08:00:00', 'Asia/Manila'));
        $this->as($staff)->patchJson("/api/staff/bookings/{$id}/status", ['status' => 'completed'])->assertStatus(200);
        $this->assertSame('completed', Booking::find($id)->status);
    }

    public function test_feedback_submissions_are_rate_limited_per_customer(): void
    {
        $customer = User::factory()->create();
        $valid = ['category' => 'suggestion', 'subject' => 'Menu idea', 'message' => 'Please add a vegetarian set.'];

        for ($i = 0; $i < 5; $i++) {
            $this->as($customer)->postJson('/api/reports', $valid)->assertStatus(201);
        }
        $this->as($customer)->postJson('/api/reports', $valid)->assertStatus(429);
        $this->assertSame(5, FeedbackReport::count());

        // Another customer is not affected, and the limit resets after a minute.
        $this->as(User::factory()->create())->postJson('/api/reports', $valid)->assertStatus(201);
        $this->travel(61)->seconds();
        $this->as($customer)->postJson('/api/reports', $valid)->assertStatus(201);
    }

    // ---- Who did what on a violation -------------------------------------------

    public function test_lifting_and_appeal_reviews_keep_who_confirmed_the_violation(): void
    {
        $confirmer = User::factory()->admin()->create(['full_name' => 'Admin Ana']);
        $other = User::factory()->admin()->create(['full_name' => 'Admin Ben']);
        $customer = User::factory()->create();
        $issue = ['user_id' => $customer->user_id, 'category' => 'booking_abuse', 'severity' => 'medium',
            'description' => 'Repeated fake bookings.', 'reason' => 'Confirmed from the booking log.'];

        // Ana restricts; Ben rejects the appeal, then lifts the restriction.
        $first = $this->as($confirmer)->postJson('/api/admin/violations', $issue + ['level' => 2])->assertStatus(201)->json('violation.violation_id');
        $this->as($customer)->postJson("/api/account/violations/{$first}/appeal", ['message' => 'I booked for two real events.'])->assertStatus(200);
        $this->as($other)->patchJson("/api/admin/violations/{$first}/appeal", ['decision' => 'reject', 'response' => 'The log shows otherwise.'])->assertStatus(200);
        $this->as($other)->patchJson("/api/admin/violations/{$first}/lift", ['reason' => 'Customer called and explained.'])->assertStatus(200);

        $v = AccountViolation::find($first);
        $this->assertSame($confirmer->user_id, (int) $v->reviewed_by);
        $this->assertSame($other->user_id, (int) $v->appeal_reviewed_by);
        $this->assertSame($other->user_id, (int) $v->lifted_by);

        // Ana restricts again; Ben accepts the appeal, which lifts it.
        $second = $this->as($confirmer)->postJson('/api/admin/violations', $issue + ['level' => 3])->json('violation.violation_id');
        $this->as($customer)->postJson("/api/account/violations/{$second}/appeal", ['message' => 'This was a misunderstanding.'])->assertStatus(200);
        $this->as($other)->patchJson("/api/admin/violations/{$second}/appeal", ['decision' => 'accept', 'response' => 'Accepted after review.'])
            ->assertStatus(200)
            ->assertJsonPath('violation.reviewer', 'Admin Ana')
            ->assertJsonPath('violation.lifted_by', 'Admin Ben')
            ->assertJsonPath('violation.appeal_reviewed_by', 'Admin Ben');

        // The lifting admin's history blocks deleting that account, as reviewers' does.
        $this->as($confirmer)->patchJson("/api/admin/users/{$other->user_id}/role", ['role' => 'staff'])->assertStatus(200);
        $this->as($confirmer)->deleteJson("/api/admin/users/{$other->user_id}")->assertStatus(400);
        $this->assertNotNull(User::find($other->user_id));
    }

    // ---- Malformed input on the other endpoints -----------------------------

    public function test_lists_sent_instead_of_text_are_rejected_on_auth_and_account_endpoints(): void
    {
        $this->postJson('/api/auth/register', ['full_name' => [], 'email' => 'list@example.com', 'password' => 'password1'])
            ->assertStatus(400);
        $this->postJson('/api/auth/login', ['email' => ['a@example.com'], 'password' => 'password1'])
            ->assertStatus(400)->assertJsonPath('error', 'Enter your email and password.');

        $customer = User::factory()->create();
        $this->as($customer)->patchJson('/api/account/profile', ['full_name' => ['Juan']])->assertStatus(400);

        $violation = AccountViolation::create([
            'user_id' => $customer->user_id, 'category' => 'other', 'description' => 'Test notice.',
            'severity' => 'low', 'level' => 1, 'source' => 'admin', 'status' => 'suspected', 'action' => 'none',
        ]);
        $this->as($customer)->postJson("/api/account/violations/{$violation->violation_id}/appeal", ['message' => ['x']])
            ->assertStatus(400);
        $this->assertNull($violation->fresh()->appeal_status);
    }

    public function test_feedback_rejects_lists_and_partial_numbers(): void
    {
        $customer = User::factory()->create();
        $booking = $this->as($customer)->postJson('/api/bookings', $this->payload())->json('booking_id');
        $valid = ['category' => 'complaint', 'subject' => 'Late setup', 'message' => 'The setup started late.'];

        // Submissions are limited to 5 a minute; step the clock so this test only checks validation.
        $submit = function (array $body) use ($customer) {
            $this->travel(61)->seconds();
            return $this->as($customer)->postJson('/api/reports', $body);
        };

        foreach ([['subject' => []], ['message' => ['x']], ['booking_id' => [(string) $booking]], ['booking_id' => $booking . 'abc']] as $bad) {
            $submit(array_merge($valid, $bad))->assertStatus(400);
        }
        foreach (['4.5', '4abc', [5], 6] as $rating) {
            $submit(array_merge($valid, ['category' => 'feedback', 'rating' => $rating]))->assertStatus(400);
        }
        $this->assertSame(0, FeedbackReport::count());

        $submit(array_merge($valid, ['booking_id' => (string) $booking]))->assertStatus(201);
        $submit(array_merge($valid, ['category' => 'feedback', 'rating' => '4']))->assertStatus(201);
        $this->assertSame([null, 4], FeedbackReport::orderBy('report_id')->pluck('rating')->all());
    }

    public function test_admin_and_staff_endpoints_reject_lists_without_a_server_error(): void
    {
        $admin = User::factory()->admin()->create();
        $staff = User::factory()->staff()->create();
        $customer = User::factory()->create();
        $violation = AccountViolation::create([
            'user_id' => $customer->user_id, 'category' => 'other', 'description' => 'Test notice.',
            'severity' => 'low', 'level' => 1, 'source' => 'admin', 'status' => 'suspected', 'action' => 'none',
        ]);
        $report = FeedbackReport::create([
            'customer_id' => $customer->user_id, 'category' => 'complaint', 'subject' => 'Late setup',
            'message' => 'The setup started late.', 'status' => 'pending', 'assigned_to' => $staff->user_id,
        ]);

        $issue = ['user_id' => $customer->user_id, 'category' => 'other', 'severity' => 'low', 'description' => 'Rude to staff.', 'level' => 1, 'reason' => 'Reviewed the call log.'];
        foreach ([['category' => ['other']], ['description' => []], ['reason' => []], ['level' => '2abc'], ['level' => 2, 'restriction_days' => '5abc']] as $bad) {
            $this->as($admin)->postJson('/api/admin/violations', array_merge($issue, $bad))->assertStatus(400);
        }
        $this->as($admin)->patchJson("/api/admin/violations/{$violation->violation_id}/review", ['decision' => 'dismiss', 'reason' => []])->assertStatus(400);
        $this->as($admin)->patchJson("/api/admin/violations/{$violation->violation_id}/lift", ['reason' => ['x']])->assertStatus(400);
        $this->as($admin)->patchJson("/api/admin/violations/{$violation->violation_id}/appeal", ['decision' => 'accept', 'response' => []])->assertStatus(400);
        $this->as($admin)->getJson('/api/admin/violations?status[]=active')->assertStatus(200);
        $this->assertSame('suspected', $violation->fresh()->status);

        $this->as($admin)->patchJson("/api/admin/reports/{$report->report_id}", ['response' => ['x']])->assertStatus(400);
        $this->as($admin)->patchJson("/api/admin/reports/{$report->report_id}", ['note' => []])->assertStatus(400);
        $this->as($admin)->patchJson("/api/admin/reports/{$report->report_id}", ['assigned_to' => [(string) $staff->user_id]])->assertStatus(400);
        $this->as($admin)->getJson('/api/admin/reports?from[]=2026-12-01')->assertStatus(200);
        $this->as($staff)->patchJson("/api/staff/reports/{$report->report_id}", ['note' => ['x']])->assertStatus(400);
        $this->assertNull($report->fresh()->admin_response);

        $this->as($admin)->getJson('/api/admin/analytics?date[]=2026-12-01')->assertStatus(400);
        $this->as($admin)->getJson('/api/admin/analytics?period=custom&from[]=2026-12-01&to=2026-12-31')->assertStatus(400);
        $this->as($admin)->getJson('/api/admin/analytics?period[]=daily')->assertStatus(400);
        $this->as($admin)->getJson('/api/admin/analytics?period=daily&date=2026-12-01')->assertStatus(200);
    }
}
