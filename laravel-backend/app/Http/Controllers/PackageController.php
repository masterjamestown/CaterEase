<?php

namespace App\Http\Controllers;

use App\Models\Package;
use Illuminate\Http\Request;

class PackageController extends Controller
{
    private const TOP_PICK_WINDOWS = [30, 90, 365];
    private const SECTION_SIZE = 4;

    public function index()
    {
        $packages = Package::with(['menuItems', 'courseChoices'])->where('is_active', 1)->orderBy('package_id')->get();
        return response()->json($packages);
    }

    /**
     * Landing-page sections built from real data only:
     * - featured: active packages an admin marked as featured
     * - top_picks: active packages ranked by non-cancelled bookings in the last N days
     * - popular: active packages ranked by all-time non-cancelled bookings
     * Packages without any qualifying bookings are never ranked.
     */
    public function discovery(Request $request)
    {
        $window = (int) $request->query('window', 90);
        if (!in_array($window, self::TOP_PICK_WINDOWS, true)) {
            $window = 90;
        }

        $featured = Package::with(['menuItems', 'courseChoices'])->where('is_active', 1)
            ->where('is_featured', true)
            ->orderByDesc('featured_at')
            ->orderBy('package_id')
            ->get();

        $ranked = function (?int $days) {
            return Package::with(['menuItems', 'courseChoices'])->where('is_active', 1)
                ->withCount(['bookings as booking_count' => function ($q) use ($days) {
                    $q->where('status', '!=', 'cancelled');
                    if ($days) {
                        $q->where('created_at', '>=', now()->subDays($days)->startOfDay());
                    }
                }])
                ->orderByDesc('booking_count')
                ->orderBy('package_id')
                ->get()
                ->filter(fn ($p) => $p->booking_count > 0)
                ->take(self::SECTION_SIZE)
                ->values();
        };

        return response()->json([
            'featured' => $featured,
            'top_picks' => $ranked($window),
            'popular' => $ranked(null),
            'window_days' => $window,
            'available_windows' => self::TOP_PICK_WINDOWS,
        ]);
    }
}
