<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class GroupExpenseItem extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $table = 'group_expense_items';

    protected $fillable = [
        'id',
        'expense_id',
        'purpose',
        'price',
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    protected $casts = [
        'price' => 'decimal:2',
    ];

    public function expense()
    {
        return $this->belongsTo(GroupExpense::class, 'expense_id');
    }
}
