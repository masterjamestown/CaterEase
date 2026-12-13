<?php

namespace App\Http\Controllers;

use App\Models\AccountViolation;
use App\Models\FeedbackReport;
use App\Models\FeedbackReportAction;
use App\Models\Package;
use App\Models\PackageMenuItem;
use App\Services\BookingAllowance;
use App\Services\MenuChoices;
use App\Models\Booking;
use App\Models\User;
use App\Support\Input;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminController extends Controller
{
    public function packages()
    {
        $packages = Package::with(['menuItems', 'courseChoices'])->withCount('bookings')->orderBy('package_id')->get();
        return response()->json($packages);
    }

    /**
     * Validates a package's menu: a list of { course, name } dishes.
     * Returns rows ready to insert, or an error message.
     */
    private function parseMenuItems(mixed $input): array|string
    {
        if (!is_array($input) || !array_is_list($input)) {
            return 'The menu must be a list of dishes.';
        }
        if (count($input) > PackageMenuItem::MAX_PER_PACKAGE) {
            return 'A package can list at most ' . PackageMenuItem::MAX_PER_PACKAGE . ' dishes.';
        }

        $rows = [];
        $seen = [];
        $order = array_fill_keys(PackageMenuItem::COURSES, 0);
        foreach ($input as $item) {
            if (!is_array($item)) {
                return 'Each dish needs a course and a name.';
            }
            $course = Input::text($item['course'] ?? null);
            $name = Input::text($item['name'] ?? null);
            if ($course === null || !in_array($course, PackageMenuItem::COURSES, true)) {
                return 'Choose a course (main, side, dessert or drink) for every dish.';
            }
            if ($name === null || mb_strlen($name) < 2 || mb_strlen($name) > 120) {
                return 'Each dish name must be 2 to 120 characters.';
            }
            $key = mb_strtolower($name);
            if (isset($seen[$key])) {
                return "\"{$name}\" is listed more than once in this menu.";
            }
            $seen[$key] = true;
            $isChoice = filter_var($item['is_choice'] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($isChoice === null) {
                return 'Mark each dish as included or as a customer pick.';
            }
            $rows[] = ['course' => $course, 'name' => $name, 'is_choice' => $isChoice, 'sort_order' => $order[$course]++];
        }

        return $rows;
    }

    /**
     * Reads menu_items and course_choices together, so the "choose N" counts
     * always match the dishes marked as customer picks. Returns null when the
     * request leaves the menu out, ['menu' => rows, 'limits' => counts], or
     * an error message.
     */
    private function parseMenu(Request $request): array|string|null
    {
        if (!$request->has('menu_items')) {
            return null;
        }
        $rows = $this->parseMenuItems($request->input('menu_items'));
        if (is_string($rows)) {
            return $rows;
        }
        $limits = MenuChoices::parseLimits($request->input('course_choices'), $rows);
        if (is_string($limits)) {
            return $limits;
        }

        return ['menu' => $rows, 'limits' => $limits];
    }

    /**
     * Replaces the menu. Bookings keep the dishes recorded when they were
     * made (booking_dishes), so changing a menu never changes a booking.
     */
    private function saveMenu(Package $package, array $menu): void
    {
        $package->menuItems()->delete();
        foreach ($menu['menu'] as $row) {
            $package->menuItems()->create($row);
        }
        $package->courseChoices()->delete();
        foreach ($menu['limits'] as $course => $count) {
            $package->courseChoices()->create(['course' => $course, 'choose_count' => $count]);
        }
    }

    public function createPackage(Request $request)
    {
        $name = Input::text($request->input('name'));
        $description = Input::text($request->input('description'));
        $price = Input::positiveNumber($request->input('price_per_guest'));
        $minGuests = Input::positiveInt($request->input('minimum_guests'));
        $maxGuestsInput = $request->input('maximum_guests');
        $maxGuests = Input::blank($maxGuestsInput) ? null : Input::positiveInt($maxGuestsInput);
        if (!Input::blank($maxGuestsInput) && $maxGuests === null) {
            return response()->json(['error' => 'Please enter valid package details.'], 400);
        }

        if ($name === null || $description === null || $price === null || $minGuests === null ||
            strlen($name) < 2 || strlen($name) > 120 || strlen($description) < 5 || strlen($description) > 4000 ||
            $price <= 0 || $price > 99999999 || $minGuests < 1 || $minGuests > 100000) {
            return response()->json(['error' => 'Please enter valid package details.'], 400);
        }

        // A minimum above the booking-wide guest limit would make the package unbookable.
        if ($minGuests > config('caterease.booking.max_guests')) {
            return response()->json(['error' => 'Minimum guests cannot be more than ' . config('caterease.booking.max_guests') . '.'], 400);
        }
        if ($maxGuests !== null && ($maxGuests < $minGuests || $maxGuests > config('caterease.booking.max_guests'))) {
            return response()->json(['error' => 'Maximum guests must be at least the minimum and at most ' . config('caterease.booking.max_guests') . '.'], 400);
        }

        $menu = $this->parseMenu($request) ?? ['menu' => [], 'limits' => []];
        if (is_string($menu)) {
            return response()->json(['error' => $menu], 400);
        }

        if (Package::where('name', $name)->exists()) {
            return response()->json(['error' => 'Package name already exists.'], 409);
        }

        $isHalal = $request->boolean('is_halal');

        try {
            $package = DB::transaction(function () use ($name, $description, $price, $minGuests, $maxGuests, $menu, $isHalal) {
                $package = Package::create([
                    'name' => $name,
                    'description' => $description,
                    'price_per_guest' => number_format($price, 2, '.', ''),
                    'minimum_guests' => $minGuests,
                    'maximum_guests' => $maxGuests,
                    'is_active' => 1,
                    'is_halal' => $isHalal,
                ]);
                $this->saveMenu($package, $menu);

                return $package;
            });
        } catch (QueryException $e) {
            if ((string) $e->getCode() === '23000') {
                return response()->json(['error' => 'Package name already exists.'], 409);
            }
            throw $e;
        }

        return response()->json(['package_id' => $package->package_id, 'message' => 'Package created.'], 201);
    }

    public function updatePackage(Request $request, $id)
    {
        $package = Package::find($id);
        if (!$package) {
            return response()->json(['error' => 'Package not found.'], 404);
        }

        $name = Input::text($request->input('name'));
        $description = Input::text($request->input('description'));
        $price = Input::positiveNumber($request->input('price_per_guest'));
        $minGuests = Input::positiveInt($request->input('minimum_guests'));
        $maxGuestsInput = $request->input('maximum_guests');
        $maxGuests = Input::blank($maxGuestsInput) ? null : Input::positiveInt($maxGuestsInput);
        if (!Input::blank($maxGuestsInput) && $maxGuests === null) {
            return response()->json(['error' => 'Please enter valid package details.'], 400);
        }

        if ($name === null || $description === null || $price === null || $minGuests === null ||
            strlen($name) < 2 || strlen($name) > 120 || strlen($description) < 5 || strlen($description) > 4000 ||
            $price <= 0 || $price > 99999999 || $minGuests < 1 || $minGuests > 100000) {
            return response()->json(['error' => 'Please enter valid package details.'], 400);
        }

        // A minimum above the booking-wide guest limit would make the package unbookable.
        if ($minGuests > config('caterease.booking.max_guests')) {
            return response()->json(['error' => 'Minimum guests cannot be more than ' . config('caterease.booking.max_guests') . '.'], 400);
        }
        if ($maxGuests !== null && ($maxGuests < $minGuests || $maxGuests > config('caterease.booking.max_guests'))) {
            return response()->json(['error' => 'Maximum guests must be at least the minimum and at most ' . config('caterease.booking.max_guests') . '.'], 400);
        }

        // Leaving menu_items out keeps the current menu; sending a list replaces it.
        $menu = $this->parseMenu($request);
        if (is_string($menu)) {
            return response()->json(['error' => $menu], 400);
        }

        if (Package::where('name', $name)->where('package_id', '!=', $package->package_id)->exists()) {
            return response()->json(['error' => 'Another package with this name already exists.'], 409);
        }

        // Leaving is_halal out keeps the current setting.
        $isHalal = $request->has('is_halal') ? $request->boolean('is_halal') : (bool) $package->is_halal;

        try {
            DB::transaction(function () use ($package, $name, $description, $price, $minGuests, $maxGuests, $menu, $isHalal) {
                $package->name = $name;
                $package->is_halal = $isHalal;
                $package->description = $description;
                $package->price_per_guest = number_format($price, 2, '.', '');
                $package->minimum_guests = $minGuests;
                $package->maximum_guests = $maxGuests;
                $package->save();

                if ($menu !== null) {
                    $this->saveMenu($package, $menu);
                }
            });
        } catch (QueryException $e) {
            if ((string) $e->getCode() === '23000') {
                return response()->json(['error' => 'Another package with this name already exists.'], 409);
            }
            throw $e;
        }

        return response()->json(['message' => 'Package updated successfully.']);
    }

    public function destroyPackage(Request $request, $id)
    {
        $package = Package::find($id);
        if (!$package) {
            return response()->json(['error' => 'Package not found.'], 404);
        }

        $hasBookings = Booking::where('package_id', $package->package_id)->exists();
        if ($hasBookings) {
            return response()->json(['error' => 'Cannot delete this package because it has existing bookings. Hide it instead.'], 400);
        }

        try {
            $package->delete();
        } catch (QueryException $e) {
            if ((string) $e->getCode() === '23000') {
                return response()->json(['error' => 'Cannot delete this package because it has existing bookings. Hide it instead.'], 400);
            }
            throw $e;
        }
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

        $upcomingEvents = Booking::with(['package', 'customer', 'barangay'])
            ->where('event_date', '>=', date('Y-m-d'))
            ->whereIn('status', ['pending', 'confirmed', 'in_preparation'])
            ->orderBy('event_date', 'asc')
            ->orderBy('event_time', 'asc')
            ->limit(5)
            ->get();

        $recentBookings = Booking::with(['package', 'customer', 'barangay'])
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get();

        $formatBooking = function($b) {
            return $b->addressFields() + [
                'booking_id' => $b->booking_id,
                'event_date' => $b->event_date,
                'event_time' => substr($b->event_time, 0, 5),
                'guest_count' => $b->guest_count,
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
                'max_bookings_per_date' => (int) ($user->max_bookings_per_date ?? 1),
                'status' => $user->status ?? 'active',
                'deactivated_at' => $user->deactivated_at?->format('Y-m-d H:i'),
                'account_status' => $user->isDeactivated() ? 'deactivated' : ($restricted[$user->user_id] ?? 'active'),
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

            if ($role === 'admin' && $user->isDeactivated()) {
                return response()->json(['error' => 'Reactivate this account before making it an admin.'], 400);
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

    /**
     * Set how many active bookings a customer may hold on one event date
     * (1 = the normal rule). Used when a customer asks, through a booking-issue
     * report, to book several caterings on the same day. The customer's daily
     * and pending booking limits rise to at least this number too.
     */
    public function updateUserBookingLimit(Request $request, $id)
    {
        $limit = $request->input('max_bookings_per_date');
        if (!is_int($limit) || $limit < 1 || $limit > BookingAllowance::MAX_PER_DATE) {
            return response()->json(['error' => 'Choose a whole number from 1 to ' . BookingAllowance::MAX_PER_DATE . '.'], 400);
        }

        $user = User::find($id);
        if (!$user) {
            return response()->json(['error' => 'User not found.'], 404);
        }
        if ($user->role !== 'customer') {
            return response()->json(['error' => 'Only customer accounts make bookings.'], 400);
        }

        $user->max_bookings_per_date = $limit;
        $user->save();

        return response()->json([
            'message' => $limit === 1
                ? 'Booking limit reset to 1 booking per date.'
                : "{$user->full_name} can now book up to {$limit} caterings on the same date.",
            'max_bookings_per_date' => $limit,
        ]);
    }

    /**
     * Deactivate or reactivate an account. The row is kept (only users.status
     * and the deactivated_* columns change), so bookings, payments and
     * history stay intact. Deactivating also signs the account out everywhere.
     */
    public function updateUserStatus(Request $request, $id)
    {
        $status = $request->input('status');
        if (!in_array($status, User::STATUSES, true)) {
            return response()->json(['error' => 'Choose active or deactivated.'], 400);
        }

        $user = User::find($id);
        if (!$user) {
            return response()->json(['error' => 'User not found.'], 404);
        }

        if ($status === 'deactivated') {
            if ($user->user_id === $request->user()->user_id) {
                return response()->json(['error' => 'You cannot deactivate your own account.'], 400);
            }
            if ($user->role === 'admin') {
                return response()->json(['error' => 'Admin accounts cannot be deactivated. Change the role first.'], 403);
            }
        }

        if (($user->status ?? 'active') === $status) {
            return response()->json([
                'message' => $status === 'deactivated' ? 'This account is already deactivated.' : 'This account is already active.',
                'status' => $status,
            ]);
        }

        DB::transaction(function () use ($user, $status, $request) {
            $user->fill([
                'status' => $status,
                'deactivated_at' => $status === 'deactivated' ? now() : null,
                'deactivated_by' => $status === 'deactivated' ? $request->user()->user_id : null,
            ])->save();

            if ($status === 'deactivated') {
                $user->tokens()->delete();
            }
        });

        return response()->json([
            'message' => $status === 'deactivated' ? 'Account deactivated.' : 'Account reactivated.',
            'status' => $status,
        ]);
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

        $targetId = $user->user_id;
        $hasBookings = Booking::where('customer_id', $targetId)->exists();
        if ($hasBookings) {
            return response()->json(['error' => 'Cannot delete this user because they have existing bookings.'], 400);
        }

        $hasHistory = AccountViolation::where('user_id', $targetId)
                ->orWhere('reviewed_by', $targetId)
                ->orWhere('lifted_by', $targetId)
                ->orWhere('appeal_reviewed_by', $targetId)
                ->exists()
            || FeedbackReport::where('customer_id', $targetId)->orWhere('assigned_to', $targetId)->exists()
            || FeedbackReportAction::where('user_id', $targetId)->exists();
        if ($hasHistory) {
            return response()->json(['error' => 'Cannot delete this user because they have feedback, report, or account-violation history.'], 400);
        }

        try {
            $user->delete();
        } catch (QueryException $e) {
            if ((string) $e->getCode() === '23000') {
                return response()->json(['error' => 'Cannot delete this user because they have related records.'], 400);
            }
            throw $e;
        }

        return response()->json(['message' => 'User deleted successfully.']);
    }
}