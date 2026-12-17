@extends('layouts.app')

@section('title', 'Page Permissions - ' . $user->name . ' - Car Empire Management System')

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
        <h1 class="h2"><i class="fas fa-key me-2"></i>Page Permissions: {{ $user->name }}</h1>
        <div>
            <a href="{{ route('settings.users.edit', $user) }}" class="btn btn-outline-secondary me-2">Edit User</a>
            <a href="{{ route('settings.users.index') }}" class="btn btn-outline-secondary">
                <i class="fas fa-arrow-left me-1"></i>Back to Users
            </a>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @if($user->isAdmin())
        <div class="alert alert-info">
            <i class="fas fa-info-circle me-2"></i>Super Admins have full access to all pages. All permissions below are shown as granted.
        </div>
    @endif

    {{-- Access templates --}}
    <div class="card mb-4 border-primary">
        <div class="card-header bg-primary text-white">
            <strong><i class="fas fa-layer-group me-2"></i>Access Templates</strong>
        </div>
        <div class="card-body">
            <p class="text-muted small mb-3">
                Apply a ready-made access level based on the current page list
                ({{ count(config('pages.list', [])) }} features). You can still tweak individual checkboxes afterward.
                @if(!$user->isAdmin())
                    To reuse this user's setup for others, click <strong>Save as Template</strong> below the table.
                @endif
            </p>
            <div class="row g-3">
                @foreach($templates as $key => $tpl)
                    <div class="col-md-4">
                        <div class="border rounded p-3 h-100 d-flex flex-column">
                            <div class="d-flex align-items-center mb-2">
                                <span class="badge bg-{{ $tpl['badge'] ?? 'secondary' }} me-2">
                                    <i class="fas {{ $tpl['icon'] ?? 'fa-user' }}"></i>
                                </span>
                                <strong class="text-break">{{ $tpl['label'] }}</strong>
                                @if(!empty($tpl['is_custom']))
                                    <form action="{{ route('settings.users.templates.destroy', $tpl['id']) }}" method="POST" class="ms-auto" onsubmit="return confirm('Delete this template? Users who already have these permissions keep them.');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-link text-danger p-0" title="Delete template" aria-label="Delete template {{ $tpl['label'] }}">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                @endif
                            </div>
                            <p class="text-muted small flex-grow-1">{{ $tpl['description'] }}</p>
                            @if(($tpl['sets_role'] ?? null) === 'admin')
                                <form action="{{ route('settings.users.permissions.update', $user) }}" method="POST" onsubmit="return confirm('Make this user a Super Admin with full access?');">
                                    @csrf
                                    @method('PUT')
                                    <input type="hidden" name="apply_template" value="{{ $key }}">
                                    <button type="submit" class="btn btn-sm btn-outline-danger w-100">
                                        <i class="fas fa-user-shield me-1"></i>Apply Super Admin
                                    </button>
                                </form>
                            @elseif(!$user->isAdmin())
                                <button type="button" class="btn btn-sm btn-outline-{{ $tpl['badge'] ?? 'secondary' }} w-100 apply-template-btn" data-template="{{ $key }}">
                                    <i class="fas fa-magic me-1"></i>Fill checkboxes
                                </button>
                            @else
                                <button type="button" class="btn btn-sm btn-outline-secondary w-100" disabled title="Change role on Edit User first">
                                    Switch role first
                                </button>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    {{-- Legend --}}
    <div class="card mb-4 border-secondary">
        <div class="card-header bg-light">
            <strong><i class="fas fa-info-circle me-2"></i>Legend</strong>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6 col-lg-3">
                    <div class="d-flex align-items-start">
                        <span class="perm-legend-icon perm-legend-icon--yes me-2"><i class="fas fa-check"></i></span>
                        <div>
                            <strong>Checked</strong>
                            <p class="text-muted small mb-0">User can perform this action on the page.</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-6 col-lg-3">
                    <div class="d-flex align-items-start">
                        <span class="perm-legend-icon perm-legend-icon--no me-2"><i class="fas fa-times"></i></span>
                        <div>
                            <strong>Unchecked</strong>
                            <p class="text-muted small mb-0">User cannot access or perform this action.</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-6 col-lg-3">
                    <div class="d-flex align-items-start">
                        <span class="badge bg-secondary me-2 mt-1">View</span>
                        <div>
                            <strong>View</strong>
                            <p class="text-muted small mb-0">Open and read the page.</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-6 col-lg-3">
                    <div class="d-flex align-items-start">
                        <span class="badge bg-secondary me-2 mt-1">Create</span>
                        <div>
                            <strong>Create / Save</strong>
                            <p class="text-muted small mb-0">Add new records or save new entries.</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-6 col-lg-3">
                    <div class="d-flex align-items-start">
                        <span class="badge bg-secondary me-2 mt-1">Edit</span>
                        <div>
                            <strong>Edit / Update</strong>
                            <p class="text-muted small mb-0">Modify existing records.</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-6 col-lg-3">
                    <div class="d-flex align-items-start">
                        <span class="badge bg-secondary me-2 mt-1">Delete</span>
                        <div>
                            <strong>Delete</strong>
                            <p class="text-muted small mb-0">Remove records from the system.</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-6 col-lg-3">
                    <div class="d-flex align-items-start">
                        <span class="badge bg-warning text-dark me-2 mt-1">₱</span>
                        <div>
                            <strong>Purchase Price</strong>
                            <p class="text-muted small mb-0">Unit Report only. Locked to Super Admin — cannot be granted to other roles.</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-6 col-lg-3">
                    <div class="d-flex align-items-start">
                        <span class="perm-legend-icon perm-legend-icon--page-yes me-2"><i class="fas fa-check-circle"></i></span>
                        <div>
                            <strong>Page accessible</strong>
                            <p class="text-muted small mb-0">At least <em>View</em> is enabled — user can open this feature.</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-6 col-lg-3">
                    <div class="d-flex align-items-start">
                        <span class="perm-legend-icon perm-legend-icon--page-no me-2"><i class="fas fa-ban"></i></span>
                        <div>
                            <strong>Page blocked</strong>
                            <p class="text-muted small mb-0">No permissions — user cannot open this feature.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <p class="text-muted mb-3">
                Features are grouped by home page category and stay in sync with the main menu (including Units Masterlist, Video Posting Tracker, Showroom, trackers, and more).
                @if(!$user->isAdmin())
                    Use a template above to pre-fill, then adjust as needed. Changes take effect after you click <strong>Save Permissions</strong>.
                @endif
            </p>
            <form action="{{ route('settings.users.permissions.update', $user) }}" method="POST" id="permissionsForm">
                @csrf
                @method('PUT')
                <div class="table-responsive">
                    <table class="table table-bordered table-hover align-middle permissions-table">
                        <thead class="table-dark">
                            <tr>
                                <th style="min-width: 220px;">Feature / Page</th>
                                <th class="text-center" style="width: 110px;">Accessible</th>
                                <th class="text-center" style="width: 90px;">View</th>
                                <th class="text-center" style="width: 110px;">Create / Save</th>
                                <th class="text-center" style="width: 110px;">Edit / Update</th>
                                <th class="text-center" style="width: 90px;">Delete</th>
                                <th class="text-center" style="width: 120px;" title="Unit Report Purchase Price column">Purchase Price</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($permissionGroups as $group)
                                <tr class="perm-group-header">
                                    <td colspan="7">
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="perm-group-icon"><i class="fas {{ $group['icon'] }}"></i></span>
                                            <div>
                                                <span class="perm-group-title">{{ $group['title'] }}</span>
                                                @if(!empty($group['description']))
                                                    <span class="perm-group-desc text-muted"> — {{ $group['description'] }}</span>
                                                @endif
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                                @foreach($group['pages'] as $slug => $label)
                                    @php
                                        $p = $permissions[$slug] ?? [
                                            'can_view' => false,
                                            'can_create' => false,
                                            'can_update' => false,
                                            'can_delete' => false,
                                            'can_view_purchase_price' => false,
                                        ];
                                        $hasAccess = $p['can_view'];
                                        $rowClass = $hasAccess ? 'perm-row--granted' : 'perm-row--denied';
                                    @endphp
                                    <tr class="{{ $rowClass }} perm-group-row" data-page-row="{{ $slug }}">
                                        <td class="ps-4">
                                            <span class="fw-semibold">{{ $label }}</span>
                                            @if($slug === 'vehicles')
                                                <div class="small text-muted mt-1">Purchase Price is Super Admin only and stays hidden for this role.</div>
                                            @endif
                                        </td>
                                        <td class="text-center">
                                            <span class="perm-page-status perm-page-status--{{ $hasAccess ? 'yes' : 'no' }}" data-page-status="{{ $slug }}" title="{{ $hasAccess ? 'Accessible' : 'Not accessible' }}">
                                                @if($hasAccess)
                                                    <i class="fas fa-check-circle"></i>
                                                @else
                                                    <i class="fas fa-ban"></i>
                                                @endif
                                            </span>
                                        </td>
                                        <td class="text-center">
                                            @include('settings.users._permission-checkbox', [
                                                'slug' => $slug,
                                                'field' => 'can_view',
                                                'checked' => $p['can_view'],
                                                'disabled' => $user->isAdmin(),
                                            ])
                                        </td>
                                        <td class="text-center">
                                            @include('settings.users._permission-checkbox', [
                                                'slug' => $slug,
                                                'field' => 'can_create',
                                                'checked' => $p['can_create'],
                                                'disabled' => $user->isAdmin(),
                                            ])
                                        </td>
                                        <td class="text-center">
                                            @include('settings.users._permission-checkbox', [
                                                'slug' => $slug,
                                                'field' => 'can_update',
                                                'checked' => $p['can_update'],
                                                'disabled' => $user->isAdmin(),
                                            ])
                                        </td>
                                        <td class="text-center">
                                            @include('settings.users._permission-checkbox', [
                                                'slug' => $slug,
                                                'field' => 'can_delete',
                                                'checked' => $p['can_delete'],
                                                'disabled' => $user->isAdmin(),
                                            ])
                                        </td>
                                        <td class="text-center">
                                            @if($slug === 'vehicles')
                                                @include('settings.users._permission-checkbox', [
                                                    'slug' => $slug,
                                                    'field' => 'can_view_purchase_price',
                                                    'checked' => $user->isAdmin(),
                                                    'disabled' => true,
                                                ])
                                            @else
                                                <span class="text-muted">—</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if(!$user->isAdmin())
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save me-1"></i>Save Permissions</button>
                    <button type="button" class="btn btn-outline-success" data-bs-toggle="modal" data-bs-target="#saveTemplateModal"><i class="fas fa-bookmark me-1"></i>Save as Template</button>
                @endif
                <a href="{{ route('settings.users.index') }}" class="btn btn-secondary">Cancel</a>
            </form>
        </div>
    </div>
