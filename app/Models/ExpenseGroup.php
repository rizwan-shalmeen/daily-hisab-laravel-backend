<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ExpenseGroup extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $table = 'expense_groups';

    protected $fillable = [
        'id',
        'created_by',
        'name',
        'description',
        'status',
        'version',
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    protected $casts = [
        'created_by' => 'integer',
        'version' => 'integer',
    ];

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function members()
    {
        return $this->hasMany(ExpenseGroupMember::class, 'group_id');
    }

    public function activeMembers()
    {
        return $this->hasMany(ExpenseGroupMember::class, 'group_id')->where('status', 'active');
    }

    public function expenses()
    {
        return $this->hasMany(GroupExpense::class, 'group_id');
    }
}
