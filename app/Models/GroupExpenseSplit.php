<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GroupExpenseSplit extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'group_expense_splits';

    protected $fillable = [
        'id',
        'expense_id',
        'member_id',
        'share_amount',
        'created_at',
        'updated_at',
    ];

    protected $casts = [
        'share_amount' => 'decimal:2',
    ];

    public function expense()
    {
        return $this->belongsTo(GroupExpense::class, 'expense_id');
    }

    public function member()
    {
        return $this->belongsTo(ExpenseGroupMember::class, 'member_id');
    }
}