</div>

@if(!$user->isAdmin())
    @php
        $customTemplates = array_filter($templates, fn ($t) => !empty($t['is_custom']));
    @endphp
    <div class="modal fade" id="saveTemplateModal" tabindex="-1" aria-labelledby="saveTemplateModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <form action="{{ route('settings.users.templates.store', $user) }}" method="POST" id="saveTemplateForm" class="modal-content" data-no-preloader>
                @csrf
                <input type="hidden" name="from_template_form" value="1">
                <div id="templatePermissionInputs"></div>
                <div class="modal-header">
                    <h5 class="modal-title" id="saveTemplateModalLabel"><i class="fas fa-bookmark me-2"></i>Save as Template</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small">Saves the checkboxes as they are on screen now, so you can apply them to other users.</p>
                    @if(!empty($customTemplates))
                        <div class="mb-3">
                            <label for="template_id" class="form-label">Save as</label>
                            <select class="form-select" id="template_id" name="template_id">
                                <option value="">New template</option>
                                @foreach($customTemplates as $tpl)
                                    <option value="{{ $tpl['id'] }}" data-name="{{ $tpl['label'] }}" data-description="{{ $tpl['saved_description'] }}" {{ (string) old('template_id') === (string) $tpl['id'] ? 'selected' : '' }}>Replace: {{ $tpl['label'] }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    <div class="mb-3">
                        <label for="template_name" class="form-label">Template name</label>
                        <input type="text" class="form-control @error('template_name') is-invalid @enderror" id="template_name" name="template_name" value="{{ old('template_name') }}" maxlength="100" placeholder="e.g. Sales Executive" required>
                        @error('template_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div>
                        <label for="template_description" class="form-label">Description <span class="text-muted">(optional)</span></label>
                        <input type="text" class="form-control @error('template_description') is-invalid @enderror" id="template_description" name="template_description" value="{{ old('template_description') }}" maxlength="255">
                        @error('template_description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    @error('template_id')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success"><i class="fas fa-save me-1"></i>Save Template</button>
                </div>
            </form>
        </div>
    </div>
@endif
@endsection

@section('styles')
<style>
.perm-legend-icon {
    width: 28px;
    height: 28px;
    border-radius: 50%;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    font-size: 0.85rem;
}
.perm-legend-icon--yes {
    background-color: #d1e7dd;
    color: #198754;
}
.perm-legend-icon--no {
    background-color: #f8d7da;
    color: #dc3545;
}
.perm-legend-icon--page-yes {
    background-color: transparent;
    color: #198754;
    font-size: 1.25rem;
    width: auto;
    height: auto;
}
.perm-legend-icon--page-no {
    background-color: transparent;
    color: #adb5bd;
    font-size: 1.1rem;
    width: auto;
    height: auto;
}

.permissions-table .perm-row--granted {
    background-color: rgba(25, 135, 84, 0.04);
}
.permissions-table .perm-row--denied {
    background-color: rgba(108, 117, 125, 0.06);
}

.perm-page-status {
    font-size: 1.25rem;
    line-height: 1;
}
.perm-page-status--yes {
    color: #198754;
}
.perm-page-status--no {
    color: #adb5bd;
}

.perm-check-wrap {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    margin: 0;
}
.perm-check-wrap.is-disabled {
    cursor: default;
    opacity: 0.85;
}
.perm-check-input {
    position: absolute;
    opacity: 0;
    width: 0;
    height: 0;
    pointer-events: none;
}
.perm-check-visual {
    width: 28px;
    height: 28px;
    border-radius: 6px;
    border: 2px solid #dee2e6;
    background: #fff;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: transparent;
    transition: background-color 0.15s, border-color 0.15s, color 0.15s;
    font-size: 0.9rem;
}
.perm-check-input:checked + .perm-check-visual {
    background-color: #198754;
    border-color: #198754;
    color: #fff;
}
.perm-check-input:focus-visible + .perm-check-visual {
    box-shadow: 0 0 0 0.2rem rgba(25, 135, 84, 0.25);
}
.perm-check-wrap:not(.is-disabled):hover .perm-check-visual {
    border-color: #198754;
}
.perm-check-wrap.is-disabled .perm-check-input:checked + .perm-check-visual {
    background-color: #6c757d;
    border-color: #6c757d;
}

.perm-group-header td {
    background-color: #212529;
    color: #fff;
    padding: 0.65rem 1rem;
    border-top: 2px solid #495057;
}
.perm-group-header:first-child td {
    border-top: none;
}
.perm-group-icon {
    width: 32px;
    height: 32px;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.12);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}
.perm-group-title {
    font-weight: 700;
    letter-spacing: 0.03em;
    font-size: 0.9rem;
}
.perm-group-desc {
    font-size: 0.85rem;
    font-weight: 400;
}
.perm-group-row td:first-child {
    border-left: 3px solid rgba(13, 110, 253, 0.35);
}
</style>
@endsection

@section('scripts')
<script>
(function () {
    const templatePermissions = @json($templatePermissions ?? []);

    function updateRowState(row) {
        const viewCb = row.querySelector('.perm-check-input[name$="[can_view]"]');
        const hasAccess = viewCb && viewCb.checked;

        row.classList.toggle('perm-row--granted', hasAccess);
        row.classList.toggle('perm-row--denied', !hasAccess);

        const statusEl = row.querySelector('[data-page-status]');
        if (statusEl) {
            statusEl.classList.toggle('perm-page-status--yes', hasAccess);
            statusEl.classList.toggle('perm-page-status--no', !hasAccess);
            statusEl.innerHTML = hasAccess
                ? '<i class="fas fa-check-circle"></i>'
                : '<i class="fas fa-ban"></i>';
            statusEl.title = hasAccess ? 'Accessible' : 'Not accessible';
        }
    }

    function setCheckbox(input, checked) {
        if (!input || input.disabled) return;
        input.checked = !!checked;
        input.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function applyTemplateToForm(key) {
        const map = templatePermissions[key];
        if (!map) return;

        Object.keys(map).forEach(function (slug) {
            const flags = map[slug] || {};
            const row = document.querySelector('[data-page-row="' + slug + '"]');
            if (!row) return;

            setCheckbox(row.querySelector('.perm-check-input[name$="[can_view]"]'), flags.can_view);
            setCheckbox(row.querySelector('.perm-check-input[name$="[can_create]"]'), flags.can_create);
            setCheckbox(row.querySelector('.perm-check-input[name$="[can_update]"]'), flags.can_update);
            setCheckbox(row.querySelector('.perm-check-input[name$="[can_delete]"]'), flags.can_delete);
            updateRowState(row);
        });
    }

    document.querySelectorAll('[data-page-row]').forEach(function (row) {
        row.querySelectorAll('.perm-check-input').forEach(function (cb) {
            cb.addEventListener('change', function () {
                updateRowState(row);
            });
        });
    });

    document.querySelectorAll('.apply-template-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            applyTemplateToForm(btn.dataset.template);
        });
    });

    const templateForm = document.getElementById('saveTemplateForm');
    if (templateForm) {
        // Send the matrix exactly as it is on screen, including unsaved changes
        templateForm.addEventListener('submit', function () {
            const holder = document.getElementById('templatePermissionInputs');
            holder.innerHTML = '';
            document.querySelectorAll('#permissionsForm .perm-check-input:checked:not(:disabled)').forEach(function (cb) {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = cb.name;
                input.value = '1';
                holder.appendChild(input);
            });
        });

        const templateSelect = document.getElementById('template_id');
        if (templateSelect) {
            templateSelect.addEventListener('change', function () {
                const option = templateSelect.selectedOptions[0];
                document.getElementById('template_name').value = option.dataset.name || '';
                document.getElementById('template_description').value = option.dataset.description || '';
            });
        }

        @if($errors->hasAny(['template_id', 'template_name', 'template_description']))
        window.addEventListener('load', function () {
            bootstrap.Modal.getOrCreateInstance(document.getElementById('saveTemplateModal')).show();
        });
        @endif
    }
})();
</script>
@endsection
