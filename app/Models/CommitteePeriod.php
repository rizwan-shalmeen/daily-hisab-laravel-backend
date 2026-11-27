<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class CommitteePeriod extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $fillable = [
        'id',
        'committee_id',
        'period_number',
        'start_date',
        'due_date',
        'target_amount',
        'total_collected',
        'status',
        'version',
    ];

    protected $casts = [
        'period_number' => 'integer',
        'start_date' => 'date',
        'due_date' => 'date',
        'target_amount' => 'decimal:2',
        'total_collected' => 'decimal:2',
        'version' => 'integer',
    ];

    public function committee(): BelongsTo
    {
        return $this->belongsTo(Committee::class, 'committee_id');
    }

    public function contributions(): HasMany
    {
        return $this->hasMany(CommitteeContribution::class, 'period_id');
    }

    public function payout(): HasOne
    {
        return $this->hasOne(CommitteePayout::class, 'period_id');
    }

    public function draw(): HasOne
    {
        return $this->hasOne(CommitteeDraw::class, 'period_id');
    }
}
