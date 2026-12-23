<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A spreadsheet tab of available units that the system reads on a schedule.
 */
class SheetFeed extends Model
{
    /** "COMBINED - AVAILABLE-RESERVED-RELEASED UNITS (LIVE)" and its ALL UNITS tab. */
    public const COMBINED_SPREADSHEET_ID = '1-DdAVKPqlKqeFjxuF3fXRg-Bq8oDe9f2DgsEDlKmpXk';

    public const COMBINED_ALL_UNITS_GID = '791451611';

    /** Sheets the combined sheet imports from (the live units sheet and the purchase price sheet). */
    public const COMBINED_SOURCE_IDS = [
        '16OPj0l-t7tK4wiJI3PFJNbV4RUG-7tIOlrn3xWae6no',
        '1Ljw-emChEOEfeQdFRSNM3ytnatR63DAMck9Vl13oRe8',
    ];

    protected $fillable = [
        'name',
        'spreadsheet_id',
        'sheet_gid',
        'kind',
        'branch_location_id',
        'user_id',
        'auto_sync',
        'add_new_units',
        'content_hash',
        'last_checked_at',
        'last_synced_at',
        'last_error',
        'last_report',
        'row_hashes',
        'source_versions',
        'last_change_seen_at',
        'last_downloaded_at',
    ];

    protected $casts = [
        'auto_sync' => 'boolean',
        'add_new_units' => 'boolean',
        'last_checked_at' => 'datetime',
        'last_synced_at' => 'datetime',
        'last_report' => 'array',
        'row_hashes' => 'array',
        'source_versions' => 'array',
        'last_change_seen_at' => 'datetime',
        'last_downloaded_at' => 'datetime',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(BranchLocation::class, 'branch_location_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Key used in live_sheet_syncs so history and revert stay per tab. */
    public function trackingKey(): string
    {
        return 'feed:'.$this->id;
    }

    public function isCombined(): bool
    {
        return $this->kind === 'combined';
    }

    public function sheetUrl(): string
    {
        return 'https://docs.google.com/spreadsheets/d/'.$this->spreadsheet_id.'/edit#gid='.$this->sheet_gid;
    }
}
