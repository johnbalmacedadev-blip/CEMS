<?php

namespace App\Http\Controllers;

use App\Models\BranchLocation;
use App\Models\GoogleSheetAccount;
use App\Models\SheetFeed;
use App\Support\AvailableSheetSync;
use App\Support\LiveReleaseSheetSync;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

class SheetFeedController extends Controller
{
    public function store(Request $request, LiveReleaseSheetSync $google)
    {
        $data = $request->validate([
            'kind' => ['required', 'in:combined,available'],
            'name' => ['nullable', 'string', 'max:150'],
            'spreadsheet' => ['required', 'string', 'max:500'],
            'branch_location_id' => ['required_if:kind,available', 'nullable', 'integer', 'exists:branch_locations,id'],
            'add_new_units' => ['nullable', 'boolean'],
        ]);

        try {
            $spreadsheetId = $google->normalizeId($data['spreadsheet']);
        } catch (RuntimeException $e) {
            return $this->back()->withInput()->with('error', $e->getMessage());
        }
        $combined = $data['kind'] === 'combined';
        if (preg_match('/[#&?]gid=(\d+)/', $data['spreadsheet'], $m)) {
            $gid = $m[1];
        } elseif ($combined && $spreadsheetId === SheetFeed::COMBINED_SPREADSHEET_ID) {
            $gid = SheetFeed::COMBINED_ALL_UNITS_GID;
        } else {
            $gid = '0';
        }

        if (SheetFeed::query()->where('spreadsheet_id', $spreadsheetId)->where('sheet_gid', $gid)->exists()) {
            return $this->back()->withInput()->with('error', 'This tab is already connected.');
        }

        $branch = $combined ? null : BranchLocation::query()->findOrFail($data['branch_location_id']);
        SheetFeed::query()->create([
            'name' => trim((string) ($data['name'] ?? '')) ?: ($combined ? 'ALL UNITS (combined)' : strtoupper($branch->name).' - AVAILABLE'),
            'kind' => $data['kind'],
            'spreadsheet_id' => $spreadsheetId,
            'sheet_gid' => $gid,
            'branch_location_id' => $branch?->id,
            'user_id' => $request->user()->id,
            'auto_sync' => false,
            'add_new_units' => $request->boolean('add_new_units'),
        ]);

        return $this->back()->with('success', 'Connected the tab. Click Preview to see what would change before syncing.');
    }

    public function update(Request $request, SheetFeed $feed)
    {
        $request->validate([
            'auto_sync' => ['nullable', 'boolean'],
            'add_new_units' => ['nullable', 'boolean'],
        ]);
        if ($request->has('auto_sync')) {
            if ($request->boolean('auto_sync') && ! GoogleSheetAccount::query()->exists()) {
                return $this->back()->with('error', 'Connect Google before turning on automatic sync.');
            }
            $feed->auto_sync = $request->boolean('auto_sync');
        }
        if ($request->has('add_new_units')) {
            $feed->add_new_units = $request->boolean('add_new_units');
        }
        $feed->save();

        return $this->back()->with('success', $feed->name.': automatic sync is '.($feed->auto_sync ? 'on' : 'off').'.');
    }

    public function destroy(SheetFeed $feed)
    {
        $feed->delete();

        return $this->back()->with('success', 'Disconnected '.$feed->name.'. Units already synced were kept.');
    }

    public function preview(Request $request, SheetFeed $feed, AvailableSheetSync $service)
    {
        @set_time_limit(300);
        try {
            $report = $service->run($feed, $request->user(), true);
        } catch (Throwable $e) {
            return $this->back()->with('error', $feed->name.': '.$e->getMessage());
        }

        $key = 'sheet-feed-preview:'.$request->user()->id.':'.$feed->id;
        Cache::put($key, $report, now()->addMinutes(30));

        return $this->back()->with('sheet_feed_preview', $key);
    }

    public function sync(Request $request, SheetFeed $feed, AvailableSheetSync $service)
    {
        @set_time_limit(300);
        try {
            $report = $service->run($feed, $request->user(), false, true);
        } catch (Throwable $e) {
            return $this->back()->with('error', $feed->name.': '.$e->getMessage());
        }

        return $this->back()->with('success', sprintf(
            '%s: added %d, updated %d, %d already up to date.',
            $feed->name,
            $report['added'],
            $report['updated'],
            $report['unchanged']
        ));
    }

    /** Polled by the settings page every 20 seconds. */
    public function status(SheetFeed $feed, AvailableSheetSync $service)
    {
        return response()->json($service->liveStatus($feed));
    }

    /** Live status and counts of the combined sheet before it is connected. */
    public function combinedStatus(Request $request, AvailableSheetSync $service)
    {
        $feed = new SheetFeed([
            'name' => 'ALL UNITS (combined)',
            'kind' => 'combined',
            'spreadsheet_id' => SheetFeed::COMBINED_SPREADSHEET_ID,
            'sheet_gid' => SheetFeed::COMBINED_ALL_UNITS_GID,
            'user_id' => $request->user()?->id,
        ]);
        $feed->id = 0;

        return response()->json($service->liveStatus($feed));
    }

    private function back()
    {
        return redirect()->to(route('settings.import-data').'#available-sync');
    }
}
