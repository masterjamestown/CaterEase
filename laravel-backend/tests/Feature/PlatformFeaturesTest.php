<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\FeedbackReport;
use App\Models\Package;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PlatformFeaturesTest extends TestCase
{
    private function package(string $name, bool $active = true): Package
    {
        return Package::create([
            'name' => $name,
            'description' => "{$name} description.",
            'price_per_guest' => 500,
            'minimum_guests' => 10,
            'is_active' => $active,
        ]);
    }

    private function booking(User $customer, Package $package, string $status = 'pending', ?string $createdAt = null, float $total = 5000): Booking
    {
        $booking = Booking::create([
            'customer_id' => $customer->user_id,
            'package_id' => $package->package_id,
            'event_date' => '2027-06-' . str_pad((string) random_int(1, 28), 2, '0', STR_PAD_LEFT),
            'event_time' => '12:00:00',
            'guest_count' => 10,
            'venue' => 'Analytics Hall',
            'quoted_total' => $total,
            'status' => $status,
        ]);

        if ($createdAt) {
            $booking->forceFill(['created_at' => Carbon::parse($createdAt, 'Asia/Manila')])->save();
        }

        return $booking;
    }

    private function as(User $user)
    {
        $this->app['auth']->forgetGuards();
        return $this->actingAs($user, 'sanctum');
    }

    // ---- Feedback and reports -------------------------------------------------

    public function test_customer_submits_feedback_and_sees_only_public_history(): void
    {
        $customer = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $staff = User::factory()->staff()->create();

        $id = $this->as($customer)->postJson('/api/reports', [
            'category' => 'complaint', 'subject' => 'Food arrived late',
            'message' => 'The catering team arrived forty minutes late to our venue.',
        ])->assertStatus(201)->json('report.report_id');

        $this->assertSame('report_submitted', $admin->notifications()->first()->data['kind']);

        $this->as($admin)->patchJson("/api/admin/reports/{$id}", [
            'status' => 'under_review', 'assigned_to' => $staff->user_id,
            'note' => 'Check the driver schedule for that day.',
            'response' => 'We are sorry. We are looking into what happened.',
        ])->assertStatus(200)->assertJsonPath('report.assigned_to.user_id', $staff->user_id);

        $this->assertSame('report_assigned', $staff->notifications()->first()->data['kind']);
        $this->assertSame('report_update', $customer->notifications()->first()->data['kind']);

        $mine = $this->as($customer)->getJson('/api/reports/mine')->assertStatus(200);
        $mine->assertJsonPath('0.status', 'under_review')
            ->assertJsonPath('0.admin_response', 'We are sorry. We are looking into what happened.')
            ->assertJsonPath('0.customer', null)
            ->assertJsonPath('0.assigned_to', null);

        foreach ($mine->json('0.history') as $entry) {
            $this->assertFalse($entry['is_internal'], 'Customers never see internal notes.');
        }
    }

    public function test_feedback_validation_rules(): void
    {
        $customer = User::factory()->create();
        $other = User::factory()->create();
        $package = $this->package('Validation Package');
        $othersBooking = $this->booking($other, $package);

        $this->as($customer)->postJson('/api/reports', ['category' => 'feedback', 'subject' => 'Great', 'message' => 'Loved the food and the service.'])
            ->assertStatus(400)->assertJsonPath('error', 'Please include a rating with your feedback.');
        $this->as($customer)->postJson('/api/reports', ['category' => 'feedback', 'subject' => 'Great', 'message' => 'Loved the food and service.', 'rating' => 6])
            ->assertStatus(400);
        $this->as($customer)->postJson('/api/reports', ['category' => 'booking_issue', 'subject' => 'Wrong date', 'message' => 'My booking shows the wrong date.'])
            ->assertStatus(400);
        $this->as($customer)->postJson('/api/reports', [
            'category' => 'booking_issue', 'subject' => 'Wrong date', 'message' => 'My booking shows the wrong date.',
            'booking_id' => $othersBooking->booking_id,
        ])->assertStatus(400)->assertJsonPath('error', 'Select one of your own bookings.');
        $this->as($customer)->postJson('/api/reports', ['category' => 'feedback', 'subject' => 'Great', 'message' => 'Loved the food and service.', 'rating' => 5])
            ->assertStatus(201);

        $this->assertSame(1, FeedbackReport::count());
    }

    public function test_staff_only_manage_assigned_reports_and_cannot_reject(): void
    {
        $customer = User::factory()->create();
        $staff = User::factory()->staff()->create();
        $otherStaff = User::factory()->staff()->create();

        $report = FeedbackReport::create([
            'customer_id' => $customer->user_id, 'category' => 'suggestion', 'subject' => 'More vegan options',
            'message' => 'Please add more vegan dishes.', 'status' => 'under_review', 'assigned_to' => $staff->user_id,
        ]);

        $this->as($otherStaff)->getJson('/api/staff/reports')->assertStatus(200)->assertJsonCount(0);
        $this->as($otherStaff)->patchJson("/api/staff/reports/{$report->report_id}", ['status' => 'in_progress'])->assertStatus(404);

        $this->as($staff)->getJson('/api/staff/reports')->assertJsonCount(1);
        $this->as($staff)->patchJson("/api/staff/reports/{$report->report_id}", ['status' => 'rejected'])->assertStatus(400);
        $this->as($staff)->patchJson("/api/staff/reports/{$report->report_id}", ['status' => 'in_progress', 'note' => 'Talking to the chef.'])
            ->assertStatus(200)->assertJsonPath('report.status', 'in_progress');
        $this->as($staff)->patchJson("/api/staff/reports/{$report->report_id}", ['status' => 'resolved'])->assertStatus(200);
        $this->as($staff)->patchJson("/api/staff/reports/{$report->report_id}", ['note' => 'Late note'])->assertStatus(400);

        $this->assertSame(
            ['status_changed', 'internal_note', 'status_changed'],
            $report->actions()->pluck('action')->all()
        );
        $this->assertTrue((bool) $report->actions()->where('action', 'internal_note')->value('is_internal'));
    }

    public function test_admin_filters_reports_by_category_and_status(): void
    {
        $customer = User::factory()->create();
        $admin = User::factory()->admin()->create();
        foreach ([['complaint', 'pending'], ['complaint', 'resolved'], ['suggestion', 'pending']] as [$category, $status]) {
            FeedbackReport::create(['customer_id' => $customer->user_id, 'category' => $category, 'subject' => 'Subject',
                'message' => 'A message long enough.', 'status' => $status]);
        }

        $this->as($admin)->getJson('/api/admin/reports?category=complaint')->assertJsonCount(2, 'reports');
        $this->as($admin)->getJson('/api/admin/reports?category=complaint&status=pending')->assertJsonCount(1, 'reports');
        $this->as($customer)->getJson('/api/admin/reports')->assertStatus(403);
    }

    // ---- Featured packages and Top Picks ---------------------------------------

    public function test_admin_features_packages_and_discovery_shows_only_active_ones(): void
    {
        $admin = User::factory()->admin()->create();
        $visible = $this->package('Visible Feast');
        $hidden = $this->package('Hidden Feast', false);

        $this->as($admin)->patchJson("/api/admin/packages/{$visible->package_id}/featured", ['is_featured' => true])->assertStatus(200);
        $this->as($admin)->patchJson("/api/admin/packages/{$hidden->package_id}/featured", ['is_featured' => true])->assertStatus(200);
        $this->as($admin)->patchJson("/api/admin/packages/{$visible->package_id}/featured", ['is_featured' => 'yes'])->assertStatus(400);

        $this->app['auth']->forgetGuards();
        $discovery = $this->getJson('/api/packages/discovery')->assertStatus(200);
        $this->assertSame(['Visible Feast'], collect($discovery->json('featured'))->pluck('name')->all());

        $this->as($admin)->patchJson("/api/admin/packages/{$visible->package_id}/featured", ['is_featured' => false]);
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/packages/discovery')->assertJsonCount(0, 'featured');

        $customer = User::factory()->create();
        $this->as($customer)->patchJson("/api/admin/packages/{$visible->package_id}/featured", ['is_featured' => true])->assertStatus(403);
    }

    public function test_top_picks_rank_by_real_non_cancelled_bookings(): void
    {
        $customer = User::factory()->create();
        $a = $this->package('Alpha');
        $b = $this->package('Bravo');
        $c = $this->package('Charlie');
        $inactive = $this->package('Inactive', false);

        $this->booking($customer, $a);
        $this->booking($customer, $b, 'confirmed');
        $this->booking($customer, $b, 'completed');
        $this->booking($customer, $c, 'cancelled');
        $this->booking($customer, $c, 'cancelled');
        $this->booking($customer, $c, 'cancelled');
        $this->booking($customer, $inactive);
        $this->booking($customer, $inactive);
        $this->booking($customer, $inactive);
        $this->booking($customer, $a, 'confirmed', now()->subDays(200)->toDateTimeString());
        $this->booking($customer, $a, 'confirmed', now()->subDays(200)->toDateTimeString());

        $discovery = $this->getJson('/api/packages/discovery?window=90')->assertStatus(200);

        $this->assertSame(['Bravo', 'Alpha'], collect($discovery->json('top_picks'))->pluck('name')->all());
        $this->assertSame([2, 1], collect($discovery->json('top_picks'))->pluck('booking_count')->all());
        $this->assertSame(['Alpha', 'Bravo'], collect($discovery->json('popular'))->pluck('name')->all(), 'All-time ranking includes older bookings.');
        $this->assertNotContains('Charlie', collect($discovery->json('popular'))->pluck('name'));
        $this->assertNotContains('Inactive', collect($discovery->json('popular'))->pluck('name'));
    }

    public function test_top_picks_are_empty_without_bookings(): void
    {
        $this->package('Lonely');
        $this->getJson('/api/packages/discovery')->assertJsonCount(0, 'top_picks')->assertJsonCount(0, 'popular');
    }

    // ---- Staff booking details -------------------------------------------------

    public function test_staff_booking_list_includes_customer_contact_number(): void
    {
        $staff = User::factory()->staff()->create();
        $customer = User::factory()->create();
        $package = $this->package('Contact Package');
        $withNumber = $this->booking($customer, $package);
        $withNumber->forceFill(['contact_number' => '09171234567'])->save();
        $legacy = $this->booking($customer, $package);

        $rows = collect($this->as($staff)->getJson('/api/staff/bookings')->assertStatus(200)->json())->keyBy('booking_id');

        $this->assertSame('09171234567', $rows[$withNumber->booking_id]['contact_number']);
        $this->assertArrayHasKey('contact_number', $rows[$legacy->booking_id]);
        $this->assertNull($rows[$legacy->booking_id]['contact_number']);
    }

    // ---- Analytics ------------------------------------------------------------

    public function test_revenue_counts_only_paid_payments_once(): void
    {
        $this->travelTo(Carbon::parse('2026-12-15 12:00:00', 'Asia/Manila'));
        $admin = User::factory()->admin()->create();
        $customer = User::factory()->create();
        $package = $this->package('Revenue Package');

        $paid = $this->booking($customer, $package, 'confirmed', '2026-12-10 09:00:00', 10000);
        $refunded = $this->booking($customer, $package, 'cancelled', '2026-12-11 09:00:00', 7000);
        $this->booking($customer, $package, 'pending', '2026-12-12 09:00:00', 3000);
        $repaid = $this->booking($customer, $package, 'confirmed', '2026-12-13 09:00:00', 4000);

        Payment::create(['booking_id' => $paid->booking_id, 'amount' => 10000, 'payment_method' => 'Cash', 'status' => 'paid', 'paid_at' => '2026-12-10 10:00:00']);
        Payment::create(['booking_id' => $refunded->booking_id, 'amount' => 7000, 'payment_method' => 'Online', 'status' => 'refunded', 'paid_at' => '2026-12-11 10:00:00']);
        Payment::create(['booking_id' => $repaid->booking_id, 'amount' => 4000, 'payment_method' => 'Online', 'status' => 'refunded', 'paid_at' => '2026-12-13 10:00:00']);
        Payment::create(['booking_id' => $repaid->booking_id, 'amount' => 4000, 'payment_method' => 'Cash', 'status' => 'paid', 'paid_at' => '2026-12-13 11:00:00']);
        Payment::create(['booking_id' => $paid->booking_id, 'amount' => 999, 'payment_method' => 'Cash', 'status' => 'pending', 'paid_at' => null]);

        $response = $this->as($admin)->getJson('/api/admin/analytics?period=monthly')->assertStatus(200);

        $response->assertJsonPath('summary.revenue', 14000)
            ->assertJsonPath('summary.paid_transactions', 2)
            ->assertJsonPath('summary.refunded_amount', 11000)
            ->assertJsonPath('summary.total_bookings', 4)
            ->assertJsonPath('summary.cancelled', 1)
            ->assertJsonPath('period.from', '2026-12-01')
            ->assertJsonPath('period.to', '2026-12-31')
            ->assertJsonPath('top_packages_by_revenue.0.revenue', 14000);

        $this->assertSame(14000.0, (float) collect($response->json('trend'))->sum('revenue'));
        $this->assertSame(4, collect($response->json('trend'))->sum('bookings'));
    }

    public function test_period_filters_and_comparisons(): void
    {
        $this->travelTo(Carbon::parse('2026-12-15 12:00:00', 'Asia/Manila'));
        $admin = User::factory()->admin()->create();
        $customer = User::factory()->create();
        $package = $this->package('Period Package');

        $this->booking($customer, $package, 'pending', '2026-12-15 08:00:00');
        $this->booking($customer, $package, 'pending', '2026-12-15 23:59:00');
        $this->booking($customer, $package, 'completed', '2026-12-14 23:59:59');
        $this->booking($customer, $package, 'completed', '2026-11-20 10:00:00');

        $daily = $this->as($admin)->getJson('/api/admin/analytics?period=daily')->assertStatus(200);
        $daily->assertJsonPath('summary.total_bookings', 2)
            ->assertJsonPath('previous_summary.total_bookings', 1)
            ->assertJsonPath('changes.total_bookings', 100)
            ->assertJsonPath('period.granularity', 'hour');
        $this->assertCount(24, $daily->json('trend'));

        $this->as($admin)->getJson('/api/admin/analytics?period=weekly')->assertJsonPath('summary.total_bookings', 3)
            ->assertJsonPath('period.from', '2026-12-14');
        $this->as($admin)->getJson('/api/admin/analytics?period=yearly')->assertJsonPath('summary.total_bookings', 4)
            ->assertJsonPath('period.granularity', 'month');
        $this->as($admin)->getJson('/api/admin/analytics?period=custom&from=2026-11-01&to=2026-11-30')
            ->assertJsonPath('summary.completed', 1)->assertJsonPath('period.granularity', 'day');

        $this->as($admin)->getJson('/api/admin/analytics?period=custom&from=2026-12-10&to=2026-12-01')->assertStatus(400);
        $this->as($admin)->getJson('/api/admin/analytics?period=custom&from=2020-01-01&to=2026-12-01')->assertStatus(400);
        $this->as($admin)->getJson('/api/admin/analytics?period=hourly')->assertStatus(400);
    }

    public function test_staff_analytics_exclude_financial_data(): void
    {
        $this->travelTo(Carbon::parse('2026-12-15 12:00:00', 'Asia/Manila'));
        $staff = User::factory()->staff()->create();
        $customer = User::factory()->create();
        $package = $this->package('Staff View Package');
        $booking = $this->booking($customer, $package, 'confirmed', '2026-12-10 09:00:00');
        Payment::create(['booking_id' => $booking->booking_id, 'amount' => 5000, 'payment_method' => 'Cash', 'status' => 'paid', 'paid_at' => '2026-12-10 10:00:00']);

        $response = $this->as($staff)->getJson('/api/staff/analytics?period=monthly')->assertStatus(200);
        $response->assertJsonPath('includes_financials', false)
            ->assertJsonPath('summary.confirmed', 1)
            ->assertJsonMissingPath('summary.revenue')
            ->assertJsonMissingPath('top_packages_by_revenue')
            ->assertJsonMissingPath('customers')
            ->assertJsonMissingPath('trend.0.revenue');

        $this->as($staff)->getJson('/api/admin/analytics')->assertStatus(403);
        $this->as($customer)->getJson('/api/staff/analytics')->assertStatus(403);
    }
}
