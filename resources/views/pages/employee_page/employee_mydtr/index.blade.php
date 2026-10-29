@extends('layouts.app')

@section('title', $pageTitle ?? 'My Daily Time Record')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/mydtr.css') }}?v={{ filemtime(public_path('assets/css/employee_page/mydtr.css')) }}">
@endpush

@section('content')
<div class="page-section" id="employee_mydtr_page" role="tabpanel">
    @can('employee_page.mydtr.view')
    <div class="card border-0 shadow-sm employee-mydtr-shell">
        <div class="card-header bg-white border-0 pb-0 employee-mydtr-header">
            <div>
                <h4 class="mb-1 fw-bold">My Evaluated DTR</h4>
                <p class="text-muted mb-0">Preview your latest evaluated attendance for a payroll cutoff or date range, then print or download it as PDF.</p>
            </div>
        </div>

        <div class="card-body p-3">
            <div class="dtr-filters mb-3">
                <div class="alert alert-info py-2 small mb-3">
                    <strong>Machine Logs</strong> are raw biometric/device punches.
                    This page shows the latest DTR evaluation saved by HR. Changes to schedules, grace period, adjustments, leave, OB, or OT appear after HR evaluates the affected period again.
                </div>
                <form id="employee-mydtr-filter-form" class="dtr-filter-grid">
                    <div class="dtr-filter-field">
                        <label for="month" class="form-label fw-semibold mb-1">Month</label>
                        <select id="month" name="month" class="form-select" required>
                            @foreach (range(1, 12) as $month)
                                <option value="{{ $month }}" @selected($month === now()->month)>
                                    {{ \Carbon\Carbon::create(now()->year, $month, 1)->format('F') }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="dtr-filter-field">
                        <label for="year" class="form-label fw-semibold mb-1">Year</label>
                        <select id="year" name="year" class="form-select" required>
                            @foreach (range(now()->year, 2015) as $year)
                                <option value="{{ $year }}" @selected($year === now()->year)>{{ $year }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="dtr-filter-field">
                        <label for="type" class="form-label fw-semibold mb-1">Period</label>
                        <select id="type" name="type" class="form-select">
                            <option value="1">15th Cut-Off</option>
                            <option value="2">30th Cut-Off</option>
                            <option value="3" selected>Full Month</option>
                        </select>
                    </div>

                    <div class="dtr-filter-field">
                        <label for="base_from" class="form-label fw-semibold mb-1">Coverage From</label>
                        <input id="base_from" name="base_from" type="date" class="form-control" required>
                    </div>

                    <div class="dtr-filter-field">
                        <label for="base_to" class="form-label fw-semibold mb-1">Coverage To</label>
                        <input id="base_to" name="base_to" type="date" class="form-control" required>
                    </div>

                    <div class="dtr-filter-field dtr-filter-actions">
                        <label class="form-label fw-semibold mb-1">Actions</label>
                        <div class="d-grid gap-2 d-md-flex dtr-action-row">
                            <button type="submit" id="view-dtr-btn" class="btn btn-primary flex-fill">
                                <i class="bi bi-eye me-1"></i> View
                            </button>
                            <button type="button" id="print-dtr-btn" class="btn btn-outline-dark flex-fill" disabled>
                                <i class="bi bi-printer me-1"></i> Print
                            </button>
                            <button type="button" id="download-dtr-btn" class="btn btn-success flex-fill" disabled>
                                <i class="bi bi-download me-1"></i> PDF
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            <div id="employee-mydtr-alert" class="alert alert-danger d-none"></div>

            <div id="employee-mydtr-preview" class="d-none">
                <div class="dtr-preview-shell">
                    <div class="dtr-preview-scroll" id="employee-mydtr-preview-scroll">
                        <div class="dtr-form-preview">
                            <div class="text-center small">C.S. Form 48</div>
                            <div class="text-center fw-bold mb-2 dtr-sheet-title">EVALUATED DAILY TIME RECORD</div>

                            <div class="row mb-1">
                                <div class="col-12">
                                    <div class="dtr-line-wrap">
                                        <span class="dtr-label">Name:</span>
                                        <span class="dtr-line-value" id="employee-name-form"></span>
                                    </div>
                                </div>
                            </div>

                            <div class="row mb-1">
                                <div class="col-12">
                                    <div class="dtr-line-wrap">
                                        <span class="dtr-label">For the Period:</span>
                                        <span class="dtr-line-value" id="period-label-form"></span>
                                    </div>
                                </div>
                            </div>

                            <div class="row mb-2">
                                <div class="col-12">
                                    <div class="dtr-meta text-muted" id="employee-meta-form"></div>
                                </div>
                            </div>

                            <div class="dtr-summary-inline mb-3">
                                <div class="dtr-summary-chip">
                                    <span class="dtr-summary-chip-label">Late</span>
                                    <strong id="summary-late-inline">0</strong>
                                </div>
                                <div class="dtr-summary-chip">
                                    <span class="dtr-summary-chip-label">Undertime</span>
                                    <strong id="summary-undertime-inline">0</strong>
                                </div>
                                <div class="dtr-summary-chip">
                                    <span class="dtr-summary-chip-label">Overtime</span>
                                    <strong id="summary-overtime-inline">0</strong>
                                </div>
                            </div>

                            <div class="table-responsive dtr-table-wrap">
                                <table class="table table-bordered table-sm align-middle mb-2" id="employee-mydtr-table">
                                    <thead>
                                        <tr>
                                            <th rowspan="2" style="width: 55px;">Day</th>
                                            <th colspan="2">AM</th>
                                            <th colspan="2">PM</th>
                                            <th colspan="2">LATE/UNDERTIME</th>
                                            <th rowspan="2" style="width: 115px;">UNDERTIME HRS./MIN</th>
                                        </tr>
                                        <tr>
                                            <th style="width: 80px;">IN</th>
                                            <th style="width: 80px;">OUT</th>
                                            <th style="width: 80px;">IN</th>
                                            <th style="width: 80px;">OUT</th>
                                            <th style="width: 80px;">AM</th>
                                            <th style="width: 80px;">OUT</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr>
                                            <td colspan="8" class="text-center text-muted">No data loaded.</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>

                            <div class="dtr-certification mt-3">
                                <p class="mb-3 text-center">
                                    I CERTIFY on my honor that the above is true and correct report of the hours of work performed,
                                    record of which was made daily at the time of arrival and departure from office.
                                </p>

                                <div class="row mt-4">
                                    <div class="col-md-6 text-center">
                                        <div class="border-top pt-1 mx-4">Employee Signature</div>
                                    </div>
                                    <div class="col-md-6 text-center">
                                        <div class="border-top pt-1 mx-4">Immediate Supervisor</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    @else
    <div class="alert alert-danger">You do not have permission to access this page.</div>
    @endcan
</div>
@endsection

@push('scripts')
<script>
    window.employeeMyDtrConfig = {
        previewUrl: "{{ route('employee_page.employee_mydtr.preview') }}",
        downloadUrl: "{{ route('employee_page.employee_mydtr.download') }}",
        csrfToken: "{{ csrf_token() }}"
    };
</script>
<script src="{{ asset('js/employee_page/employee_mydtr/employee_mydtr.js') }}?v={{ filemtime(public_path('js/employee_page/employee_mydtr/employee_mydtr.js')) }}"></script>
@endpush
