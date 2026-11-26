<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CustomerTransactionRequest;
use App\Http\Resources\Api\V1\CustomerTransactionResource;
use App\Models\Customer;
use App\Models\CustomerTransaction;
use App\Services\Khata\KhataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class KhataController extends Controller
{
    public function __construct(
        protected KhataService $khataService
    ) {}

    public function index(Request $request, Customer $customer): JsonResponse
    {
        if ($customer->user_id !== $request->user()->id) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $transactions = $this->khataService->getCustomerTransactions($customer);

        return response()->json([
            'success' => true,
            'message' => 'Customer transactions retrieved successfully',
            'data' => CustomerTransactionResource::collection($transactions),
        ]);
    }

    public function store(CustomerTransactionRequest $request, Customer $customer): JsonResponse
    {
        if ($customer->user_id !== $request->user()->id) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $tx = $this->khataService->recordTransaction($request->user(), $customer, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Transaction recorded successfully',
            'data' => new CustomerTransactionResource($tx),
        ], 201);
    }

    public function update(CustomerTransactionRequest $request, CustomerTransaction $transaction): JsonResponse
    {
        if ($transaction->user_id !== $request->user()->id) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $tx = $this->khataService->updateTransaction($transaction, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Transaction updated successfully',
            'data' => new CustomerTransactionResource($tx),
        ]);
    }

    public function destroy(Request $request, CustomerTransaction $transaction): JsonResponse
    {
        if ($transaction->user_id !== $request->user()->id) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $this->khataService->deleteTransaction($transaction);

        return response()->json([
            'success' => true,
            'message' => 'Transaction deleted successfully',
            'data' => null,
        ]);
    }
}
