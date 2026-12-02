<?php

namespace App\Services\Expenses;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseItem;
use App\Models\Income;
use App\Models\IncomeCategory;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ExpenseTrackingService
{
    public function getExpenses(User $user, ?string $month = null, ?string $categoryId = null)
    {
        $query = $user->expenses()->with(['category', 'items'])->latest('transaction_date');

        if ($month) {
            $start = Carbon::parse($month)->startOfMonth()->toDateString();
            $end = Carbon::parse($month)->endOfMonth()->toDateString();
            $query->whereBetween('transaction_date', [$start, $end]);
        }

        if ($categoryId) {
            $query->where('category_id', $categoryId);
        }

        return $query->paginate(30);
    }

    public function createExpense(User $user, array $data): Expense
    {
        return DB::transaction(function () use ($user, $data) {
            if (!empty($data['idempotency_key'])) {
                $existing = Expense::with('items')->where('idempotency_key', $data['idempotency_key'])->first();
                if ($existing) {
                    return $existing;
                }
            }

            $itemsData = $data['items'] ?? [];
            $amount = $data['amount'] ?? 0;

            if (!empty($itemsData)) {
                $totalCents = 0;
                foreach ($itemsData as $item) {
                    $totalCents += (int) round(((float) $item['price']) * 100);
                }
                $amount = number_format($totalCents / 100, 2, '.', '');
            }

            $expense = $user->expenses()->create([
                'id' => $data['id'] ?? (string) Str::uuid(),
                'category_id' => $data['category_id'] ?? null,
                'amount' => $amount,
                'transaction_date' => $data['transaction_date'],
                'description' => $data['description'] ?? null,
                'idempotency_key' => $data['idempotency_key'] ?? null,
                'version' => 1,
            ]);

            foreach ($itemsData as $item) {
                $cents = (int) round(((float) $item['price']) * 100);
                ExpenseItem::create([
                    'id' => $item['id'] ?? (string) Str::uuid(),
                    'expense_id' => $expense->id,
                    'purpose' => trim($item['purpose']),
                    'price' => number_format($cents / 100, 2, '.', ''),
                ]);
            }

            return $expense->load(['category', 'items']);
        });
    }

    public function updateExpense(Expense $expense, array $data): Expense
    {
        return DB::transaction(function () use ($expense, $data) {
            $itemsData = $data['items'] ?? null;
            $amount = $data['amount'] ?? $expense->amount;

            if (is_array($itemsData) && !empty($itemsData)) {
                $totalCents = 0;
                foreach ($itemsData as $item) {
                    $totalCents += (int) round(((float) $item['price']) * 100);
                }
                $amount = number_format($totalCents / 100, 2, '.', '');

                ExpenseItem::where('expense_id', $expense->id)->forceDelete();
                foreach ($itemsData as $item) {
                    $cents = (int) round(((float) $item['price']) * 100);
                    ExpenseItem::create([
                        'id' => $item['id'] ?? (string) Str::uuid(),
                        'expense_id' => $expense->id,
                        'purpose' => trim($item['purpose']),
                        'price' => number_format($cents / 100, 2, '.', ''),
                    ]);
                }
            }

            $expense->update([
                'category_id' => $data['category_id'] ?? $expense->category_id,
                'amount' => $amount,
                'transaction_date' => $data['transaction_date'] ?? $expense->transaction_date,
                'description' => $data['description'] ?? $expense->description,
                'version' => $expense->version + 1,
            ]);

            return $expense->load(['category', 'items']);
        });
    }

    public function deleteExpense(Expense $expense): bool
    {
        return $expense->delete();
    }

    // Incomes
    public function getIncomes(User $user, ?string $month = null)
    {
        $query = $user->incomes()->with('category')->latest('transaction_date');

        if ($month) {
            $start = Carbon::parse($month)->startOfMonth()->toDateString();
            $end = Carbon::parse($month)->endOfMonth()->toDateString();
            $query->whereBetween('transaction_date', [$start, $end]);
        }

        return $query->paginate(30);
    }

    public function createIncome(User $user, array $data): Income
    {
        return DB::transaction(function () use ($user, $data) {
            if (!empty($data['idempotency_key'])) {
                $existing = Income::where('idempotency_key', $data['idempotency_key'])->first();
                if ($existing) {
                    return $existing;
                }
            }

            return $user->incomes()->create([
                'id' => $data['id'] ?? (string) Str::uuid(),
                'category_id' => $data['category_id'] ?? null,
                'amount' => $data['amount'],
                'transaction_date' => $data['transaction_date'],
                'description' => $data['description'] ?? null,
                'idempotency_key' => $data['idempotency_key'] ?? null,
                'version' => 1,
            ]);
        });
    }

    public function updateIncome(Income $income, array $data): Income
    {
        $income->update([
            'category_id' => $data['category_id'] ?? $income->category_id,
            'amount' => $data['amount'] ?? $income->amount,
            'transaction_date' => $data['transaction_date'] ?? $income->transaction_date,
            'description' => $data['description'] ?? $income->description,
            'version' => $income->version + 1,
        ]);
        return $income;
    }

    public function deleteIncome(Income $income): bool
    {
        return $income->delete();
    }

    // Reports calculation
    public function getDashboardSummary(User $user): array
    {
        $today = now()->toDateString();
        $startOfMonth = now()->startOfMonth()->toDateString();
        $endOfMonth = now()->endOfMonth()->toDateString();

        $todayIncome = (string) $user->incomes()->where('transaction_date', $today)->sum('amount');
        $todayExpense = (string) $user->expenses()->where('transaction_date', $today)->sum('amount');
        $todayRemaining = bcsub($todayIncome, $todayExpense, 2);

        $monthIncome = (string) $user->incomes()->whereBetween('transaction_date', [$startOfMonth, $endOfMonth])->sum('amount');
        $monthExpense = (string) $user->expenses()->whereBetween('transaction_date', [$startOfMonth, $endOfMonth])->sum('amount');
        $monthlySavings = bcsub($monthIncome, $monthExpense, 2);

        // Khata summary
        $totalCreditGiven = (string) $user->customerTransactions()->where('type', 'credit_given')->sum('amount');
        $totalPaymentReceived = (string) $user->customerTransactions()->where('type', 'payment_received')->sum('amount');
        $totalCustomerOutstanding = bcsub($totalCreditGiven, $totalPaymentReceived, 2);

        return [
            'today' => [
                'income' => $todayIncome,
                'expense' => $todayExpense,
                'remaining' => $todayRemaining,
            ],
            'monthly' => [
                'income' => $monthIncome,
                'expense' => $monthExpense,
                'savings' => $monthlySavings,
            ],
            'khata' => [
                'total_credit' => $totalCreditGiven,
                'total_payment' => $totalPaymentReceived,
                'outstanding' => $totalCustomerOutstanding,
                'customer_count' => $user->customers()->where('is_archived', false)->count(),
            ],
        ];
    }
}
