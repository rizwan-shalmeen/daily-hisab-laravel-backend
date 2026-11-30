<?php

use App\Http\Controllers\Api\V1\Admin\AdminDashboardController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CommitteeController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\ExpenseController;
use App\Http\Controllers\Api\V1\ExpenseGroupController;
use App\Http\Controllers\Api\V1\GroupExpenseController;
use App\Http\Controllers\Api\V1\GroupMemberController;
use App\Http\Controllers\Api\V1\IncomeController;
use App\Http\Controllers\Api\V1\KhataController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\SyncController;
use App\Http\Middleware\EnsureAdminRole;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // 1. Authentication Endpoints
    Route::prefix('auth')->group(function () {
        Route::post('register', [AuthController::class, 'register']);
        Route::post('login', [AuthController::class, 'login']);
        Route::post('forgot-password', [AuthController::class, 'forgotPassword']);
        Route::post('reset-password', [AuthController::class, 'resetPassword']);

        Route::middleware('auth:sanctum')->group(function () {
            Route::post('logout', [AuthController::class, 'logout']);
            Route::get('me', [AuthController::class, 'me']);
            Route::post('fcm-token', [AuthController::class, 'updateFcmToken']);
        });
    });

    // 2. Protected Mobile & User Endpoints
    Route::middleware('auth:sanctum')->group(function () {
        // Customers (Udhaar)
        Route::apiResource('customers', CustomerController::class);

        // Khata Transactions
        Route::get('customers/{customer}/transactions', [KhataController::class, 'index']);
        Route::post('customers/{customer}/transactions', [KhataController::class, 'store']);
        Route::put('khata/transactions/{transaction}', [KhataController::class, 'update']);
        Route::delete('khata/transactions/{transaction}', [KhataController::class, 'destroy']);

        // Expenses
        Route::apiResource('expenses', ExpenseController::class);

        // Incomes
        Route::apiResource('incomes', IncomeController::class);

        // Committee Management
        Route::prefix('committees')->group(function () {
            Route::get('/', [CommitteeController::class, 'index']);
            Route::post('/', [CommitteeController::class, 'store']);
            Route::post('join', [CommitteeController::class, 'join']);
            Route::get('{id}', [CommitteeController::class, 'show']);
            Route::post('{id}/members', [CommitteeController::class, 'addMember']);
            Route::post('{id}/payments', [CommitteeController::class, 'recordPayment']);
            Route::post('{id}/periods/{period}/draw', [CommitteeController::class, 'runDraw']);
            Route::post('{id}/periods/{period}/payout', [CommitteeController::class, 'confirmPayout']);
        });

        // Group Expenses Module
        Route::prefix('groups')->group(function () {
            Route::get('/', [ExpenseGroupController::class, 'index']);
            Route::post('/', [ExpenseGroupController::class, 'store']);
            Route::get('{id}', [ExpenseGroupController::class, 'show']);
            Route::put('{id}', [ExpenseGroupController::class, 'update']);
            Route::delete('{id}', [ExpenseGroupController::class, 'destroy']);
            Route::get('{id}/dashboard', [ExpenseGroupController::class, 'dashboard']);

            // Members
            Route::get('{id}/members', [GroupMemberController::class, 'index']);
            Route::post('{id}/members', [GroupMemberController::class, 'store']);
            Route::delete('{id}/members/{memberId}', [GroupMemberController::class, 'destroy']);

            // Expenses
            Route::get('{id}/expenses', [GroupExpenseController::class, 'index']);
            Route::post('{id}/expenses', [GroupExpenseController::class, 'store']);
            Route::get('{id}/expenses/{expenseId}', [GroupExpenseController::class, 'show']);
            Route::put('{id}/expenses/{expenseId}', [GroupExpenseController::class, 'update']);
            Route::delete('{id}/expenses/{expenseId}', [GroupExpenseController::class, 'destroy']);
        });

        // Reports
        Route::prefix('reports')->group(function () {
            Route::get('dashboard', [ReportController::class, 'dashboard']);
            Route::get('monthly', [ReportController::class, 'monthly']);
            Route::get('categories', [ReportController::class, 'categories']);
        });

        // Offline Synchronization Engine
        Route::prefix('sync')->group(function () {
            Route::post('push', [SyncController::class, 'push']);
            Route::get('pull', [SyncController::class, 'pull']);
            Route::get('status', [SyncController::class, 'status']);
        });

        // 3. Admin Protected Endpoints
        Route::prefix('admin')->middleware('admin')->group(function () {
            Route::get('stats', [AdminDashboardController::class, 'stats']);
            Route::get('users', [AdminDashboardController::class, 'users']);
            Route::patch('users/{user}/status', [AdminDashboardController::class, 'toggleUserStatus']);
            Route::delete('users/{user}', [AdminDashboardController::class, 'deleteUserAccount']);
            Route::get('categories', [AdminDashboardController::class, 'categories']);
            Route::post('categories', [AdminDashboardController::class, 'storeCategory']);
            Route::get('groups', [AdminDashboardController::class, 'groups']);
            Route::get('sync-errors', [AdminDashboardController::class, 'syncErrors']);
            Route::get('activity-logs', [AdminDashboardController::class, 'activityLogs']);
        });
    });
});
