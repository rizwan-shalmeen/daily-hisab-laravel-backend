<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IncomeRequest;
use App\Http\Resources\Api\V1\IncomeResource;
use App\Models\Income;
use App\Services\Expenses\ExpenseTrackingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class IncomeController extends Controller
{
    public function __construct(
        protected ExpenseTrackingService $expenseService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $incomes = $this->expenseService->getIncomes($request->user(), $request->query('month'));

        return response()->json([
            'success' => true,
            'message' => 'Incomes retrieved successfully',
            'data' => IncomeResource::collection($incomes)->response()->getData(true),
        ]);
    }

    public function store(IncomeRequest $request): JsonResponse
    {
        $income = $this->expenseService->createIncome($request->user(), $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Income created successfully',
            'data' => new IncomeResource($income),
        ], 201);
    }

    public function update(IncomeRequest $request, Income $income): JsonResponse
    {
        if ($income->user_id !== $request->user()->id) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $income = $this->expenseService->updateIncome($income, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Income updated successfully',
            'data' => new IncomeResource($income),
        ]);
    }

    public function destroy(Request $request, Income $income): JsonResponse
    {
        if ($income->user_id !== $request->user()->id) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $this->expenseService->deleteIncome($income);

        return response()->json([
            'success' => true,
            'message' => 'Income deleted successfully',
            'data' => null,
        ]);
    }
}
