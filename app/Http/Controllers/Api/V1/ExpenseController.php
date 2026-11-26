<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ExpenseRequest;
use App\Http\Resources\Api\V1\ExpenseResource;
use App\Models\Expense;
use App\Services\Expenses\ExpenseTrackingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExpenseController extends Controller
{
    public function __construct(
        protected ExpenseTrackingService $expenseService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $expenses = $this->expenseService->getExpenses(
            $request->user(),
            $request->query('month'),
            $request->query('category_id')
        );

        return response()->json([
            'success' => true,
            'message' => 'Expenses retrieved successfully',
            'data' => ExpenseResource::collection($expenses)->response()->getData(true),
        ]);
    }

    public function store(ExpenseRequest $request): JsonResponse
    {
        $expense = $this->expenseService->createExpense($request->user(), $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Expense created successfully',
            'data' => new ExpenseResource($expense),
        ], 201);
    }

    public function update(ExpenseRequest $request, Expense $expense): JsonResponse
    {
        if ($expense->user_id !== $request->user()->id) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $expense = $this->expenseService->updateExpense($expense, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Expense updated successfully',
            'data' => new ExpenseResource($expense),
        ]);
    }

    public function destroy(Request $request, Expense $expense): JsonResponse
    {
        if ($expense->user_id !== $request->user()->id) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $this->expenseService->deleteExpense($expense);

        return response()->json([
            'success' => true,
            'message' => 'Expense deleted successfully',
            'data' => null,
        ]);
    }
}
