<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ExpenseGroupMember extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $table = 'expense_group_members';

    protected $fillable = [
        'id',
        'group_id',
        'user_id',
        'member_name',
        'phone',
        'status',
        'is_creator',
        'joined_at',
        'version',
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'is_creator' => 'boolean',
        'joined_at' => 'datetime',
        'version' => 'integer',
    ];

    public function group()
    {
        return $this->belongsTo(ExpenseGroup::class, 'group_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function paidExpenses()
    {
        return $this->hasMany(GroupExpense::class, 'payer_member_id');
    }

    public function splits()
    {
        return $this->hasMany(GroupExpenseSplit::class, 'member_id');
    }
}
