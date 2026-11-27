<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class CommitteeContribution extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $fillable = [
        'id',
        'committee_id',
        'committee_member_id',
        'period_id',
        'period_number',
        'due_date',
        'amount_due',
        'amount_paid',
        'payment_date',
        'payment_method',
        'payment_reference',
        'status',
        'recorded_by',
        'verified_by',
        'notes',
        'idempotency_key',
        'version',
    ];

    protected $casts = [
        'period_number' => 'integer',
        'due_date' => 'date',
        'payment_date' => 'date',
        'amount_due' => 'decimal:2',
        'amount_paid' => 'decimal:2',
        'version' => 'integer',
    ];

    public function committee(): BelongsTo
    {
        return $this->belongsTo(Committee::class, 'committee_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(CommitteeMember::class, 'committee_member_id');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(CommitteePeriod::class, 'period_id');
    }
}
