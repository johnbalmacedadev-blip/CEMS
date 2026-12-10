@extends('layouts.app')

@section('title', 'Live spreadsheet')

@section('content')
<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1 class="h3 mb-1">Live spreadsheet</h1>
            <p class="text-muted mb-0">Refresh released units from your private Google Sheet. Each refresh keeps a copy you can revert.</p>
        </div>
        <a href="{{ route('home') }}" class="btn btn-outline-secondary">Back to dashboard</a>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif

    <div class="card mb-4">
        <div class="card-body">
            @if($googleAccount)
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div>Reading the sheet as <strong>{{ $googleAccount->email }}</strong></div>
                    <form method="POST" action="{{ route('live-sheet.google.disconnect') }}">
                        @csrf
                        <button type="submit" class="btn btn-outline-secondary btn-sm">Disconnect Google</button>
                    </form>
                </div>
            @else
                <div class="mb-3">
                    <a href="{{ route('live-sheet.google') }}" class="btn btn-outline-primary">Connect Google</a>
                    <span class="text-muted ms-2">Sign in with the email that can already open the spreadsheet. The file stays private.</span>
                </div>
            @endif
            <form method="POST" action="{{ route('live-sheet.sync') }}">
                @csrf
                <label for="spreadsheet" class="form-label">Spreadsheet link</label>
                <div class="input-group">
                    <input type="text" class="form-control" id="spreadsheet" name="spreadsheet" value="{{ $defaultUrl }}" required>
                    <button type="submit" class="btn btn-primary" @disabled(! $googleAccount)>
                        <i class="fas fa-rotate me-1"></i> Refresh live data
                    </button>
                </div>
                <div class="form-text">Only FLAGSHIP RELEASED and ANNEX RELEASED are loaded.</div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">Sync history</div>
        <div class="card-body p-0">
            @if($syncs->isEmpty())
                <p class="p-3 mb-0 text-muted">No refreshes yet.</p>
            @else
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>When</th>
                                <th>Spreadsheet</th>
                                <th>Added</th>
                                <th>Updated</th>
                                <th>Removed</th>
                                <th>By</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($syncs as $sync)
                                <tr>
                                    <td>{{ $sync->created_at?->format('M j, Y g:i A') }}</td>
                                    <td>
                                        @if($sync->spreadsheet_url)
                                            <a href="{{ $sync->spreadsheet_url }}" target="_blank" rel="noopener">{{ $sync->spreadsheet_name ?: $sync->spreadsheet_id }}</a>
                                        @else
                                            {{ $sync->spreadsheet_name ?: $sync->spreadsheet_id }}
                                        @endif
                                        @if($sync->reverted_at)
                                            <span class="badge bg-secondary ms-1">Reverted {{ $sync->reverted_at->format('M j, g:i A') }}</span>
                                        @endif
                                    </td>
                                    <td>{{ $sync->added_count }}</td>
                                    <td>{{ $sync->updated_count }}</td>
                                    <td>{{ $sync->removed_count }}</td>
                                    <td>{{ $sync->user?->name ?: '—' }}</td>
                                    <td class="text-end">
                                        <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#sync-{{ $sync->id }}">Details</button>
                                        @if($latestOpenId === $sync->id)
                                            <form method="POST" action="{{ route('live-sheet.revert', $sync) }}" class="d-inline" onsubmit="return confirm('Revert this refresh and put the released units back to how they were before it?');">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-warning">Revert last change</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                                <tr class="collapse" id="sync-{{ $sync->id }}">
                                    <td colspan="7">
                                        @php $changes = $sync->changes ?? []; @endphp
                                        @if($changes === [])
                                            <span class="text-muted">No unit changes.</span>
                                        @else
                                            <ul class="mb-0">
                                                @foreach(array_slice($changes, 0, 40) as $change)
                                                    <li>
                                                        <strong>{{ strtoupper($change['action'] ?? '') }}</strong>
                                                        {{ $change['plate'] ?? '' }}
                                                        {{ $change['label'] ?? '' }}
                                                    </li>
                                                @endforeach
                                            </ul>
                                            @if(count($changes) > 40)
                                                <p class="text-muted mb-0 mt-2">And {{ count($changes) - 40 }} more. The full before-and-after copy is stored with this refresh.</p>
                                            @endif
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
</div>
@endsection
