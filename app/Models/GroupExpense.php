<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class GroupExpense extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $table = 'group_expenses';

    protected $fillable = [
        'id',
        'group_id',
        'payer_member_id',
        'expense_date',
        'total_amount',
        'notes',
        'version',
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    protected $casts = [
        'expense_date' => 'date',
        'total_amount' => 'decimal:2',
        'version' => 'integer',
    ];

    public function group()
    {
        return $this->belongsTo(ExpenseGroup::class, 'group_id');
    }

    public function payer()
    {
        return $this->belongsTo(ExpenseGroupMember::class, 'payer_member_id');
    }

    public function items()
    {
        return $this->hasMany(GroupExpenseItem::class, 'expense_id');
    }

    public function splits()
    {
        return $this->hasMany(GroupExpenseSplit::class, 'expense_id');
    }
}
