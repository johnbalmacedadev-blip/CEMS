@extends('layouts.app')

@section('title', 'Unit Report - Car Empire Management System')

@section('content')
<div class="container-fluid">
    <div class="row">
        <!-- Main Content -->
        <main class="col-12 px-md-4 main-content" id="mainContent">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2">Unit Report</h1>
                <div class="btn-toolbar mb-2 mb-md-0">
                    <a href="{{ route('home') }}" class="btn btn-outline-secondary me-2">
                        <i class="fas fa-home me-1"></i>Back to Main Menu
                    </a>
                    @canPage('vehicles', 'create')
                    <button type="button" class="btn btn-outline-primary me-2" data-bs-toggle="modal" data-bs-target="#vehicleExcelImportModal">
                        <i class="fas fa-file-import me-1"></i>Import Excel
                    </button>
                    @endcanPage
                    @if($status === 'Archived')
                    @canPage('vehicles', 'update')
                    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#archiveVehicleModal">
                        <i class="fas fa-archive me-1"></i>Add to Archive
                    </button>
                    @endcanPage
                    @elseif($status === 'Miscellaneous')
                    @canPage('vehicles', 'create')
                    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addMiscellaneousModal">
                        <i class="fas fa-plus me-1"></i>Add New
                    </button>
                    @endcanPage
                    @else
                    @canPage('vehicles', 'create')
                    <a href="{{ route('vehicles.create') }}" class="btn btn-primary">
                        <i class="fas fa-plus me-1"></i>Add New Vehicle
                    </a>
                    @endcanPage
                    @endif
                </div>
            </div>

            @if(session('success'))
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle me-2"></i>{{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif

            @php
                $sortKey = (string) request('sort', '');
                $sortDir = strtolower((string) request('dir', 'asc')) === 'desc' ? 'desc' : 'asc';
                $sortTh = function (string $key, string $label, string $class = '') use ($sortKey, $sortDir) {
                    $active = $sortKey === $key;
                    $next = $active && $sortDir === 'asc' ? 'desc' : 'asc';
                    $url = route('vehicles.index', array_merge(request()->except('page', 'sort', 'dir'), ['sort' => $key, 'dir' => $next]));
                    $icon = $active ? ($sortDir === 'asc' ? 'fa-sort-up' : 'fa-sort-down') : 'fa-sort';
                    $title = 'Sort by ' . $label . ($active && $sortDir === 'asc' ? ' (Z–A / high–low)' : ' (A–Z / low–high)');

                    return new \Illuminate\Support\HtmlString(
                        '<th class="' . e($class) . '"><a href="' . e($url) . '" class="sort-th-link' . ($active ? ' is-active' : '') . '" title="' . e($title) . '">'
                        . e($label) . ' <i class="fas ' . $icon . '"></i></a></th>'
                    );
                };
            @endphp
            <!-- Search & filters -->
            @if(($status ?? '') !== 'Miscellaneous')
            @php
                $hasExtraFilters = ($yearFrom ?? null) || ($yearTo ?? null) || ($transmission ?? null) || ($fuelType ?? null) || ($bodyType ?? null) || ($purchasedFrom ?? null) || ($branchLocationId ?? null)
                    || (($status ?? '') === 'Reserved' && (($reservationDateFrom ?? null) || ($reservationDateTo ?? null)))
                    || (($status ?? '') === 'Released' && (($releaseDateFrom ?? null) || ($releaseDateTo ?? null)))
                    || (($status ?? '') === 'Available' && (($purchaseDateFrom ?? null) || ($purchaseDateTo ?? null) || ($sheetList ?? '') !== ''));
                $hasActiveFilters = $search || $status !== 'all' || $hasExtraFilters;
                $selectedBranchName = null;
                if (!empty($branchLocationId) && isset($branches)) {
                    $selectedBranchName = optional($branches->firstWhere('id', (int) $branchLocationId))->name;
                }
            @endphp
            <div class="card mb-4">
                <div class="accordion accordion-flush" id="vehicleFiltersAccordion">
                    <div class="accordion-item border-0">
                        <h2 class="accordion-header">
                            <button class="accordion-button collapsed py-3 shadow-none" type="button"
                                data-bs-toggle="collapse" data-bs-target="#vehicleFiltersCollapse"
                                aria-expanded="false" aria-controls="vehicleFiltersCollapse">
                                <i class="fas fa-sliders-h me-2"></i>Search &amp; Filters
                                @if($hasActiveFilters)
                                    <span class="badge bg-primary ms-2">Active</span>
                                @endif
                                <span class="text-muted small fw-normal ms-2 d-none d-md-inline">Apply to list and exports</span>
                            </button>
                        </h2>
                        <div id="vehicleFiltersCollapse" class="accordion-collapse collapse" data-bs-parent="#vehicleFiltersAccordion">
                            <div class="accordion-body pt-0">
                                <form method="GET" action="{{ route('vehicles.index') }}" class="row g-3">
                                    @if(in_array((string) request('sort'), \App\Http\Controllers\VehicleController::UNIT_REPORT_SORTS, true))
                                        <input type="hidden" name="sort" value="{{ request('sort') }}">
                                        <input type="hidden" name="dir" value="{{ request('dir') === 'desc' ? 'desc' : 'asc' }}">
                                    @endif
                                    @if(in_array((int) request('per_page'), [10, 30, 50], true))
                                        <input type="hidden" name="per_page" value="{{ (int) request('per_page') }}">
                                    @endif
                        <div class="col-lg-4 col-md-6">
                            <label class="form-label small mb-0">Keywords</label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="fas fa-search"></i></span>
                                <input type="text" class="form-control" name="search"
                                       placeholder="Make, model, variant, plate…"
                                       value="{{ $search ?? '' }}">
                            </div>
                        </div>
                        <div class="col-lg-2 col-md-6">
                            <label class="form-label small mb-0">Status</label>
                            <select class="form-select" name="status">
                                <option value="all" {{ $status === 'all' ? 'selected' : '' }}>All status</option>
                                <option value="Available" {{ $status === 'Available' ? 'selected' : '' }}>Available</option>
                                <option value="Reserved" {{ $status === 'Reserved' ? 'selected' : '' }}>Reserved</option>
                                <option value="Released" {{ $status === 'Released' ? 'selected' : '' }}>Released</option>
                                <option value="Under Maintenance" {{ $status === 'Under Maintenance' ? 'selected' : '' }}>Under Maintenance</option>
                                <option value="Forfeited" {{ $status === 'Forfeited' ? 'selected' : '' }}>Forfeited</option>
                                <option value="Archived" {{ $status === 'Archived' ? 'selected' : '' }}>Archived</option>
                            </select>
                        </div>
                        <div class="col-lg-2 col-md-6">
                            <label class="form-label small mb-0">Showroom</label>
                            <select class="form-select" name="branch_location_id">
                                <option value="">All showrooms</option>
                                @foreach($branches ?? [] as $branch)
                                    <option value="{{ $branch->id }}" {{ (string) ($branchLocationId ?? '') === (string) $branch->id ? 'selected' : '' }}>
                                        {{ $branch->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-lg-2 col-md-3">
                            <label class="form-label small mb-0">Year from</label>
                            <input type="number" class="form-control" name="year_from" min="1990" max="{{ date('Y') + 1 }}" placeholder="Min"
                                   value="{{ $yearFrom ?? '' }}">
                        </div>
                        <div class="col-lg-2 col-md-3">
                            <label class="form-label small mb-0">Year to</label>
                            <input type="number" class="form-control" name="year_to" min="1990" max="{{ date('Y') + 1 }}" placeholder="Max"
                                   value="{{ $yearTo ?? '' }}">
                        </div>
                        <div class="col-lg-2 col-md-6">
                            <label class="form-label small mb-0">Transmission</label>
                            <select class="form-select" name="transmission">
                                <option value="">Any</option>
                                <option value="Manual" {{ ($transmission ?? '') === 'Manual' ? 'selected' : '' }}>Manual</option>
                                <option value="Automatic" {{ ($transmission ?? '') === 'Automatic' ? 'selected' : '' }}>Automatic</option>
                            </select>
                        </div>
                        <div class="col-lg-2 col-md-6">
                            <label class="form-label small mb-0">Fuel type</label>
                            <select class="form-select" name="fuel_type">
                                <option value="">Any</option>
                                <option value="Diesel" {{ ($fuelType ?? '') === 'Diesel' ? 'selected' : '' }}>Diesel</option>
                                <option value="Gasoline" {{ ($fuelType ?? '') === 'Gasoline' ? 'selected' : '' }}>Gasoline</option>
                                <option value="Hybrid" {{ ($fuelType ?? '') === 'Hybrid' ? 'selected' : '' }}>Hybrid</option>
                                <option value="Electric" {{ ($fuelType ?? '') === 'Electric' ? 'selected' : '' }}>Electric</option>
                            </select>
                        </div>
                        <div class="col-lg-3 col-md-6">
                            <label class="form-label small mb-0">Body type (contains)</label>
                            <input type="text" class="form-control" name="body_type" placeholder="e.g. SUV, Sedan"
                                   value="{{ $bodyType ?? '' }}">
                        </div>
                        <div class="col-lg-3 col-md-6">
                            <label class="form-label small mb-0">Purchased from (contains)</label>
                            <input type="text" class="form-control" name="purchased_from" placeholder="Seller / source"
                                   value="{{ $purchasedFrom ?? '' }}">
                        </div>
                        <div class="col-lg-3 col-md-6 purchase-date-filter-field" @if(($status ?? '') !== 'Available') style="display:none" @endif>
                            <label class="form-label small mb-0">Purchase date from</label>
                            <input type="date" class="form-control" name="purchase_date_from" id="purchase_date_from"
                                   value="{{ ($status ?? '') === 'Available' ? ($purchaseDateFrom ?? '') : '' }}">
                        </div>
                        <div class="col-lg-3 col-md-6 purchase-date-filter-field" @if(($status ?? '') !== 'Available') style="display:none" @endif>
                            <label class="form-label small mb-0">Purchase date to</label>
                            <input type="date" class="form-control" name="purchase_date_to" id="purchase_date_to"
                                   value="{{ ($status ?? '') === 'Available' ? ($purchaseDateTo ?? '') : '' }}">
                        </div>
                        <div class="col-lg-3 col-md-6 purchase-date-filter-field" @if(($status ?? '') !== 'Available') style="display:none" @endif>
                            <label class="form-label small mb-0">Combined sheet list</label>
                            @php $sl = ($status ?? '') === 'Available' ? ($sheetList ?? '') : ''; @endphp
                            <select class="form-select" name="sheet_list" id="sheet_list">
                                <option value="main" @selected($sl === 'main')>Main list only (same as the sheet)</option>
                                <option value="all" @selected($sl === '')>All available (include FASTBREAK)</option>
                                <option value="fastbreak" @selected($sl === 'fastbreak')>FASTBREAK/OTHER only</option>
                                <option value="not_in_sheet" @selected($sl === 'not_in_sheet')>Not on the sheet</option>
                            </select>
                        </div>
                        <div class="col-lg-3 col-md-6 reservation-date-filter-field" @if(($status ?? '') !== 'Reserved') style="display:none" @endif>
                            <label class="form-label small mb-0">Reservation date from</label>
                            <input type="date" class="form-control" name="reservation_date_from" id="reservation_date_from"
                                   value="{{ ($status ?? '') === 'Reserved' ? ($reservationDateFrom ?? '') : '' }}">
                        </div>
                        <div class="col-lg-3 col-md-6 reservation-date-filter-field" @if(($status ?? '') !== 'Reserved') style="display:none" @endif>
                            <label class="form-label small mb-0">Reservation date to</label>
                            <input type="date" class="form-control" name="reservation_date_to" id="reservation_date_to"
                                   value="{{ ($status ?? '') === 'Reserved' ? ($reservationDateTo ?? '') : '' }}">
                        </div>
                        <div class="col-lg-3 col-md-6 release-date-filter-field" @if(($status ?? '') !== 'Released') style="display:none" @endif>
                            <label class="form-label small mb-0">Release date from</label>
                            <input type="date" class="form-control" name="release_date_from" id="release_date_from"
                                   value="{{ ($status ?? '') === 'Released' ? ($releaseDateFrom ?? '') : '' }}">
                        </div>
                        <div class="col-lg-3 col-md-6 release-date-filter-field" @if(($status ?? '') !== 'Released') style="display:none" @endif>
                            <label class="form-label small mb-0">Release date to</label>
                            <input type="date" class="form-control" name="release_date_to" id="release_date_to"
                                   value="{{ ($status ?? '') === 'Released' ? ($releaseDateTo ?? '') : '' }}">
                        </div>
                        <div class="col-12 d-flex flex-wrap align-items-end gap-2">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-search me-1"></i>Apply filters
                            </button>
                            <a href="{{ route('vehicles.index') }}" class="btn btn-outline-secondary">
                                <i class="fas fa-times me-1"></i>Clear all
                            </a>
                        </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
                @if($hasActiveFilters)
                    <div class="card-body py-2 border-top">
                        <div class="d-flex flex-wrap gap-2">
                            @if($search)
                                <span class="badge badge-neutral">
                                    <i class="fas fa-search me-1"></i>{{ $search }}
                                    <a href="{{ route('vehicles.index', request()->except('search', 'page')) }}" class="text-white ms-1">&times;</a>
                                </span>
                            @endif
                            @if($status !== 'all')
                                <span class="badge badge-neutral">
                                    {{ $status }}
                                    <a href="{{ route('vehicles.index', array_merge(request()->except('status', 'page'), ['status' => 'all'])) }}" class="text-white ms-1">&times;</a>
                                </span>
                            @endif
                            @if($branchLocationId)
                                <span class="badge badge-neutral">
                                    Showroom: {{ $selectedBranchName ?? ('#'.$branchLocationId) }}
                                    <a href="{{ route('vehicles.index', request()->except('branch_location_id', 'page')) }}" class="text-white ms-1">&times;</a>
                                </span>
                            @endif
                            @if($yearFrom)
                                <span class="badge badge-neutral">Year ≥ {{ $yearFrom }} <a href="{{ route('vehicles.index', request()->except('year_from', 'page')) }}" class="text-white ms-1">&times;</a></span>
                            @endif
                            @if($yearTo)
                                <span class="badge badge-neutral">Year ≤ {{ $yearTo }} <a href="{{ route('vehicles.index', request()->except('year_to', 'page')) }}" class="text-white ms-1">&times;</a></span>
                            @endif
                            @if($transmission)
                                <span class="badge badge-neutral">{{ $transmission }} <a href="{{ route('vehicles.index', request()->except('transmission', 'page')) }}" class="text-white ms-1">&times;</a></span>
                            @endif
                            @if($fuelType)
                                <span class="badge badge-neutral">{{ $fuelType }} <a href="{{ route('vehicles.index', request()->except('fuel_type', 'page')) }}" class="text-white ms-1">&times;</a></span>
                            @endif
                            @if($bodyType)
                                <span class="badge badge-neutral">Body: {{ $bodyType }} <a href="{{ route('vehicles.index', request()->except('body_type', 'page')) }}" class="text-white ms-1">&times;</a></span>
                            @endif
                            @if($purchasedFrom)
                                <span class="badge badge-neutral">From: {{ Str::limit($purchasedFrom, 24) }} <a href="{{ route('vehicles.index', request()->except('purchased_from', 'page')) }}" class="text-white ms-1">&times;</a></span>
                            @endif
                            @if(($status ?? '') === 'Available' && ($purchaseDateFrom ?? null))
                                <span class="badge badge-neutral">Purchased ≥ {{ date('M d, Y', strtotime($purchaseDateFrom)) }} <a href="{{ route('vehicles.index', request()->except('purchase_date_from', 'page')) }}" class="text-white ms-1">&times;</a></span>
                            @endif
                            @if(($status ?? '') === 'Available' && ($purchaseDateTo ?? null))
                                <span class="badge badge-neutral">Purchased ≤ {{ date('M d, Y', strtotime($purchaseDateTo)) }} <a href="{{ route('vehicles.index', request()->except('purchase_date_to', 'page')) }}" class="text-white ms-1">&times;</a></span>
                            @endif
                            @if(($status ?? '') === 'Available' && in_array($sheetList ?? '', ['main', 'fastbreak', 'not_in_sheet'], true))
                                <span class="badge badge-neutral">{{ ['main' => 'Main list only', 'fastbreak' => 'FASTBREAK/OTHER only', 'not_in_sheet' => 'Not on the sheet'][$sheetList] }} <a href="{{ route('vehicles.index', array_merge(request()->except('sheet_list', 'page'), ['sheet_list' => 'all'])) }}" class="text-white ms-1">&times;</a></span>
                            @endif
                            @if(($status ?? '') === 'Reserved' && $reservationDateFrom)
                                <span class="badge badge-neutral">Reservation ≥ {{ date('M d, Y', strtotime($reservationDateFrom)) }} <a href="{{ route('vehicles.index', request()->except('reservation_date_from', 'page')) }}" class="text-white ms-1">&times;</a></span>
                            @endif
                            @if(($status ?? '') === 'Reserved' && $reservationDateTo)
                                <span class="badge badge-neutral">Reservation ≤ {{ date('M d, Y', strtotime($reservationDateTo)) }} <a href="{{ route('vehicles.index', request()->except('reservation_date_to', 'page')) }}" class="text-white ms-1">&times;</a></span>
                            @endif
                            @if(($status ?? '') === 'Released' && $releaseDateFrom)
                                <span class="badge badge-neutral">Release ≥ {{ date('M d, Y', strtotime($releaseDateFrom)) }} <a href="{{ route('vehicles.index', request()->except('release_date_from', 'page')) }}" class="text-white ms-1">&times;</a></span>
                            @endif
                            @if(($status ?? '') === 'Released' && $releaseDateTo)
                                <span class="badge badge-neutral">Release ≤ {{ date('M d, Y', strtotime($releaseDateTo)) }} <a href="{{ route('vehicles.index', request()->except('release_date_to', 'page')) }}" class="text-white ms-1">&times;</a></span>
                            @endif
                        </div>
                    </div>
                @endif
            </div>
            @endif

            <!-- Vehicles list -->
            @php
                $unitReportTabParams = function (string $targetStatus) {
                    $drop = ['page', 'status'];
                    if ($targetStatus !== 'Released') {
                        array_push($drop, 'release_date_from', 'release_date_to');
                    }
                    if ($targetStatus !== 'Reserved') {
                        array_push($drop, 'reservation_date_from', 'reservation_date_to', 'reservation_date');
                    }
                    if ($targetStatus !== 'Available') {
                        array_push($drop, 'purchase_date_from', 'purchase_date_to', 'sheet_list');
                    }
                    if ($targetStatus !== 'Miscellaneous') {
                        array_push($drop, 'misc_location', 'misc_year', 'misc_month');
                    }

                    return array_merge(request()->except($drop), ['status' => $targetStatus]);
                };
                $locationVisibility = $locationVisibility ?? ['ids' => null, 'include_none' => true];
            @endphp
            <div class="card mb-4">
                <div class="card-header">
                    <ul class="nav nav-tabs card-header-tabs" id="statusTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <a class="nav-link {{ $status === 'Available' ? 'active' : '' }}" 
                               href="{{ route('vehicles.index', $unitReportTabParams('Available')) }}" 
                               role="tab">
                                <i class="fas fa-check-circle me-1"></i>Available
                            </a>
                        </li>
                        <li class="nav-item" role="presentation">
                            <a class="nav-link {{ $status === 'Reserved' ? 'active' : '' }}" 
                               href="{{ route('vehicles.index', $unitReportTabParams('Reserved')) }}" 
                               role="tab">
                                <i class="fas fa-clock me-1"></i>Reserved
                            </a>
                        </li>
                        <li class="nav-item" role="presentation">
                            <a class="nav-link {{ $status === 'Released' ? 'active' : '' }}" 
                               href="{{ route('vehicles.index', $unitReportTabParams('Released')) }}" 
                               role="tab">
                                <i class="fas fa-check-double me-1"></i>Released
                            </a>
                        </li>
                        <li class="nav-item" role="presentation">
                            <a class="nav-link {{ $status === 'Forfeited' ? 'active' : '' }}" 
                               href="{{ route('vehicles.index', $unitReportTabParams('Forfeited')) }}" 
                               role="tab">
                                <i class="fas fa-times-circle me-1"></i>Forfeited
                            </a>
                        </li>
                        <li class="nav-item" role="presentation">
                            <a class="nav-link {{ $status === 'Under Maintenance' ? 'active' : '' }}" 
                               href="{{ route('vehicles.index', $unitReportTabParams('Under Maintenance')) }}" 
                               role="tab">
                                <i class="fas fa-tools me-1"></i>Under Maintenance
                            </a>
                        </li>
                        <li class="nav-item" role="presentation">
                            <a class="nav-link {{ $status === 'Archived' ? 'active' : '' }}" 
                               href="{{ route('vehicles.index', $unitReportTabParams('Archived')) }}" 
                               role="tab">
                                <i class="fas fa-archive me-1"></i>Archived
                            </a>
                        </li>
                        <li class="nav-item" role="presentation">
                            <a class="nav-link {{ $status === 'Miscellaneous' ? 'active' : '' }}"
                               href="{{ route('vehicles.index', $unitReportTabParams('Miscellaneous')) }}"
                               role="tab">
                                <i class="fas fa-ellipsis-h me-1"></i>Miscellaneous
                            </a>
                        </li>
                    </ul>
                </div>
                <div class="card-body">
                    @if($status === 'Miscellaneous')
                        @php
                            $miscItems = $miscellaneousTransactions ?? collect();
                        @endphp
                        <div class="d-flex justify-content-between align-items-center gap-2 mb-3 flex-wrap">
                            <h5 class="card-title mb-0">
                                Miscellaneous
                                <span class="badge badge-neutral ms-2">{{ $miscItems->total() }} total</span>
                                @if(($miscYear ?? 0) || ($miscMonth ?? 0) || ($miscLocation ?? '') !== '')
                                    <span class="badge badge-green ms-1">₱{{ number_format((float) ($miscFilteredTotal ?? 0), 2) }} filtered</span>
                                @endif
                            </h5>
                            <div class="d-flex align-items-end gap-2 flex-nowrap">
                                <form method="GET" action="{{ route('vehicles.index') }}" class="d-flex align-items-end gap-2 flex-nowrap">
                                    <input type="hidden" name="status" value="Miscellaneous">
                                    @if(!empty($search))
                                        <input type="hidden" name="search" value="{{ $search }}">
                                    @endif
                                    <div style="width: 118px;">
                                        <label for="misc_month" class="form-label mb-1 small text-muted">Month</label>
                                        <select name="misc_month" id="misc_month" class="form-select form-select-sm" onchange="this.form.submit()">
                                            <option value="">All Months</option>
                                            @foreach([
                                                1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April',
                                                5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August',
                                                9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December',
                                            ] as $monthNum => $monthLabel)
                                                <option value="{{ $monthNum }}" {{ (int) ($miscMonth ?? 0) === $monthNum ? 'selected' : '' }}>{{ $monthLabel }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div style="width: 118px;">
                                        <label for="misc_year" class="form-label mb-1 small text-muted">Year</label>
                                        <select name="misc_year" id="misc_year" class="form-select form-select-sm" onchange="this.form.submit()">
                                            <option value="">All Years</option>
                                            @foreach(($miscYearOptions ?? collect()) as $yearOpt)
                                                <option value="{{ $yearOpt }}" {{ (int) ($miscYear ?? 0) === (int) $yearOpt ? 'selected' : '' }}>{{ $yearOpt }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div style="width: 118px;">
                                        <label for="misc_location" class="form-label mb-1 small text-muted">Location</label>
                                        <select name="misc_location" id="misc_location" class="form-select form-select-sm" onchange="this.form.submit()">
                                            <option value="">All Locations</option>
                                            @foreach(\App\Models\MiscellaneousTransaction::locationOptions() as $locOpt)
                                                <option value="{{ $locOpt }}" {{ ($miscLocation ?? '') === $locOpt ? 'selected' : '' }}>{{ $locOpt }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </form>
                                @canPage('vehicles', 'create')
                                <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addMiscellaneousModal">
                                    <i class="fas fa-plus me-1"></i>Add New
                                </button>
                                @endcanPage
                            </div>
                        </div>

                        @if($miscItems->count() > 0)
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            {!! str_replace('<th class="">', '<th style="width: 160px;">', $sortTh('transaction_date', 'Transaction Date')) !!}
                                            {!! str_replace('<th class="">', '<th style="width: 140px;">', $sortTh('location', 'Location')) !!}
                                            {{ $sortTh('description', 'Description') }}
                                            {{ $sortTh('amount', 'Amount', 'text-end') }}
                                            <th class="text-end" style="width: 100px;">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($miscItems as $entry)
                                            <tr>
                                                <td>{{ optional($entry->transaction_date)->format('M d, Y') }}</td>
                                                <td>
                                                    @if($entry->location)
                                                        @include('partials.showroom-badge', ['name' => $entry->location])
                                                    @else
                                                        <span class="text-muted">—</span>
                                                    @endif
                                                </td>
                                                <td>{{ $entry->description }}</td>
                                                <td class="text-end">₱{{ number_format((float) $entry->amount, 2) }}</td>
                                                <td class="text-end">
                                                    @canPage('vehicles', 'delete')
                                                    <form action="{{ route('vehicles.miscellaneous.destroy', $entry) }}" method="POST" class="d-inline"
                                                          onsubmit="return confirm('Delete this miscellaneous entry?');">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    </form>
                                                    @endcanPage
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                    <tfoot class="table-light">
                                        <tr>
                                            <th colspan="3" class="text-end">Page total</th>
                                            <th class="text-end">₱{{ number_format((float) $miscItems->sum('amount'), 2) }}</th>
                                            <th></th>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                            <div class="mt-3">
                                {{ $miscItems->links() }}
                            </div>
                        @else
                            <div class="text-center py-5">
                                <i class="fas fa-ellipsis-h fa-3x text-muted mb-3"></i>
                                <h4 class="text-muted">No miscellaneous entries yet</h4>
                                <p class="text-muted">Add description, amount, and transaction date to start the list.</p>
                                @canPage('vehicles', 'create')
                                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addMiscellaneousModal">
                                    <i class="fas fa-plus me-1"></i>Add New
                                </button>
                                @endcanPage
                            </div>
                        @endif
                    @else
                    <div class="d-flex justify-content-between align-items-center gap-2 mb-3">
                        <h5 class="card-title mb-0">
                            @if($search && $status !== 'all')
                                Search Results - {{ $status }} Vehicles
                            @elseif($search)
                                Search Results
                            @elseif($status === 'all')
                                All Vehicles
                            @else
                                {{ $status }} Vehicles
                            @endif
                            @php
                                $totalBadgeClass = match ($status) {
                                    'Available', 'Released' => 'badge-green',
                                    'Reserved', 'Forfeited' => 'badge-red',
                                    'Under Maintenance', 'Archived' => 'badge-neutral',
                                    default => 'badge-all-units',
                                };
                            @endphp
                            <span class="badge {{ $totalBadgeClass }} ms-2" data-vehicle-count-badge>{{ $vehicles->total() }} total</span>
                            @if($search)
                                <span class="badge badge-neutral ms-1">for "{{ $search }}"</span>
                            @endif
                            @if($status !== 'all')
                                <span class="badge badge-neutral ms-1">{{ $status }}</span>
                            @endif
                            @if(!empty($excelReleaseWarning))
                                <button type="button"
                                        class="btn btn-sm btn-outline-warning ms-2 align-middle"
                                        data-bs-toggle="collapse"
                                        data-bs-target="#excelReleaseWarningBanner"
                                        aria-expanded="false"
                                        aria-controls="excelReleaseWarningBanner"
                                        title="Show or hide release data issues">
                                    <i class="fas fa-exclamation-triangle"></i>
                                    <span class="badge bg-dark ms-1">{{ number_format($excelReleaseWarning['issue_count'] ?? 0) }}</span>
                                </button>
                            @endif
                            @if(!empty($excelReconcileNotes))
                                <button type="button"
                                        class="btn btn-sm btn-outline-warning ms-2 align-middle position-relative"
                                        data-bs-toggle="modal"
                                        data-bs-target="#excelReconcileNotesModal"
                                        title="Excel vs database mismatch notes">
                                    <i class="fas fa-bell"></i>
                                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
                                        {{ count($excelReconcileNotes) }}
                                        <span class="visually-hidden">mismatch notes</span>
                                    </span>
                                </button>
                            @endif
                        </h5>

                        @if($status === 'Released' && $vehicles->count() > 0)
                            <div class="dropdown flex-shrink-0">
                                <button class="btn btn-outline-primary dropdown-toggle" type="button"
                                        data-bs-toggle="dropdown" aria-expanded="false"
                                        title="Export filtered Released results">
                                    <i class="fas fa-file-export me-1"></i>Export
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end">
                                    <li>
                                        <a class="dropdown-item" href="{{ route('vehicles.export-list') }}?{{ http_build_query(array_merge(request()->except('page'), ['status' => 'Released', 'format' => 'csv'])) }}">
                                            <i class="fas fa-file-excel text-success me-2"></i>Excel (CSV)
                                        </a>
                                    </li>
                                    <li>
                                        <a class="dropdown-item" href="{{ route('vehicles.export-list') }}?{{ http_build_query(array_merge(request()->except('page'), ['status' => 'Released', 'format' => 'pdf'])) }}">
                                            <i class="fas fa-file-pdf text-danger me-2"></i>PDF
                                        </a>
                                    </li>
                                </ul>
                            </div>
                        @endif
                    </div>

                    <div class="row g-2 mb-3" id="locationVisibilityCards">
                        @foreach(($locationCounts ?? []) as $loc)
                            @php
                                $locKey = strtolower(trim($loc['name']));
                                $locId = $loc['id'] ?? null;
                                $cardStyle = match (true) {
                                    $locKey === 'annex' => 'background-color: #fff3cd; border-color: #ffc107 !important;',
                                    $locKey === 'flagship' => 'background-color: #cff4fc; border-color: #0dcaf0 !important;',
                                    default => 'background-color: #f8f9fa; border-color: #ced4da !important;',
                                };
                                $badgeClass = match (true) {
                                    $locKey === 'annex' => 'bg-warning text-dark',
                                    $locKey === 'flagship' => 'bg-info text-white',
                                    default => 'bg-secondary text-white',
                                };
                                $allLocationsEnabled = ($locationVisibility['ids'] ?? null) === null;
                                $locChecked = $allLocationsEnabled
                                    || (is_array($locationVisibility['ids'] ?? null) && $locId && in_array((int) $locId, $locationVisibility['ids'], true));
                            @endphp
                            <div class="col-sm-6 col-lg-3">
                                <div class="border rounded px-3 py-2 h-100 position-relative {{ $locChecked ? '' : 'opacity-50' }}" style="{{ $cardStyle }}">
                                    <div class="form-check position-absolute top-0 end-0 m-2">
                                        <input class="form-check-input location-visibility-toggle"
                                               type="checkbox"
                                               role="switch"
                                               id="locToggle{{ $locId }}"
                                               data-location-id="{{ $locId }}"
                                               @checked($locChecked)
                                               title="Show {{ $loc['name'] }} units in the list">
                                        <label class="form-check-label visually-hidden" for="locToggle{{ $locId }}">Show {{ $loc['name'] }}</label>
                                    </div>
                                    <div class="d-flex align-items-center justify-content-between pe-4">
                                        <div>
                                            <div class="small text-muted text-uppercase fw-semibold">Location {{ $loc['name'] }}</div>
                                            <button type="button" class="btn btn-link p-0 fs-5 fw-bold text-dark text-decoration-none location-list-btn"
                                                    data-location="{{ $locId }}" data-location-name="{{ $loc['name'] }}" data-count="{{ $loc['count'] }}"
                                                    title="Click to see these {{ number_format($loc['count']) }} units">{{ number_format($loc['count']) }} <i class="fas fa-list-ul small text-muted ms-1"></i></button>
                                        </div>
                                        <span class="badge {{ $badgeClass }}">{{ $loc['name'] }}</span>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                        @if(($unassignedLocationCount ?? 0) > 0)
                            @php
                                $allLocationsEnabled = ($locationVisibility['ids'] ?? null) === null;
                                $noneChecked = $allLocationsEnabled || !empty($locationVisibility['include_none']);
                            @endphp
                            <div class="col-sm-6 col-lg-3">
                                <div class="border rounded px-3 py-2 h-100 position-relative {{ $noneChecked ? '' : 'opacity-50' }}" style="background-color: #f8f9fa; border-color: #adb5bd !important;">
                                    <div class="form-check position-absolute top-0 end-0 m-2">
                                        <input class="form-check-input location-visibility-toggle"
                                               type="checkbox"
                                               role="switch"
                                               id="locToggleNone"
                                               data-location-none="1"
                                               @checked($noneChecked)
                                               title="Show units with no location">
                                        <label class="form-check-label visually-hidden" for="locToggleNone">Show no location</label>
                                    </div>
                                    <div class="d-flex align-items-center justify-content-between pe-4">
                                        <div>
                                            <div class="small text-muted text-uppercase fw-semibold">No Location</div>
                                            <button type="button" class="btn btn-link p-0 fs-5 fw-bold text-dark text-decoration-none location-list-btn"
                                                    data-location="none" data-location-name="No location" data-count="{{ $unassignedLocationCount }}"
                                                    title="Click to see these {{ number_format($unassignedLocationCount) }} units">{{ number_format($unassignedLocationCount) }} <i class="fas fa-list-ul small text-muted ms-1"></i></button>
                                        </div>
                                        <span class="badge bg-light text-dark border">—</span>
                                    </div>
                                </div>
                            </div>
                        @endif
                    </div>

                    @if(!empty($excelReleaseWarning))
                        <div class="collapse" id="excelReleaseWarningBanner">
                            <button type="button"
                                    class="alert alert-warning border-warning mb-3 w-100 text-start"
                                    data-bs-toggle="modal"
                                    data-bs-target="#excelReleaseIssuesModal"
                                    style="cursor: pointer;">
                                <div class="d-flex align-items-start gap-2">
                                    <i class="fas fa-exclamation-triangle mt-1"></i>
                                    <div class="flex-grow-1">
                                        <div class="fw-semibold mb-1">
                                            {{ $excelReleaseWarning['title'] ?? 'Release data issues' }}
                                            <span class="badge bg-dark ms-1">{{ number_format($excelReleaseWarning['issue_count'] ?? 0) }}</span>
                                        </div>
                                        <div class="mb-1">{{ $excelReleaseWarning['summary'] ?? '' }}</div>
                                        <div class="small text-decoration-underline">Click to view issue details</div>
                                    </div>
                                    <i class="fas fa-external-link-alt mt-1 opacity-75"></i>
                                </div>
                            </button>
                        </div>

                        <div class="modal fade" id="excelReleaseIssuesModal" tabindex="-1" aria-labelledby="excelReleaseIssuesModalLabel" aria-hidden="true">
                            <div class="modal-dialog modal-lg modal-dialog-scrollable">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title" id="excelReleaseIssuesModalLabel">
                                            <i class="fas fa-exclamation-triangle text-warning me-2"></i>
                                            Release data issues
                                            @if(!empty($excelReleaseWarning['date_label']))
                                                <span class="text-muted small fw-normal">— {{ $excelReleaseWarning['date_label'] }}</span>
                                            @endif
                                        </h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                    </div>
                                    <div class="modal-body">
                                        <p class="small text-muted mb-3">
                                            Monthly totals match Excel sales: section rows with a later release date are forced into this month’s table (with a Forced add note). Re-release units stay in this notice only.
                                            ({{ number_format($excelReleaseWarning['excel_unique_plates'] ?? 0) }} unique plate(s) in the table).
                                        </p>
                                        <div class="table-responsive">
                                            <table class="table table-sm table-striped align-middle mb-0">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th>Plate</th>
                                                        <th>Location</th>
                                                        <th>Type</th>
                                                        <th>Vehicle</th>
                                                        <th>Excel release</th>
                                                        <th>DB release</th>
                                                        <th>Issue</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach(($excelReleaseWarning['issues'] ?? []) as $issue)
                                                        <tr>
                                                            <td class="fw-semibold">{{ $issue['plate'] ?? '—' }}</td>
                                                            <td class="small">{{ $issue['branch'] ?? '—' }}</td>
                                                            <td class="small">
                                                                @php
                                                                    $typeLabel = match($issue['type'] ?? '') {
                                                                        'duplicate_rerelease' => 'Re-release',
                                                                        'release_date_mismatch' => 'Date mismatch',
                                                                        'missing_in_database' => 'Missing in DB',
                                                                        'extra_in_database' => 'Extra in DB',
                                                                        'status_not_released' => 'Not Released in DB',
                                                                        'excel_section_outside_filter' => 'Forced add',
                                                                        default => $issue['type'] ?? '—',
                                                                    };
                                                                @endphp
                                                                <span class="badge bg-secondary">{{ $typeLabel }}</span>
                                                            </td>
                                                            <td class="small">
                                                                {{ trim(($issue['year'] ?? '').' '.($issue['make'] ?? '').' '.($issue['model'] ?? '')) ?: '—' }}
                                                            </td>
                                                            <td class="small">
                                                                {{ $issue['excel_release_date'] ?? '—' }}
                                                                @if(!empty($issue['excel_row']))
                                                                    <span class="text-muted">(row {{ $issue['excel_row'] }})</span>
                                                                @endif
                                                            </td>
                                                            <td class="small">
                                                                {{ $issue['db_release_date'] ?? '—' }}
                                                                @if(!empty($issue['newer_excel_row']))
                                                                    <span class="text-muted">(Excel row {{ $issue['newer_excel_row'] }})</span>
                                                                @endif
                                                            </td>
                                                            <td class="small">{{ $issue['message'] ?? '' }}</td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                        @if(!empty($excelReleaseWarning['source_name']))
                                            <div class="small text-muted mt-3">Source: {{ $excelReleaseWarning['source_name'] }}</div>
                                        @endif
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endif

                    @if(!empty($excelReconcileNotes))
                        <div class="modal fade" id="excelReconcileNotesModal" tabindex="-1" aria-labelledby="excelReconcileNotesModalLabel" aria-hidden="true">
                            <div class="modal-dialog modal-lg modal-dialog-scrollable">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title" id="excelReconcileNotesModalLabel">
                                            <i class="fas fa-exclamation-triangle text-warning me-2"></i>
                                            Excel vs database mismatch
                                            <span class="badge bg-warning text-dark ms-1">{{ count($excelReconcileNotes) }}</span>
                                        </h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                    </div>
                                    <div class="modal-body">
                                        <div class="accordion" id="excelReconcileNotesAccordion">
                                            @foreach($excelReconcileNotes as $i => $note)
                                                <div class="accordion-item">
                                                    <h2 class="accordion-header" id="excelReconcileHeading{{ $i }}">
                                                        <button class="accordion-button {{ $i === 0 ? '' : 'collapsed' }}" type="button" data-bs-toggle="collapse" data-bs-target="#excelReconcileCollapse{{ $i }}" aria-expanded="{{ $i === 0 ? 'true' : 'false' }}" aria-controls="excelReconcileCollapse{{ $i }}">
                                                            Excel vs database count mismatch
                                                            @if(!empty($note['label']))
                                                                — {{ $note['label'] }}
                                                            @endif
                                                        </button>
                                                    </h2>
                                                    <div id="excelReconcileCollapse{{ $i }}" class="accordion-collapse collapse {{ $i === 0 ? 'show' : '' }}" aria-labelledby="excelReconcileHeading{{ $i }}" data-bs-parent="#excelReconcileNotesAccordion">
                                                        <div class="accordion-body">
                                                            <div class="mb-2">{{ $note['summary'] }}</div>
                                                            <div class="d-flex flex-wrap gap-2 mb-3 small">
                                                                <span class="badge bg-secondary">Excel rows: {{ number_format($note['excel_row_count'] ?? 0) }}</span>
                                                                <span class="badge bg-secondary">Excel unique plates: {{ number_format($note['excel_unique_plates'] ?? 0) }}</span>
                                                                <span class="badge bg-dark">Database: {{ number_format($note['db_count'] ?? 0) }}</span>
                                                                @if(!empty($note['tab']))
                                                                    <span class="badge bg-light text-dark border">Tab: {{ $note['tab'] }}</span>
                                                                @endif
                                                            </div>
                                                            @if(!empty($note['reasons']))
                                                                <div class="small mb-1 fw-semibold">Why it doesn’t match:</div>
                                                                <ul class="mb-0 small ps-3">
                                                                    @foreach($note['reasons'] as $reason)
                                                                        <li class="mb-1">{{ $reason['message'] }}</li>
                                                                    @endforeach
                                                                </ul>
                                                                @if(($note['hidden_reason_count'] ?? 0) > 0)
                                                                    <div class="small text-muted mt-1">…and {{ $note['hidden_reason_count'] }} more reason(s).</div>
                                                                @endif
                                                            @endif
                                                            @if(!empty($note['source_name']))
                                                                <div class="small text-muted mt-2">Source: {{ $note['source_name'] }}</div>
                                                            @endif
                                                        </div>
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endif

                    @if($vehicles->count() > 0)
                        <div class="table-responsive" id="vehiclesTableWrap">
                            <table class="table table-striped table-hover" id="vehiclesTable">
                                <thead class="table-dark">
                                    @php $reservedView = in_array($status ?? '', ['Reserved', 'Released'], true); $availableView = ($status ?? '') === 'Available' || $reservedView; @endphp
                                    <tr>
                                        <th>#</th>
                                        @if($availableView)
                                        {{ $sortTh('year', 'Year') }}
                                        {{ $sortTh('make', 'Make') }}
                                        {{ $sortTh('model', 'Model') }}
                                        {{ $sortTh('variant', 'Variant') }}
                                        {{ $sortTh('transmission', 'Transmission') }}
                                        {{ $sortTh('fuel_type', 'Fuel Type') }}
                                        {{ $sortTh('kilometers', 'Kilometers', 'text-end') }}
                                        {{ $sortTh('plate_number', 'Plate Number') }}
                                        {{ $sortTh('colour', 'Color') }}
                                        {{ $sortTh('purchase_date', 'Purchase Date') }}
                                        @if($reservedView)
                                        {{ $sortTh('sale_date', 'Sale Date') }}
                                        {{ $sortTh('sales_price', 'Sales Price', 'text-end') }}
                                        {{ $sortTh('sale_reservation_amount', 'Reservation Amount', 'text-end') }}
                                        {{ $sortTh('sales_person', 'Sales Person') }}
                                        {{ $sortTh('cash_financing', 'Cash / Financing') }}
                                        {{ $sortTh('sale_origin', 'Sale Origin') }}
                                        @if(($status ?? '') === 'Released')
                                        {{ $sortTh('release_date', 'Release Date') }}
                                        @endif
                                        @endif
                                        @else
                                        {{ $sortTh('location', 'Location') }}
                                        {{ $sortTh('vehicle', 'Vehicle') }}
                                        {{ $sortTh('year', 'Year') }}
                                        {{ $sortTh('make', 'Make') }}
                                        {{ $sortTh('model', 'Model') }}
                                        {{ $sortTh('plate_number', 'Plate Number') }}
                                        {{ $sortTh('colour', 'Colour') }}
                                        @canViewPurchasePrice
                                        {{ $sortTh('purchase_price', 'Purchase Price') }}
                                        @endcanViewPurchasePrice
                                        @endif
                                        {{ $sortTh('status', 'Status') }}
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody id="vehiclesTableBody">
                                    @foreach($vehicles as $vehicle)
                                    <tr data-vehicle-id="{{ $vehicle->id }}">
                                        <td>{{ ($vehicles->currentPage() - 1) * $vehicles->perPage() + $loop->iteration }}</td>
                                        @if($availableView)
                                        <td>{{ $vehicle->year }}</td>
                                        <td>{{ $vehicle->make }}</td>
                                        <td>{{ $vehicle->model }}</td>
                                        <td>{{ $vehicle->variant ?: '—' }}</td>
                                        <td>{{ $vehicle->transmission ?: '—' }}</td>
                                        <td>{{ $vehicle->fuel_type ?: '—' }}</td>
                                        <td class="text-end">{{ $vehicle->kilometers !== null && $vehicle->kilometers !== '' ? number_format((float) $vehicle->kilometers) : '—' }}</td>
                                        @else
                                        <td>
                                            @if(!empty($vehicle->excel_period_branch))
                                                @include('partials.showroom-badge', ['name' => $vehicle->excel_period_branch])
                                            @elseif($vehicle->branchLocation)
                                                @include('partials.showroom-badge', ['name' => $vehicle->branchLocation->name])
                                            @else
                                                <span class="text-muted">—</span>
                                            @endif
                                        </td>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                @if($vehicle->primaryImage)
                                                    <img src="{{ $vehicle->primaryImage->thumbnail_url }}" alt="Vehicle" class="me-3" style="width: 60px; height: 40px; object-fit: cover; border-radius: 4px;">
                                                @else
                                                    <div class="me-3 d-flex align-items-center justify-content-center bg-light" style="width: 60px; height: 40px; border-radius: 4px;">
                                                        <i class="fas fa-car text-muted"></i>
                                                    </div>
                                                @endif
                                                <div>
                                                    <strong>{{ $vehicle->full_name }}</strong>
                                                    <br>
                                                    <small class="text-muted">{{ $vehicle->transmission }} • {{ $vehicle->fuel_type }}</small>
                                                </div>
                                            </div>
                                        </td>
                                        <td>{{ $vehicle->year }}</td>
                                        <td>{{ $vehicle->make }}</td>
                                        <td>{{ $vehicle->model }}</td>
                                        @endif
                                        <td>
                                            @php
                                                $plateIssues = $vehicle->getAttribute('excel_release_issues') ?? [];
                                                $isExcelOnly = !empty($vehicle->getAttribute('excel_only'));
                                                $missingPlate = !empty($vehicle->getAttribute('excel_missing_plate'));
                                                $hasForfeitHistory = $isExcelOnly
                                                    ? false
                                                    : ($vehicle->relationLoaded('forfeitDetails')
                                                        ? $vehicle->forfeitDetails->count() > 0
                                                        : $vehicle->forfeitDetails()->exists());
                                                $issueNote = collect($plateIssues)->pluck('message')->filter()->first();
                                            @endphp
                                            <div>
                                                @if($missingPlate || trim((string) ($vehicle->plate_number ?? '')) === '')
                                                    <span class="badge bg-warning text-dark">No plate</span>
                                                @else
                                                    <span class="badge bg-secondary">{{ $vehicle->plate_number }}</span>
                                                @endif
                                                @if(!empty($vehicle->excel_forced_section_add))
                                                    <span class="badge bg-warning text-dark ms-1" title="Listed under this Excel month section even though the release date is outside the filter">Forced add</span>
                                                @endif
                                                @if(!empty($vehicle->has_excel_rerelease_issue))
                                                    <span class="badge bg-warning text-dark ms-1" title="Re-released later; included to match Excel period count">Re-release</span>
                                                @endif
                                                @if(($vehicle->status === 'Forfeited' || $hasForfeitHistory) && ($status ?? '') === 'Released')
                                                    <span class="badge badge-red ms-1" title="Also listed under Forfeited">Forfeited</span>
                                                @endif
                                                @if($isExcelOnly)
                                                    <span class="badge bg-warning text-dark ms-1" title="Listed from Excel to match period totals">Excel only</span>
                                                @endif
                                            </div>
                                            @if($issueNote)
                                                <small class="text-warning d-block mt-1" style="max-width: 240px; line-height: 1.3;">
                                                    {{ \Illuminate\Support\Str::limit($issueNote, 160) }}
                                                </small>
                                            @endif
                                            @if(!empty($plateIssues))
                                                <button type="button"
                                                        class="btn btn-link btn-sm p-0 align-baseline mt-1"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#vehicleExcelIssueModal{{ $vehicle->id }}">
                                                    View details
                                                </button>
                                            @endif
                                            @if($hasForfeitHistory)
                                                <button type="button"
                                                        class="btn btn-link btn-sm p-0 align-baseline mt-1 {{ !empty($plateIssues) ? 'ms-2' : '' }}"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#vehicleForfeitHistoryModal{{ $vehicle->id }}">
                                                    View history
                                                </button>
                                            @endif
                                        </td>
                                        <td>{{ $vehicle->colour }}</td>
                                        @if($availableView)
                                        <td>{{ $vehicle->purchase_date ? $vehicle->purchase_date->format('M d, Y') : '—' }}</td>
                                        @if($reservedView)
                                        @php
                                            $sd = $vehicle->relationLoaded('statusDetail') ? $vehicle->statusDetail : null;
                                            $money = fn ($v) => ($v !== null && $v !== '' && (float) $v != 0) ? '₱' . number_format((float) $v, 2) : '—';
                                        @endphp
                                        <td>{{ $sd && $sd->sale_date ? $sd->sale_date->format('M d, Y') : '—' }}</td>
                                        <td class="text-end">{{ $money($sd->sales_price ?? null) }}</td>
                                        <td class="text-end">{{ $money($sd->sale_reservation_amount ?? null) }}</td>
                                        <td>{{ ($sd->sales_person_reserved ?? null) ?: (($sd->sales_person_release ?? null) ?: '—') }}</td>
                                        <td>{{ ($sd->cash_financing ?? null) ?: '—' }}@if($sd && $sd->financing_company)<small class="text-muted d-block">{{ $sd->financing_company }}</small>@endif</td>
                                        <td>{{ ($sd->sale_origin ?? null) ?: '—' }}</td>
                                        @if(($status ?? '') === 'Released')
                                        <td>{{ $sd && $sd->release_date ? $sd->release_date->format('M d, Y') : '—' }}</td>
                                        @endif
                                        @endif
                                        @else
                                        @canViewPurchasePrice
                                        <td>
                                            <button type="button"
                                                    class="btn btn-link p-0 text-decoration-none fw-semibold purchase-price-summary-btn"
                                                    title="View purchase price summary"
                                                    data-plate="{{ $vehicle->plate_number }}"
                                                    data-vehicle="{{ $vehicle->full_name }}"
                                                    data-purchase="{{ number_format((float) ($vehicle->purchase_price ?? 0), 2, '.', '') }}"
                                                    data-costs="{{ number_format((float) ($vehicle->total_costs ?? 0), 2, '.', '') }}"
                                                    data-revenue="{{ number_format((float) ($vehicle->total_revenue ?? 0), 2, '.', '') }}"
                                                    data-profit="{{ number_format((float) ($vehicle->total_profit ?? 0), 2, '.', '') }}">
                                                {{ $vehicle->formatted_purchase_price }}
                                            </button>
                                        </td>
                                        @endcanViewPurchasePrice
                                        @endif
                                        <td>
                                            @if(!empty($vehicle->getAttribute('excel_only')))
                                                <span class="badge bg-warning text-dark">Excel only</span>
                                            @elseif($vehicle->status === 'Archived')
                                                <span class="badge badge-neutral">Archived</span>
                                                @if($vehicle->archived_at)
                                                    <small class="text-muted d-block">{{ $vehicle->archived_at->format('M d, Y') }}</small>
                                                @endif
                                            @elseif($vehicle->status === 'Available')
                                                <span class="badge badge-green">{{ $vehicle->status }}</span>
                                            @elseif($vehicle->status === 'Under Maintenance')
                                                <span class="badge badge-neutral">{{ $vehicle->status }}</span>
                                            @elseif($vehicle->status === 'Reserved')
                                                <span class="badge badge-red">{{ $vehicle->status }}</span>
                                            @elseif($vehicle->status === 'Released')
                                                <span class="badge badge-green">{{ $vehicle->status }}</span>
                                            @elseif($vehicle->status === 'Forfeited')
                                                <span class="badge badge-red">{{ $vehicle->status }}</span>
                                            @else
                                                <span class="badge badge-neutral">{{ $vehicle->status }}</span>
                                            @endif
                                            @if($hasForfeitHistory && $vehicle->status !== 'Forfeited')
                                                <span class="badge badge-red ms-1" style="font-size: 0.7rem;" title="Has forfeit history">Forfeited</span>
                                            @endif
                                        </td>
                                        <td>
                                            <div class="btn-group" role="group">
                                                @if(empty($vehicle->getAttribute('excel_only')))
                                                <button type="button"
                                                        class="btn btn-sm btn-outline-primary vehicle-quick-view-btn"
                                                        title="View Details"
                                                        aria-label="View Details"
                                                        data-url="{{ route('vehicles.quick-view', $vehicle) }}"
                                                        @canPage('vehicles', 'update')
                                                        @if(in_array($status, ['Available', 'Released', 'Forfeited'], true) && $vehicle->isArchiveable())
                                                        data-archive-url="{{ route('vehicles.archive', $vehicle) }}"
                                                        data-archive-label="{{ $vehicle->year }} {{ $vehicle->make }} {{ $vehicle->model }} ({{ $vehicle->plate_number }})"
                                                        @endif
                                                        @endcanPage
                                                        >
                                                    <i class="fas fa-eye"></i>
                                                </button>
                                                @else
                                                <span class="text-muted small">Not in database</span>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        @foreach($vehicles as $vehicle)
                            @php $plateIssues = $vehicle->getAttribute('excel_release_issues') ?? []; @endphp
                            @if(!empty($plateIssues))
                            <div class="modal fade" id="vehicleExcelIssueModal{{ $vehicle->id }}" tabindex="-1" aria-labelledby="vehicleExcelIssueModalLabel{{ $vehicle->id }}" aria-hidden="true">
                                <div class="modal-dialog modal-lg modal-dialog-scrollable">
                                    <div class="modal-content">
                                        <div class="modal-header">
                                            <h5 class="modal-title" id="vehicleExcelIssueModalLabel{{ $vehicle->id }}">
                                                Release issues — {{ $vehicle->plate_number ?: 'No plate' }}
                                            </h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                        </div>
                                        <div class="modal-body">
                                            <p class="small text-muted mb-3">
                                                {{ $vehicle->full_name }} · Current status:
                                                <strong>{{ $vehicle->status }}</strong>
                                                @if(!empty($vehicle->excel_period_release_date))
                                                    · Excel release in this filter: <strong>{{ $vehicle->excel_period_release_date }}</strong>
                                                @endif
                                            </p>
                                            <div class="table-responsive">
                                                <table class="table table-sm table-striped mb-0">
                                                    <thead class="table-light">
                                                        <tr>
                                                            <th>Type</th>
                                                            <th>Excel release</th>
                                                            <th>DB release</th>
                                                            <th>Issue</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        @foreach($plateIssues as $issue)
                                                            <tr>
                                                                <td>
                                                                    @php
                                                                        $typeLabel = match($issue['type'] ?? '') {
                                                                            'duplicate_rerelease' => 'Re-release',
                                                                            'release_date_mismatch' => 'Date mismatch',
                                                                            'missing_in_database' => 'Missing in DB',
                                                                            'extra_in_database' => 'Extra in DB',
                                                                            'status_not_released' => 'Not Released in DB',
                                                                            'excel_section_outside_filter' => 'Forced add',
                                                                            default => $issue['type'] ?? '—',
                                                                        };
                                                                    @endphp
                                                                    <span class="badge bg-secondary">{{ $typeLabel }}</span>
                                                                </td>
                                                                <td class="small">
                                                                    {{ $issue['excel_release_date'] ?? '—' }}
                                                                    @if(!empty($issue['excel_row']))
                                                                        <span class="text-muted">(row {{ $issue['excel_row'] }})</span>
                                                                    @endif
                                                                </td>
                                                                <td class="small">{{ $issue['db_release_date'] ?? '—' }}</td>
                                                                <td class="small">{{ $issue['message'] ?? '' }}</td>
                                                            </tr>
                                                        @endforeach
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <a href="{{ route('vehicles.show', $vehicle) }}" class="btn btn-outline-primary">Open vehicle</a>
                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            @endif

                            @if($vehicle->forfeitDetails->count() > 0)
                            <div class="modal fade" id="vehicleForfeitHistoryModal{{ $vehicle->id }}" tabindex="-1" aria-labelledby="vehicleForfeitHistoryModalLabel{{ $vehicle->id }}" aria-hidden="true">
                                <div class="modal-dialog modal-dialog-scrollable">
                                    <div class="modal-content">
                                        <div class="modal-header">
                                            <h5 class="modal-title" id="vehicleForfeitHistoryModalLabel{{ $vehicle->id }}">
                                                Forfeit history — {{ $vehicle->plate_number }}
                                            </h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                        </div>
                                        <div class="modal-body">
                                            <p class="small text-muted mb-3">{{ $vehicle->full_name }}</p>
                                            <div class="table-responsive">
                                                <table class="table table-sm table-striped mb-0">
                                                    <thead class="table-light">
                                                        <tr>
                                                            <th>Previous forfeit</th>
                                                            <th class="text-end">Amount</th>
                                                            <th>Forfeit date</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        @foreach($vehicle->forfeitDetails as $fd)
                                                            <tr>
                                                                <td>{{ $fd->previous_forfeit_date ? $fd->previous_forfeit_date->format('M d, Y') : '—' }}</td>
                                                                <td class="text-end">₱{{ number_format((float) $fd->forfeit_amount, 2) }}</td>
                                                                <td>{{ $fd->forfeit_date ? $fd->forfeit_date->format('M d, Y') : '—' }}</td>
                                                            </tr>
                                                        @endforeach
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <a href="{{ route('vehicles.show', $vehicle) }}#forfeit-details" class="btn btn-outline-primary">Open vehicle</a>
                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            @endif
                        @endforeach
                        
                        <!-- Pagination -->
                        @php $perPageNow = in_array((int) request('per_page'), [10, 30, 50, 150], true) ? (int) request('per_page') : 150; @endphp
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-4">
                            <div class="d-flex align-items-center gap-2 small text-muted">
                                <label for="unitReportPerPage" class="mb-0">Show</label>
                                <select id="unitReportPerPage" class="form-select form-select-sm" style="width: auto;">
                                    @foreach([10, 30, 50, 150] as $n)
                                        <option value="{{ $n }}" @selected($perPageNow === $n)>{{ $n }}</option>
                                    @endforeach
                                </select>
                                <span>per page</span>
                                @if($vehicles->total() > 0)
                                    <span class="ms-2">· {{ number_format($vehicles->firstItem()) }}–{{ number_format($vehicles->lastItem()) }} of {{ number_format($vehicles->total()) }}</span>
                                @endif
                            </div>
                            <div>
                                {{ $vehicles->appends(request()->query())->links('pagination::bootstrap-4') }}
                            </div>
                        </div>
                        <script>
                            document.getElementById('unitReportPerPage')?.addEventListener('change', function () {
                                const params = new URLSearchParams(window.location.search);
                                params.delete('page');
                                if (this.value === '150') { params.delete('per_page'); } else { params.set('per_page', this.value); }
                                window.location.href = window.location.pathname + (params.toString() ? '?' + params.toString() : '');
                            });
                        </script>
                    @else
                        <div class="text-center py-5">
                            @if($search || $status !== 'all' || ($hasExtraFilters ?? false))
                                <i class="fas fa-search fa-3x text-muted mb-3"></i>
                                <h4 class="text-muted">No vehicles found</h4>
                                <p class="text-muted">
                                    @if($search && $status !== 'all')
                                        No vehicles match your search for "{{ $search }}" with status "{{ $status }}".
                                    @elseif($search)
                                        No vehicles match your search for "{{ $search }}".
                                    @elseif($status !== 'all')
                                        No vehicles with status "{{ $status }}" for the current filters.
                                    @else
                                        No vehicles match the filters you applied. Try clearing some filters or widening the year range.
                                    @endif
                                </p>
                                <div class="d-flex justify-content-center gap-2 flex-wrap">
                                    @if($search)
                                        <a href="{{ route('vehicles.index', request()->except('search', 'page')) }}" class="btn btn-outline-primary">
                                            <i class="fas fa-times me-1"></i>Clear search
                                        </a>
                                    @endif
                                    @if($status !== 'all')
                                        <a href="{{ route('vehicles.index', array_merge(request()->except('status', 'page'), ['status' => 'all'])) }}" class="btn btn-outline-secondary">
                                            <i class="fas fa-filter me-1"></i>All statuses
                                        </a>
                                    @endif
                                    <a href="{{ route('vehicles.index') }}" class="btn btn-outline-info">
                                        <i class="fas fa-list me-1"></i>Reset all filters
                                    </a>
                                    @canPage('vehicles', 'update')
                                    @if($status === 'Archived')
                                    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#archiveVehicleModal">
                                        <i class="fas fa-archive me-1"></i>Add to Archive
                                    </button>
                                    @else
                                    @canPage('vehicles', 'create')
                                    <a href="{{ route('vehicles.create') }}" class="btn btn-primary">
                                        <i class="fas fa-plus me-1"></i>Add New Vehicle
                                    </a>
                                    @endcanPage
                                    @endif
                                    @endcanPage
                                </div>
                            @else
                                <i class="fas fa-{{ $status === 'Archived' ? 'archive' : 'car' }} fa-3x text-muted mb-3"></i>
                                <h4 class="text-muted">No vehicles found</h4>
                                @if($status === 'Archived')
                                <p class="text-muted">Search for Available, Released, or Forfeited units to add them to the archived list.</p>
                                @canPage('vehicles', 'update')
                                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#archiveVehicleModal">
                                    <i class="fas fa-archive me-1"></i>Add to Archive
                                </button>
                                @endcanPage
                                @else
                                <p class="text-muted">Start by adding your first vehicle to the inventory.</p>
                                @canPage('vehicles', 'create')
                                <a href="{{ route('vehicles.create') }}" class="btn btn-primary">
                                    <i class="fas fa-plus me-1"></i>Add New Vehicle
                                </a>
                                @endcanPage
                                @endif
                            @endif
                        </div>
                    @endif
                    @endif
                </div>
            </div>
        </main>
    </div>
</div>

@canPage('vehicles', 'create')
<div class="modal fade" id="addMiscellaneousModal" tabindex="-1" aria-labelledby="addMiscellaneousModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="{{ route('vehicles.miscellaneous.store') }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title" id="addMiscellaneousModalLabel">
                        <i class="fas fa-plus me-2"></i>Add Miscellaneous Entry
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="misc_description" class="form-label">Description <span class="text-danger">*</span></label>
                        <input type="text" class="form-control @error('description') is-invalid @enderror"
                               id="misc_description" name="description" value="{{ old('description') }}"
                               maxlength="500" required>
                        @error('description')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="mb-3">
                        <label for="misc_amount" class="form-label">Amount <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <span class="input-group-text">₱</span>
                            <input type="number" step="0.01" min="0"
                                   class="form-control @error('amount') is-invalid @enderror"
                                   id="misc_amount" name="amount" value="{{ old('amount') }}" required>
                            @error('amount')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="misc_location_field" class="form-label">Location <span class="text-danger">*</span></label>
                        <select class="form-select @error('location') is-invalid @enderror"
                                id="misc_location_field" name="location" required>
                            <option value="">Select location</option>
                            @foreach(\App\Models\MiscellaneousTransaction::locationOptions() as $locOpt)
                                <option value="{{ $locOpt }}" {{ old('location') === $locOpt ? 'selected' : '' }}>{{ $locOpt }}</option>
                            @endforeach
                        </select>
                        @error('location')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="mb-0">
                        <label for="misc_transaction_date" class="form-label">Transaction Date <span class="text-danger">*</span></label>
                        <input type="date" class="form-control @error('transaction_date') is-invalid @enderror"
                               id="misc_transaction_date" name="transaction_date"
                               value="{{ old('transaction_date', now()->toDateString()) }}" required>
                        @error('transaction_date')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save me-1"></i>Save
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endcanPage

@canViewPurchasePrice
<div class="modal fade" id="purchasePriceSummaryModal" tabindex="-1" aria-labelledby="purchasePriceSummaryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="purchasePriceSummaryModalLabel">
                    <i class="fas fa-coins me-2"></i>Purchase Price Summary
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <div class="small text-muted text-uppercase">Vehicle</div>
                    <div class="fw-semibold" id="ppSummaryVehicle">—</div>
                    <div class="small"><span class="badge bg-secondary" id="ppSummaryPlate">—</span></div>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered mb-0 align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>PURCHASE PRICE</th>
                                <th>TOTAL COSTS</th>
                                <th>TOTAL REVENUE</th>
                                <th>TOTAL PROFIT</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td class="fw-semibold" id="ppSummaryPurchase">₱0.00</td>
                                <td id="ppSummaryCosts">₱0.00</td>
                                <td id="ppSummaryRevenue">₱0.00</td>
                                <td id="ppSummaryProfit">₱0.00</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p class="small text-muted mb-0 mt-3">
                    Values from the Purchase Prices workbook (Available / Reserved / Released financial columns).
                </p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
@endcanViewPurchasePrice

@canPage('vehicles', 'create')
<div class="modal fade" id="vehicleExcelImportModal" tabindex="-1" aria-labelledby="vehicleExcelImportModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="vehicleExcelImportModalLabel">
                    <i class="fas fa-file-import me-2"></i>Import Units from Excel
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-3">
                    Upload the <strong>(PRIVATE) AVAILABLE-RESERVED-RELEASED UNITS.xlsx</strong> workbook,
                    choose which tab(s) to import, review the affected tables, then confirm.
                </p>

                <div id="importStepUpload">
                    <label class="form-label">Excel file (.xlsx)</label>
                    <input type="file" class="form-control" id="vehicleImportFile" accept=".xlsx,.xls">
                    <div class="form-text">Max ~50MB. Large Released sheets may take a minute to analyze.</div>
                </div>

                <div id="importStepSheets" class="d-none mt-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <div class="fw-semibold">Select tabs to import</div>
                        <div class="small text-muted" id="importFileName"></div>
                    </div>
                    <div id="importSheetList" class="border rounded p-2" style="max-height: 260px; overflow:auto;"></div>
                </div>

                <div id="importStepSummary" class="d-none mt-3">
                    <div class="fw-semibold mb-2">Import impact summary</div>
                    <div class="row g-2 mb-3" id="importTotals"></div>
                    <div class="table-responsive mb-3">
                        <table class="table table-sm table-bordered align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Excel tab</th>
                                    <th>Status</th>
                                    <th>Showroom</th>
                                    <th>Rows</th>
                                    <th>Create</th>
                                    <th>Skip existing</th>
                                </tr>
                            </thead>
                            <tbody id="importTabsBody"></tbody>
                        </table>
                    </div>
                    <div class="fw-semibold mb-2">Affected database tables</div>
                    <div class="table-responsive mb-2">
                        <table class="table table-sm table-striped align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Table</th>
                                    <th>Action</th>
                                    <th>~Rows touched</th>
                                    <th>Description</th>
                                </tr>
                            </thead>
                            <tbody id="importTablesBody"></tbody>
                        </table>
                    </div>
                    <ul class="small text-muted mb-0" id="importNotes"></ul>
                </div>

                <div id="importStepResult" class="d-none mt-3"></div>
                <div id="importError" class="alert alert-danger d-none mt-3 mb-0"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary" id="importAnalyzeBtn" disabled>
                    <i class="fas fa-search me-1"></i>Analyze selected tabs
                </button>
                <button type="button" class="btn btn-success d-none" id="importConfirmBtn">
                    <i class="fas fa-check me-1"></i>Confirm &amp; Import
                </button>
            </div>
        </div>
    </div>
</div>
@endcanPage

@canPage('vehicles', 'update')
<div class="modal fade" id="archiveVehicleModal" tabindex="-1" aria-labelledby="archiveVehicleModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="archiveVehicleModalLabel">
                    <i class="fas fa-archive me-2"></i>Add to Archive
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted small mb-3">Search for units in <strong>Available</strong>, <strong>Released</strong>, or <strong>Forfeited</strong> to move them into the archived list. Archived units only appear on this tab.</p>
                <div class="input-group">
                    <span class="input-group-text"><i class="fas fa-search"></i></span>
                    <input type="search" class="form-control" id="archiveVehicleSearch" placeholder="Search by plate, make, model…" autocomplete="off">
                </div>
                <div id="archiveVehicleLoading" class="text-center py-4 text-muted d-none">
                    <i class="fas fa-spinner fa-spin me-2"></i>Searching…
                </div>
                <div id="archiveVehicleEmpty" class="text-center py-4 text-muted d-none">
                    <i class="fas fa-car-side fa-2x mb-2 d-block opacity-50"></i>
                    No matching units found. Only Available, Released, or Forfeited units can be archived.
                </div>
                <div id="archiveVehicleResults" class="list-group list-group-flush mt-3"></div>
            </div>
        </div>
    </div>
</div>
<form id="archiveVehicleModalForm" method="POST" class="d-none" aria-hidden="true">
    @csrf
</form>
@endcanPage

{{-- Unit Report quick view (Excel-style fields) --}}
<div class="modal fade" id="locationListModal" tabindex="-1" aria-labelledby="locationListModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="locationListModalLabel"><i class="fas fa-list-ul me-2"></i><span id="locationListTitle">Units</span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="locationListLoading" class="text-center py-5 text-muted"><i class="fas fa-spinner fa-spin fa-2x mb-3 d-block"></i>Loading units…</div>
                <div id="locationListError" class="alert alert-danger d-none mb-0"></div>
                <div id="locationListWrap" class="d-none">
                    <p class="small text-muted mb-2">Click a unit to see its details.</p>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0 no-sort">
                            <thead class="table-light">
                                <tr><th>#</th><th>Vehicle</th><th>Plate Number</th><th>Color</th><th>Transmission</th><th id="locationListDateHead">Date</th><th>Status</th></tr>
                            </thead>
                            <tbody id="locationListBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="modal-footer justify-content-between">
                <span class="small text-muted" id="locationListRange"></span>
                <nav aria-label="Unit list pages"><ul class="pagination pagination-sm mb-0" id="locationListPager"></ul></nav>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="vehicleQuickViewModal" tabindex="-1" aria-labelledby="vehicleQuickViewModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="vehicleQuickViewModalLabel">
                    <i class="fas fa-car me-2"></i><span id="vehicleQuickViewTitle">Vehicle details</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="vehicleQuickViewLoading" class="text-center py-5 text-muted">
                    <i class="fas fa-spinner fa-spin fa-2x mb-3 d-block"></i>
                    Loading vehicle data…
                </div>
                <div id="vehicleQuickViewError" class="alert alert-danger d-none mb-0"></div>
                <div id="vehicleQuickViewFields" class="vehicle-quick-view-grid d-none"></div>
            </div>
            <div class="modal-footer justify-content-between">
                <div>
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-outline-danger ms-2 d-none" id="vehicleQuickViewArchiveBtn">
                        <i class="fas fa-archive me-1"></i>Archive this unit
                    </button>
                </div>
                <a href="#" id="vehicleQuickViewDetailsBtn" class="btn btn-primary disabled" aria-disabled="true">
                    <i class="fas fa-external-link-alt me-1"></i>View Car Details
                </a>
            </div>
        </div>
    </div>
</div>

<style>
.sort-th-link { color: inherit; text-decoration: none; white-space: nowrap; }
.sort-th-link:hover { text-decoration: underline; color: inherit; }
.sort-th-link .fa-sort { opacity: .35; }
.sort-th-link.is-active .fas { opacity: 1; }
.stat-card {
    border: 1px solid #dee2e6;
}
.stat-card .icon-wrap {
    line-height: 1;
}
.stat-neutral { border-left: 3px solid #6c757d; }
.stat-green { border-left: 3px solid #198754; }
.stat-red { border-left: 3px solid #dc3545; }

.badge-green {
    background-color: #198754;
    color: #fff;
}
.badge-red {
    background-color: #dc3545;
    color: #fff;
}
.badge-neutral {
    background-color: #6c757d;
    color: #fff;
}
.badge-all-units {
    background-color: #212529;
    color: #fff;
}

.purchase-price-summary-btn {
    color: #212529 !important;
    border-radius: 0.25rem;
    padding: 0.1rem 0.35rem !important;
    transition: color 0.15s ease, background-color 0.15s ease, text-decoration-color 0.15s ease;
    cursor: pointer;
    text-decoration: underline dotted transparent !important;
    text-underline-offset: 0.2em;
}
.purchase-price-summary-btn:hover,
.purchase-price-summary-btn:focus {
    color: #0d6efd !important;
    background-color: rgba(13, 110, 253, 0.1);
    text-decoration: underline !important;
}
.purchase-price-summary-btn:focus-visible {
    outline: 2px solid rgba(13, 110, 253, 0.45);
    outline-offset: 2px;
}

.vehicle-quick-view-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0;
    border: 1px solid #dee2e6;
    border-radius: 0.375rem;
    overflow: hidden;
}
.vehicle-quick-view-row {
    display: grid;
    grid-template-columns: minmax(140px, 42%) 1fr;
    border-bottom: 1px solid #eee;
    background: #fff;
}
.vehicle-quick-view-row:nth-child(4n+1),
.vehicle-quick-view-row:nth-child(4n+2) {
    background: #f8f9fa;
}
.vehicle-quick-view-label {
    padding: 0.45rem 0.65rem;
    font-size: 0.72rem;
    font-weight: 700;
    letter-spacing: 0.02em;
    color: #495057;
    border-right: 1px solid #eee;
    display: flex;
    align-items: flex-start;
}
.vehicle-quick-view-value {
    padding: 0.45rem 0.65rem;
    font-size: 0.85rem;
    color: #212529;
    white-space: pre-wrap;
    word-break: break-word;
    min-height: 1.75rem;
}
@media (max-width: 767.98px) {
    .vehicle-quick-view-grid {
        grid-template-columns: 1fr;
    }
    .vehicle-quick-view-row:nth-child(4n+1),
    .vehicle-quick-view-row:nth-child(4n+2) {
        background: #fff;
    }
    .vehicle-quick-view-row:nth-child(odd) {
        background: #f8f9fa;
    }
}
.vehicle-quick-view-grid .vehicle-quick-view-row.vehicle-quick-view-row--highlight {
    background: #ffeb3b;
}
.vehicle-quick-view-row--highlight .vehicle-quick-view-label,
.vehicle-quick-view-row--highlight .vehicle-quick-view-value {
    color: #212529;
    font-weight: 700;
}

#statusTabs .nav-link {
    color: #212529;
}
#statusTabs .nav-link.active {
    color: #212529;
    border-color: #dee2e6 #dee2e6 #fff;
}
.pagination .page-link {
    color: #212529;
    border: 1px solid #dee2e6;
    padding: 0.5rem 0.75rem;
    margin: 0 2px;
    border-radius: 0.375rem;
    transition: all 0.15s ease-in-out;
}

.pagination .page-link:hover {
    color: #212529;
    background-color: #e9ecef;
    border-color: #6c757d;
}

.pagination .page-item.active .page-link {
    background-color: #198754;
    border-color: #198754;
    color: white;
}

.pagination .page-item.disabled .page-link {
    color: #6c757d;
    background-color: #fff;
    border-color: #dee2e6;
}

.pagination .page-link:focus {
    box-shadow: 0 0 0 0.2rem rgba(33, 37, 41, 0.2);
}
</style>
@endsection

@section('scripts')
<script>
    window.canViewPurchasePrice = @json(auth()->user()?->canViewPurchasePrice() ?? false);

    (function initPurchasePriceSummaryModal() {
        const modalEl = document.getElementById('purchasePriceSummaryModal');
        if (!modalEl || !window.canViewPurchasePrice) {
            return;
        }

        function peso(value) {
            const n = Number(value || 0);
            return '₱' + n.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        function openSummary(btn) {
            document.getElementById('ppSummaryVehicle').textContent = btn.getAttribute('data-vehicle') || '—';
            document.getElementById('ppSummaryPlate').textContent = btn.getAttribute('data-plate') || '—';
            document.getElementById('ppSummaryPurchase').textContent = peso(btn.getAttribute('data-purchase'));
            document.getElementById('ppSummaryCosts').textContent = peso(btn.getAttribute('data-costs'));
            document.getElementById('ppSummaryRevenue').textContent = peso(btn.getAttribute('data-revenue'));
            const profitEl = document.getElementById('ppSummaryProfit');
            const profit = Number(btn.getAttribute('data-profit') || 0);
            profitEl.textContent = peso(profit);
            profitEl.classList.toggle('text-success', profit > 0);
            profitEl.classList.toggle('text-danger', profit < 0);
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }

        document.addEventListener('click', function (e) {
            const btn = e.target.closest('.purchase-price-summary-btn');
            if (!btn) {
                return;
            }
            e.preventDefault();
            openSummary(btn);
        });
    })();

(function () {
    const currentStatus = @json($status);
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    (function initVehicleQuickView() {
        const modalEl = document.getElementById('vehicleQuickViewModal');
        if (!modalEl) return;

        const titleEl = document.getElementById('vehicleQuickViewTitle');
        const loadingEl = document.getElementById('vehicleQuickViewLoading');
        const errorEl = document.getElementById('vehicleQuickViewError');
        const fieldsEl = document.getElementById('vehicleQuickViewFields');
        const detailsBtn = document.getElementById('vehicleQuickViewDetailsBtn');
        const archiveBtn = document.getElementById('vehicleQuickViewArchiveBtn');

        function setArchiveTarget(url, label) {
            if (!archiveBtn) return;
            archiveBtn.dataset.url = url || '';
            archiveBtn.dataset.label = label || '';
            archiveBtn.classList.toggle('d-none', !url);
        }

        if (archiveBtn) {
            archiveBtn.addEventListener('click', function () {
                const url = archiveBtn.dataset.url;
                if (!url || typeof confirmAndArchive !== 'function') return;
                const modal = getModal();
                if (modal) modal.hide();
                confirmAndArchive(url, archiveBtn.dataset.label || 'this vehicle');
            });
        }

        function getModal() {
            if (typeof bootstrap === 'undefined' || !bootstrap.Modal) return null;
            return bootstrap.Modal.getOrCreateInstance(modalEl);
        }

        function escapeHtml(str) {
            return String(str ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        function setLoading() {
            if (loadingEl) loadingEl.classList.remove('d-none');
            if (errorEl) {
                errorEl.classList.add('d-none');
                errorEl.textContent = '';
            }
            if (fieldsEl) {
                fieldsEl.classList.add('d-none');
                fieldsEl.innerHTML = '';
            }
            if (titleEl) titleEl.textContent = 'Vehicle details';
            if (detailsBtn) {
                detailsBtn.href = '#';
                detailsBtn.classList.add('disabled');
                detailsBtn.setAttribute('aria-disabled', 'true');
            }
        }

        function renderFields(fields) {
            fieldsEl.innerHTML = (fields || []).map(function (row) {
                const label = escapeHtml(row.label || '');
                const value = escapeHtml(row.value || '');
                return '<div class="vehicle-quick-view-row' + (row.highlight ? ' vehicle-quick-view-row--highlight' : '') + '">' +
                    '<div class="vehicle-quick-view-label">' + label + '</div>' +
                    '<div class="vehicle-quick-view-value">' + (value || '<span class="text-muted">—</span>') + '</div>' +
                    '</div>';
            }).join('');
            fieldsEl.classList.remove('d-none');
        }

        async function openQuickView(url) {
            setLoading();
            const modal = getModal();
            if (modal) modal.show();
            const controller = new AbortController();
            const timer = setTimeout(function () { controller.abort(); }, 20000);
            try {
                let fetchUrl = url;
                try {
                    const parsed = new URL(url, window.location.origin);
                    fetchUrl = parsed.pathname + parsed.search;
                } catch (e) {}
                const res = await fetch(fetchUrl, {
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    signal: controller.signal
                });
                const raw = await res.text();
                let data = {};
                try {
                    data = raw ? JSON.parse(raw) : {};
                } catch (e) {
                    throw new Error('Could not load vehicle details.');
                }
                if (!res.ok || !data.ok) {
                    throw new Error(data.message || 'Could not load vehicle details.');
                }
                if (titleEl) titleEl.textContent = data.title || 'Vehicle details';
                renderFields(data.fields || []);
                if (data.show_url && detailsBtn) {
                    detailsBtn.href = data.show_url;
                    detailsBtn.classList.remove('disabled');
                    detailsBtn.removeAttribute('aria-disabled');
                }
            } catch (err) {
                if (errorEl) {
                    errorEl.textContent = (err && err.name === 'AbortError')
                        ? 'Loading timed out. Please try again.'
                        : (err.message || 'Could not load vehicle details.');
                    errorEl.classList.remove('d-none');
                }
            } finally {
                clearTimeout(timer);
                if (loadingEl) loadingEl.classList.add('d-none');
            }
        }

        document.addEventListener('click', function (event) {
            const btn = event.target.closest('.vehicle-quick-view-btn');
            if (!btn) return;
            event.preventDefault();
            const url = btn.getAttribute('data-url');
            if (!url) return;
            openQuickView(url);
            setArchiveTarget(btn.getAttribute('data-archive-url'), btn.getAttribute('data-archive-label'));
        });

        // Location card numbers: pop-up list of the units behind the number, 20 per page.
        (function initLocationList() {
            const listModalEl = document.getElementById('locationListModal');
            if (!listModalEl) return;
            const listTitle = document.getElementById('locationListTitle');
            const listLoading = document.getElementById('locationListLoading');
            const listError = document.getElementById('locationListError');
            const listWrap = document.getElementById('locationListWrap');
            const listBody = document.getElementById('locationListBody');
            const listDateHead = document.getElementById('locationListDateHead');
            const listRange = document.getElementById('locationListRange');
            const listPager = document.getElementById('locationListPager');
            const listUrl = @json(route('vehicles.location-list'));
            let current = { location: null, name: '', page: 1 };
            let reopenList = false;

            function listModal() {
                return (typeof bootstrap !== 'undefined' && bootstrap.Modal) ? bootstrap.Modal.getOrCreateInstance(listModalEl) : null;
            }

            function pagerItem(label, page, disabled, active) {
                return '<li class="page-item' + (disabled ? ' disabled' : '') + (active ? ' active' : '') + '">' +
                    '<a class="page-link" href="#" data-page="' + page + '">' + label + '</a></li>';
            }

            function renderPager(page, last) {
                if (last <= 1) { listPager.innerHTML = ''; return; }
                let html = pagerItem('&laquo;', page - 1, page <= 1, false);
                const pages = new Set([1, last, page - 1, page, page + 1]);
                let prev = 0;
                Array.from(pages).filter(function (p) { return p >= 1 && p <= last; }).sort(function (a, b) { return a - b; }).forEach(function (p) {
                    if (p - prev > 1) html += '<li class="page-item disabled"><span class="page-link">…</span></li>';
                    html += pagerItem(String(p), p, false, p === page);
                    prev = p;
                });
                html += pagerItem('&raquo;', page + 1, page >= last, false);
                listPager.innerHTML = html;
            }

            async function loadList(page) {
                current.page = page;
                listLoading.classList.remove('d-none');
                listError.classList.add('d-none');
                listWrap.classList.add('d-none');
                const params = new URLSearchParams(window.location.search);
                params.delete('page');
                params.set('card_location', current.location);
                params.set('page', String(page));
                try {
                    const res = await fetch(listUrl + '?' + params.toString(), {
                        credentials: 'same-origin',
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                    });
                    const data = await res.json();
                    if (!res.ok || !data.ok) throw new Error(data.message || 'Could not load the units.');
                    listDateHead.textContent = data.date_label || 'Date';
                    listBody.innerHTML = (data.rows || []).map(function (row, i) {
                        return '<tr class="location-list-row" role="button" style="cursor:pointer" data-url="' + escapeHtml(row.quick_view_url) + '" title="View details">' +
                            '<td>' + ((data.from || 1) + i) + '</td>' +
                            '<td class="fw-semibold">' + escapeHtml(row.vehicle) + '</td>' +
                            '<td><span class="badge bg-secondary">' + escapeHtml(row.plate || 'No plate') + '</span></td>' +
                            '<td>' + escapeHtml(row.colour || '—') + '</td>' +
                            '<td>' + escapeHtml(row.transmission || '—') + '</td>' +
                            '<td>' + escapeHtml(row.date || '—') + '</td>' +
                            '<td>' + escapeHtml(row.status || '') + '</td></tr>';
                    }).join('') || '<tr><td colspan="7" class="text-center text-muted py-4">No units.</td></tr>';
                    listRange.textContent = data.total ? ('Showing ' + data.from + '–' + data.to + ' of ' + Number(data.total).toLocaleString()) : '';
                    renderPager(data.page, data.last_page);
                    listWrap.classList.remove('d-none');
                } catch (err) {
                    listError.textContent = err.message || 'Could not load the units.';
                    listError.classList.remove('d-none');
                } finally {
                    listLoading.classList.add('d-none');
                }
            }

            document.addEventListener('click', function (event) {
                const btn = event.target.closest('.location-list-btn');
                if (!btn) return;
                event.preventDefault();
                event.stopPropagation();
                current = { location: btn.getAttribute('data-location'), name: btn.getAttribute('data-location-name') || '', page: 1 };
                listTitle.textContent = current.name + ' — ' + Number(btn.getAttribute('data-count') || 0).toLocaleString() + ' units';
                listBody.innerHTML = '';
                listPager.innerHTML = '';
                listRange.textContent = '';
                const m = listModal();
                if (m) m.show();
                loadList(1);
            });

            listPager.addEventListener('click', function (event) {
                const a = event.target.closest('a[data-page]');
                if (!a) return;
                event.preventDefault();
                if (a.parentElement.classList.contains('disabled') || a.parentElement.classList.contains('active')) return;
                loadList(parseInt(a.getAttribute('data-page'), 10));
            });

            listBody.addEventListener('click', function (event) {
                const tr = event.target.closest('.location-list-row');
                if (!tr) return;
                const url = tr.getAttribute('data-url');
                if (!url) return;
                reopenList = true;
                const m = listModal();
                listModalEl.addEventListener('hidden.bs.modal', function onHidden() {
                    listModalEl.removeEventListener('hidden.bs.modal', onHidden);
                    openQuickView(url);
                    setArchiveTarget('', '');
                });
                if (m) m.hide();
            });

            // Closing the unit details goes back to the list where it was.
            modalEl.addEventListener('hidden.bs.modal', function () {
                if (!reopenList) return;
                reopenList = false;
                const m = listModal();
                if (m) m.show();
            });
        })();
    })();

    // Show release-date range when filtering Released (or when range values are already set)
    const statusSelect = document.querySelector('form[action="{{ route('vehicles.index') }}"] select[name="status"]');
    const releaseDateFields = document.querySelectorAll('.release-date-filter-field');
    const releaseFromInput = document.getElementById('release_date_from');
    const releaseToInput = document.getElementById('release_date_to');
    const reservationDateFields = document.querySelectorAll('.reservation-date-filter-field');
    const reservationFromInput = document.getElementById('reservation_date_from');
    const reservationToInput = document.getElementById('reservation_date_to');

    function toggleReleaseDateFilters() {
        const selected = statusSelect ? statusSelect.value : currentStatus;
        const show = selected === 'Released';
        releaseDateFields.forEach(function (el) {
            el.style.display = show ? '' : 'none';
        });
        if (!show) {
            if (releaseFromInput) releaseFromInput.value = '';
            if (releaseToInput) releaseToInput.value = '';
        }
    }

    function toggleReservationDateFilter() {
        const selected = statusSelect ? statusSelect.value : currentStatus;
        const show = selected === 'Reserved';
        reservationDateFields.forEach(function (el) {
            el.style.display = show ? '' : 'none';
        });
        if (!show) {
            if (reservationFromInput) reservationFromInput.value = '';
            if (reservationToInput) reservationToInput.value = '';
        }
    }

    const purchaseDateFields = document.querySelectorAll('.purchase-date-filter-field');
    function togglePurchaseDateFilter() {
        const selected = statusSelect ? statusSelect.value : currentStatus;
        const show = selected === 'Available' || selected === '';
        purchaseDateFields.forEach(function (el) {
            el.style.display = show ? '' : 'none';
        });
        if (!show) {
            ['purchase_date_from', 'purchase_date_to'].forEach(function (id) {
                const input = document.getElementById(id);
                if (input) input.value = '';
            });
        }
    }

    if (statusSelect) {
        statusSelect.addEventListener('change', function () {
            toggleReleaseDateFilters();
            toggleReservationDateFilter();
            togglePurchaseDateFilter();
        });
    }
    toggleReleaseDateFilters();
    toggleReservationDateFilter();
    togglePurchaseDateFilter();

    // Location card checkboxes: reload with only checked locations in the result list.
    (function () {
        const toggles = document.querySelectorAll('.location-visibility-toggle');
        if (!toggles.length) {
            return;
        }

        const allLocationIds = Array.from(toggles)
            .map(function (el) { return el.getAttribute('data-location-id'); })
            .filter(function (id) { return id !== null && id !== ''; });
        const hasNoneToggle = Array.from(toggles).some(function (el) {
            return el.getAttribute('data-location-none') === '1';
        });

        function navigateWithLocationVisibility() {
            const params = new URLSearchParams(window.location.search);
            params.delete('page');
            params.delete('locations');
            params.delete('locations[]');
            params.delete('locations_none');

            // Clear old array-style keys
            Array.from(params.keys()).forEach(function (key) {
                if (key === 'locations' || key.indexOf('locations[') === 0) {
                    params.delete(key);
                }
            });

            const checkedIds = [];
            let includeNone = false;
            let checkedCount = 0;
            toggles.forEach(function (el) {
                if (!el.checked) {
                    return;
                }
                checkedCount += 1;
                if (el.getAttribute('data-location-none') === '1') {
                    includeNone = true;
                    return;
                }
                const id = el.getAttribute('data-location-id');
                if (id) {
                    checkedIds.push(id);
                }
            });

            const allChecked = checkedCount === toggles.length
                && checkedIds.length === allLocationIds.length
                && (!hasNoneToggle || includeNone);

            if (!allChecked) {
                checkedIds.forEach(function (id) {
                    params.append('locations[]', id);
                });
                if (includeNone) {
                    params.set('locations_none', '1');
                } else if (hasNoneToggle) {
                    params.set('locations_none', '0');
                }
            }

            const query = params.toString();
            window.location.href = window.location.pathname + (query ? '?' + query : '');
        }

        toggles.forEach(function (el) {
            el.addEventListener('change', navigateWithLocationVisibility);
        });
    })();

    // Excel Available toggle: also list recently released/reserved plates still on Excel Available tabs.
    (function () {
        const excelToggle = document.getElementById('includeExcelAvailableToggle');
        if (!excelToggle) {
            return;
        }
        excelToggle.addEventListener('change', function () {
            const params = new URLSearchParams(window.location.search);
            params.delete('page');
            if (excelToggle.checked) {
                params.set('include_excel_available', '1');
            } else {
                params.delete('include_excel_available');
            }
            if (!params.get('status')) {
                params.set('status', 'Available');
            }
            const query = params.toString();
            window.location.href = window.location.pathname + (query ? '?' + query : '');
        });
    })();

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function showArchiveSuccess(data) {
        return Swal.fire({
            icon: 'success',
            title: data.swal_title || 'Archived',
            text: data.message || 'Vehicle moved to Archived successfully.',
            confirmButtonColor: '#198754',
            timer: 2500,
            timerProgressBar: true
        });
    }

    function showArchiveError(data) {
        return Swal.fire({
            icon: 'error',
            title: data.swal_title || 'Error',
            text: data.message || 'Could not archive this vehicle.',
            confirmButtonColor: '#dc3545'
        });
    }

    function updateVehicleCount(delta) {
        const badge = document.querySelector('[data-vehicle-count-badge]');
        if (!badge) {
            return;
        }

        const match = badge.textContent.match(/(\d+)/);
        if (match) {
            const next = Math.max(0, parseInt(match[1], 10) + delta);
            badge.textContent = next + ' total';
        }
    }

    function archiveVehicleRequest(url) {
        return fetch(url, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        }).then(function (response) {
            return response.json().then(function (data) {
                if (!response.ok || !data.success) {
                    throw data;
                }
                return data;
            });
        });
    }

    function buildArchivedTableRow(vehicle, rowNumber) {
        const thumb = vehicle.thumbnail_url
            ? '<img src="' + escapeHtml(vehicle.thumbnail_url) + '" alt="Vehicle" class="me-3" style="width: 60px; height: 40px; object-fit: cover; border-radius: 4px;">'
            : '<div class="me-3 d-flex align-items-center justify-content-center bg-light" style="width: 60px; height: 40px; border-radius: 4px;"><i class="fas fa-car text-muted"></i></div>';

        const archivedDate = vehicle.archived_at
            ? '<small class="text-muted d-block">' + escapeHtml(vehicle.archived_at) + '</small>'
            : '';

        return '<tr data-vehicle-id="' + vehicle.id + '">' +
            '<td>' + rowNumber + '</td>' +
            '<td>' + window.showroomBadgeHtml(vehicle.location) + '</td>' +
            '<td><div class="d-flex align-items-center">' + thumb +
                '<div><strong>' + escapeHtml(vehicle.full_name) + '</strong><br>' +
                '<small class="text-muted">' + escapeHtml(vehicle.transmission) + ' • ' + escapeHtml(vehicle.fuel_type) + '</small></div></div></td>' +
            '<td>' + escapeHtml(vehicle.year) + '</td>' +
            '<td>' + escapeHtml(vehicle.make) + '</td>' +
            '<td>' + escapeHtml(vehicle.model) + '</td>' +
            '<td><span class="badge bg-secondary">' + escapeHtml(vehicle.plate_number) + '</span></td>' +
            '<td>' + escapeHtml(vehicle.colour) + '</td>' +
            (window.canViewPurchasePrice
                ? ('<td><button type="button" class="btn btn-link p-0 text-decoration-none fw-semibold purchase-price-summary-btn" title="View purchase price summary"' +
                    ' data-plate="' + escapeHtml(vehicle.plate_number || '') + '"' +
                    ' data-vehicle="' + escapeHtml(vehicle.full_name || '') + '"' +
                    ' data-purchase="' + escapeHtml(vehicle.purchase_price_raw || '0') + '"' +
                    ' data-costs="' + escapeHtml(vehicle.total_costs_raw || '0') + '"' +
                    ' data-revenue="' + escapeHtml(vehicle.total_revenue_raw || '0') + '"' +
                    ' data-profit="' + escapeHtml(vehicle.total_profit_raw || '0') + '">' +
                    escapeHtml(vehicle.purchase_price || '') + '</button></td>')
                : '') +
            '<td><span class="badge badge-neutral">Archived</span>' + archivedDate + '</td>' +
            '<td><div class="btn-group" role="group">' +
                '<button type="button" class="btn btn-sm btn-outline-primary vehicle-quick-view-btn" title="View Details" aria-label="View Details" ' +
                'data-url="' + escapeHtml(vehicle.quick_view_url || (@json(url('/vehicles')) + '/' + vehicle.id + '/quick-view')) + '"><i class="fas fa-eye"></i></button></div></td>' +
        '</tr>';
    }

    function prependArchivedVehicleRow(vehicle) {
        const tbody = document.getElementById('vehiclesTableBody');
        if (!tbody) {
            window.location.reload();
            return;
        }

        const existingRows = tbody.querySelectorAll('tr[data-vehicle-id]');
        tbody.insertAdjacentHTML('afterbegin', buildArchivedTableRow(vehicle, existingRows.length + 1));
        updateVehicleCount(1);
    }

    function removeVehicleRow(vehicleId) {
        const row = document.querySelector('tr[data-vehicle-id="' + vehicleId + '"]');
        if (!row) {
            return;
        }

        row.remove();
        updateVehicleCount(-1);

        const tbody = document.getElementById('vehiclesTableBody');
        if (tbody && tbody.querySelectorAll('tr[data-vehicle-id]').length === 0) {
            window.location.reload();
        }
    }

    function handleArchiveSuccess(data, options) {
        if (currentStatus === 'Archived') {
            if (document.getElementById('vehiclesTableBody')) {
                prependArchivedVehicleRow(data.vehicle);
                if (options && typeof options.onArchivedTab === 'function') {
                    options.onArchivedTab(data);
                }
                showArchiveSuccess(data);
            } else {
                showArchiveSuccess(data).then(function () {
                    window.location.reload();
                });
            }
            return;
        }

        if (['Available', 'Released', 'Forfeited'].includes(currentStatus)) {
            removeVehicleRow(data.vehicle_id);
            showArchiveSuccess(data);
            return;
        }

        showArchiveSuccess(data).then(function () {
            window.location.reload();
        });
    }

    function confirmAndArchive(url, label, options) {
        Swal.fire({
            title: 'Archive this unit?',
            text: 'Move ' + label + ' to Archived? It will no longer appear in Available, Reserved, Released, or Forfeited.',
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#6c757d',
            cancelButtonColor: '#adb5bd',
            confirmButtonText: 'Yes, archive',
            cancelButtonText: 'Cancel',
            reverseButtons: true
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }

            Swal.fire({
                title: 'Archiving…',
                allowOutsideClick: false,
                showConfirmButton: false,
                didOpen: function () {
                    Swal.showLoading();
                }
            });

            archiveVehicleRequest(url)
                .then(function (data) {
                    Swal.close();
                    handleArchiveSuccess(data, options);
                })
                .catch(function (error) {
                    Swal.close();
                    showArchiveError(error || {});
                });
        });
    }

    document.querySelectorAll('.archive-vehicle-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const form = btn.closest('form');
            const label = btn.getAttribute('data-label') || 'this vehicle';
            if (!form) {
                return;
            }

            confirmAndArchive(form.action, label);
        });
    });

@canPage('vehicles', 'update')
    const searchInput = document.getElementById('archiveVehicleSearch');
    const resultsEl = document.getElementById('archiveVehicleResults');
    const loadingEl = document.getElementById('archiveVehicleLoading');
    const emptyEl = document.getElementById('archiveVehicleEmpty');
    const modalEl = document.getElementById('archiveVehicleModal');
    const searchUrl = @json(route('vehicles.search-archiveable'));
    let searchTimer = null;

    if (searchInput && resultsEl) {
        function statusBadgeClass(status) {
            if (status === 'Available' || status === 'Released') return 'bg-success';
            if (status === 'Forfeited' || status === 'Reserved') return 'bg-danger';
            return 'bg-secondary';
        }

        function renderResults(items) {
            loadingEl.classList.add('d-none');

            if (!items.length) {
                resultsEl.innerHTML = '';
                emptyEl.classList.remove('d-none');
                return;
            }

            emptyEl.classList.add('d-none');
            resultsEl.innerHTML = items.map(function (item) {
                return '<div class="list-group-item d-flex justify-content-between align-items-center px-0" data-archive-result-id="' + item.id + '">' +
                    '<div class="me-3">' +
                        '<div class="fw-semibold">' + escapeHtml(item.label) + '</div>' +
                        '<span class="badge ' + statusBadgeClass(item.status) + '">' + escapeHtml(item.status) + '</span>' +
                    '</div>' +
                    '<button type="button" class="btn btn-sm btn-outline-secondary archive-from-modal-btn" ' +
                        'data-url="' + escapeHtml(item.archive_url) + '" data-label="' + escapeHtml(item.label) + '">' +
                        '<i class="fas fa-archive me-1"></i>Archive</button>' +
                '</div>';
            }).join('');
        }

        function searchArchiveable(query) {
            loadingEl.classList.remove('d-none');
            emptyEl.classList.add('d-none');
            resultsEl.innerHTML = '';

            fetch(searchUrl + '?q=' + encodeURIComponent(query), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            })
                .then(function (response) { return response.json(); })
                .then(renderResults)
                .catch(function () {
                    loadingEl.classList.add('d-none');
                    emptyEl.classList.remove('d-none');
                    emptyEl.innerHTML = '<i class="fas fa-car-side fa-2x mb-2 d-block opacity-50"></i>Could not load vehicles. Please try again.';
                });
        }

        searchInput.addEventListener('input', function () {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(function () {
                searchArchiveable(searchInput.value.trim());
            }, 300);
        });

        if (modalEl) {
            modalEl.addEventListener('shown.bs.modal', function () {
                searchInput.value = '';
                searchArchiveable('');
                searchInput.focus();
            });
        }

        resultsEl.addEventListener('click', function (event) {
            const btn = event.target.closest('.archive-from-modal-btn');
            if (!btn) {
                return;
            }

            const label = btn.getAttribute('data-label') || 'this vehicle';
            const url = btn.getAttribute('data-url');
            const resultItem = btn.closest('[data-archive-result-id]');
            const resultId = resultItem ? resultItem.getAttribute('data-archive-result-id') : null;

            confirmAndArchive(url, label, {
                onArchivedTab: function () {
                    if (resultItem) {
                        resultItem.remove();
                    }
                    if (!resultsEl.querySelector('[data-archive-result-id]')) {
                        emptyEl.classList.remove('d-none');
                    }
                    searchArchiveable(searchInput.value.trim());
                }
            });
        });
    }
@endcanPage

    // ---- Excel import (upload → select tabs → analyze → confirm) ----
    (function initVehicleExcelImport() {
        const modal = document.getElementById('vehicleExcelImportModal');
        if (!modal) return;

        const fileInput = document.getElementById('vehicleImportFile');
        const sheetStep = document.getElementById('importStepSheets');
        const summaryStep = document.getElementById('importStepSummary');
        const resultStep = document.getElementById('importStepResult');
        const sheetList = document.getElementById('importSheetList');
        const fileNameEl = document.getElementById('importFileName');
        const analyzeBtn = document.getElementById('importAnalyzeBtn');
        const confirmBtn = document.getElementById('importConfirmBtn');
        const errorEl = document.getElementById('importError');
        const totalsEl = document.getElementById('importTotals');
        const tabsBody = document.getElementById('importTabsBody');
        const tablesBody = document.getElementById('importTablesBody');
        const notesEl = document.getElementById('importNotes');

        let importToken = null;
        let selectedSheets = [];

        function showError(msg) {
            errorEl.textContent = msg || 'Something went wrong.';
            errorEl.classList.remove('d-none');
        }
        function clearError() {
            errorEl.classList.add('d-none');
            errorEl.textContent = '';
        }
        function resetUi() {
            importToken = null;
            selectedSheets = [];
            fileInput.value = '';
            sheetStep.classList.add('d-none');
            summaryStep.classList.add('d-none');
            resultStep.classList.add('d-none');
            resultStep.innerHTML = '';
            sheetList.innerHTML = '';
            analyzeBtn.disabled = true;
            confirmBtn.classList.add('d-none');
            confirmBtn.disabled = false;
            clearError();
        }

        modal.addEventListener('hidden.bs.modal', resetUi);

        fileInput.addEventListener('change', async function () {
            clearError();
            summaryStep.classList.add('d-none');
            resultStep.classList.add('d-none');
            confirmBtn.classList.add('d-none');
            const file = fileInput.files && fileInput.files[0];
            if (!file) return;

            const form = new FormData();
            form.append('file', file);
            analyzeBtn.disabled = true;
            analyzeBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Reading Excel…';

            try {
                const res = await fetch(@json(route('vehicles.import.upload')), {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: form
                });
                const data = await res.json();
                if (!res.ok || !data.ok) {
                    throw new Error(data.message || 'Upload failed');
                }
                importToken = data.token;
                fileNameEl.textContent = data.original_name || file.name;
                sheetList.innerHTML = '';
                (data.sheets || []).forEach(function (sheet) {
                    const id = 'sheet_' + btoa(unescape(encodeURIComponent(sheet.name))).replace(/=+/g, '');
                    const disabled = !sheet.supported;
                    const wrap = document.createElement('div');
                    wrap.className = 'form-check py-1 border-bottom';
                    wrap.innerHTML =
                        '<input class="form-check-input import-sheet-check" type="checkbox" value="' + escapeHtml(sheet.name) + '" id="' + id + '" ' + (disabled ? 'disabled' : '') + '>' +
                        '<label class="form-check-label w-100" for="' + id + '">' +
                        '<div class="d-flex justify-content-between gap-2">' +
                        '<span><strong>' + escapeHtml(sheet.name) + '</strong>' +
                        (sheet.supported
                            ? ' <span class="badge bg-primary ms-1">' + escapeHtml(sheet.status) + '</span> <span class="badge bg-info text-dark">' + escapeHtml(sheet.branch) + '</span>'
                            : ' <span class="badge bg-secondary ms-1">Unsupported</span>') +
                        '</span>' +
                        '<span class="text-muted small">' + Number(sheet.excel_rows || 0).toLocaleString() + ' rows</span>' +
                        '</div>' +
                        (sheet.note ? '<div class="small text-muted">' + escapeHtml(sheet.note) + '</div>' : '') +
                        (sheet.supported ? '<div class="small text-muted">Tables: ' + escapeHtml((sheet.tables || []).join(', ')) + '</div>' : '') +
                        '</label>';
                    sheetList.appendChild(wrap);
                });
                sheetStep.classList.remove('d-none');
                analyzeBtn.disabled = false;
            } catch (err) {
                showError(err.message || String(err));
            } finally {
                analyzeBtn.innerHTML = '<i class="fas fa-search me-1"></i>Analyze selected tabs';
            }
        });

        analyzeBtn.addEventListener('click', async function () {
            clearError();
            selectedSheets = Array.from(sheetList.querySelectorAll('.import-sheet-check:checked')).map(function (el) {
                return el.value;
            });
            if (!importToken || selectedSheets.length === 0) {
                showError('Select at least one supported Excel tab.');
                return;
            }
            analyzeBtn.disabled = true;
            analyzeBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Analyzing…';
            try {
                const res = await fetch(@json(route('vehicles.import.analyze')), {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: JSON.stringify({ token: importToken, sheets: selectedSheets })
                });
                const data = await res.json();
                if (!res.ok || !data.ok) {
                    throw new Error(data.message || 'Analyze failed');
                }
                const summary = data.summary || {};
                const totals = summary.totals || {};
                totalsEl.innerHTML =
                    '<div class="col-md-3"><div class="border rounded p-2"><div class="small text-muted">Excel rows</div><div class="fs-5 fw-bold">' + Number(totals.excel_rows || 0).toLocaleString() + '</div></div></div>' +
                    '<div class="col-md-3"><div class="border rounded p-2"><div class="small text-muted">Unique plates</div><div class="fs-5 fw-bold">' + Number(totals.unique_plates || 0).toLocaleString() + '</div></div></div>' +
                    '<div class="col-md-3"><div class="border rounded p-2"><div class="small text-muted">Will create</div><div class="fs-5 fw-bold text-success">' + Number(totals.will_create_vehicles || 0).toLocaleString() + '</div></div></div>' +
                    '<div class="col-md-3"><div class="border rounded p-2"><div class="small text-muted">Skip existing</div><div class="fs-5 fw-bold text-secondary">' + Number(totals.will_skip_existing || totals.will_update_vehicles || 0).toLocaleString() + '</div></div></div>';

                tabsBody.innerHTML = (summary.tabs || []).map(function (t) {
                    return '<tr>' +
                        '<td>' + escapeHtml(t.name) + '</td>' +
                        '<td>' + escapeHtml(t.status) + '</td>' +
                        '<td>' + escapeHtml(t.branch) + '</td>' +
                        '<td>' + Number(t.excel_rows || 0).toLocaleString() + '</td>' +
                        '<td>' + Number(t.will_create_vehicles || 0).toLocaleString() + '</td>' +
                        '<td>' + Number(t.will_skip_existing || t.will_update_vehicles || 0).toLocaleString() + '</td>' +
                        '</tr>';
                }).join('');

                tablesBody.innerHTML = (summary.tables || []).map(function (t) {
                    return '<tr>' +
                        '<td><code>' + escapeHtml(t.table) + '</code></td>' +
                        '<td>' + escapeHtml(t.action) + '</td>' +
                        '<td>' + Number(t.approx_rows_touched || 0).toLocaleString() + '</td>' +
                        '<td class="small">' + escapeHtml(t.description || '') + '</td>' +
                        '</tr>';
                }).join('');

                notesEl.innerHTML = (summary.notes || []).map(function (n) {
                    return '<li>' + escapeHtml(n) + '</li>';
                }).join('');

                summaryStep.classList.remove('d-none');
                confirmBtn.classList.remove('d-none');
            } catch (err) {
                showError(err.message || String(err));
            } finally {
                analyzeBtn.disabled = false;
                analyzeBtn.innerHTML = '<i class="fas fa-search me-1"></i>Analyze selected tabs';
            }
        });

        confirmBtn.addEventListener('click', async function () {
            clearError();
            if (!importToken || selectedSheets.length === 0) {
                showError('Nothing to import.');
                return;
            }
            const ok = window.confirm('Proceed with importing the selected Excel tabs? Existing plates will be skipped; only missing plates will be added.');
            if (!ok) return;

            confirmBtn.disabled = true;
            analyzeBtn.disabled = true;
            confirmBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Importing…';
            try {
                const res = await fetch(@json(route('vehicles.import.confirm')), {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: JSON.stringify({
                        token: importToken,
                        sheets: selectedSheets,
                        confirm: 1
                    })
                });
                const data = await res.json();
                if (!res.ok || !data.ok) {
                    throw new Error(data.message || 'Import failed');
                }
                resultStep.classList.remove('d-none');
                resultStep.innerHTML = '<div class="alert alert-success mb-2">' + escapeHtml(data.message || 'Import completed.') + '</div>' +
                    '<ul class="small mb-0">' + (data.results || []).map(function (r) {
                        return '<li><strong>' + escapeHtml(r.sheet) + '</strong>: ' + Number(r.rows || 0).toLocaleString() + ' rows (' + escapeHtml(r.command) + ')</li>';
                    }).join('') + '</ul>';
                confirmBtn.classList.add('d-none');
                setTimeout(function () { window.location.reload(); }, 1500);
            } catch (err) {
                showError(err.message || String(err));
                confirmBtn.disabled = false;
            } finally {
                analyzeBtn.disabled = false;
                confirmBtn.innerHTML = '<i class="fas fa-check me-1"></i>Confirm &amp; Import';
            }
        });
    })();
})();
</script>
@if($errors->any() && (old('description') !== null || old('amount') !== null || old('transaction_date') !== null))
<script>
document.addEventListener('DOMContentLoaded', function () {
    var modalEl = document.getElementById('addMiscellaneousModal');
    if (modalEl && window.bootstrap) {
        new bootstrap.Modal(modalEl).show();
    }
});
</script>
@endif
@endsection
