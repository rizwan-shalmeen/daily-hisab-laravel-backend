<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\CategoryResource;
use App\Models\ExpenseCategory;
use App\Models\IncomeCategory;
use App\Services\Expenses\ExpenseTrackingService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    public function __construct(
        protected ExpenseTrackingService $expenseService
    ) {}

    public function dashboard(Request $request): JsonResponse
    {
        $summary = $this->expenseService->getDashboardSummary($request->user());

        return response()->json([
            'success' => true,
            'message' => 'Dashboard summary calculated successfully',
            'data' => $summary,
        ]);
    }

    public function monthly(Request $request): JsonResponse
    {
        $user = $request->user();
        $month = $request->query('month', now()->format('Y-m'));
        $start = Carbon::parse($month)->startOfMonth()->toDateString();
        $end = Carbon::parse($month)->endOfMonth()->toDateString();

        $income = (string) $user->incomes()->whereBetween('transaction_date', [$start, $end])->sum('amount');
        $expense = (string) $user->expenses()->whereBetween('transaction_date', [$start, $end])->sum('amount');
        $savings = bcsub($income, $expense, 2);

        // Daily breakdown for charts
        $dailyExpenses = $user->expenses()
            ->whereBetween('transaction_date', [$start, $end])
            ->select('transaction_date', DB::raw('SUM(amount) as total'))
            ->groupBy('transaction_date')
            ->orderBy('transaction_date')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Monthly report generated successfully',
            'data' => [
                'month' => $month,
                'total_income' => $income,
                'total_expense' => $expense,
                'net_savings' => $savings,
                'daily_breakdown' => $dailyExpenses,
            ],
        ]);
    }

    public function categories(Request $request): JsonResponse
    {
        $user = $request->user();
        $month = $request->query('month', now()->format('Y-m'));
        $start = Carbon::parse($month)->startOfMonth()->toDateString();
        $end = Carbon::parse($month)->endOfMonth()->toDateString();

        $breakdown = $user->expenses()
            ->whereBetween('transaction_date', [$start, $end])
            ->join('expense_categories', 'expenses.category_id', '=', 'expense_categories.id')
            ->select('expense_categories.id', 'expense_categories.name', 'expense_categories.name_ur', 'expense_categories.color', DB::raw('SUM(expenses.amount) as total'))
            ->groupBy('expense_categories.id', 'expense_categories.name', 'expense_categories.name_ur', 'expense_categories.color')
            ->orderByDesc('total')
            ->get();

        $expenseCategories = ExpenseCategory::where(fn($q) => $q->where('user_id', $user->id)->orWhere('is_default', true))->get();
        $incomeCategories = IncomeCategory::where(fn($q) => $q->where('user_id', $user->id)->orWhere('is_default', true))->get();

        return response()->json([
            'success' => true,
            'message' => 'Category breakdown generated successfully',
            'data' => [
                'expense_breakdown' => $breakdown,
                'expense_categories' => CategoryResource::collection($expenseCategories),
                'income_categories' => CategoryResource::collection($incomeCategories),
            ],
        ]);
    }
}
