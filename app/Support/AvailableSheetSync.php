<?php

namespace App\Support;

use App\Models\BranchLocation;
use App\Models\GoogleSheetAccount;
use App\Models\LiveSheetSync;
use App\Models\Make;
use App\Models\SheetFeed;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleExpense;
use App\Models\VehicleModel;
use App\Models\VehicleStatusDetail;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * One-way sync from a Google Sheet tab into vehicles, vehicle_expenses and vehicle_status_details.
 *
 * Two kinds of feed:
 *  - available: one branch's AVAILABLE tab. Only the main list is read (it ends at the first gap of
 *    5+ blank rows). Status is never changed; the purchase price of an existing unit is never changed.
 *  - combined: the ALL UNITS tab of the combined workbook. Each row carries BRANCH, UNIT STATUS and
 *    DATA SOURCE. Only LIVE SHEET rows are read. Status, branch, purchase price (when above 0),
 *    totals and sale details follow the sheet.
 *
 * Both kinds:
 *  - Blank cells never erase what the system already has.
 *  - Total capital is recalculated as purchase price + repair costs.
 *  - Units missing from the sheet are only listed, never changed or deleted.
 *  - Every applied sync is logged in live_sheet_syncs and can be undone.
 */
class AvailableSheetSync
{
    private const BLANK_ROWS_END_LIST = 5;

    /** Bump when the sync rules change so the next check re-applies the sheet once. */
    private const RULES_VERSION = 3;

    private const COMBINED_TAB = 'ALL UNITS';

    /** Sheet header key => vehicle_expenses column. */
    private const EXPENSE_COLUMNS = [
        'PAINTITEMS' => 'paint_items',
        'PAINTCOSTS' => 'paint_costs',
        'MECHANICALELECTRICALITEMS' => 'mechanical_electrical_items',
        'MECHANICALELECTRICALCOSTS' => 'mechanical_electrical_costs',
        'SCANNERITEMS' => 'cluster_items',
        'SCANNERCOSTS' => 'cluster_costs',
        'AIRCONITEMS' => 'aircon_items',
        'AIRCONCOST' => 'aircon_cost',
        'INTERIORITEMS' => 'interior_items',
        'INTERIORCOSTS' => 'interior_costs',
        'PAPERSITEMS' => 'papers_items',
        'PAPERSCOSTS' => 'papers_costs',
        'TYRESBATTERYITEMS' => 'tyres_battery_items',
        'TYRESBATTERYCOST' => 'tyres_battery_cost',
        'MISCITEMS' => 'misc_items',
        'MISCCOSTS' => 'misc_costs',
        'TOTALREPAIRITEMS' => 'total_repair_items',
        'TOTALREPAIRCOST' => 'total_repair_cost',
        'ADDITIONALREPAIRS' => 'post_reservation_repairs',
        'ADDITONALREPAIRS' => 'post_reservation_repairs',
        'ADDITIONALREPAIRSCOST' => 'post_reservation_repairs_cost',
        'ADDITONALREPAIRSCOST' => 'post_reservation_repairs_cost',
    ];

    private const VEHICLE_FIELDS = [
        'year', 'make_id', 'model_id', 'make', 'model', 'variant', 'transmission', 'fuel_type',
        'kilometers', 'plate_number', 'colour', 'with_tools', 'with_matting', 'with_spare_tire',
        'purchase_price', 'posted_price', 'sold_price', 'total_costs', 'total_revenue', 'total_profit',
        'purchased_from', 'purchase_date', 'spare_key', 'status', 'branch_location_id', 'sheet_list',
    ];

    private const EXPENSE_FIELDS = [
        'paint_items', 'paint_costs', 'mechanical_electrical_items', 'mechanical_electrical_costs',
        'cluster_items', 'cluster_costs', 'aircon_items', 'aircon_cost', 'interior_items', 'interior_costs',
        'papers_items', 'papers_costs', 'tyres_battery_items', 'tyres_battery_cost', 'misc_items', 'misc_costs',
        'total_repair_items', 'total_repair_cost', 'post_reservation_repairs', 'post_reservation_repairs_cost',
        'total_capital_repair_capital_posted', 'price',
    ];

    /** Sale detail fields the combined sheet can fill. */
    private const SALE_FIELDS = [
        'sale_date', 'sales_price', 'sale_reservation_amount', 'sales_person_reserved', 'sales_person_release',
        'cash_financing', 'financing_company', 'sale_origin', 'agent_cost', 'finance_revenue_1', 'finance_revenue_2',
        'transfer_cost', 'release_date', 'days_from_reservation_to_release', 'customer_first_name', 'customer_last_name',
        'customer_date_of_birth', 'customer_gender', 'customer_location', 'customer_purpose', 'report_month',
    ];

    /** @var array<string, Make>|null */
    private ?array $makes = null;

    /** Where the last download read from, for looking up OLD FILE rows of missing units. */
    private ?array $lastDownload = null;

    /** Edit times read just before a download, saved once the download succeeds. */
    private ?array $pendingVersions = null;

    public function __construct(private LiveReleaseSheetSync $google)
    {
    }

    /**
     * Check the tab and apply changes. With $dryRun nothing is saved and the report is returned.
     *
     * @param  array<int, array<int, mixed>>|null  $grid  Rows to use instead of downloading (tests and files).
     * @return array<string, mixed> report
     */
    public function run(SheetFeed $feed, ?User $user = null, bool $dryRun = false, bool $force = false, ?array $grid = null): array
    {
        $feed->last_checked_at = now();
        try {
            // Automatic runs first ask Google only for the sheets' last-edited times (a tiny request)
            // and download nothing when no sheet was edited.
            if ($grid === null && ! $dryRun && ! $force && ! $this->shouldDownload($feed)) {
                $feed->last_error = null;
                $feed->save();

                return ['unchanged_sheet' => true] + ($feed->last_report ?? []);
            }
            if ($grid === null) {
                // Edit times as of this download; the live status compares against them.
                if (! $dryRun && $this->pendingVersions === null) {
                    try {
                        $this->pendingVersions = $this->editedTimes($feed);
                    } catch (Throwable) {
                        $this->pendingVersions = null;
                    }
                }
                $grid = $this->download($feed);
                if (! $dryRun) {
                    $feed->last_downloaded_at = now();
                    if ($this->pendingVersions !== null) {
                        $feed->source_versions = $this->pendingVersions;
                    }
                }
                $this->pendingVersions = null;
            }
        } catch (Throwable $e) {
            if (! $dryRun) {
                $feed->last_error = $e->getMessage();
                $feed->save();
            }
            throw $e instanceof RuntimeException ? $e : new RuntimeException($e->getMessage(), 0, $e);
        }

        $hash = hash('sha256', json_encode([$grid, $feed->kind, $feed->branch_location_id, $feed->add_new_units, self::RULES_VERSION]));
        if (! $dryRun && ! $force && $feed->content_hash === $hash) {
            $feed->last_error = null;
            $feed->save();

            return ['unchanged_sheet' => true] + ($feed->last_report ?? []);
        }

        $parsed = $this->parse($grid, $feed->isCombined());
        if ($feed->isCombined() && $this->lastDownload !== null) {
            $this->addOldFileRows($parsed);
        }
        $this->lastDownload = null;
        // Automatic runs apply only rows that changed since the last sync; Sync now re-checks every row.
        $previous = $force ? [] : (array) ($feed->row_hashes ?? []);
        $report = $this->apply($feed, $parsed, $user, $dryRun, $previous);

        if (! $dryRun) {
            $feed->content_hash = $hash;
            $feed->row_hashes = $report['row_hashes'];
            $feed->last_error = null;
            $feed->last_synced_at = now();
            unset($report['row_hashes']);
            $feed->last_report = $report;
            $feed->save();
        }
        unset($report['row_hashes']);

        return $report;
    }

