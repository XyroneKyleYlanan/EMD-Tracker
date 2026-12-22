<?php

use App\Http\Controllers\Api\AnalyticsController;
use App\Http\Controllers\Api\AssistantController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\BuildingController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DepartmentController;
use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\Api\EventController;
use App\Http\Controllers\Api\NightlyController;
use App\Http\Controllers\Api\PasswordResetController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ScheduleController;
use App\Http\Controllers\Api\TaskController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\VenueController;
use Illuminate\Support\Facades\Route;

Route::get('/ping', function () {
    return response()->json([
        'message' => 'pong',
        'app' => config('app.name'),
        'time' => now()->toIso8601String(),
    ]);
});

Route::get('/nightly', NightlyController::class);

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::middleware('throttle:password')->group(function () {
    Route::post('/forgot-password', [PasswordResetController::class, 'send']);
    Route::post('/reset-password', [PasswordResetController::class, 'reset']);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/change-password', [AuthController::class, 'changePassword']);

    Route::middleware('role:admin')->get('/dashboard/admin', [DashboardController::class, 'admin']);
    Route::middleware('role:admin,officer')->get('/dashboard/officer', [DashboardController::class, 'officer']);
    Route::middleware('role:staff')->get('/dashboard/staff', [DashboardController::class, 'staff']);

    // Everyone signed in, other departments included. The schedule gives them a short version.
    Route::get('/schedule', [ScheduleController::class, 'index']);
    Route::get('/venues', [VenueController::class, 'index']);
    Route::get('/departments', [DepartmentController::class, 'index']);
    Route::get('/bookings', [BookingController::class, 'index']);
    Route::get('/availability', [BookingController::class, 'availability']);
    Route::get('/event-clashes', [EventController::class, 'clashes'])->middleware('role:admin,department');

    Route::post('/assistant', AssistantController::class)->middleware('throttle:assistant');

    // Departments book, change and back out; the EMD answers.
    Route::middleware(['role:department', 'throttle:booking'])->group(function () {
        Route::post('/bookings', [BookingController::class, 'store']);
        Route::post('/bookings/{booking}/change', [BookingController::class, 'change']);
        Route::post('/bookings/{booking}/cancel', [BookingController::class, 'cancel']);
    });
    Route::middleware('role:admin,officer')->group(function () {
        Route::post('/bookings/{booking}/approve', [BookingController::class, 'approve']);
        Route::post('/bookings/{booking}/decline', [BookingController::class, 'decline']);
        Route::post('/bookings/{booking}/choose', [BookingController::class, 'choose']);
    });

    // The EMD only: its events, tasks, files and reports are never open to other departments.
    Route::middleware('role:admin,officer,staff')->group(function () {
        Route::get('/events', [EventController::class, 'index']);
        Route::get('/events/{event}', [EventController::class, 'show']);
        Route::get('/events/{event}/tasks', [TaskController::class, 'index']);
        Route::get('/events/{event}/documents', [DocumentController::class, 'index']);
        Route::get('/events/{event}/report', [ReportController::class, 'event']);
        Route::get('/documents/{document}/download', [DocumentController::class, 'download']);

        Route::get('/my-tasks', [TaskController::class, 'myTasks']);
        Route::patch('/tasks/{task}/status', [TaskController::class, 'updateStatus']);
    });

    Route::middleware('role:admin,officer')->group(function () {
        Route::get('/analytics', [AnalyticsController::class, 'index']);
        Route::get('/schedule/export', [ScheduleController::class, 'export']);
        Route::post('/events/{event}/tasks', [TaskController::class, 'store']);
        Route::put('/tasks/{task}', [TaskController::class, 'update']);
        Route::patch('/tasks/{task}', [TaskController::class, 'update']);
        Route::delete('/tasks/{task}', [TaskController::class, 'destroy']);
        Route::post('/events/{event}/documents', [DocumentController::class, 'store']);
        Route::get('/users', [UserController::class, 'index']);
    });

    // The admin owns the schedule: event details (date, time, venue, ...) are admin-only.
    // Officers handle preparation: tasks, documents and reports. Documents are
    // records, so once uploaded only the admin can delete them.
    Route::middleware('role:admin')->group(function () {
        Route::delete('/documents/{document}', [DocumentController::class, 'destroy']);
        Route::post('/events', [EventController::class, 'store']);
        Route::put('/events/{event}', [EventController::class, 'update']);
        Route::patch('/events/{event}', [EventController::class, 'update']);
        Route::delete('/events/{event}', [EventController::class, 'destroy']);
        Route::post('/departments', [DepartmentController::class, 'store']);
        Route::put('/departments/{department}', [DepartmentController::class, 'update']);
        Route::delete('/departments/{department}', [DepartmentController::class, 'destroy']);
        Route::post('/departments/{department}/merge', [DepartmentController::class, 'merge']);
        Route::post('/venues', [VenueController::class, 'store']);
        Route::put('/venues/{venue}', [VenueController::class, 'update']);
        Route::delete('/venues/{venue}', [VenueController::class, 'destroy']);
        Route::post('/venues/{venue}/merge', [VenueController::class, 'merge']);
        Route::post('/buildings', [BuildingController::class, 'store']);
        Route::put('/buildings/{building}', [BuildingController::class, 'update']);
        Route::delete('/buildings/{building}', [BuildingController::class, 'destroy']);
        Route::post('/users', [UserController::class, 'store']);
        Route::get('/users/{user}', [UserController::class, 'show']);
        Route::put('/users/{user}', [UserController::class, 'update']);
        Route::patch('/users/{user}', [UserController::class, 'update']);
        Route::delete('/users/{user}', [UserController::class, 'destroy']);
    });
});
