<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\CategoryResource;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\AdminActivityLog;
use App\Models\Customer;
use App\Models\CustomerTransaction;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseGroup;
use App\Models\GroupExpense;
use App\Models\Income;
use App\Models\SyncLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AdminDashboardController extends Controller
{
    public function stats(Request $request): JsonResponse
    {
        $today = now()->toDateString();
        $startOfMonth = now()->startOfMonth()->toDateString();

        $totalUsers = User::where('role', 'user')->count();
        $activeUsers = User::where('role', 'user')->where('is_active', true)->count();
        $newToday = User::where('role', 'user')->whereDate('created_at', $today)->count();
        $newThisMonth = User::where('role', 'user')->whereDate('created_at', '>=', $startOfMonth)->count();

        $totalCustomers = Customer::count();
        $totalCustomerTransactions = CustomerTransaction::count();
        $totalIncomes = Income::count();
        $totalExpenses = Expense::count();
        $totalFinancialRecords = $totalCustomerTransactions + $totalIncomes + $totalExpenses;

        $syncErrors = SyncLog::where('status', 'failed')->count();
        $pendingDeletions = User::whereNotNull('deletion_requested_at')->count();

        // 7-day registration activity trend
        $registrationTrend = User::where('role', 'user')
            ->where('created_at', '>=', now()->subDays(6)->startOfDay())
            ->select(DB::raw('DATE(created_at) as date'), DB::raw('count(*) as count'))
            ->groupBy(DB::raw('DATE(created_at)'))
            ->orderBy('date')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Admin system statistics retrieved',
            'data' => [
                'total_users' => $totalUsers,
                'active_users' => $activeUsers,
                'new_registrations_today' => $newToday,
                'new_registrations_this_month' => $newThisMonth,
                'total_customers_recorded' => $totalCustomers,
                'total_financial_transactions' => $totalFinancialRecords,
                'sync_errors_count' => $syncErrors,
                'pending_deletion_requests' => $pendingDeletions,
                'registration_trend' => $registrationTrend,
                'system_health' => [
                    'database_status' => 'operational',
                    'php_version' => PHP_VERSION,
                    'server_load' => 'normal',
                ],
            ],
        ]);
    }

    public function users(Request $request): JsonResponse
    {
        $query = User::where('role', 'user')->latest();

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'ilike', "%{$search}%")
                  ->orWhere('email', 'ilike', "%{$search}%")
                  ->orWhere('phone_number', 'like', "%{$search}%");
            });
        }

        if ($status = $request->query('status')) {
            if ($status === 'active') {
                $query->where('is_active', true);
            } elseif ($status === 'inactive') {
                $query->where('is_active', false);
            } elseif ($status === 'deletion_requested') {
                $query->whereNotNull('deletion_requested_at');
            }
        }

        $users = $query->paginate(20);

        return response()->json([
            'success' => true,
            'message' => 'User list retrieved',
            'data' => UserResource::collection($users)->response()->getData(true),
        ]);
    }

    public function toggleUserStatus(Request $request, User $user): JsonResponse
    {
        if ($user->isAdmin()) {
            return response()->json(['success' => false, 'message' => 'Cannot modify administrator status'], 403);
        }

        $user->is_active = !$user->is_active;
        $user->save();

        AdminActivityLog::create([
            'user_id' => $request->user()->id,
            'action' => $user->is_active ? 'activate_user' : 'deactivate_user',
            'target_entity' => 'users',
            'target_id' => (string) $user->id,
            'details' => ['new_status' => $user->is_active],
            'ip_address' => $request->ip(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'User status updated successfully',
            'data' => new UserResource($user),
        ]);
    }

    public function deleteUserAccount(Request $request, User $user): JsonResponse
    {
        if ($user->isAdmin()) {
            return response()->json(['success' => false, 'message' => 'Cannot delete administrator account'], 403);
        }

        AdminActivityLog::create([
            'user_id' => $request->user()->id,
            'action' => 'delete_user_account',
            'target_entity' => 'users',
            'target_id' => (string) $user->id,
            'details' => ['user_email' => $user->email],
            'ip_address' => $request->ip(),
        ]);

        $user->delete();

        return response()->json([
            'success' => true,
            'message' => 'User account processed for deletion',
            'data' => null,
        ]);
    }

    public function categories(Request $request): JsonResponse
    {
        $categories = ExpenseCategory::where('is_default', true)->get();

        return response()->json([
            'success' => true,
            'message' => 'Default expense categories retrieved',
            'data' => CategoryResource::collection($categories),
        ]);
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'name_ur' => 'nullable|string|max:255',
            'icon' => 'required|string|max:50',
            'color' => 'required|string|max:20',
        ]);

        $cat = ExpenseCategory::create([
            'id' => (string) Str::uuid(),
            'user_id' => null,
            'name' => $request->name,
            'name_ur' => $request->name_ur,
            'icon' => $request->icon,
            'color' => $request->color,
            'is_default' => true,
            'version' => 1,
        ]);

        AdminActivityLog::create([
            'user_id' => $request->user()->id,
            'action' => 'create_default_category',
            'target_entity' => 'expense_categories',
            'target_id' => $cat->id,
            'details' => ['name' => $cat->name],
            'ip_address' => $request->ip(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Default category created',
            'data' => new CategoryResource($cat),
        ], 201);
    }

    public function syncErrors(Request $request): JsonResponse
    {
        $errors = SyncLog::with('user:id,name,email')
            ->where('status', 'failed')
            ->latest()
            ->paginate(25);

        return response()->json([
            'success' => true,
            'message' => 'Sync error logs retrieved',
            'data' => $errors,
        ]);
    }

    public function groups(Request $request): JsonResponse
    {
        $groups = ExpenseGroup::with(['creator:id,name,email,phone_number', 'activeMembers'])
            ->withCount(['expenses'])
            ->latest()
            ->paginate(20);

        return response()->json([
            'success' => true,
            'message' => 'Expense groups retrieved',
            'data' => $groups,
        ]);
    }

    public function activityLogs(Request $request): JsonResponse
    {
        $logs = AdminActivityLog::with('admin:id,name,email')->latest()->paginate(25);

        return response()->json([
            'success' => true,
            'message' => 'Admin activity logs retrieved',
            'data' => $logs,
        ]);
    }
}
