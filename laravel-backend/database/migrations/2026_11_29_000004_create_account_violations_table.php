<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('account_violations')) {
            return;
        }

        Schema::create('account_violations', function (Blueprint $table) {
            $table->id('violation_id');
            $table->foreignId('user_id')->constrained('users', 'user_id');
            $table->string('category', 40);
            $table->text('description');
            $table->string('severity', 10)->default('low');
            $table->unsignedTinyInteger('level')->default(1);
            $table->string('source', 12);
            $table->string('status', 12)->default('suspected');
            $table->string('action', 24)->default('none');
            $table->text('action_reason')->nullable();
            $table->dateTime('restriction_expires_at')->nullable();
            $table->dateTime('restriction_lifted_at')->nullable();
            $table->text('lift_reason')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users', 'user_id');
            $table->dateTime('reviewed_at')->nullable();
            $table->uuid('notification_id')->nullable();
            $table->text('appeal_message')->nullable();
            $table->string('appeal_status', 12)->nullable();
            $table->dateTime('appeal_submitted_at')->nullable();
            $table->text('appeal_response')->nullable();
            $table->dateTime('appeal_reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['user_id', 'category', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_violations');
    }
};