    /**
     * True when one of the watched spreadsheets was edited, for a few minutes after an edit
     * (formula tabs like ALL UNITS recalculate a little later), or every 15 minutes as a safety net.
     */
    private function shouldDownload(SheetFeed $feed): bool
    {
        $versions = $this->editedTimes($feed);
        $changed = $versions !== (array) ($feed->source_versions ?? []);
        if ($changed) {
            $feed->last_change_seen_at = now();
        }
        $this->pendingVersions = $versions;
        $recentEdit = $feed->last_change_seen_at && $feed->last_change_seen_at->gt(now()->subMinutes(3));
        $safetyNet = ! $feed->last_downloaded_at || $feed->last_downloaded_at->lt(now()->subMinutes(15));

        return $changed || $recentEdit || $safetyNet || in_array(null, $versions, true);
    }

    /**
     * @return array<string, string|null> spreadsheet id => last edited time
     */
    private function editedTimes(SheetFeed $feed): array
    {
        $account = GoogleSheetAccount::query()->where('user_id', $feed->user_id)->first()
            ?? GoogleSheetAccount::query()->oldest('id')->first();
        if (! $account) {
            throw new RuntimeException('Connect a Google account that can open this spreadsheet first.');
        }
        $token = $this->google->accessToken($account);
        $ids = array_values(array_unique(array_merge(
            [$feed->spreadsheet_id],
            $feed->isCombined() && $feed->spreadsheet_id === SheetFeed::COMBINED_SPREADSHEET_ID ? SheetFeed::COMBINED_SOURCE_IDS : []
        )));
        $times = [];
        foreach ($ids as $id) {
            try {
                $response = Http::withToken($token)->timeout(20)
                    ->get('https://www.googleapis.com/drive/v3/files/'.rawurlencode($id), ['fields' => 'modifiedTime', 'supportsAllDrives' => 'true']);
                $times[$id] = $response->successful() ? (string) $response->json('modifiedTime') : null;
            } catch (Throwable) {
                $times[$id] = null;
            }
        }
        // A source the account cannot open is ignored (the 15-minute safety net still covers it).
        if (count($times) > 1) {
            $times = array_filter($times, fn ($t, $id) => $t !== null || $id === $feed->spreadsheet_id, ARRAY_FILTER_USE_BOTH);
        }
        ksort($times);

        return $times;
    }

