<?php

namespace App\Http\Controllers;

use App\Models\AccountViolation;
use App\Models\FeedbackReport;
use App\Models\FeedbackReportAction;
use App\Models\Package;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminController extends Controller
{
    public function packages()
    {
        $packages = Package::withCount('bookings')->orderBy('package_id')->get();
        return response()->json($packages);
    }

    public function createPackage(Request $request)
    {
        $name = trim($request->input('name', ''));
        $description = trim($request->input('description', ''));
        $price = (float) $request->input('price_per_guest');
        $minGuests = (int) $request->input('minimum_guests');
        $maxGuestsInput = $request->input('maximum_guests');
        $maxGuests = $maxGuestsInput === null || $maxGuestsInput === '' ? null : (int) $maxGuestsInput;
        // A minimum above the booking-wide guest limit would make the package unbookable.
        if ($minGuests > config('caterease.booking.max_guests')) {
            return response()->json(['error' => 'Minimum guests cannot be more than ' . config('caterease.booking.max_guests') . '.'], 400);
        }
        if ($maxGuests !== null && ($maxGuests < $minGuests || $maxGuests > config('caterease.booking.max_guests'))) {
            return response()->json(['error' => 'Maximum guests must be at least the minimum and at most ' . config('caterease.booking.max_guests') . '.'], 400);
        }

        if (strlen($name) < 2 || strlen($name) > 120 || strlen($description) < 5 || strlen($description) > 4000 ||
            $price <= 0 || $price > 99999999 || $minGuests < 1 || $minGuests > 100000) {
            return response()->json(['error' => 'Please enter valid package details.'], 400);
        }

        if (Package::where('name', $name)->exists()) {
            return response()->json(['error' => 'Package name already exists.'], 409);
        }

        $package = Package::create([
            'name' => $name,
            'description' => $description,
            'price_per_guest' => number_format($price, 2, '.', ''),
            'minimum_guests' => $minGuests,
            'maximum_guests' => $maxGuests,
            'is_active' => 1
        ]);

        return response()->json(['package_id' => $package->package_id, 'message' => 'Package created.'], 201);
    }

    public function updatePackage(Request $request, $id)
    {
        $package = Package::find($id);
        if (!$package) {
            return response()->json(['error' => 'Package not found.'], 404);
        }

        $name = trim($request->input('name', ''));
        $description = trim($request->input('description', ''));
        $price = (float) $request->input('price_per_guest');
        $minGuests = (int) $request->input('minimum_guests');
        $maxGuestsInput = $request->input('maximum_guests');
        $maxGuests = $maxGuestsInput === null || $maxGuestsInput === '' ? null : (int) $maxGuestsInput;
        // A minimum above the booking-wide guest limit would make the package unbookable.
        if ($minGuests > config('caterease.booking.max_guests')) {
            return response()->json(['error' => 'Minimum guests cannot be more than ' . config('caterease.booking.max_guests') . '.'], 400);
        }
        if ($maxGuests !== null && ($maxGuests < $minGuests || $maxGuests > config('caterease.booking.max_guests'))) {
            return response()->json(['error' => 'Maximum guests must be at least the minimum and at most ' . config('caterease.booking.max_guests') . '.'], 400);
        }

        if (strlen($name) < 2 || strlen($name) > 120 || strlen($description) < 5 || strlen($description) > 4000 ||
            $price <= 0 || $price > 99999999 || $minGuests < 1 || $minGuests > 100000) {
            return response()->json(['error' => 'Please enter valid package details.'], 400);
        }

        if (Package::where('name', $name)->where('package_id', '!=', $id)->exists()) {
            return response()->json(['error' => 'Another package with this name already exists.'], 409);
        }

        $package->name = $name;
        $package->description = $description;
        $package->price_per_guest = number_format($price, 2, '.', '');
        $package->minimum_guests = $minGuests;
        $package->maximum_guests = $maxGuests;
        $package->save();

        return response()->json(['message' => 'Package updated successfully.']);
    }

    public function destroyPackage(Request $request, $id)
    {
        $package = Package::find($id);
        if (!$package) {
            return response()->json(['error' => 'Package not found.'], 404);
        }

        $hasBookings = Booking::where('package_id', $id)->exists();
        if ($hasBookings) {
            return response()->json(['error' => 'Cannot delete this package because it has existing bookings. Hide it instead.'], 400);
        }

        $package->delete();
        return response()->json(['message' => 'Package deleted successfully.']);
    }

    public function visibility(Request $request, $id)
    {
        $isActive = $request->input('is_active');
        if (!is_bool($isActive)) {
            return response()->json(['error' => 'Invalid package update.'], 400);
        }

        $package = Package::find($id);
        if (!$package) {
            return response()->json(['error' => 'Package not found.'], 404);
        }

        $package->is_active = $isActive ? 1 : 0;
        $package->save();

        return response()->json(['message' => 'Package availability updated.']);
    }

    public function featured(Request $request, $id)
    {
        $isFeatured = $request->input('is_featured');
        if (!is_bool($isFeatured)) {
            return response()->json(['error' => 'Invalid featured update.'], 400);
        }

        $package = Package::find($id);
        if (!$package) {
            return response()->json(['error' => 'Package not found.'], 404);
        }

        $package->is_featured = $isFeatured;
        $package->featured_at = $isFeatured ? now() : null;
        $package->save();

        return response()->json([
            'message' => $isFeatured
                ? ($package->is_active ? 'Package added to Featured.' : 'Package marked as featured. It will appear once it is visible to customers.')
                : 'Package removed from Featured.',
        ]);
    }

    public function overview()
    {
        $summary = DB::selectOne("
            SELECT
                COUNT(*) AS total_bookings,
                COALESCE(SUM(status = 'pending'), 0) AS pending_bookings,
                COALESCE(SUM(event_date >= ? AND status IN ('pending', 'confirmed', 'in_preparation')), 0) AS upcoming_events,
                COALESCE(SUM(CASE WHEN status IN ('confirmed', 'in_preparation', 'completed') THEN quoted_total ELSE 0 END), 0) AS confirmed_booking_value,
                (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE status = 'paid') AS total_collected_revenue,
                (SELECT COUNT(*) FROM packages WHERE is_active = 1) AS active_packages,
                (SELECT COUNT(*) FROM users WHERE role = 'customer') AS total_customers
            FROM bookings
        ", [date('Y-m-d')]); // app timezone "today", not MySQL's CURDATE()

        $statusBreakdown = DB::select("
            SELECT status, COUNT(*) AS total
            FROM bookings
            GROUP BY status
            ORDER BY CASE status
                WHEN 'pending' THEN 1 WHEN 'confirmed' THEN 2 WHEN 'in_preparation' THEN 3
                WHEN 'completed' THEN 4 WHEN 'cancelled' THEN 5 ELSE 6 END
        ");

        $upcomingEvents = Booking::with(['package', 'customer'])
            ->where('event_date', '>=', date('Y-m-d'))
            ->whereIn('status', ['pending', 'confirmed', 'in_preparation'])
            ->orderBy('event_date', 'asc')
            ->orderBy('event_time', 'asc')
            ->limit(5)
            ->get();

        $recentBookings = Booking::with(['package', 'customer'])
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get();

        $formatBooking = function($b) {
            return [
                'booking_id' => $b->booking_id,
                'event_date' => $b->event_date,
                'event_time' => substr($b->event_time, 0, 5),
                'guest_count' => $b->guest_count,
                'venue' => $b->venue,
                'special_requests' => $b->special_requests,
                'quoted_total' => number_format((float)$b->quoted_total, 2, '.', ''),
                'status' => $b->status,
                'package_name' => $b->package ? $b->package->name : null,
                'full_name' => $b->customer ? $b->customer->full_name : null,
                'email' => $b->customer ? $b->customer->email : null,
            ];
        };

        return response()->json([
            'summary' => $summary,
            'statusBreakdown' => $statusBreakdown,
            'upcomingEvents' => $upcomingEvents->map($formatBooking),
            'recentBookings' => $recentBookings->map($formatBooking)
        ]);
    }

    public function users()
    {
        $users = User::orderBy('role', 'asc')->orderBy('full_name', 'asc')->get();
        
        $restricted = AccountViolation::activeRestriction()
            ->get(['user_id', 'action'])
            ->groupBy('user_id')
            ->map(fn ($rows) => $rows->contains('action', 'suspension') ? 'suspended' : 'restricted');

        $formattedUsers = $users->map(function ($user) use ($restricted) {
            return [
                'user_id' => $user->user_id,
                'full_name' => $user->full_name,
                'email' => $user->email,
                'role' => $user->role,
                'created_at' => $user->created_at ? $user->created_at->format('Y-m-d') : null,
                'account_status' => $restricted[$user->user_id] ?? 'active',
            ];
        });

        return response()->json($formattedUsers);
    }

    public function updateUserRole(Request $request, $id)
    {
        $role = $request->input('role');
        $allowedRoles = ['customer', 'staff', 'admin'];

        if (!in_array($role, $allowedRoles)) {
            return response()->json(['error' => 'Invalid role.'], 400);
        }

        if ($id == $request->user()->user_id && $role !== 'admin') {
            return response()->json(['error' => 'You cannot demote yourself.'], 400);
        }

        return DB::transaction(function () use ($request, $id, $role) {
            $lockedUsers = User::where('role', 'admin')
                ->orWhere('user_id', $id)
                ->lockForUpdate()
                ->get();

            $user = $lockedUsers->firstWhere('user_id', (int) $id);
            if (!$user) {
                return response()->json(['error' => 'User not found.'], 404);
            }

            if ($user->role === 'admin' && $role !== 'admin') {
                if ($user->user_id === $request->user()->user_id) {
                    return response()->json(['error' => 'You cannot demote yourself.'], 400);
                }

                $adminCount = $lockedUsers->where('role', 'admin')->count();
                if ($adminCount <= 1) {
                    return response()->json(['error' => 'Cannot demote the last remaining administrator.'], 400);
                }
            }

            $user->role = $role;
            $user->save();

            return response()->json(['message' => 'User role updated successfully.']);
        }, 3);
    }

    public function destroyUser(Request $request, $id)
    {
        $user = User::find($id);
        
        if (!$user) {
            return response()->json(['error' => 'User not found.'], 404);
        }

        if ($user->role === 'admin') {
            return response()->json(['error' => 'Admin accounts cannot be deleted.'], 403);
        }

        if ($user->user_id === $request->user()->user_id) {
            return response()->json(['error' => 'You cannot delete your own account.'], 400);
        }

        $hasBookings = Booking::where('customer_id', $id)->exists();
        if ($hasBookings) {
            return response()->json(['error' => 'Cannot delete this user because they have existing bookings.'], 400);
        }

        $hasHistory = AccountViolation::where('user_id', $id)
                ->orWhere('reviewed_by', $id)
                ->orWhere('lifted_by', $id)
                ->orWhere('appeal_reviewed_by', $id)
                ->exists()
            || FeedbackReport::where('customer_id', $id)->orWhere('assigned_to', $id)->exists()
            || FeedbackReportAction::where('user_id', $id)->exists();
        if ($hasHistory) {
            return response()->json(['error' => 'Cannot delete this user because they have feedback, report, or account-violation history.'], 400);
        }

        $user->delete();

        return response()->json(['message' => 'User deleted successfully.']);
    }
}