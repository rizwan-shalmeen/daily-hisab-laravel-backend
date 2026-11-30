<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreGroupExpenseRequest;
use App\Http\Requests\UpdateGroupExpenseRequest;
use App\Models\ExpenseGroup;
use App\Models\GroupExpense;
use App\Services\GroupExpenseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GroupExpenseController extends Controller
{
    public function __construct(
        protected GroupExpenseService $expenseService
    ) {}

    /**
     * List expenses of a group with optional pagination and filters.
     */
    public function index(Request $request, string $groupId): JsonResponse
    {
        $group = ExpenseGroup::findOrFail($groupId);

        $query = GroupExpense::where('group_id', $group->id)
            ->with(['payer', 'items', 'splits.member'])
            ->orderBy('expense_date', 'desc')
            ->orderBy('created_at', 'desc');

        if ($request->filled('from_date')) {
            $query->where('expense_date', '>=', $request->query('from_date'));
        }
        if ($request->filled('to_date')) {
            $query->where('expense_date', '<=', $request->query('to_date'));
        }
        if ($request->filled('payer_member_id')) {
            $query->where('payer_member_id', $request->query('payer_member_id'));
        }

        $expenses = $query->paginate($request->query('per_page', 20));

        // Format each expense with comma-separated purposes summary
        $transformed = $expenses->through(function ($exp) {
            $purposes = $exp->items->pluck('purpose')->filter()->implode(', ');
            return array_merge($exp->toArray(), [
                'purposes_summary' => $purposes ?: 'General Expense',
            ]);
        });

        return response()->json([
            'success' => true,
            'data' => $transformed,
        ]);
    }

    /**
     * Record a new group expense.
     */
    public function store(StoreGroupExpenseRequest $request, string $groupId): JsonResponse
    {
        $group = ExpenseGroup::findOrFail($groupId);
        $expense = $this->expenseService->recordExpense($group, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Expense recorded successfully and split equally.',
            'data' => $expense,
        ], 201);
    }

    /**
     * Show expense details (with items, payer, and member splits).
     */
    public function show(Request $request, string $groupId, string $expenseId): JsonResponse
    {
        $expense = GroupExpense::where('group_id', $groupId)
            ->with(['payer', 'items', 'splits.member'])
            ->findOrFail($expenseId);

        $purposes = $expense->items->pluck('purpose')->filter()->implode(', ');

        return response()->json([
            'success' => true,
            'data' => array_merge($expense->toArray(), [
                'purposes_summary' => $purposes ?: 'General Expense',
            ]),
        ]);
    }

    /**
     * Update an expense.
     */
    public function update(UpdateGroupExpenseRequest $request, string $groupId, string $expenseId): JsonResponse
    {
        $expense = GroupExpense::where('group_id', $groupId)->findOrFail($expenseId);
        $updated = $this->expenseService->updateExpense($expense, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Expense updated successfully.',
            'data' => $updated,
        ]);
    }

    /**
     * Delete an expense.
     */
    public function destroy(Request $request, string $groupId, string $expenseId): JsonResponse
    {
        $expense = GroupExpense::where('group_id', $groupId)->findOrFail($expenseId);
        $this->expenseService->deleteExpense($expense);

        return response()->json([
            'success' => true,
            'message' => 'Expense deleted successfully.',
        ]);
    }
}
