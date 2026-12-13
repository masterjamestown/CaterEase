<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\FeedbackReportController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PackageController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\ViolationController;

Route::get('/health', function () {
    return response()->json(['status' => 'ok', 'backend' => 'laravel']);
});

Route::get('/packages', [PackageController::class, 'index']);
Route::get('/packages/discovery', [PackageController::class, 'discovery']);
Route::get('/testimonials', [FeedbackReportController::class, 'testimonials']);
// Service area for event addresses (public, like the packages list).
Route::get('/barangays', function () {
    return response()->json([
        'service_area' => config('caterease.service_area'),
        'barangays' => \App\Models\Barangay::orderBy('name')->get(['barangay_id', 'name']),
    ]);
});
Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:auth');
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:auth');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);
    Route::patch('/notifications/read-all', [NotificationController::class, 'markAllRead']);
    Route::patch('/notifications/{id}/read', [NotificationController::class, 'markRead']);

    Route::patch('/account/profile', [ProfileController::class, 'updateProfile']);
    Route::patch('/account/password', [ProfileController::class, 'changePassword'])->middleware('throttle:auth');

    Route::middleware('role:customer')->group(function () {
        Route::post('/bookings', [BookingController::class, 'store'])->middleware('throttle:bookings');
        Route::get('/bookings/mine', [BookingController::class, 'mine']);
        Route::get('/bookings/allowance', [BookingController::class, 'allowance']);
        Route::get('/bookings/rules', [BookingController::class, 'rules']);
        Route::patch('/bookings/{id}', [BookingController::class, 'update'])->whereNumber('id')->middleware('throttle:20,1');
        Route::patch('/bookings/{id}/cancel', [BookingController::class, 'cancel'])->whereNumber('id')->middleware('throttle:bookings');
        Route::post('/bookings/{id}/pay-online', [BookingController::class, 'payOnline'])->whereNumber('id')->middleware('throttle:bookings');

        Route::get('/account/status', [AccountController::class, 'status']);
        Route::post('/account/violations/{id}/appeal', [AccountController::class, 'appeal'])->whereNumber('id');

        Route::post('/reports', [FeedbackReportController::class, 'store'])->middleware('throttle:reports');
        Route::get('/reports/mine', [FeedbackReportController::class, 'mine']);
    });

    Route::middleware('role:staff,admin')->group(function () {
        Route::get('/staff/bookings', [StaffController::class, 'index']);
        Route::patch('/staff/bookings/{id}/status', [StaffController::class, 'updateStatus'])->whereNumber('id');
        Route::post('/staff/bookings/{id}/pay', [StaffController::class, 'pay'])->whereNumber('id');
        Route::post('/staff/bookings/{id}/refund', [StaffController::class, 'refund'])->whereNumber('id');
        Route::get('/staff/analytics', [AnalyticsController::class, 'show']);
    });

    Route::middleware('role:staff')->group(function () {
        Route::get('/staff/reports', [FeedbackReportController::class, 'staffIndex']);
        Route::patch('/staff/reports/{id}', [FeedbackReportController::class, 'staffUpdate'])->whereNumber('id');
    });

    Route::middleware('role:admin')->group(function () {
        Route::get('/admin/packages', [AdminController::class, 'packages']);
        Route::post('/admin/packages', [AdminController::class, 'createPackage']);
        Route::put('/admin/packages/{id}', [AdminController::class, 'updatePackage'])->whereNumber('id');
        Route::delete('/admin/packages/{id}', [AdminController::class, 'destroyPackage'])->whereNumber('id');
        Route::patch('/admin/packages/{id}/visibility', [AdminController::class, 'visibility'])->whereNumber('id');
        Route::patch('/admin/packages/{id}/featured', [AdminController::class, 'featured'])->whereNumber('id');
        Route::get('/admin/overview', [AdminController::class, 'overview']);
        Route::get('/admin/analytics', [AnalyticsController::class, 'show']);
        Route::get('/admin/users', [AdminController::class, 'users']);
        Route::patch('/admin/users/{id}/role', [AdminController::class, 'updateUserRole'])->whereNumber('id');
        Route::patch('/admin/users/{id}/status', [AdminController::class, 'updateUserStatus'])->whereNumber('id');
        Route::patch('/admin/users/{id}/booking-limit', [AdminController::class, 'updateUserBookingLimit'])->whereNumber('id');
        Route::delete('/admin/users/{id}', [AdminController::class, 'destroyUser'])->whereNumber('id');
        Route::post('/admin/users/{id}/reset-password', [ProfileController::class, 'adminResetPassword'])->whereNumber('id');

        Route::get('/admin/reports', [FeedbackReportController::class, 'adminIndex']);
        Route::patch('/admin/reports/{id}', [FeedbackReportController::class, 'adminUpdate'])->whereNumber('id');

        Route::get('/admin/violations', [ViolationController::class, 'index']);
        Route::post('/admin/violations', [ViolationController::class, 'store']);
        Route::patch('/admin/violations/{id}/review', [ViolationController::class, 'review'])->whereNumber('id');
        Route::patch('/admin/violations/{id}/lift', [ViolationController::class, 'lift'])->whereNumber('id');
        Route::patch('/admin/violations/{id}/appeal', [ViolationController::class, 'reviewAppeal'])->whereNumber('id');
    });
});
