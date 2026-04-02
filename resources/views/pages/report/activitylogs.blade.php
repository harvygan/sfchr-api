@extends('layouts.app')

@section('title', 'Activity Logs')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/report/activitylogs.css') }}">
@endpush

@section('content')
    <div class="page-section" id="activity_logs" role="tabpanel">

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h5 class="mb-0 fw-semibold">Activity Logs</h5>
                    <small class="text-muted">
                        Audit normalized activity logs for authentication, CRUD changes, approvals, payroll processing, and report access.
                    </small>
                </div>

                <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end activitylogs-toolbar">
                    <input type="text"
                           id="activityLogsSearch"
                           class="form-control form-control-sm table-search"
                           placeholder="Search logs...">

                    <button class="btn btn-outline-secondary btn-sm px-3 fw-semibold" id="btnResetFilters" type="button">
                        <i class="bi bi-arrow-counterclockwise"></i> Reset
                    </button>

                    <button class="btn btn-primary btn-sm px-3 fw-semibold" id="btnApplyFilters" type="button">
                        <i class="bi bi-funnel"></i> Apply Filters
                    </button>
                </div>
            </div>

            <div class="card-body p-3">
                <div class="page-filters activitylogs-page-filters">
                    <div class="row g-2 align-items-end">
                        <div class="col-xl-3 col-lg-4 col-md-6">
                            <label class="form-label fw-semibold mb-1">Date From</label>
                            <input type="date" class="form-control" id="filterDateFrom" value="{{ $defaultDateFrom }}">
                        </div>

                        <div class="col-xl-3 col-lg-4 col-md-6">
                            <label class="form-label fw-semibold mb-1">Date To</label>
                            <input type="date" class="form-control" id="filterDateTo" value="{{ $defaultDateTo }}">
                        </div>

                        <div class="col-xl-3 col-lg-4 col-md-6">
                            <label class="form-label fw-semibold mb-1">Module</label>
                            <select class="form-select" id="filterModule">
                                <option value="">All Modules</option>
                                @foreach($modules as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-xl-3 col-lg-4 col-md-6">
                            <label class="form-label fw-semibold mb-1">Action</label>
                            <select class="form-select" id="filterAction">
                                <option value="">All Actions</option>
                                @foreach($actions as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="activitylogs-filter-note mt-2">
                        Default range loads the last 30 days and keeps module/action filter choices limited to cached values that already exist in the logs.
                    </div>
                </div>

                <div class="table-shell">
                    <div class="table-responsive">
                        <div class="table-scroll">
                            <table class="table table-hover align-middle mb-0 activityLogsTable" id="activityLogsTable">
                                <thead>
                                <tr>
                                    <th width="80">No.</th>
                                    <th width="185">Date / Time</th>
                                    <th width="240">User</th>
                                    <th width="220">Employee</th>
                                    <th width="150">Module</th>
                                    <th width="130">Action</th>
                                    <th>Activity</th>
                                    <th width="110" class="text-center">Details</th>
                                </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                    <div class="dt-bottom-host" data-table-host="activityLogsTable"></div>
                </div>
            </div>
        </div>

    </div>

    <div class="modal fade" id="activityLogDetailModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title mb-0">Activity Log Details</h5>
                        <small class="text-muted">Review the full audit entry and actor context.</small>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <div class="modal-body">
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <div class="activitylogs-detail-card">
                                <div class="activitylogs-detail-label">Log ID</div>
                                <div class="activitylogs-detail-value" id="detailLogId">-</div>
                            </div>
                        </div>

                        <div class="col-md-4">
                            <div class="activitylogs-detail-card">
                                <div class="activitylogs-detail-label">Logged At</div>
                                <div class="activitylogs-detail-value" id="detailLoggedAt">-</div>
                            </div>
                        </div>

                        <div class="col-md-4">
                            <div class="activitylogs-detail-card">
                                <div class="activitylogs-detail-label">Actor User ID</div>
                                <div class="activitylogs-detail-value" id="detailActorUserId">-</div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="activitylogs-detail-card">
                                <div class="activitylogs-detail-label">User</div>
                                <div class="activitylogs-detail-value" id="detailUser">-</div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="activitylogs-detail-card">
                                <div class="activitylogs-detail-label">Employee</div>
                                <div class="activitylogs-detail-value" id="detailEmployee">-</div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="activitylogs-detail-card">
                                <div class="activitylogs-detail-label">Module</div>
                                <div class="activitylogs-detail-value" id="detailModule">-</div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="activitylogs-detail-card">
                                <div class="activitylogs-detail-label">Action</div>
                                <div class="activitylogs-detail-value" id="detailAction">-</div>
                            </div>
                        </div>
                    </div>

                    <div class="activitylogs-detail-card">
                        <div class="activitylogs-detail-label">Activity</div>
                        <pre class="activitylogs-detail-pre mb-0" id="detailActivity">-</pre>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        window.activityLogsConfig = {
            routes: {
                index: @json(route('report.activitylogs.index')),
                list: @json(route('report.activitylogs.list'))
            },
            csrfToken: @json(csrf_token()),
            permissions: {
                view: @json(auth()->user()?->can('report activity logs view'))
            },
            defaults: {
                dateFrom: @json($defaultDateFrom),
                dateTo: @json($defaultDateTo)
            }
        };
    </script>
    <script src="{{ asset('js/report/activitylogs.js') }}"></script>
@endpush
