<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class CommitteeDraw extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $fillable = [
        'id',
        'committee_id',
        'period_id',
        'period_number',
        'selected_member_id',
        'eligible_member_ids',
        'draw_date',
        'conducted_by',
        'draw_method',
        'notes',
    ];

    protected $casts = [
        'period_number' => 'integer',
        'eligible_member_ids' => 'array',
        'draw_date' => 'datetime',
    ];

    public function committee(): BelongsTo
    {
        return $this->belongsTo(Committee::class, 'committee_id');
    }

    public function selectedMember(): BelongsTo
    {
        return $this->belongsTo(CommitteeMember::class, 'selected_member_id');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(CommitteePeriod::class, 'period_id');
    }

    public function conductor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'conducted_by');
    }
}
