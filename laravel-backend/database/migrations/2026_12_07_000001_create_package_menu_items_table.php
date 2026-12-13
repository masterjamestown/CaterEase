<?php

use Database\Seeders\PackageMenuSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PACKAGE_MENU_ITEMS: the dishes a package includes (one package has many
 * dishes). Deleting a package deletes its menu. A dish name appears at most
 * once per package.
 *
 * After creating the table, packages that match a sample package by name and
 * have no menu yet get its sample menu. It only inserts: existing data is
 * never changed or removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('package_menu_items')) {
            Schema::create('package_menu_items', function (Blueprint $table) {
                $table->id('menu_item_id');
                $table->foreignId('package_id')->constrained('packages', 'package_id')->cascadeOnDelete();
                $table->string('course', 20);
                $table->string('name', 120);
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->unique(['package_id', 'name'], 'uq_package_menu_items_name');
            });

            // MySQL 8.0.16+ enforces CHECK; the in-memory SQLite test database skips it.
            if (DB::getDriverName() === 'mysql') {
                DB::statement("ALTER TABLE `package_menu_items` ADD CONSTRAINT `chk_menu_items_course` CHECK (course IN ('main', 'side', 'dessert', 'drink'))");
            }
        }

        PackageMenuSeeder::fillMissingMenus();
    }

    public function down(): void
    {
        Schema::dropIfExists('package_menu_items');
    }
};
