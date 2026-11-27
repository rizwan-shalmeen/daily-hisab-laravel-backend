<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class CommitteePayout extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $fillable = [
        'id',
        'committee_id',
        'period_id',
        'period_number',
        'recipient_member_id',
        'total_collected',
        'deductions',
        'net_payout_amount',
        'status',
        'payout_date',
        'payment_reference',
        'confirmed_by',
        'confirmed_at',
        'notes',
        'version',
    ];

    protected $casts = [
        'period_number' => 'integer',
        'total_collected' => 'decimal:2',
        'deductions' => 'decimal:2',
        'net_payout_amount' => 'decimal:2',
        'payout_date' => 'date',
        'confirmed_at' => 'datetime',
        'version' => 'integer',
    ];

    public function committee(): BelongsTo
    {
        return $this->belongsTo(Committee::class, 'committee_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(CommitteeMember::class, 'recipient_member_id');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(CommitteePeriod::class, 'period_id');
    }
}
