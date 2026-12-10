<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReleaseSyncSource extends Model
{
    protected $fillable = [
        'user_id',
        'name',
        'source_type',
        'spreadsheet_id',
        'spreadsheet_url',
        'stored_path',
        'original_filename',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function trackingKey(): string
    {
        if ($this->source_type === 'upload') {
            return 'upload-'.$this->id;
        }

        return (string) $this->spreadsheet_id;
    }

    public function typeLabel(): string
    {
        return match ($this->source_type) {
            'google' => 'Google account',
            'upload' => 'Uploaded file',
            default => 'Public link',
        };
    }
}
