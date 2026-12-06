<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Customers choose some of their dishes.
 *
 * - package_menu_items.is_choice: the dish is one of the options the customer
 *   picks from. Other dishes are always included.
 * - PACKAGE_COURSE_CHOICES: how many options the customer picks in a course of
 *   a package ("choose 2 main courses"). One row per package and course.
 * - BOOKING_DISHES: the dishes a booking will be served, recorded when the
 *   customer books or edits it (always-included dishes plus their picks).
 *   Like quoted_total, this is what was agreed, so later menu changes do not
 *   alter it.
 *
 * Existing bookings get their package's current menu as their dishes, so
 * staff see a menu for every booking. Only adds tables, a column and rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('package_menu_items', 'is_choice')) {
            Schema::table('package_menu_items', function (Blueprint $table) {
                $table->boolean('is_choice')->default(false)->after('name');
            });
        }

        if (!Schema::hasTable('package_course_choices')) {
            Schema::create('package_course_choices', function (Blueprint $table) {
                $table->id('course_choice_id');
                $table->foreignId('package_id')->constrained('packages', 'package_id')->cascadeOnDelete();
                $table->string('course', 20);
                $table->unsignedTinyInteger('choose_count');
                $table->unique(['package_id', 'course'], 'uq_package_course_choices');
            });

            if (DB::getDriverName() === 'mysql') {
                DB::statement("ALTER TABLE `package_course_choices` ADD CONSTRAINT `chk_course_choices_course` CHECK (course IN ('main', 'side', 'dessert', 'drink'))");
                DB::statement('ALTER TABLE `package_course_choices` ADD CONSTRAINT `chk_course_choices_count` CHECK (choose_count >= 1)');
            }
        }

        if (!Schema::hasTable('booking_dishes')) {
            Schema::create('booking_dishes', function (Blueprint $table) {
                $table->id('booking_dish_id');
                // Bookings are never deleted (they are business records); if
                // one ever is, its dish list goes with it.
                $table->foreignId('booking_id')->constrained('bookings', 'booking_id')->cascadeOnDelete();
                $table->string('course', 20);
                $table->string('name', 120);
                $table->boolean('is_choice')->default(false);
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->unique(['booking_id', 'name'], 'uq_booking_dishes_name');
            });

            if (DB::getDriverName() === 'mysql') {
                DB::statement("ALTER TABLE `booking_dishes` ADD CONSTRAINT `chk_booking_dishes_course` CHECK (course IN ('main', 'side', 'dessert', 'drink'))");
            }

            // Existing bookings: their package's current menu (all dishes were fixed until now).
            DB::statement('
                INSERT INTO booking_dishes (booking_id, course, name, is_choice, sort_order)
                SELECT b.booking_id, m.course, m.name, 0, m.sort_order
                FROM bookings b
                JOIN package_menu_items m ON m.package_id = b.package_id
            ');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_dishes');
        Schema::dropIfExists('package_course_choices');
        if (Schema::hasColumn('package_menu_items', 'is_choice')) {
            Schema::table('package_menu_items', function (Blueprint $table) {
                $table->dropColumn('is_choice');
            });
        }
    }
};
