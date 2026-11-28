<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('feedback_reports')) {
            Schema::create('feedback_reports', function (Blueprint $table) {
                $table->id('report_id');
                $table->foreignId('customer_id')->constrained('users', 'user_id');
                $table->foreignId('booking_id')->nullable()->constrained('bookings', 'booking_id');
                $table->string('category', 20);
                $table->unsignedTinyInteger('rating')->nullable();
                $table->string('subject', 150);
                $table->text('message');
                $table->string('status', 20)->default('pending');
                $table->foreignId('assigned_to')->nullable()->constrained('users', 'user_id');
                $table->text('admin_response')->nullable();
                $table->dateTime('responded_at')->nullable();
                $table->timestamps();

                $table->index(['status', 'created_at']);
                $table->index(['customer_id', 'created_at']);
                $table->index('assigned_to');
            });
        }

        if (!Schema::hasTable('feedback_report_actions')) {
            Schema::create('feedback_report_actions', function (Blueprint $table) {
                $table->id('action_id');
                $table->foreignId('report_id')->constrained('feedback_reports', 'report_id')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users', 'user_id');
                $table->string('action', 20);
                $table->string('from_status', 20)->nullable();
                $table->string('to_status', 20)->nullable();
                $table->text('note')->nullable();
                $table->boolean('is_internal')->default(false);
                $table->timestamp('created_at')->useCurrent();

                $table->index('report_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('feedback_report_actions');
        Schema::dropIfExists('feedback_reports');
    }
};
