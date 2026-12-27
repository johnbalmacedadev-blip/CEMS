@php
    $fieldLabels = [
        'year' => 'Year', 'make_id' => 'Make', 'make' => 'Make', 'model_id' => 'Model', 'model' => 'Model',
        'variant' => 'Variant', 'transmission' => 'Transmission', 'fuel_type' => 'Fuel', 'kilometers' => 'Kilometers',
        'colour' => 'Color', 'with_tools' => 'With tools', 'with_matting' => 'With matting',
        'with_spare_tire' => 'With spare tire', 'purchased_from' => 'Purchased from', 'purchase_date' => 'Purchase date',
        'spare_key' => 'Spare key', 'posted_price' => 'Posted price', 'branch_location_id' => 'Branch',
        'paint_items' => 'Paint items', 'paint_costs' => 'Paint cost', 'mechanical_electrical_items' => 'Mechanical items',
        'mechanical_electrical_costs' => 'Mechanical cost', 'cluster_items' => 'Scanner items', 'cluster_costs' => 'Scanner cost',
        'aircon_items' => 'Aircon items', 'aircon_cost' => 'Aircon cost', 'interior_items' => 'Interior items',
        'interior_costs' => 'Interior cost', 'papers_items' => 'Papers items', 'papers_costs' => 'Papers cost',
        'tyres_battery_items' => 'Tyres items', 'tyres_battery_cost' => 'Tyres cost', 'misc_items' => 'Misc items',
        'misc_costs' => 'Misc cost', 'total_repair_items' => 'Total repair items', 'total_repair_cost' => 'Total repair cost',
        'post_reservation_repairs' => 'Additional repairs', 'post_reservation_repairs_cost' => 'Additional repairs cost',
        'total_capital_repair_capital_posted' => 'Total capital', 'price' => 'Posted price (expenses)',
        'showroom' => 'Showroom', 'sale_status' => 'Sale status',
    ];
    $skipFields = ['make_id', 'model_id', 'price'];
@endphp

