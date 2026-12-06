<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Package;
use App\Models\PackageMenuItem;

/**
 * The customer's dish picks for a booking. A package's menu has dishes that
 * are always included and, in some courses, options the customer picks a set
 * number of ("choose 2 main courses").
 */
class MenuChoices
{
    /**
     * Checks the picked dish IDs against the package's menu and returns the
     * dishes the booking will be served: ['dishes' => rows] or ['error' => message].
     */
    public static function resolve(Package $package, mixed $input): array
    {
        $items = $package->menuItems()->get();
        $limits = $package->courseChoices()->pluck('choose_count', 'course')->all();

        if ($input === null || $input === '') {
            $input = [];
        }
        if (!is_array($input) || !array_is_list($input)) {
            return ['error' => 'Please choose your dishes from the package menu.'];
        }

        $picked = [];
        foreach ($input as $value) {
            $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false || isset($picked[$id])) {
                return ['error' => 'Please choose your dishes from the package menu.'];
            }
            $picked[$id] = true;
        }

        $options = $items->filter(fn ($item) => $item->is_choice && isset($limits[$item->course]))->keyBy('menu_item_id');
        foreach (array_keys($picked) as $id) {
            if (!$options->has($id)) {
                return ['error' => 'One of the dishes you chose is no longer on this package\'s menu. Please choose again.'];
            }
        }

        foreach ($limits as $course => $count) {
            $chosen = $options->filter(fn ($item) => $item->course === $course && isset($picked[$item->menu_item_id]))->count();
            if ($chosen !== $count) {
                return ['error' => 'Please choose ' . $count . ' ' . self::courseLabel($course, $count) . '.'];
            }
        }

        $dishes = $items
            // Always-included dishes, plus the options the customer picked.
            ->filter(fn ($item) => !$options->has($item->menu_item_id) || isset($picked[$item->menu_item_id]))
            ->values()
            ->map(fn ($item) => [
                'course' => $item->course,
                'name' => $item->name,
                'is_choice' => $options->has($item->menu_item_id),
                'sort_order' => $item->sort_order,
            ])
            ->all();

        return ['dishes' => $dishes];
    }

    /** Replaces the dishes recorded for a booking. */
    public static function save(Booking $booking, array $dishes): void
    {
        $booking->dishes()->delete();
        foreach ($dishes as $dish) {
            $booking->dishes()->create($dish);
        }
    }

    public static function courseLabel(string $course, int $count): string
    {
        $labels = [
            'main' => ['main course', 'main courses'],
            'side' => ['side', 'sides'],
            'dessert' => ['dessert', 'desserts'],
            'drink' => ['drink', 'drinks'],
        ];

        return $labels[$course][$count === 1 ? 0 : 1] ?? $course;
    }

    /**
     * Validates an admin's "choose N" settings against a menu's rows.
     * $input maps course => count. Returns course => count or an error message.
     * A course with option dishes must have a count of at least 1 and fewer
     * than its options (otherwise there is nothing to choose).
     */
    public static function parseLimits(mixed $input, array $menuRows): array|string
    {
        if ($input === null || $input === '') {
            $input = [];
        }
        if (!is_array($input)) {
            return 'The dish choices must list a number per course.';
        }

        $optionCounts = [];
        foreach ($menuRows as $row) {
            if (!empty($row['is_choice'])) {
                $optionCounts[$row['course']] = ($optionCounts[$row['course']] ?? 0) + 1;
            }
        }

        $limits = [];
        foreach ($optionCounts as $course => $options) {
            $count = filter_var($input[$course] ?? null, FILTER_VALIDATE_INT);
            $label = self::courseLabel($course, 2);
            if ($options < 2) {
                return "Mark at least 2 {$label} as customer picks, or none.";
            }
            if ($count === false || $count < 1 || $count >= $options) {
                return "For {$label}, customers must choose between 1 and " . ($options - 1) . " of the {$options} options.";
            }
            $limits[$course] = $count;
        }

        foreach (array_keys($input) as $course) {
            if (!in_array($course, PackageMenuItem::COURSES, true)) {
                return 'Unknown course in dish choices.';
            }
        }

        return $limits;
    }
}
