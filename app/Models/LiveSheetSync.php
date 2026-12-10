<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LiveSheetSync extends Model
{
    protected $fillable = [
        'user_id',
        'spreadsheet_id',
        'spreadsheet_name',
        'spreadsheet_url',
        'added_count',
        'updated_count',
        'removed_count',
        'changes',
        'reverted_at',
        'reverted_by',
    ];

    protected $casts = [
        'changes' => 'array',
        'reverted_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reverter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reverted_by');
    }
}
