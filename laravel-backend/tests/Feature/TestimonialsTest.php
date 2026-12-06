<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\FeedbackReport;
use App\Models\Package;
use App\Models\User;
use Tests\TestCase;

class TestimonialsTest extends TestCase
{
    private function report(User $customer, array $over = []): FeedbackReport
    {
        return FeedbackReport::create(array_merge([
            'customer_id' => $customer->user_id,
            'category' => 'feedback',
            'rating' => 5,
            'subject' => 'Wonderful food',
            'message' => 'Everything was delicious and on time.',
            'status' => 'resolved',
        ], $over));
    }

    public function test_only_resolved_feedback_rated_four_or_more_is_public(): void
    {
        $customer = User::factory()->create(['full_name' => 'Maria Clara Santos']);

        $shown = $this->report($customer, ['subject' => 'Shown five', 'rating' => 5]);
        $this->report($customer, ['subject' => 'Shown four', 'rating' => 4]);
        $this->report($customer, ['subject' => 'Three stars', 'rating' => 3]);
        $this->report($customer, ['subject' => 'Not reviewed yet', 'status' => 'pending']);
        $this->report($customer, ['subject' => 'Being reviewed', 'status' => 'under_review']);
        $this->report($customer, ['subject' => 'Rejected one', 'status' => 'rejected']);
        $this->report($customer, ['subject' => 'A complaint', 'category' => 'complaint', 'rating' => 5]);

        $response = $this->getJson('/api/testimonials')->assertOk();

        $this->assertSame(['Shown five', 'Shown four'], array_column($response->json(), 'headline'));
        $response->assertJsonPath('0.report_id', $shown->report_id);
        $response->assertJsonPath('0.review', 'Everything was delicious and on time.');
        $response->assertJsonPath('0.rating', 5);
    }

    public function test_customers_appear_as_first_name_and_last_initial_without_contact_details(): void
    {
        $customer = User::factory()->create([
            'full_name' => '  maria clara  santos ',
            'email' => 'maria.private@example.com',
        ]);
        $package = Package::create([
            'name' => 'Testimonial Package', 'description' => 'For testimonials.',
            'price_per_guest' => 500, 'minimum_guests' => 20, 'is_active' => true,
        ]);
        $booking = Booking::create([
            'customer_id' => $customer->user_id, 'package_id' => $package->package_id,
            'event_date' => '2026-12-20', 'event_time' => '12:00:00', 'guest_count' => 30,
            'venue' => 'Private Hall', 'contact_number' => '09171234567', 'quoted_total' => 15000, 'status' => 'completed',
        ]);
        $this->report($customer, ['booking_id' => $booking->booking_id]);

        $single = User::factory()->create(['full_name' => 'Cher']);
        $this->report($single, ['subject' => 'One name only', 'rating' => 4]);

        $response = $this->getJson('/api/testimonials')->assertOk();

        $response->assertJsonPath('0.author', 'maria S.');
        $response->assertJsonPath('0.package_id', $package->package_id);
        $response->assertJsonPath('0.package_name', 'Testimonial Package');
        $response->assertJsonPath('1.author', 'Cher');
        $response->assertJsonPath('1.package_id', null);

        $body = $response->getContent();
        $this->assertStringNotContainsString('maria.private@example.com', $body);
        $this->assertStringNotContainsString('santos', $body);
        $this->assertStringNotContainsString('Private Hall', $body);
        $this->assertSame(
            ['report_id', 'headline', 'review', 'rating', 'author', 'package_id', 'package_name'],
            array_keys($response->json('0'))
        );
    }

    public function test_at_most_nine_testimonials_highest_rated_first(): void
    {
        $customer = User::factory()->create();
        foreach (range(1, 6) as $i) {
            $this->report($customer, ['subject' => "Four {$i}", 'rating' => 4]);
        }
        foreach (range(1, 6) as $i) {
            $this->report($customer, ['subject' => "Five {$i}", 'rating' => 5]);
        }

        $ratings = array_column($this->getJson('/api/testimonials')->assertOk()->json(), 'rating');

        $this->assertCount(9, $ratings);
        $this->assertSame([5, 5, 5, 5, 5, 5, 4, 4, 4], $ratings);
    }

    public function test_admin_report_list_includes_the_average_rating(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create();

        $this->actingAs($admin, 'sanctum')->getJson('/api/admin/reports')
            ->assertOk()
            ->assertJsonPath('rating_summary.average', null)
            ->assertJsonPath('rating_summary.count', 0);

        $this->report($customer, ['rating' => 5]);
        $this->report($customer, ['rating' => 4]);
        $this->report($customer, ['rating' => 4, 'status' => 'pending']);
        $this->report($customer, ['category' => 'complaint', 'rating' => null]);

        $this->actingAs($admin, 'sanctum')->getJson('/api/admin/reports')
            ->assertOk()
            ->assertJsonPath('rating_summary.average', 4.33)
            ->assertJsonPath('rating_summary.count', 3);
    }
}
