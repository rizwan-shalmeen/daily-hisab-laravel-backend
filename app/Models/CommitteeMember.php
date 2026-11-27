<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CommitteeMember extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $fillable = [
        'id',
        'committee_id',
        'user_id',
        'member_name',
        'mobile_number',
        'normalized_mobile_number',
        'membership_status',
        'is_creator_member',
        'payout_position',
        'joined_at',
        'invited_by',
        'approved_by',
        'version',
    ];

    protected $casts = [
        'is_creator_member' => 'boolean',
        'payout_position' => 'integer',
        'joined_at' => 'datetime',
        'version' => 'integer',
    ];

    public function committee(): BelongsTo
    {
        return $this->belongsTo(Committee::class, 'committee_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function contributions(): HasMany
    {
        return $this->hasMany(CommitteeContribution::class, 'committee_member_id');
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(CommitteePayout::class, 'recipient_member_id');
    }
}