    /**
     * Live status for the settings page: were the sheets edited after the last download?
     * Asks Google only for edit times (cached 20 seconds), never downloads the sheet.
     */
    public function liveStatus(SheetFeed $feed): array
    {
        $error = null;
        $times = [];
        try {
            $times = Cache::remember('sheet-feed-edited:'.$feed->id, 20, fn () => $this->editedTimes($feed));
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
        $known = (array) ($feed->source_versions ?? []);
        $editedAfter = [];
        foreach ($times as $id => $time) {
            if ($time !== null && (! isset($known[$id]) || strcmp($time, (string) $known[$id]) > 0)) {
                $editedAfter[] = $time;
            }
        }
        $lastEdit = $times === [] ? null : max(array_map('strval', array_filter($times)));
        $report = (array) ($feed->last_report ?? []);
        $fmt = fn ($d) => $d ? $d->copy()->timezone(config('app.timezone'))->format('M j, Y g:i:s A') : null;

        return [
            'feed_id' => $feed->id,
            'auto_sync' => (bool) $feed->auto_sync,
            'pending' => $error === null && ($feed->last_downloaded_at === null || $editedAfter !== []),
            'never_synced' => $feed->last_downloaded_at === null,
            'sheet_edited_at' => $lastEdit ? Carbon::parse($lastEdit)->timezone(config('app.timezone'))->format('M j, Y g:i:s A') : null,
            'last_checked_at' => $fmt($feed->last_checked_at),
            'last_downloaded_at' => $fmt($feed->last_downloaded_at),
            'last_synced_at' => $fmt($feed->last_synced_at),
            'last_result' => isset($report['checked_at']) ? [
                'at' => $report['checked_at'],
                'added' => (int) ($report['added'] ?? 0),
                'updated' => (int) ($report['updated'] ?? 0),
                'status_changed' => (int) ($report['status_changed'] ?? 0),
                'rows_changed' => $report['rows_changed_in_sheet'] ?? null,
            ] : null,
            'error' => $error ?? $feed->last_error,
            'counts' => $feed->isCombined() ? $this->countsOverview($feed) : null,
            'now' => now()->format('g:i:s A'),
        ];
    }

    /**
     * Unit counts per tab from the combined sheet's SYNC STATUS tab (cached 60 seconds),
     * next to the same counts in the database.
     */
    public function countsOverview(SheetFeed $feed): array
    {
        try {
            $grid = Cache::remember('sheet-feed-counts:'.$feed->id, 60, function () use ($feed) {
                $account = GoogleSheetAccount::query()->where('user_id', $feed->user_id)->first()
                    ?? GoogleSheetAccount::query()->oldest('id')->first();
                if (! $account) {
                    throw new RuntimeException('No Google account connected.');
                }
                $response = Http::withToken($this->google->accessToken($account))->timeout(30)
                    ->get('https://sheets.googleapis.com/v4/spreadsheets/'.rawurlencode($feed->spreadsheet_id).'/values:batchGet?ranges='
                        .rawurlencode("'SYNC STATUS'!A1:G40").'&ranges='.rawurlencode("'TOTALS CHECK'!A1:G60"));
                if (! $response->successful()) {
                    throw new RuntimeException('Could not read the SYNC STATUS tab (HTTP '.$response->status().').');
                }
                $ranges = (array) $response->json('valueRanges', []);

                return ['sync' => (array) ($ranges[0]['values'] ?? []), 'totals' => (array) ($ranges[1]['values'] ?? [])];
            });
            if (! isset($grid['sync'])) {
                Cache::forget('sheet-feed-counts:'.$feed->id);
                $grid = ['sync' => $grid, 'totals' => []];
            }
            $totalsGrid = $grid['totals'];
            $grid = $grid['sync'];
        } catch (Throwable $e) {
            return ['error' => $e->getMessage(), 'rows' => []];
        }

        $num = fn ($v) => $v === null || trim((string) $v) === '' ? null : (int) str_replace(',', '', (string) $v);
        $sheet = [];
        $start = null;
        $inTable = false;
        foreach ($grid as $row) {
            $first = trim((string) ($row[0] ?? ''));
            if ($first === 'Live tab') {
                $inTable = true;

                continue;
            }
            if ($inTable && $first === '') {
                $inTable = false;
            }
            if ($inTable) {
                $sheet[] = [
                    'tab' => $first,
                    'live' => $num($row[2] ?? null),
                    'all_units' => $num($row[3] ?? null),
                    'match' => trim((string) ($row[4] ?? '')),
                ];
            }
            // "Rows the private sheet adds up" table: Branch | Month | First row | Last row.
            if (preg_match('/^(FLAGSHIP|ANNEX)$/', $first) && isset($row[1])) {
                try {
                    $month = Carbon::parse('1 '.trim((string) $row[1]))->startOfMonth();
                    $start = $start === null || $month->lt($start) ? $month : $start;
                    $endMonth = ! isset($endMonth) || $month->gt($endMonth) ? $month : $endMonth;
                } catch (Throwable) {
                }
            }
        }

        // Database counts by branch and status.
        $db = [];
        foreach (Vehicle::query()->join('branch_locations', 'branch_locations.id', '=', 'vehicles.branch_location_id')
            ->selectRaw('UPPER(branch_locations.name) as branch, vehicles.status, COUNT(*) as total')
            ->groupBy('branch', 'vehicles.status')->get() as $r) {
            $db[$r->branch][$r->status] = (int) $r->total;
        }
        // Available stock split by where the sheet lists it (set by the combined sync).
        $lists = [];
        foreach (Vehicle::query()->join('branch_locations', 'branch_locations.id', '=', 'vehicles.branch_location_id')
            ->whereIn('vehicles.status', ['Available', 'Under Maintenance'])
            ->selectRaw("UPPER(branch_locations.name) as branch, COALESCE(vehicles.sheet_list, '') as list, COUNT(*) as total")
            ->groupBy('branch', 'list')->get() as $r) {
            $lists[$r->branch][$r->list] = (int) $r->total;
        }
        $haveLists = collect($lists)->flatten()->isNotEmpty() && collect($lists)->contains(fn ($l) => ($l['main'] ?? 0) + ($l['fastbreak'] ?? 0) > 0);
        $released = [];
        if ($start) {
            foreach (DB::table('vehicles')->join('branch_locations', 'branch_locations.id', '=', 'vehicles.branch_location_id')
                ->join('vehicle_status_details as d', 'd.plate_number', '=', 'vehicles.plate_number')
                ->where('vehicles.status', 'Released')->where('d.release_date', '>=', $start->toDateString())
                ->where('d.release_date', '<=', ($endMonth ?? $start)->copy()->endOfMonth()->toDateString())
                ->selectRaw('UPPER(branch_locations.name) as branch, COUNT(DISTINCT vehicles.id) as total')
                ->groupBy('branch')->get() as $r) {
                $released[$r->branch] = (int) $r->total;
            }
        }

        $byTab = [];
        foreach ($sheet as $r) {
            $byTab[$r['tab']] = $r['live'] ?? $r['all_units'];
        }
        $rows = [];
        foreach ($sheet as $r) {
            $dbCount = null;
            $compare = null;
            $note = '';
            if (preg_match('/^(FLAGSHIP|ANNEX) - (AVAILABLE|RESERVED|RELEASED|FASTBREAK\/OTHER)$/', $r['tab'], $m)) {
                [$branch, $group] = [$m[1], $m[2]];
                if ($group === 'AVAILABLE' && $haveLists) {
                    $dbCount = $lists[$branch]['main'] ?? 0;
                    $compare = $r['live'];
                    $other = array_sum($lists[$branch] ?? []) - $dbCount - ($lists[$branch]['fastbreak'] ?? 0);
                    $note = 'Database: Available in the main list (FASTBREAK/OTHER below).'
                        .($other > 0 ? ' '.$other.' more Available in the database are not on the sheet.' : '');
                } elseif ($group === 'AVAILABLE') {
                    $dbCount = ($db[$branch]['Available'] ?? 0) + ($db[$branch]['Under Maintenance'] ?? 0);
                    $compare = ($r['live'] ?? 0) + ($byTab[$branch.' - FASTBREAK/OTHER'] ?? 0);
                    $note = 'Database Available includes the FASTBREAK/OTHER units.';
                } elseif ($group === 'RESERVED') {
                    $dbCount = $db[$branch]['Reserved'] ?? 0;
                    $compare = $r['live'];
                } elseif ($group === 'RELEASED' && $start) {
                    $dbCount = $released[$branch] ?? 0;
                    $compare = $r['live'];
                    $note = 'Database: released '.$start->format('M j, Y').' to '.($endMonth ?? $start)->copy()->endOfMonth()->format('M j, Y').'.';
                } elseif ($group === 'FASTBREAK/OTHER' && $haveLists) {
                    $dbCount = $lists[$branch]['fastbreak'] ?? 0;
                    $compare = $r['live'];
                    $note = 'Database: Available in the FASTBREAK/OTHER list.';
                } elseif ($group === 'FASTBREAK/OTHER') {
                    $note = 'Counted in Available in the database.';
                }
            } elseif ($r['tab'] === 'All units') {
                $dbCount = array_sum(array_map('array_sum', $db));
                $note = 'Every unit in the database, all statuses.';
            }
            $rows[] = $r + [
                'database' => $dbCount,
                'db_match' => $dbCount === null || $compare === null ? null : $dbCount === $compare,
                'note' => $note,
            ];
        }

        return [
            'error' => null,
            'rows' => $rows,
            'covered' => $start ? $start->format('F Y').' to '.($endMonth ?? $start)->format('F Y') : null,
            'months' => $this->monthChecks($totalsGrid),
            'unmatched' => $this->unmatchedUnits($feed),
        ];
    }

    /**
     * Released units and profit per branch and month: the sheet's TOTALS CHECK (ALL UNITS column)
     * next to the database, counted by the same month block (report_month) and by release date.
     *
     * @param  array<int, array<int, mixed>>  $totalsGrid
     * @return array<int, array<string, mixed>>
     */
    private function monthChecks(array $totalsGrid): array
    {
        $num = fn ($v) => $v === null || trim((string) $v) === '' ? null : (float) str_replace(',', '', (string) $v);
        $sheet = [];
        foreach ($totalsGrid as $row) {
            $what = trim((string) ($row[0] ?? ''));
            if (! in_array($what, ['Released units', 'Released profit'], true)) {
                continue;
            }
            $month = $this->reportMonth($row[2] ?? '');
            if (! $month) {
                continue;
            }
            $key = strtoupper(trim((string) ($row[1] ?? ''))).'|'.$month;
            $sheet[$key][$what === 'Released units' ? 'units' : 'profit'] = $num($row[5] ?? null);
        }
        if ($sheet === []) {
            return [];
        }

        $base = fn () => DB::table('vehicles')
            ->join('branch_locations', 'branch_locations.id', '=', 'vehicles.branch_location_id')
            ->join('vehicle_status_details as d', 'd.plate_number', '=', 'vehicles.plate_number')
            ->where('vehicles.status', 'Released');
        $byBlock = [];
        foreach ($base()->whereNotNull('d.report_month')
            ->selectRaw('UPPER(branch_locations.name) as branch, d.report_month as m, COUNT(DISTINCT vehicles.id) as units, SUM(vehicles.total_profit) as profit')
            ->groupBy('branch', 'm')->get() as $r) {
            $byBlock[$r->branch.'|'.substr((string) $r->m, 0, 10)] = $r;
        }
        $byDate = [];
        foreach ($base()->whereNotNull('d.release_date')
            ->selectRaw("UPPER(branch_locations.name) as branch, DATE_FORMAT(d.release_date, '%Y-%m-01') as m, COUNT(DISTINCT vehicles.id) as units")
            ->groupBy('branch', 'm')->get() as $r) {
            $byDate[$r->branch.'|'.$r->m] = (int) $r->units;
        }

        $out = [];
        foreach ($sheet as $key => $v) {
            [$branch, $month] = explode('|', $key);
            $db = $byBlock[$key] ?? null;
            $dbUnits = $db ? (int) $db->units : 0;
            $dbProfit = $db ? round((float) $db->profit) : 0.0;
            $out[] = [
                'branch' => $branch,
                'month' => Carbon::parse($month)->format('F Y'),
                'sheet_units' => $v['units'] ?? null,
                'db_units' => $dbUnits,
                'sheet_profit' => $v['profit'] ?? null,
                'db_profit' => $dbProfit,
                'by_release_date' => $byDate[$key] ?? 0,
                'match' => ($v['units'] ?? null) === null ? null
                    : ((int) $v['units'] === $dbUnits && ($v['profit'] === null || abs((float) $v['profit'] - $dbProfit) < 5)),
            ];
        }
        usort($out, fn ($a, $b) => [$a['branch'], Carbon::parse('1 '.$a['month'])] <=> [$b['branch'], Carbon::parse('1 '.$b['month'])]);

        return $out;
    }

    /**
     * Cars the last sync could not settle, so counts can still differ: listed with the reason.
     *
     * @return array<int, array<string, string>>
     */
    private function unmatchedUnits(SheetFeed $feed): array
    {
        $report = (array) ($feed->last_report ?? []);
        $out = [];
        foreach ((array) ($report['missing_from_tab'] ?? []) as $m) {
            $out[] = ['plate' => (string) $m['plate'], 'reason' => $m['status'].' in the database; '.($m['note'] ?? 'not in the sheet')];
        }
        foreach ((array) ($report['conflicts'] ?? []) as $c) {
            $out[] = ['plate' => (string) $c['plate'], 'reason' => $c['status'].' in the database, '.($c['sheet_status'] ?? '').' in the sheet (not changed)'];
        }
        foreach ((array) ($report['skipped_new'] ?? []) as $n) {
            $out[] = ['plate' => (string) $n['plate'], 'reason' => 'In the sheet but not added ('.($n['status'] ?? '').')'];
        }
        foreach ((array) ($report['bad_rows'] ?? []) as $b) {
            $out[] = ['plate' => (string) ($b['plate'] ?: 'row '.$b['row']), 'reason' => 'Sheet row '.$b['row'].' has no readable plate number ('.$b['unit'].')'];
        }

        return $out;
    }

    /**
     * Undo one sync of a feed. Only the newest open sync of that feed can be reverted.
     */
    public function revert(LiveSheetSync $sync, ?User $user = null): void
    {
        if ($sync->reverted_at) {
            throw new RuntimeException('This sync was already reverted.');
        }
        $newer = LiveSheetSync::query()
            ->where('spreadsheet_id', $sync->spreadsheet_id)
            ->whereNull('reverted_at')
            ->where('id', '>', $sync->id)
            ->exists();
        if ($newer) {
            throw new RuntimeException('Revert the newest sync first. Later syncs were applied on top of this one.');
        }

        DB::transaction(function () use ($sync, $user) {
            foreach (array_reverse($sync->changes ?? []) as $change) {
                $plate = (string) ($change['plate'] ?? '');
                if (($change['action'] ?? '') === 'created') {
                    $vehicle = Vehicle::query()->find($change['vehicle_id'] ?? 0);
                    if ($vehicle && $this->normalizePlate($vehicle->plate_number) === $plate) {
                        VehicleExpense::query()->where('plate_number', $vehicle->plate_number)->delete();
                        VehicleStatusDetail::query()->where('plate_number', $vehicle->plate_number)->delete();
                        $vehicle->delete();
                    }

                    continue;
                }
                if (is_array($change['before'] ?? null)) {
                    $this->restore($change['before'], (int) ($change['vehicle_id'] ?? 0));
                }
            }
            $sync->reverted_at = now();
            $sync->reverted_by = $user?->id;
            $sync->save();

            $feedId = (int) str_replace('feed:', '', (string) $sync->spreadsheet_id);
            SheetFeed::query()->whereKey($feedId)->update([
                'auto_sync' => false,
                'content_hash' => null,
                'row_hashes' => null,
                'source_versions' => null,
            ]);
        });
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    public function download(SheetFeed $feed): array
    {
        $account = GoogleSheetAccount::query()->where('user_id', $feed->user_id)->first()
            ?? GoogleSheetAccount::query()->oldest('id')->first();
        if (! $account) {
            throw new RuntimeException('Connect a Google account that can open this spreadsheet first.');
        }
        $token = $this->google->accessToken($account);
        $id = rawurlencode($feed->spreadsheet_id);

        // Preferred: Sheets API, only this tab.
        $meta = Http::withToken($token)->timeout(30)
            ->get("https://sheets.googleapis.com/v4/spreadsheets/{$id}", ['fields' => 'sheets.properties(sheetId,title)']);
        if ($meta->successful()) {
            $title = null;
            foreach ((array) $meta->json('sheets') as $sheet) {
                if ((string) ($sheet['properties']['sheetId'] ?? '') === (string) $feed->sheet_gid) {
                    $title = (string) $sheet['properties']['title'];
                }
            }
            if ($title === null) {
                throw new RuntimeException('The tab of '.$feed->name.' no longer exists in the spreadsheet.');
            }
            $tab = "'".str_replace("'", "''", $title)."'";

            // How many rows to read: for ALL UNITS only up to the last LIVE SHEET row (they come first).
            $columnA = Http::withToken($token)->timeout(60)->connectTimeout(30)
                ->get("https://sheets.googleapis.com/v4/spreadsheets/{$id}/values/".rawurlencode($tab.'!A:A'));
            if ($columnA->successful()) {
                $cells = (array) $columnA->json('values', []);
                $last = count($cells);
                if ($feed->isCombined()) {
                    $last = 1;
                    foreach ($cells as $index => $cell) {
                        if ($this->key($cell[0] ?? '') === 'LIVESHEET') {
                            $last = $index + 1;
                        }
                    }
                }

                // Large formula tabs time out when read in one request, so read 150 rows at a time.
                $grid = [];
                $chunk = 150;
                for ($start = 1; $start <= $last; $start += $chunk) {
                    $end = min($last, $start + $chunk - 1);
                    $part = Http::withToken($token)->timeout(120)->connectTimeout(30)->retry(2, 2000, throw: false)
                        ->get("https://sheets.googleapis.com/v4/spreadsheets/{$id}/values/".rawurlencode($tab.'!A'.$start.':BZ'.$end), [
                            'valueRenderOption' => 'FORMATTED_VALUE',
                            'majorDimension' => 'ROWS',
                        ]);
                    if (! $part->successful()) {
                        throw new RuntimeException('Google did not return rows '.$start.' to '.$end.' of '.$feed->name.' (HTTP '.$part->status().'). It will try again on the next check.');
                    }
                    $values = (array) $part->json('values', []);
                    for ($i = 0; $i <= $end - $start; $i++) {
                        $grid[] = $values[$i] ?? [];
                    }
                }
                $this->lastDownload = ['token' => $token, 'id' => $id, 'tab' => $tab, 'last' => $last];

                return $grid;
            }
        }

        $status = $meta->status();
        if ($status === 401) {
            throw new RuntimeException('Google rejected the saved sign-in for '.$account->email.'. Connect Google again.');
        }
        if ($status === 404) {
            throw new RuntimeException($account->email.' cannot open this spreadsheet.');
        }

        // Fallback when the Sheets API is not turned on: export only this tab as CSV.
        $csv = Http::withToken($token)->timeout(120)->withOptions(['allow_redirects' => true])
            ->get("https://docs.google.com/spreadsheets/d/{$id}/export", ['format' => 'csv', 'gid' => $feed->sheet_gid]);
        if (! $csv->successful() || str_starts_with(ltrim($csv->body()), '<')) {
            throw new RuntimeException($account->email.' cannot read this tab (HTTP '.$csv->status().'). Check that the email can open the spreadsheet.');
        }

        return $this->csvRows($csv->body());
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    public function csvRows(string $body): array
    {
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $body);
        rewind($stream);
        $rows = [];
        while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
            $rows[] = $row;
        }
        fclose($stream);

        return $rows;
    }

    /**
     * @param  array<int, array<int, mixed>>  $grid
     * @return array{rows: array<string, array<string, mixed>>, bad_rows: array<int, array<string, mixed>>, duplicates: array<int, string>, skipped_old: int}
     */
    public function parse(array $grid, bool $combined = false): array
    {
        $headerRow = null;
        foreach (array_slice($grid, 0, 15, true) as $r => $row) {
            foreach ((array) $row as $cell) {
                if ($this->key($cell) === 'PLATENUMBER') {
                    $headerRow = $r;
                    break 2;
                }
            }
        }
        if ($headerRow === null) {
            throw new RuntimeException('Could not find the PLATE NUMBER column in the tab. Was the header row changed?');
        }
        $columns = [];
        foreach ($grid[$headerRow] as $index => $cell) {
            $key = $this->key($cell);
            if ($key !== '' && ! isset($columns[$key])) {
                $columns[$key] = $index;
            }
        }
        $required = $combined ? ['YEAR', 'MAKE', 'MODEL', 'BRANCH', 'UNITSTATUS', 'DATASOURCE'] : ['YEAR', 'MAKE', 'MODEL'];
        foreach ($required as $name) {
            if (! isset($columns[$name])) {
                throw new RuntimeException('Could not find the '.$name.' column in the tab. Was the header row changed?');
            }
        }

        $rows = [];
        $bad = [];
        $duplicates = [];
        $skippedOld = 0;
        $oldRows = [];
        $oldNotes = [];
        $blankRun = 0;
        for ($i = $headerRow + 1, $n = count($grid); $i < $n; $i++) {
            $row = (array) $grid[$i];
            if (trim(implode('', array_map(fn ($v) => (string) $v, $row))) === '') {
                $blankRun++;
                if (! $combined && $blankRun >= self::BLANK_ROWS_END_LIST && $rows !== []) {
                    break;
                }

                continue;
            }
            $blankRun = 0;
            $cell = fn (string $key) => isset($columns[$key]) ? ($row[$columns[$key]] ?? null) : null;

            $status = null;
            $branch = null;
            $other = false;
            $isOld = false;
            if ($combined) {
                [$status, $other] = $this->unitStatus($cell('UNITSTATUS'));
                $branch = $this->text($cell('BRANCH'));
                if ($this->key($cell('DATASOURCE')) !== 'LIVESHEET') {
                    // OLD FILE rows only settle units that are no longer on the live sheet.
                    $skippedOld++;
                    $isOld = true;
                    $oldPlate = $this->normalizePlate((string) $cell('PLATENUMBER'));
                    if ($status !== 'Released') {
                        if ($oldPlate !== '') {
                            $oldNotes[$oldPlate] = 'Sheet old file: '.$this->text($cell('UNITSTATUS'));
                        }

                        continue;
                    }
                }
                if ($status === null) {
                    $bad[] = ['row' => $i + 1, 'plate' => trim((string) $cell('PLATENUMBER')), 'unit' => 'Unknown UNIT STATUS "'.$this->text($cell('UNITSTATUS')).'"'];

                    continue;
                }
            }

            $rawPlate = (string) $cell('PLATENUMBER');
            $plate = $this->normalizePlate($rawPlate);
            if (! preg_match('/^(?=.*\d)(?=.*[A-Z])[A-Z0-9]{5,12}$/', $plate)) {
                if ($isOld) {
                    continue;
                }
                $bad[] = ['row' => $i + 1, 'plate' => trim($rawPlate), 'unit' => trim($this->text($cell('YEAR')).' '.$this->text($cell('MAKE')).' '.$this->text($cell('MODEL')))];

                continue;
            }
            if (! $isOld && isset($rows[$plate])) {
                $duplicates[] = $plate;

                continue;
            }
            $expense = [];
            foreach (self::EXPENSE_COLUMNS as $key => $field) {
                if (! isset($columns[$key])) {
                    continue;
                }
                $value = str_ends_with($field, '_items') || $field === 'post_reservation_repairs'
                    ? $this->text($cell($key))
                    : $this->number($cell($key));
                if ($value !== null) {
                    $expense[$field] = $value;
                }
            }
            $item = [
                'sheet_row' => $i + 1,
                'plate_number' => $plate,
                'status' => $status,
                'branch' => $branch,
                'other_list' => $other,
                'year' => $this->year($cell('YEAR')),
                'make' => $this->text($cell('MAKE')),
                'model' => $this->text($cell('MODEL')),
                'variant' => $this->text($cell('VARIANT')),
                'transmission' => $this->transmission($cell('TRANSMISSION')),
                'fuel_type' => $this->fuel($cell('FUELTYPE')),
                'kilometers' => ($km = $this->number($cell('KILOMETERS'))) === null ? null : (int) round($km),
                'colour' => $this->text($cell('COLOR') ?? $cell('COLOUR')),
                'with_tools' => $this->yesNo($cell('WITHTOOLS')),
                'with_matting' => $this->yesNo($cell('WITHMATTING')),
                'with_spare_tire' => $this->yesNo($cell('WITHSPARETIRE')),
                'purchase_price' => $this->number($cell('PURCHASEPRICE')),
                'purchased_from' => $this->text($cell('PURCHASEDFROM')),
                'purchase_date' => $this->date($cell('FORMATTEDPURCHASEDATE') ?? $cell('PURCHASEDATE')),
                'spare_key' => $this->yesNo($cell('SPAREKEY')),
                'posted_price' => $this->positive($this->number($cell('POSTEDPRICE'))),
                'showroom' => $this->text($cell('SHOWROOM')),
                'expense' => $expense,
                'totals' => [],
                'sale' => [],
            ];
            if ($combined) {
                foreach (['total_costs' => 'TOTALCOSTS', 'total_revenue' => 'TOTALREVENUE', 'total_profit' => 'TOTALPROFIT'] as $field => $key) {
                    if (($value = $this->number($cell($key))) !== null) {
                        $item['totals'][$field] = $value;
                    }
                }
                [$cash, $company] = $this->cashFinancing($cell('CASHFINANCING'));
                $sale = [
                    'sale_date' => $this->date($cell('FORMATTEDSALEDATE')),
                    'sales_price' => $this->number($cell('SALESPRICE')),
                    'sale_reservation_amount' => $this->number($cell('SALERESERVATIONAMOUNT')),
                    'sales_person_reserved' => $this->text($cell('SALESPERSON')),
                    'sales_person_release' => $this->text($cell('SALESPERSONRELEASE')),
                    'cash_financing' => $cash,
                    'financing_company' => $company,
                    'sale_origin' => $this->text($cell('SALEORIGIN')),
                    'agent_cost' => $this->number($cell('AGENTCOST')),
                    'finance_revenue_1' => $this->number($cell('FINANCEREVENUE1')),
                    'finance_revenue_2' => $this->number($cell('FINANCEREVENUE2')),
                    'transfer_cost' => $this->number($cell('TRANSFERCOST')),
                    'release_date' => $this->date($cell('FORMATTEDRELEASEDATE')),
                    'days_from_reservation_to_release' => ($d = $this->number($cell('DAYSFROMRESERVATIONTORELEASE'))) === null ? null : (int) $d,
                    'customer_first_name' => $this->text($cell('CUSTOMERFIRSTNAME')),
                    'customer_last_name' => $this->text($cell('CUSTOMERLASTNAME')),
                    'customer_date_of_birth' => $this->date($cell('CUSTOMERDOB')),
                    'customer_gender' => $this->gender($cell('CUSTOMERGENDER')),
                    'customer_location' => $this->text($cell('CUSTOMERLOCATION')),
                    'customer_purpose' => $this->text($cell('CUSTOMERPURPOSE')),
                    // The month block the private sheet counts this sale in (TOTALS GROUP, e.g. "SEPTEMBER 2026").
                    'report_month' => $this->reportMonth($cell('TOTALSGROUP')),
                ];
                $item['sale'] = array_filter($sale, fn ($v) => $v !== null);
                if ($status === 'Released' && isset($item['sale']['sales_price']) && $item['sale']['sales_price'] > 0) {
                    $item['totals']['sold_price'] = $item['sale']['sales_price'];
                }
            }
            if ($isOld) {
                $oldRows[$plate] ??= $item + ['from_old_file' => true];
            } else {
                $rows[$plate] = $item;
            }
        }

        return [
            'rows' => $rows,
            'bad_rows' => $bad,
            'duplicates' => array_values(array_unique($duplicates)),
            'skipped_old' => $skippedOld,
            'old_rows' => $oldRows,
            'old_notes' => $oldNotes,
        ];
    }

    /**
     * @param  array{rows: array<string, array<string, mixed>>, bad_rows: array<int, array<string, mixed>>, duplicates: array<int, string>, skipped_old: int}  $parsed
     * @return array<string, mixed>
     */
    /**
     * @param  array<string, string>  $previousHashes  plate => row hash from the last sync; rows with the same hash are skipped.
     */
    private function apply(SheetFeed $feed, array $parsed, ?User $user, bool $dryRun, array $previousHashes = []): array
    {
        $combined = $feed->isCombined();
        // Combined sheet: it is the source of truth for every status except Archived.
        $locked = $combined ? ['Archived'] : ['Reserved', 'Released', 'Forfeited', 'Archived'];
        $report = [
            'kind' => $feed->kind,
            'checked_at' => now()->toDateTimeString(),
            'dry_run' => $dryRun,
            'sheet_units' => count($parsed['rows']),
            'sheet_counts' => [],
            'added' => 0,
            'updated' => 0,
            'unchanged' => 0,
            'rows_changed_in_sheet' => 0,
            'status_changed' => 0,
            'changes' => [],
            'conflicts' => [],
            'missing_from_tab' => [],
            'missing_price' => [],
            'skipped_new' => [],
            'bad_rows' => $parsed['bad_rows'],
            'duplicates' => $parsed['duplicates'],
            'skipped_old' => $parsed['skipped_old'],
            'sync_id' => null,
            'row_hashes' => [],
        ];
        foreach ($parsed['rows'] as $row) {
            $label = ($row['branch'] ?? $feed->branch?->name ?? '').' '.($row['status'] ?? 'Available');
            $report['sheet_counts'][$label] = ($report['sheet_counts'][$label] ?? 0) + 1;
        }
        ksort($report['sheet_counts']);

        $branches = [];
        foreach (BranchLocation::query()->get(['id', 'name']) as $branch) {
            $branches[$this->key($branch->name)] = $branch->id;
        }
        $history = [];

        DB::beginTransaction();
        try {
            $byPlate = [];
            foreach (Vehicle::query()->get() as $vehicle) {
                $key = $this->normalizePlate($vehicle->plate_number);
                if ($key !== '' && ! isset($byPlate[$key])) {
                    $byPlate[$key] = $vehicle;
                }
            }

            foreach ($parsed['rows'] as $plate => $row) {
                $vehicle = $byPlate[$plate] ?? null;
                $label = trim(($row['year'] ?? '').' '.($row['make'] ?? '').' '.($row['model'] ?? ''));
                $branchId = $combined
                    ? ($branches[$this->key($row['branch'])] ?? null)
                    : $feed->branch_location_id;
                $rowHash = hash('sha256', json_encode([$row, $branchId, $feed->kind, $feed->add_new_units, self::RULES_VERSION]));
                $report['row_hashes'][$plate] = $rowHash;

                // The row is the same as at the last sync: nothing to update.
                $sameAsLast = ($previousHashes[$plate] ?? null) === $rowHash;
                if ($vehicle && $sameAsLast && ! in_array($vehicle->status, $locked, true)) {
                    $report['unchanged']++;

                    continue;
                }
                if (! $sameAsLast) {
                    $report['rows_changed_in_sheet']++;
                }

                if (! $vehicle) {
                    if (! $feed->add_new_units || (! $combined && $row['other_list'])) {
                        $report['skipped_new'][] = ['plate' => $plate, 'unit' => $label, 'status' => $row['status']];

                        continue;
                    }
                    $vehicle = $this->create($feed, $row, $branchId);
                    $after = $this->snapshot($vehicle);
                    $report['added']++;
                    $report['changes'][] = ['action' => 'created', 'plate' => $plate, 'unit' => $label, 'status' => $vehicle->status, 'fields' => []];
                    $history[] = ['action' => 'created', 'plate' => $plate, 'vehicle_id' => $vehicle->id, 'label' => $label, 'before' => null];
                    if ((float) $vehicle->purchase_price <= 0) {
                        $report['missing_price'][] = ['plate' => $plate, 'unit' => $label, 'vehicle_id' => $vehicle->id];
                    }

                    continue;
                }

                if (in_array($vehicle->status, $locked, true)) {
                    $report['conflicts'][] = [
                        'plate' => $plate, 'unit' => $label, 'status' => $vehicle->status,
                        'sheet_status' => $row['status'] ?? 'Available', 'vehicle_id' => $vehicle->id,
                    ];

                    continue;
                }

                $before = $this->snapshot($vehicle);
                $this->update($feed, $vehicle, $row, $branchId);
                $after = $this->snapshot($vehicle);
                $fields = $this->diff($before, $after);
                if ($fields === []) {
                    $report['unchanged']++;

                    continue;
                }
                if (isset($fields['status'])) {
                    $report['status_changed']++;
                }
                $report['updated']++;
                $report['changes'][] = ['action' => 'updated', 'plate' => $plate, 'unit' => $label, 'vehicle_id' => $vehicle->id, 'fields' => $fields];
                $history[] = ['action' => 'updated', 'plate' => $plate, 'vehicle_id' => $vehicle->id, 'label' => $label, 'before' => $this->compact($before, $after)];
            }

            $stock = Vehicle::query()->orderBy('plate_number');
            if ($combined) {
                $stock->whereIn('status', ['Available', 'Under Maintenance', 'Reserved']);
            } elseif ($feed->branch_location_id) {
                $stock->where('branch_location_id', $feed->branch_location_id)->where('status', 'Available');
            } else {
                $stock->whereRaw('1 = 0');
            }
            foreach ($stock->get(['id', 'plate_number', 'year', 'make', 'model', 'status']) as $vehicle) {
                $plate = $this->normalizePlate($vehicle->plate_number);
                if (isset($parsed['rows'][$plate])) {
                    continue;
                }
                // Gone from the live rows but released in the sheet's old file: follow the sheet.
                $old = $combined ? ($parsed['old_rows'][$plate] ?? null) : null;
                if ($old !== null) {
                    $vehicle = Vehicle::query()->find($vehicle->id);
                    $label = trim(($old['year'] ?? '').' '.($old['make'] ?? '').' '.($old['model'] ?? ''));
                    $before = $this->snapshot($vehicle);
                    $this->update($feed, $vehicle, $old, $branches[$this->key($old['branch'])] ?? $vehicle->branch_location_id);
                    $after = $this->snapshot($vehicle);
                    $fields = $this->diff($before, $after);
                    if ($fields !== []) {
                        $report['updated']++;
                        if (isset($fields['status'])) {
                            $report['status_changed']++;
                        }
                        $report['changes'][] = ['action' => 'updated', 'plate' => $plate, 'unit' => $label.' (sheet old file)', 'vehicle_id' => $vehicle->id, 'fields' => $fields];
                        $history[] = ['action' => 'updated', 'plate' => $plate, 'vehicle_id' => $vehicle->id, 'label' => $label, 'before' => $this->compact($before, $after)];
                    }

                    continue;
                }
                if ($combined) {
                    Vehicle::query()->whereKey($vehicle->id)->update(['sheet_list' => 'not_in_sheet']);
                }
                $report['missing_from_tab'][] = [
                    'plate' => $vehicle->plate_number,
                    'unit' => trim($vehicle->year.' '.$vehicle->make.' '.$vehicle->model),
                    'status' => $vehicle->status,
                    'vehicle_id' => $vehicle->id,
                    'note' => $parsed['old_notes'][$plate] ?? 'Not in the sheet',
                ];
            }

            if ($dryRun) {
                DB::rollBack();

                return $report;
            }

            if ($history !== []) {
                $sync = LiveSheetSync::query()->create([
                    'user_id' => $user?->id,
                    'spreadsheet_id' => $feed->trackingKey(),
                    'spreadsheet_name' => $feed->name,
                    'spreadsheet_url' => $feed->sheetUrl(),
                    'added_count' => $report['added'],
                    'updated_count' => $report['updated'],
                    'removed_count' => 0,
                    'changes' => $history,
                ]);
                $report['sync_id'] = $sync->id;
            }
            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        return $report;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function create(SheetFeed $feed, array $row, ?int $branchId): Vehicle
    {
        [$makeId, $makeName] = $this->makeFor($row['make'], true);
        [$modelId, $modelName] = $this->modelFor($makeId, $row['model'], true);
        $vehicle = Vehicle::create(array_merge([
            'year' => $row['year'] ?? 2000,
            'make_id' => $makeId,
            'model_id' => $modelId,
            'make' => $makeName,
            'model' => $modelName,
            'variant' => $row['variant'],
            'transmission' => $row['transmission'] ?? 'Automatic',
            'fuel_type' => $row['fuel_type'] ?? 'Gasoline',
            'kilometers' => $row['kilometers'] ?? 0,
            'plate_number' => $row['plate_number'],
            'colour' => $row['colour'] ?? 'N/A',
            'with_tools' => (bool) $row['with_tools'],
            'with_matting' => (bool) $row['with_matting'],
            'with_spare_tire' => (bool) $row['with_spare_tire'],
            'purchase_price' => $this->positive($row['purchase_price']) ?? 0,
            'posted_price' => $row['posted_price'] ?? 0,
            'sold_price' => 0,
            'purchased_from' => $row['purchased_from'] ?? 'N/A',
            'purchase_date' => $row['purchase_date'] ?? now()->toDateString(),
            'spare_key' => (bool) $row['spare_key'],
            'status' => $row['status'] ?? 'Available',
            'branch_location_id' => $branchId,
            'sheet_list' => $feed->isCombined() ? $this->sheetList($row) : null,
        ], $row['totals']));
        $this->saveExpense($vehicle, $row);
        $detail = new VehicleStatusDetail(['plate_number' => $vehicle->plate_number]);
        $detail->fill($row['sale']);
        $detail->showroom = $row['showroom'] ?? BranchLocation::query()->find($branchId)?->name;
        $detail->sale_status = $vehicle->status;
        $detail->save();

        return $vehicle;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function update(SheetFeed $feed, Vehicle $vehicle, array $row, ?int $branchId): void
    {
        if ($feed->isCombined()) {
            $vehicle->sheet_list = $this->sheetList($row);
        }
        [$makeId, $makeName] = $this->makeFor($row['make'], false);
        if ($makeId && $makeId !== (int) $vehicle->make_id) {
            [$modelId, $modelName] = $this->modelFor($makeId, $row['model'], false);
            if ($modelId) {
                $vehicle->fill(['make_id' => $makeId, 'make' => $makeName, 'model_id' => $modelId, 'model' => $modelName]);
            }
        } elseif ($makeId) {
            [$modelId, $modelName] = $this->modelFor($makeId, $row['model'], false);
            if ($modelId && $modelId !== (int) $vehicle->model_id) {
                $vehicle->fill(['model_id' => $modelId, 'model' => $modelName]);
            }
        }

        foreach (['year', 'variant', 'transmission', 'fuel_type', 'kilometers', 'colour', 'with_tools',
            'with_matting', 'with_spare_tire', 'purchased_from', 'purchase_date', 'spare_key', 'posted_price'] as $field) {
            if ($row[$field] !== null) {
                $vehicle->{$field} = $row[$field];
            }
        }
        if ($branchId) {
            $vehicle->branch_location_id = $branchId;
        }
        if ($feed->isCombined()) {
            if (($price = $this->positive($row['purchase_price'])) !== null) {
                $vehicle->purchase_price = $price;
            }
            foreach ($row['totals'] as $field => $value) {
                $vehicle->{$field} = $value;
            }
            // A unit in maintenance stays in maintenance while the sheet still lists it as available.
            if ($row['status'] && ! ($row['status'] === 'Available' && $vehicle->status === 'Under Maintenance')) {
                $vehicle->status = $row['status'];
            }
        }
        if ($vehicle->isDirty()) {
            $vehicle->save();
        }

        $this->saveExpense($vehicle, $row);

        $detail = VehicleStatusDetail::query()->firstOrNew(['plate_number' => $vehicle->plate_number]);
        $detail->fill($row['sale']);
        if ($row['showroom'] !== null) {
            $detail->showroom = $row['showroom'];
        }
        if ($feed->isCombined() || ! $detail->exists) {
            $detail->sale_status = $vehicle->status;
        }
        if (! $detail->exists || $detail->isDirty()) {
            $detail->save();
        }
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function saveExpense(Vehicle $vehicle, array $row): void
    {
        $expense = VehicleExpense::query()->firstOrNew(['plate_number' => $vehicle->plate_number]);
        foreach ($row['expense'] as $field => $value) {
            $expense->{$field} = $value;
        }
        if ($row['posted_price'] !== null) {
            $expense->price = $row['posted_price'];
        }
        $expense->total_capital_repair_capital_posted = round(
            (float) $vehicle->purchase_price + (float) $expense->total_repair_cost + (float) $expense->post_reservation_repairs_cost,
            2
        );
        if (! $expense->exists || $expense->isDirty()) {
            $expense->save();
        }
    }

    /**
     * @return array{vehicle: array<string, mixed>, expense: array<string, mixed>|null, detail: array<string, mixed>|null}
     */
    private function snapshot(Vehicle $vehicle): array
    {
        $vehicle->refresh();
        $plain = function ($model, array $fields): array {
            $out = [];
            foreach ($fields as $field) {
                $value = $model->getAttribute($field);
                $out[$field] = $value instanceof \DateTimeInterface ? Carbon::instance($value)->toDateString() : $value;
                if (is_bool($out[$field])) {
                    $out[$field] = (int) $out[$field];
                }
            }

            return $out;
        };
        $expense = VehicleExpense::query()->where('plate_number', $vehicle->plate_number)->first();
        $detail = VehicleStatusDetail::query()->where('plate_number', $vehicle->plate_number)->first();

        return [
            'vehicle' => $plain($vehicle, self::VEHICLE_FIELDS),
            'expense' => $expense ? $plain($expense, self::EXPENSE_FIELDS) : null,
            'detail' => $detail ? $plain($detail, array_merge(['showroom', 'sale_status'], self::SALE_FIELDS)) : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    private function diff(array $before, array $after): array
    {
        $fields = [];
        foreach (['vehicle', 'expense', 'detail'] as $part) {
            foreach ((array) ($after[$part] ?? []) as $field => $value) {
                $old = $before[$part][$field] ?? null;
                if ((string) $old !== (string) $value && ! (is_numeric($old) && is_numeric($value) && (float) $old === (float) $value)) {
                    $fields[$part === 'detail' && $field === 'sale_status' ? 'sale_status' : $field] = [$old, $value];
                }
            }
        }

        return $fields;
    }

    /**
     * Only what undo needs: the old values of fields that changed, and null for a row the sync created.
     * Keeps the history small enough for MySQL's packet limit when hundreds of units change.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array<string, mixed>
     */
    private function compact(array $before, array $after): array
    {
        $out = [];
        foreach (['vehicle', 'expense', 'detail'] as $part) {
            if (($before[$part] ?? null) === null) {
                if (($after[$part] ?? null) !== null) {
                    $out[$part] = null;
                }

                continue;
            }
            $changed = [];
            foreach ((array) $before[$part] as $field => $old) {
                $new = $after[$part][$field] ?? null;
                if ((string) $old !== (string) $new && ! (is_numeric($old) && is_numeric($new) && (float) $old === (float) $new)) {
                    $changed[$field] = $old;
                }
            }
            if ($changed !== []) {
                $out[$part] = $changed;
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $snapshot  full snapshot, or a compact one (only the parts and fields that changed)
     */
    private function restore(array $snapshot, int $vehicleId): void
    {
        $vehicle = Vehicle::query()->find($vehicleId);
        if (! $vehicle) {
            return;
        }
        if (is_array($snapshot['vehicle'] ?? null)) {
            $vehicle->fill($snapshot['vehicle']);
            $vehicle->save();
        }

        foreach (['expense' => VehicleExpense::class, 'detail' => VehicleStatusDetail::class] as $part => $class) {
            if (! array_key_exists($part, $snapshot)) {
                continue;
            }
            $row = $class::query()->where('plate_number', $vehicle->plate_number)->first();
            if (is_array($snapshot[$part])) {
                ($row ?? new $class(['plate_number' => $vehicle->plate_number]))->fill($snapshot[$part])->save();
            } elseif ($row) {
                $row->delete();
            }
        }
    }

    /**
     * Finds the make, allowing small typos (MITSUBISH, MITSUBSIHI). Creates one only for new units.
     *
     * @return array{0: int|null, 1: string|null}
     */
    private function makeFor(?string $name, bool $create): array
    {
        if ($this->makes === null) {
            $this->makes = [];
            foreach (Make::query()->get() as $make) {
                $this->makes[$this->key($make->name)] = $make;
            }
        }
        $key = $this->key($name);
        if ($key === '') {
            $key = 'UNKNOWN';
            $name = 'Unknown';
        }
        $make = $this->makes[$key] ?? null;
        if (! $make && strlen($key) >= 5) {
            $best = null;
            $bestDistance = 3;
            foreach ($this->makes as $candidate => $model) {
                $distance = levenshtein($key, $candidate);
                if ($distance < $bestDistance) {
                    $best = $model;
                    $bestDistance = $distance;
                }
            }
            $make = $best;
        }
        if (! $make && $create) {
            $make = new Make(['name' => ucwords(strtolower(trim((string) $name))), 'is_active' => true]);
            $make->id = ((int) Make::query()->max('id')) + 1;
            $make->incrementing = false;
            $make->save();
            $this->makes[$key] = $make;
        }

        return $make ? [(int) $make->id, $make->name] : [null, null];
    }

    /**
     * @return array{0: int|null, 1: string|null}
     */
    private function modelFor(?int $makeId, ?string $name, bool $create): array
    {
        if (! $makeId) {
            return [null, null];
        }
        $clean = trim((string) $name) === '' ? 'Unknown' : trim((string) $name);
        $key = $this->key($clean);
        $model = VehicleModel::query()->where('make_id', $makeId)->get()
            ->first(fn ($m) => $this->key($m->name) === $key);
        if (! $model && $create) {
            $model = new VehicleModel(['make_id' => $makeId, 'name' => ucwords(strtolower($clean)), 'is_active' => true]);
            $model->id = ((int) VehicleModel::query()->max('id')) + 1;
            $model->incrementing = false;
            $model->save();
        }

        return $model ? [(int) $model->id, $model->name] : [null, null];
    }

    public function normalizePlate(?string $plate): string
    {
        return preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $plate)) ?? '';
    }

    /** Which part of the combined sheet lists the unit. */
    private function sheetList(array $row): string
    {
        return ! empty($row['from_old_file']) ? 'old_file' : (! empty($row['other_list']) ? 'fastbreak' : 'main');
    }

    /** "SEPTEMBER 2026" -> 2026-09-01; anything else (NOT IN TOTALS, OLD FILE) -> null. */
    private function reportMonth(mixed $value): ?string
    {
        $v = strtoupper(trim((string) $value));
        if (! preg_match('/^(JANUARY|FEBRUARY|MARCH|APRIL|MAY|JUNE|JULY|AUGUST|SEPTEMBER|OCTOBER|NOVEMBER|DECEMBER) (\d{4})$/', $v)) {
            return null;
        }
        try {
            return Carbon::parse('1 '.$v)->startOfMonth()->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Units still Available/Reserved in the system but gone from the live rows: read just their
     * rows from the old-file part of ALL UNITS (one column, then only the matching rows).
     *
     * @param  array<string, mixed>  $parsed
     */
    private function addOldFileRows(array &$parsed): void
    {
        $missing = [];
        foreach (Vehicle::query()->whereIn('status', ['Available', 'Under Maintenance', 'Reserved'])->pluck('plate_number') as $plate) {
            $key = $this->normalizePlate($plate);
            if ($key !== '' && ! isset($parsed['rows'][$key])) {
                $missing[$key] = true;
            }
        }
        $d = $this->lastDownload;
        if ($missing === [] || ! $d) {
            return;
        }
        try {
            $base = "https://sheets.googleapis.com/v4/spreadsheets/{$d['id']}/values";
            $header = (array) (Http::withToken($d['token'])->timeout(30)->get($base.'/'.rawurlencode($d['tab'].'!A1:BZ1'))->json('values.0') ?? []);
            $plateCol = null;
            foreach ($header as $i => $cell) {
                if ($this->key($cell) === 'PLATENUMBER') {
                    $plateCol = $i;
                    break;
                }
            }
            if ($plateCol === null) {
                return;
            }
            $letter = '';
            for ($n = $plateCol + 1; $n > 0; $n = intdiv($n - 1, 26)) {
                $letter = chr(65 + ($n - 1) % 26).$letter;
            }
            $from = $d['last'] + 1;
            $column = (array) (Http::withToken($d['token'])->timeout(60)
                ->get($base.'/'.rawurlencode($d['tab'].'!'.$letter.$from.':'.$letter))->json('values') ?? []);
            $rowsWanted = [];
            foreach ($column as $i => $cell) {
                if (isset($missing[$this->normalizePlate((string) ($cell[0] ?? ''))])) {
                    $rowsWanted[] = $from + $i;
                }
            }
            if ($rowsWanted === []) {
                return;
            }
            $query = implode('&', array_map(fn ($r) => 'ranges='.rawurlencode($d['tab'].'!A'.$r.':BZ'.$r), array_slice($rowsWanted, 0, 100)));
            $batch = Http::withToken($d['token'])->timeout(60)->get($base.':batchGet?'.$query.'&valueRenderOption=FORMATTED_VALUE');
            $grid = [$header];
            foreach ((array) $batch->json('valueRanges', []) as $range) {
                $grid[] = (array) ($range['values'][0] ?? []);
            }
            $old = $this->parse($grid, true);
            $parsed['old_rows'] = $old['old_rows'] + ($parsed['old_rows'] ?? []);
            $parsed['old_notes'] = $old['old_notes'] + ($parsed['old_notes'] ?? []);
        } catch (Throwable) {
            // Missing units simply stay listed when the lookup fails.
        }
    }

    /**
     * @return array{0: string|null, 1: bool} [status, is the lower FASTBREAK/OTHER list]
     */
    private function unitStatus(mixed $value): array
    {
        $v = $this->key($value);

        return match (true) {
            str_contains($v, 'RELEASE') => ['Released', false],
            str_contains($v, 'RESERVE') => ['Reserved', false],
            str_contains($v, 'FASTBREAK') || str_contains($v, 'OTHER') => ['Available', true],
            str_contains($v, 'AVAILABLE') => ['Available', false],
            default => [null, false],
        };
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    private function cashFinancing(mixed $value): array
    {
        $v = $this->key($value);
        if ($v === '') {
            return [null, null];
        }
        foreach (['ASIALINK' => 'Asialink', 'JACCS' => 'Jaccs', 'BERJAYA' => 'Berjaya', 'ORICO' => 'Orico', 'ORICIO' => 'Orico'] as $needle => $name) {
            if (str_contains($v, $needle)) {
                return ['Financing', $name];
            }
        }

        return str_contains($v, 'FINANC') ? ['Financing', null] : ['Cash', null];
    }

    private function gender(mixed $value): ?string
    {
        $v = $this->key($value);

        return match (true) {
            $v === '' || in_array($v, ['NA', 'NONE', 'NULL'], true) => null,
            str_contains($v, 'FEMALE') && str_contains($v, 'MALE') && $v !== 'FEMALE' => 'Other',
            str_starts_with($v, 'F') => 'Female',
            str_starts_with($v, 'M') => 'Male',
            default => 'Other',
        };
    }

    private function key(mixed $value): string
    {
        return preg_replace('/[^A-Z0-9]/', '', strtoupper(trim((string) $value))) ?? '';
    }

    private function text(mixed $value): ?string
    {
        $text = trim(preg_replace('/[ \t]+/', ' ', str_replace("\r", '', (string) ($value ?? ''))) ?? '');

        return ($text === '' || $text === '-') ? null : $text;
    }

    private function number(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }
        $text = str_replace([',', '₱', 'PHP', ' ', "\u{00A0}"], '', strtoupper(trim((string) $value)));
        if ($text === '' || $text === '-') {
            return null;
        }
        if (preg_match('/^\((.+)\)$/', $text, $m)) {
            $text = '-'.$m[1];
        }

        return is_numeric($text) ? (float) $text : null;
    }

    private function positive(?float $value): ?float
    {
        return ($value !== null && $value > 0) ? $value : null;
    }

    private function year(mixed $value): ?int
    {
        if (preg_match('/(19[89]\d|20[0-3]\d)/', (string) $value, $m)) {
            return (int) $m[1];
        }

        return null;
    }

    private function transmission(mixed $value): ?string
    {
        $v = $this->key($value);
        if ($v === '') {
            return null;
        }
        if (str_contains($v, 'MAN') || $v === 'MT') {
            return 'Manual';
        }
        if (str_contains($v, 'AUTO') || $v === 'AT' || str_contains($v, 'CVT')) {
            return 'Automatic';
        }

        return null;
    }

    private function fuel(mixed $value): ?string
    {
        $v = $this->key($value);

        return match (true) {
            $v === '' => null,
            str_contains($v, 'HYBRID') => 'Hybrid',
            str_contains($v, 'ELECTRIC') || $v === 'EV' => 'Electric',
            str_contains($v, 'DIESEL') || $v === 'DSL' => 'Diesel',
            str_contains($v, 'GAS') || str_contains($v, 'PETROL') || str_contains($v, 'UNLEADED') => 'Gasoline',
            default => null,
        };
    }

    private function yesNo(mixed $value): ?bool
    {
        $v = strtoupper(trim((string) $value));

        return match (true) {
            str_starts_with($v, 'Y') => true,
            str_starts_with($v, 'N') => false,
            default => null,
        };
    }

    private function date(mixed $value): ?string
    {
        $text = trim((string) $value);
        if ($text === '' || $text === '-') {
            return null;
        }
        if (is_numeric($text) && (float) $text > 20000 && (float) $text < 80000) {
            return Carbon::create(1899, 12, 30)->addDays((int) $text)->toDateString();
        }
        try {
            $date = Carbon::parse(str_replace(',', '', $text));

            return ($date->year >= 1900 && $date->year <= 2100) ? $date->toDateString() : null;
        } catch (Throwable) {
            return null;
        }
    }
}
