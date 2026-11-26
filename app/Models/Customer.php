<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $fillable = [
        'id',
        'user_id',
        'name',
        'phone_number',
        'address',
        'is_archived',
        'current_balance',
        'version',
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    protected $casts = [
        'is_archived' => 'boolean',
        'current_balance' => 'decimal:2',
        'version' => 'integer',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function transactions()
    {
        return $this->hasMany(CustomerTransaction::class);
    }

    public function recalculateBalance(): string
    {
        $credit = $this->transactions()->where('type', 'credit_given')->sum('amount');
        $payment = $this->transactions()->where('type', 'payment_received')->sum('amount');
        $balance = bcsub((string) $credit, (string) $payment, 2);
        $this->update(['current_balance' => $balance]);
        return $balance;
    }
}
