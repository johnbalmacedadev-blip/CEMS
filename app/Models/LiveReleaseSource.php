<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LiveReleaseSource extends Model
{
    protected $fillable = [
        'spreadsheet_id',
        'plate_number',
        'vehicle_id',
        'created_by_sync',
        'status_before',
        'removed_at',
    ];

    protected $casts = [
        'created_by_sync' => 'boolean',
        'removed_at' => 'datetime',
    ];

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }
}