<div class="card shadow-sm mb-4" id="available-sync">
    <div class="card-header bg-white fw-semibold">Google Sheet automatic sync</div>
    <div class="card-body">
        <p class="text-muted mb-2">
            With automatic sync on, the system checks the sheet every minute and applies only what changed.
            Nothing is written back to the sheet, blank cells never erase data, units missing from the sheet are only listed,
            and every sync can be undone.
        </p>
        <ul class="small text-muted mb-2">
            <li><strong>Combined ALL UNITS tab:</strong> follows the sheet for branch and status (Available, Reserved, Released), car details,
                repairs, purchase price (when above 0), totals and sale details. Units gone from the live rows follow the sheet's old file when it says Released. Only Archived units are never changed.</li>
            <li><strong>One branch's AVAILABLE tab:</strong> updates details and repairs only; never changes status or purchase price.</li>
        </ul>
        <p class="small mb-3">
            @if($anyGoogleAccount)
                Reads the sheet with <strong>{{ $anyGoogleAccount->email }}</strong>.
            @else
                <span class="text-danger">Connect Google first (button in the Released units section below), with an email that can open the sheet.</span>
                <a href="{{ route('live-sheet.google') }}" class="btn btn-outline-primary btn-sm ms-2">Connect Google</a>
            @endif
        </p>

        @if($anyGoogleAccount && ! $sheetFeeds->contains(fn ($f) => $f->isCombined()))
            {{-- Not connected yet: still show the live status and counts of the combined sheet. --}}
            <div class="border rounded p-3 mb-3">
                <div class="alert alert-light border d-flex flex-wrap align-items-center gap-2 py-2 small js-feed-live"
                     data-status-url="{{ route('settings.import-data.sheet-feeds.combined-status') }}">
                    <span class="spinner-grow spinner-grow-sm text-secondary js-live-dot" role="status"></span>
                    <strong class="js-live-title">Checking the sheet for changes…</strong>
                    <span class="text-muted js-live-detail"></span>
                    <span class="ms-auto text-muted js-live-time"></span>
                </div>
                <div class="table-responsive js-feed-counts">
                    <div class="small text-muted">Loading the current counts…</div>
                </div>
            </div>
        @endif

        @foreach($sheetFeeds as $feed)
            @php
                $isPreview = $feedPreview && $feedPreview['feed_id'] === $feed->id;
                $report = $isPreview ? $feedPreview['report'] : ($feed->last_report ?? null);
            @endphp
            <div class="border rounded p-3 mb-3">
                <div class="alert alert-light border d-flex flex-wrap align-items-center gap-2 py-2 small js-feed-live"
                     data-status-url="{{ route('settings.import-data.sheet-feeds.status', $feed) }}">
                    <span class="spinner-grow spinner-grow-sm text-secondary js-live-dot" role="status"></span>
                    <strong class="js-live-title">Checking the sheet for changes…</strong>
                    <span class="text-muted js-live-detail"></span>
                    <span class="ms-auto text-muted js-live-time"></span>
                </div>
                @if($feed->isCombined())
                    <div class="table-responsive mb-3 js-feed-counts">
                        <div class="small text-muted">Loading the current counts…</div>
                    </div>
                @endif
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                    <div>
                        <div class="fw-semibold">
                            {{ $feed->name }}
                            <span class="badge bg-light text-dark border ms-1">{{ $feed->isCombined() ? 'All branches, all statuses' : ($feed->branch?->name ?? 'No branch').' available' }}</span>
                            @if($feed->auto_sync)
                                <span class="badge bg-success ms-1">Automatic sync on</span>
                            @else
                                <span class="badge bg-secondary ms-1">Automatic sync off</span>
                            @endif
                        </div>
                        <div class="small text-muted">
                            <a href="{{ $feed->sheetUrl() }}" target="_blank" rel="noopener">Open the tab</a>
                            · Last checked: {{ $feed->last_checked_at?->format('M j, Y g:i:s A') ?? 'never' }}
                            · Last downloaded: {{ $feed->last_downloaded_at?->format('M j, Y g:i:s A') ?? 'never' }}
                            <span class="d-block">Every minute it only asks Google whether the sheets were edited. It downloads only after an edit (and every 15 minutes as a safety check), and applies only the rows that changed.</span>
                            · Last change applied: {{ $feed->last_synced_at?->format('M j, Y g:i A') ?? 'never' }}
                            · New units are {{ $feed->add_new_units ? 'added' : 'not added' }}
                        </div>
                        @if($feed->last_error)
                            <div class="small text-danger mt-1"><i class="fas fa-triangle-exclamation me-1"></i>{{ $feed->last_error }}</div>
                        @endif
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <form method="POST" action="{{ route('settings.import-data.sheet-feeds.preview', $feed) }}">
                            @csrf
                            <button type="submit" class="btn btn-outline-primary btn-sm"><i class="fas fa-eye me-1"></i>Preview</button>
                        </form>
                        <form method="POST" action="{{ route('settings.import-data.sheet-feeds.sync', $feed) }}" onsubmit="return confirm('Apply the sheet to the system now?');">
                            @csrf
                            <button type="submit" class="btn btn-success btn-sm"><i class="fas fa-rotate me-1"></i>Sync now</button>
                        </form>
                        <form method="POST" action="{{ route('settings.import-data.sheet-feeds.update', $feed) }}">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="auto_sync" value="{{ $feed->auto_sync ? 0 : 1 }}">
                            <button type="submit" class="btn btn-outline-{{ $feed->auto_sync ? 'secondary' : 'success' }} btn-sm">
                                {{ $feed->auto_sync ? 'Turn off automatic sync' : 'Turn on automatic sync' }}
                            </button>
                        </form>
                        <form method="POST" action="{{ route('settings.import-data.sheet-feeds.update', $feed) }}">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="add_new_units" value="{{ $feed->add_new_units ? 0 : 1 }}">
                            <button type="submit" class="btn btn-outline-secondary btn-sm">
                                {{ $feed->add_new_units ? 'Stop adding new units' : 'Add new units' }}
                            </button>
                        </form>
                        <form method="POST" action="{{ route('settings.import-data.sheet-feeds.destroy', $feed) }}" onsubmit="return confirm('Disconnect this tab? Units already synced stay in the system.');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-outline-danger btn-sm">Disconnect</button>
                        </form>
                    </div>
                </div>

                @if(is_array($report) && isset($report['sheet_units']))
                    <div class="mt-3">
                        @if($isPreview)
                            <div class="alert alert-info py-2 mb-2">
                                <strong>Preview only. Nothing was saved.</strong>
                                Click <em>Sync now</em> to apply these changes.
                            </div>
                        @else
                            <div class="small text-muted mb-2">Result of the last applied sync ({{ $report['checked_at'] ?? '' }}).</div>
                        @endif
                        <div class="d-flex flex-wrap gap-2 mb-2">
                            <span class="badge bg-light text-dark border">{{ $report['sheet_units'] }} units in tab</span>
                            <span class="badge bg-primary">{{ $report['added'] }} {{ $isPreview ? 'to add' : 'added' }}</span>
                            <span class="badge bg-info text-dark">{{ $report['updated'] }} {{ $isPreview ? 'to update' : 'updated' }}</span>
                            <span class="badge bg-light text-dark border">{{ $report['unchanged'] }} already up to date</span>
                            @isset($report['rows_changed_in_sheet'])
                                <span class="badge bg-light text-dark border">{{ $report['rows_changed_in_sheet'] }} rows changed in the sheet</span>
                            @endisset
                            @if(!empty($report['status_changed']))<span class="badge bg-info text-dark">{{ $report['status_changed'] }} status {{ $isPreview ? 'changes' : 'changed' }}</span>@endif
                            @if(count($report['skipped_new'] ?? []))<span class="badge bg-secondary">{{ count($report['skipped_new']) }} new units not added</span>@endif
                            @if(count($report['conflicts']))<span class="badge bg-warning text-dark">{{ count($report['conflicts']) }} status conflicts</span>@endif
                            @if(count($report['missing_from_tab']))<span class="badge bg-warning text-dark">{{ count($report['missing_from_tab']) }} missing from tab</span>@endif
                            @if(count($report['missing_price']))<span class="badge bg-danger">{{ count($report['missing_price']) }} without purchase price</span>@endif
                            @if(count($report['bad_rows']))<span class="badge bg-secondary">{{ count($report['bad_rows']) }} rows without a readable plate</span>@endif
                            @if(count($report['duplicates']))<span class="badge bg-secondary">{{ count($report['duplicates']) }} duplicate plates</span>@endif
                        </div>
                        @if(!empty($report['sheet_counts']))
                            <div class="small text-muted mb-2">
                                In the sheet:
                                @foreach($report['sheet_counts'] as $group => $count)
                                    {{ trim($group) }} <strong>{{ $count }}</strong>@if(!$loop->last) · @endif
                                @endforeach
                                @if(!empty($report['skipped_old'])) · old-file rows not read: {{ number_format($report['skipped_old']) }}@endif
                            </div>
                        @endif

                        @if(count($report['changes']))
                            <details class="mb-2" {{ $isPreview ? 'open' : '' }}>
                                <summary class="fw-semibold">Changes ({{ count($report['changes']) }})</summary>
                                <div class="table-responsive mt-2" style="max-height: 420px; overflow-y: auto;">
                                    <table class="table table-sm align-top mb-0 small">
                                        <thead class="table-light"><tr><th>Plate</th><th>Unit</th><th>What changes</th></tr></thead>
                                        <tbody>
                                            @foreach($report['changes'] as $change)
                                                <tr>
                                                    <td class="text-nowrap">
                                                        {{ $change['plate'] }}
                                                        @if($change['action'] === 'created')<span class="badge bg-primary">New</span>@endif
                                                    </td>
                                                    <td>{{ $change['unit'] }}</td>
                                                    <td>
                                                        @if($change['action'] === 'created')
                                                            Added as {{ $change['status'] ?? 'Available' }}.
                                                        @else
                                                            @foreach($change['fields'] as $field => $pair)
                                                                @continue(in_array($field, $skipFields, true))
                                                                <div>
                                                                    <span class="text-muted">{{ $fieldLabels[$field] ?? $field }}:</span>
                                                                    <span class="text-decoration-line-through text-muted">{{ \Illuminate\Support\Str::limit((string) ($pair[0] ?? '—'), 60) ?: '—' }}</span>
                                                                    → {{ \Illuminate\Support\Str::limit((string) ($pair[1] ?? '—'), 60) ?: '—' }}
                                                                </div>
                                                            @endforeach
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </details>
                        @endif

                        @foreach([
                            'conflicts' => 'Skipped because of the status in the system',
                            'missing_from_tab' => ($report['kind'] ?? '') === 'combined' ? 'Available or Reserved in the system but not in the sheet (not changed)' : 'Available in the system but not in this tab (not changed)',
                            'missing_price' => 'Added without a purchase price (please fill in)',
                            'skipped_new' => 'Not in the system and not added',
                            'bad_rows' => 'Rows skipped because the plate number or status could not be read',
                        ] as $listKey => $title)
                            @if(count($report[$listKey] ?? []))
                                <details class="mb-2">
                                    <summary class="fw-semibold">{{ $title }} ({{ count($report[$listKey]) }})</summary>
                                    <ul class="small mt-2 mb-0">
                                        @foreach($report[$listKey] as $item)
                                            <li>
                                                @if($listKey === 'bad_rows')
                                                    Sheet row {{ $item['row'] }}: "{{ $item['plate'] }}" {{ $item['unit'] }}
                                                @else
                                                    <strong>{{ $item['plate'] }}</strong> {{ $item['unit'] }}
                                                    @if($listKey === 'skipped_new')
                                                        <span class="badge bg-light text-dark border">{{ $item['status'] ?? 'Available' }} in sheet</span>
                                                    @elseif(!empty($item['status']))
                                                        <span class="badge bg-warning text-dark">{{ $item['status'] }} in system</span>
                                                        @if(!empty($item['sheet_status']))<span class="badge bg-light text-dark border">{{ $item['sheet_status'] }} in sheet</span>@endif
                                                    @endif
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                </details>
                            @endif
                        @endforeach
                        @if(count($report['duplicates']))
                            <div class="small text-muted">Duplicate plates (first row used): {{ implode(', ', $report['duplicates']) }}</div>
                        @endif
                    </div>
                @endif
            </div>
        @endforeach

        <form method="POST" action="{{ route('settings.import-data.sheet-feeds.store') }}" class="border rounded p-3 mb-3">
            @csrf
            <div class="fw-semibold mb-2">Connect a sheet</div>
            <div class="d-flex flex-wrap gap-3 mb-3">
                <label class="form-check">
                    <input class="form-check-input" type="radio" name="kind" value="combined" {{ old('kind', 'combined') === 'combined' ? 'checked' : '' }}>
                    <span class="form-check-label">Combined ALL UNITS tab (all branches and statuses)</span>
                </label>
                <label class="form-check">
                    <input class="form-check-input" type="radio" name="kind" value="available" {{ old('kind') === 'available' ? 'checked' : '' }}>
                    <span class="form-check-label">One branch's AVAILABLE tab</span>
                </label>
            </div>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label" for="feedSpreadsheet">Link to the tab</label>
                    <input type="text" class="form-control" id="feedSpreadsheet" name="spreadsheet" value="{{ old('spreadsheet', 'https://docs.google.com/spreadsheets/d/'.\App\Models\SheetFeed::COMBINED_SPREADSHEET_ID.'/edit#gid='.\App\Models\SheetFeed::COMBINED_ALL_UNITS_GID) }}">
                    <div class="form-text">Open the tab in Google Sheets and copy the address; it ends with the tab's gid.</div>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="feedBranch">Branch (AVAILABLE tab only)</label>
                    <select class="form-select" id="feedBranch" name="branch_location_id">
                        @foreach($branches as $branch)
                            <option value="{{ $branch->id }}" {{ (string) old('branch_location_id') === (string) $branch->id || (! old('branch_location_id') && $branch->name === 'Flagship') ? 'selected' : '' }}>{{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="feedName">Name</label>
                    <input type="text" class="form-control" id="feedName" name="name" value="{{ old('name') }}" placeholder="ALL UNITS (combined)">
                </div>
            </div>
            <label class="form-check mt-3">
                <input type="hidden" name="add_new_units" value="0">
                <input class="form-check-input" type="checkbox" name="add_new_units" value="1" checked>
                <span class="form-check-label">Add units that are not in the system yet</span>
            </label>
            <button type="submit" class="btn btn-primary mt-3">Connect sheet</button>
        </form>

        @if($feedSyncs->isNotEmpty())
            @php
                $latestPerFeed = $feedSyncs->whereNull('reverted_at')->groupBy('spreadsheet_id')->map(fn ($g) => $g->max('id'));
            @endphp
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>When</th><th>Tab</th><th>By</th><th>Added</th><th>Updated</th><th></th></tr></thead>
                    <tbody>
                        @foreach($feedSyncs as $sync)
                            <tr>
                                <td>{{ $sync->created_at?->format('M j, Y g:i A') }}</td>
                                <td>
                                    {{ $sync->spreadsheet_name }}
                                    @if($sync->reverted_at)<span class="badge bg-secondary">Reverted</span>@endif
                                </td>
                                <td>{{ $sync->user?->name ?? 'Automatic' }}</td>
                                <td>{{ $sync->added_count }}</td>
                                <td>{{ $sync->updated_count }}</td>
                                <td class="text-end">
                                    @if(($latestPerFeed[$sync->spreadsheet_id] ?? null) === $sync->id)
                                        <form method="POST" action="{{ route('settings.import-data.release-sync.revert', $sync) }}" class="d-inline" onsubmit="return confirm('Undo this sync? Automatic sync for the tab will be turned off.');">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-warning">Undo</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>

@if($sheetFeeds->isNotEmpty() || $anyGoogleAccount)
<style>
    .feed-blink { font-weight: 700; animation: feed-blink 1s steps(2, start) infinite; }
    @keyframes feed-blink { to { visibility: hidden; } }
</style>
<script>
(function () {
    // Live feed: asks the server every 20 seconds whether the sheets were edited since the last download.
    // The server only reads Google's edit times; it never downloads the sheet for this.
    function esc(t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; }
    function paint(box, s) {
        var dot = box.querySelector('.js-live-dot'), title = box.querySelector('.js-live-title'), detail = box.querySelector('.js-live-detail');
        box.classList.remove('alert-light', 'alert-warning', 'alert-success', 'alert-danger');
        dot.className = 'spinner-grow spinner-grow-sm js-live-dot';
        var bits = [];
        if (s.sheet_edited_at) bits.push('Sheet last edited ' + s.sheet_edited_at);
        if (s.last_downloaded_at) bits.push('last read ' + s.last_downloaded_at);
        if (s.last_result) {
            var r = s.last_result;
            bits.push('last sync ' + r.at + ': ' + r.added + ' added, ' + r.updated + ' updated' + (r.status_changed ? ' (' + r.status_changed + ' status changes)' : ''));
        }
        if (s.error) {
            box.classList.add('alert-danger'); dot.classList.add('text-danger');
            title.textContent = 'Could not check the sheet';
            bits.unshift(s.error);
        } else if (s.pending) {
            box.classList.add('alert-danger'); dot.classList.add('text-danger');
            title.innerHTML = '<span class="feed-blink text-danger"><i class="fas fa-circle-exclamation me-1"></i>UPDATE AVAILABLE</span>';
            bits.unshift(s.never_synced
                ? 'Not synced yet: click Preview, then Sync now'
                : (s.auto_sync ? 'The sheet changed; updating within about a minute' : 'The sheet changed; click Sync now, or turn on automatic sync'));
        } else {
            box.classList.add('alert-success'); dot.className = 'd-none js-live-dot';
            title.innerHTML = '<span class="text-success"><i class="fas fa-circle-check me-1"></i>DATABASE UPDATED</span>';
            bits.unshift('Same as the sheet');
        }
        detail.innerHTML = esc(bits.join(' · '));
        box.querySelector('.js-live-time').textContent = 'Checked ' + s.now;
        var countsBox = box.parentNode.querySelector('.js-feed-counts');
        if (countsBox && s.counts) paintCounts(countsBox, s.counts);
    }
    function n(v) { return v == null ? '' : Number(v).toLocaleString(); }
    function paintCounts(el, c) {
        if (c.error) { el.innerHTML = '<div class="small text-danger">Counts unavailable: ' + esc(c.error) + '</div>'; return; }
        var html = '';
        if (c.covered) {
            html += '<div class="d-flex align-items-center gap-2 mb-2"><span class="badge bg-primary fs-6"><i class="fas fa-calendar-days me-1"></i>Covers ' + esc(c.covered) + '</span>'
                + '<span class="small text-muted">Months the sheet\'s released totals cover. Database released counts below use the same months.</span></div>';
        }
        html += '<table class="table table-sm table-bordered align-middle mb-0 small">'
            + '<thead class="table-dark"><tr><th>Live tab</th><th class="text-end">Units in live sheet</th><th class="text-end">Units in ALL UNITS</th>'
            + '<th>Sheet match</th><th class="text-end">In database</th><th>Database match</th><th>Note</th></tr></thead><tbody>';
        c.rows.forEach(function (r) {
            var bold = /total|All units/.test(r.tab) ? ' class="fw-bold"' : '';
            var sheetOk = r.match === 'OK' ? '<span class="text-success"><i class="fas fa-circle-check me-1"></i>OK</span>' : esc(r.match);
            var dbOk = r.db_match === null ? '' : (r.db_match
                ? '<span class="text-success"><i class="fas fa-circle-check me-1"></i>Same</span>'
                : '<span class="text-danger fw-semibold"><i class="fas fa-circle-exclamation me-1"></i>Different</span>');
            html += '<tr' + bold + '><td>' + esc(r.tab) + '</td><td class="text-end">' + n(r.live) + '</td><td class="text-end">' + n(r.all_units)
                + '</td><td>' + sheetOk + '</td><td class="text-end">' + n(r.database) + '</td><td>' + dbOk + '</td><td class="text-muted">' + esc(r.note) + '</td></tr>';
        });
        html += '</tbody></table><div class="small text-muted mt-1 mb-3">From the sheet\'s SYNC STATUS tab, refreshed every minute.</div>';
        if (c.months && c.months.length) {
            html += '<div class="fw-semibold small mb-1">Released per month (same month blocks as the sheet)</div>'
                + '<table class="table table-sm table-bordered align-middle mb-0 small"><thead class="table-light"><tr>'
                + '<th>Branch</th><th>Month</th><th class="text-end">Sheet units</th><th class="text-end">Database units</th>'
                + '<th class="text-end">Sheet profit</th><th class="text-end">Database profit</th><th>Match</th>'
                + '<th class="text-end text-muted">Database by release date</th></tr></thead><tbody>';
            c.months.forEach(function (m) {
                var ok = m.match === null ? '' : (m.match
                    ? '<span class="text-success"><i class="fas fa-circle-check me-1"></i>Same</span>'
                    : '<span class="text-danger fw-semibold"><i class="fas fa-circle-exclamation me-1"></i>Different</span>');
                html += '<tr><td>' + esc(m.branch) + '</td><td>' + esc(m.month) + '</td><td class="text-end">' + n(m.sheet_units)
                    + '</td><td class="text-end">' + n(m.db_units) + '</td><td class="text-end">' + n(m.sheet_profit) + '</td><td class="text-end">'
                    + n(m.db_profit) + '</td><td>' + ok + '</td><td class="text-end text-muted">' + n(m.by_release_date) + '</td></tr>';
            });
            html += '</tbody></table><div class="small text-muted mt-1 mb-3">The sheet counts a sale in the month block it sits in, which can differ from its release date. '
                + 'The database stores that month block with each sale so both use the same months.</div>';
        }
        if (c.unmatched && c.unmatched.length) {
            html += '<div class="fw-semibold small mb-1">Cars behind the remaining differences (' + c.unmatched.length + ')</div><ul class="small mb-0">';
            c.unmatched.forEach(function (u) { html += '<li><strong>' + esc(u.plate) + '</strong>: ' + esc(u.reason) + '</li>'; });
            html += '</ul>';
        }
        el.innerHTML = html;
    }
    function poll(box) {
        fetch(box.dataset.statusUrl, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
            .then(function (s) { paint(box, s); })
            .catch(function (e) { paint(box, { error: 'Live status unavailable (' + e.message + ')', now: new Date().toLocaleTimeString() }); });
    }
    document.querySelectorAll('.js-feed-live').forEach(function (box) {
        poll(box);
        setInterval(function () { if (!document.hidden) poll(box); }, 20000);
    });
})();
</script>
@endif
