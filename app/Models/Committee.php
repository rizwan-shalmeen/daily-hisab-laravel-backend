<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Committee extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $fillable = [
        'id',
        'created_by',
        'name',
        'description',
        'frequency',
        'contribution_amount',
        'currency',
        'start_date',
        'due_day_of_period',
        'total_members',
        'total_periods',
        'payout_method',
        'joining_method',
        'invite_code',
        'rules_and_notes',
        'status',
        'version',
    ];

    protected $casts = [
        'contribution_amount' => 'decimal:2',
        'start_date' => 'date',
        'due_day_of_period' => 'integer',
        'total_members' => 'integer',
        'total_periods' => 'integer',
        'version' => 'integer',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function members(): HasMany
    {
        return $this->hasMany(CommitteeMember::class, 'committee_id');
    }

    public function periods(): HasMany
    {
        return $this->hasMany(CommitteePeriod::class, 'committee_id')->orderBy('period_number');
    }

    public function contributions(): HasMany
    {
        return $this->hasMany(CommitteeContribution::class, 'committee_id');
    }

    public function draws(): HasMany
    {
        return $this->hasMany(CommitteeDraw::class, 'committee_id');
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(CommitteePayout::class, 'committee_id');
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(CommitteeActivityLog::class, 'committee_id')->latest();
    }
}
