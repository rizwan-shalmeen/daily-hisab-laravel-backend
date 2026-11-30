<?php

namespace App\Services;

use App\Models\ExpenseGroup;
use App\Models\ExpenseGroupMember;
use App\Models\GroupExpense;
use App\Models\GroupExpenseItem;
use App\Models\GroupExpenseSplit;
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
     * Delete an expense.
     */
    public function deleteExpense(GroupExpense $expense): void
    {
        $expense->delete();
    }
}
