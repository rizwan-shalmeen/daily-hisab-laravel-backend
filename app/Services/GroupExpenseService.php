<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerTransaction;
use App\Models\Expense;
use App\Models\ExpenseGroup;
use App\Models\ExpenseGroupMember;
use App\Models\ExpenseItem;
use App\Models\GroupExpense;
use App\Models\GroupExpenseItem;
use App\Models\GroupExpenseSplit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class GroupExpenseService
{
    /**
     * Record a new group expense.
     * Computes the total automatically from items.
     * Divides the total equally among ALL active members of the group.
     * Deterministically distributes rounding remainders in cents so that
     * sum(shares) === total_amount exactly.
     */
    public function recordExpense(ExpenseGroup $group, array $data): GroupExpense
    {
        return DB::transaction(function () use ($group, $data) {
            $payerMemberId = $data['payer_member_id'];
            $payer = ExpenseGroupMember::where('group_id', $group->id)
                ->where('id', $payerMemberId)
                ->where('status', 'active')
                ->firstOrFail();

            $itemsData = $data['items'] ?? [];
            if (empty($itemsData)) {
                throw new InvalidArgumentException("At least one expense item is required.");
            }

            // Calculate total amount from items
            $totalCents = 0;
            $preparedItems = [];
            foreach ($itemsData as $item) {
                $purpose = trim($item['purpose'] ?? '');
                $price = (float) ($item['price'] ?? 0);
                if (empty($purpose) || $price <= 0) {
                    throw new InvalidArgumentException("Each item must have a purpose and a positive price.");
                }

                $cents = (int) round($price * 100);
                $totalCents += $cents;
                $preparedItems[] = [
                    'id' => $item['id'] ?? (string) Str::uuid(),
                    'purpose' => $purpose,
                    'price' => number_format($cents / 100, 2, '.', ''),
                ];
            }

            if ($totalCents <= 0) {
                throw new InvalidArgumentException("Total expense amount must be greater than zero.");
            }

            $totalAmount = number_format($totalCents / 100, 2, '.', '');
            $expenseId = $data['id'] ?? (string) Str::uuid();

            $expense = GroupExpense::create([
                'id' => $expenseId,
                'group_id' => $group->id,
                'payer_member_id' => $payer->id,
                'expense_date' => $data['expense_date'] ?? now()->toDateString(),
                'total_amount' => $totalAmount,
                'notes' => $data['notes'] ?? null,
                'version' => 1,
            ]);

            // Save items
            foreach ($preparedItems as $pItem) {
                GroupExpenseItem::create([
                    'id' => $pItem['id'],
                    'expense_id' => $expense->id,
                    'purpose' => $pItem['purpose'],
                    'price' => $pItem['price'],
                ]);
            }

            // Perform Equal Split among all ACTIVE members of the group
            $activeMembers = ExpenseGroupMember::where('group_id', $group->id)
                ->where('status', 'active')
                ->orderBy('is_creator', 'desc')
                ->orderBy('created_at', 'asc')
                ->orderBy('id', 'asc')
                ->get();

            $numMembers = $activeMembers->count();
            if ($numMembers === 0) {
                throw new InvalidArgumentException("Group has no active members to share this expense.");
            }

            $baseShareCents = intdiv($totalCents, $numMembers);
            $remainderCents = $totalCents % $numMembers;

            // Distribute 1 cent to the first $remainderCents members
            $createdSplits = [];
            foreach ($activeMembers as $index => $member) {
                $memberShareCents = $baseShareCents + ($index < $remainderCents ? 1 : 0);
                $shareAmount = number_format($memberShareCents / 100, 2, '.', '');

                $createdSplits[] = GroupExpenseSplit::create([
                    'id' => (string) Str::uuid(),
                    'expense_id' => $expense->id,
                    'member_id' => $member->id,
                    'share_amount' => $shareAmount,
                ]);
            }

            $purposesSummary = collect($preparedItems)->pluck('purpose')->filter()->implode(', ');
            $this->syncShareAndUdhaar($expense, $group, $payer, $createdSplits, $purposesSummary);

            return $expense->load(['items', 'splits.member', 'payer']);
        });
    }

    /**
     * Update an existing group expense.
     * Recalculates items and re-splits equally among active members.
     */
    public function updateExpense(GroupExpense $expense, array $data): GroupExpense
    {
        return DB::transaction(function () use ($expense, $data) {
            $group = $expense->group;

            if (isset($data['payer_member_id'])) {
                $payer = ExpenseGroupMember::where('group_id', $group->id)
                    ->where('id', $data['payer_member_id'])
                    ->where('status', 'active')
                    ->firstOrFail();
                $expense->payer_member_id = $payer->id;
            }

            if (isset($data['expense_date'])) {
                $expense->expense_date = $data['expense_date'];
            }

            if (isset($data['notes'])) {
                $expense->notes = $data['notes'];
            }

            // If items are provided, replace them and recalculate split
            if (isset($data['items']) && is_array($data['items'])) {
                $totalCents = 0;
                $preparedItems = [];
                foreach ($data['items'] as $item) {
                    $purpose = trim($item['purpose'] ?? '');
                    $price = (float) ($item['price'] ?? 0);
                    if (empty($purpose) || $price <= 0) {
                        continue;
                    }
                    $cents = (int) round($price * 100);
                    $totalCents += $cents;
                    $preparedItems[] = [
                        'id' => $item['id'] ?? (string) Str::uuid(),
                        'purpose' => $purpose,
                        'price' => number_format($cents / 100, 2, '.', ''),
                    ];
                }

                if (empty($preparedItems) || $totalCents <= 0) {
                    throw new InvalidArgumentException("Expense must have at least one valid item with positive price.");
                }

                $totalAmount = number_format($totalCents / 100, 2, '.', '');
                $expense->total_amount = $totalAmount;

                // Delete old items & splits
                GroupExpenseItem::where('expense_id', $expense->id)->forceDelete();
                GroupExpenseSplit::where('expense_id', $expense->id)->delete();

                // Save new items
                foreach ($preparedItems as $pItem) {
                    GroupExpenseItem::create([
                        'id' => $pItem['id'],
                        'expense_id' => $expense->id,
                        'purpose' => $pItem['purpose'],
                        'price' => $pItem['price'],
                    ]);
                }

                // Re-split equally among active members
                $activeMembers = ExpenseGroupMember::where('group_id', $group->id)
                    ->where('status', 'active')
                    ->orderBy('is_creator', 'desc')
                    ->orderBy('created_at', 'asc')
                    ->orderBy('id', 'asc')
                    ->get();

                $numMembers = $activeMembers->count();
                $baseShareCents = intdiv($totalCents, $numMembers);
                $remainderCents = $totalCents % $numMembers;

                foreach ($activeMembers as $index => $member) {
                    $memberShareCents = $baseShareCents + ($index < $remainderCents ? 1 : 0);
                    $shareAmount = number_format($memberShareCents / 100, 2, '.', '');

                    GroupExpenseSplit::create([
                        'id' => (string) Str::uuid(),
                        'expense_id' => $expense->id,
                        'member_id' => $member->id,
                        'share_amount' => $shareAmount,
                    ]);
                }
            }

            $expense->version += 1;
            $expense->save();

            return $expense->fresh(['items', 'splits.member', 'payer']);
        });
    }

    /**
     * Delete an expense and clean up linked personal share & udhaar entries.
     */
    public function deleteExpense(GroupExpense $expense): void
    {
        DB::transaction(function () use ($expense) {
            $this->cleanupLinkedRecords($expense->id);
            $expense->delete();
        });
    }

    /**
     * Normalize a phone string for reliable matching across formats (03xx vs +923xx).
     */
    public function normalizePhone(?string $phone): string
    {
        if (!$phone) {
            return '';
        }
        $digits = preg_replace('/\D+/', '', trim($phone));
        if (str_starts_with($digits, '0092') && strlen($digits) >= 14) {
            $digits = '0' . substr($digits, 4);
        } elseif (str_starts_with($digits, '92') && strlen($digits) === 12) {
            $digits = '0' . substr($digits, 2);
        }
        return $digits;
    }

    /**
     * Find a User by phone number (exact or normalized).
     */
    protected function findUserByPhone(?string $phone): ?User
    {
        $trimmed = trim((string) $phone);
        if ($trimmed === '') {
            return null;
        }
        $exact = User::where('phone_number', $trimmed)->first();
        if ($exact) {
            return $exact;
        }
        $norm = $this->normalizePhone($trimmed);
        if ($norm === '') {
            return null;
        }
        return User::whereNotNull('phone_number')
            ->get()
            ->first(fn ($u) => $this->normalizePhone($u->phone_number) === $norm);
    }

    /**
     * Find a Customer of $userId by phone number (exact or normalized).
     */
    protected function findCustomerByPhone(int $userId, ?string $phone): ?Customer
    {
        $trimmed = trim((string) $phone);
        if ($trimmed === '') {
            return null;
        }
        $exact = Customer::where('user_id', $userId)->where('phone_number', $trimmed)->first();
        if ($exact) {
            return $exact;
        }
        $norm = $this->normalizePhone($trimmed);
        if ($norm === '') {
            return null;
        }
        return Customer::where('user_id', $userId)
            ->whereNotNull('phone_number')
            ->get()
            ->first(fn ($c) => $this->normalizePhone($c->phone_number) === $norm);
    }

    /**
     * Automatically create:
     * 1. Payer's equal share as a Personal Expense (matched by payer's phone).
     * 2. Each other active member's equal share as Udhaar (credit_given) matched by their phone.
     */
    public function syncShareAndUdhaar(
        GroupExpense $expense,
        ExpenseGroup $group,
        ExpenseGroupMember $payer,
        iterable $splits,
        string $purposesSummary = ''
    ): void {
        $payerUser = $this->findUserByPhone($payer->phone);
        if (!$payerUser && $payer->user_id) {
            $payerUser = User::find($payer->user_id);
        }

        if (!$payerUser) {
            return;
        }

        $summaryLabel = trim($purposesSummary) !== '' ? trim($purposesSummary) : 'Group Expense';
        $expenseDate = $expense->expense_date instanceof \DateTimeInterface
            ? $expense->expense_date->format('Y-m-d')
            : (string) $expense->expense_date;

        foreach ($splits as $split) {
            $shareAmount = (string) $split->share_amount;
            if ((float) $shareAmount <= 0) {
                continue;
            }

            if ($split->member_id === $payer->id) {
                // 1. Add Payer's share into Payer's Personal Expenses
                $shareKey = "group_expense_share:{$expense->id}:{$payer->id}";
                if (Expense::withTrashed()->where('idempotency_key', $shareKey)->doesntExist()) {
                    $personalExpense = Expense::create([
                        'id' => (string) Str::uuid(),
                        'user_id' => $payerUser->id,
                        'category_id' => null,
                        'amount' => $shareAmount,
                        'transaction_date' => $expenseDate,
                        'description' => "{$group->name}: {$summaryLabel}",
                        'idempotency_key' => $shareKey,
                        'version' => 1,
                    ]);

                    ExpenseItem::create([
                        'id' => (string) Str::uuid(),
                        'expense_id' => $personalExpense->id,
                        'purpose' => "{$group->name}: {$summaryLabel} (Your Share)",
                        'price' => $shareAmount,
                    ]);
                }
            } else {
                // 2. Add each other member's share into Payer's Udhaar (credit_given) by member's phone
                $otherMember = ExpenseGroupMember::find($split->member_id);
                if (!$otherMember) {
                    continue;
                }

                $otherPhone = trim((string) ($otherMember->phone ?? ''));
                $customer = $this->findCustomerByPhone($payerUser->id, $otherPhone);
                if (!$customer && $otherPhone === '') {
                    $customer = Customer::where('user_id', $payerUser->id)
                        ->whereRaw('LOWER(name) = ?', [strtolower($otherMember->member_name)])
                        ->first();
                }

                if (!$customer) {
                    $customer = Customer::create([
                        'id' => (string) Str::uuid(),
                        'user_id' => $payerUser->id,
                        'name' => $otherMember->member_name,
                        'phone_number' => $otherPhone !== '' ? $otherPhone : null,
                        'is_archived' => false,
                        'current_balance' => '0.00',
                        'version' => 1,
                    ]);
                }

                $udhaarKey = "group_expense_udhaar:{$expense->id}:{$otherMember->id}";
                if (CustomerTransaction::withTrashed()->where('idempotency_key', $udhaarKey)->doesntExist()) {
                    CustomerTransaction::create([
                        'id' => (string) Str::uuid(),
                        'user_id' => $payerUser->id,
                        'customer_id' => $customer->id,
                        'type' => 'credit_given',
                        'amount' => $shareAmount,
                        'transaction_date' => $expenseDate,
                        'description' => "Group ({$group->name}): {$summaryLabel}",
                        'idempotency_key' => $udhaarKey,
                        'version' => 1,
                    ]);

                    $customer->recalculateBalance();
                }
            }
        }
    }

    /**
     * Soft-delete personal expense & udhaar records generated for a group expense.
     */
    public function cleanupLinkedRecords(string $groupExpenseId): void
    {
        $shareExpenses = Expense::where('idempotency_key', 'like', "group_expense_share:{$groupExpenseId}:%")->get();
        foreach ($shareExpenses as $exp) {
            ExpenseItem::where('expense_id', $exp->id)->delete();
            $exp->delete();
        }

        $udhaarTxs = CustomerTransaction::where('idempotency_key', 'like', "group_expense_udhaar:{$groupExpenseId}:%")->get();
        $affectedCustomerIds = [];
        foreach ($udhaarTxs as $tx) {
            $affectedCustomerIds[$tx->customer_id] = true;
            $tx->delete();
        }

        foreach (array_keys($affectedCustomerIds) as $custId) {
            $customer = Customer::find($custId);
            if ($customer) {
                $customer->recalculateBalance();
            }
        }
    }
}
