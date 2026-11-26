<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SyncLog extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'id',
        'user_id',
        'device_id',
        'sync_type',
        'status',
        'records_pushed',
        'records_pulled',
        'conflicts_resolved',
        'details',
        'client_ip',
    ];

    protected $casts = [
        'details' => 'array',
        'records_pushed' => 'integer',
        'records_pulled' => 'integer',
        'conflicts_resolved' => 'integer',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function device()
    {
        return $this->belongsTo(Device::class);
    }
}
