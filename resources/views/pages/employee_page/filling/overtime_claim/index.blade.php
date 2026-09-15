@extends('layouts.app')

@section('title', 'Overtime Claim')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/overtimeclaim.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee-filing.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee-filing.css')) }}">
@endpush

@section('content')
<div class="page-section employee-filing-page" id="employeeOTClaim" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Overtime Claim</h5>
                <small class="text-muted">Claim existing overtime records.</small>
            </div>

            <div class="d-flex align-items-center gap-2">
                <input
                    type="text"
                    id="ocSearch"
                    class="form-control form-control-sm table-search"
                    placeholder="Search overtime claim..."
                >
            </div>
        </div>

        <div class="card-body p-3">
            <div class="oc-filters">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold mb-1">Filing Date From</label>
                        <input type="date" class="form-control" id="dateFrom" value="{{ now()->format('Y-m-d') }}">
                    </div>

                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold mb-1">To</label>
                        <input type="date" class="form-control" id="dateTo" value="{{ now()->format('Y-m-d') }}">
                    </div>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 w-100" id="ocTable">
                    <thead class="table-light text-uppercase small">
                        <tr>
                            <th width="70">No.</th>
                            <th width="140">Filing Date</th>
                            <th width="220">Inclusive Date</th>
                            <th width="140">Inclusive Hours</th>
                            <th>Target</th>
                            <th>Accomplishment</th>
                            <th width="140">Status</th>
                            <th width="170" class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade employee-filing-modal" id="ocModal" tabindex="-1" aria-labelledby="ocModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form id="ocForm" class="modal-content">
            @csrf

            <div class="modal-header">
                <div class="oc-modal-title">
                    <div class="oc-modal-title-icon">
                        <i class="bi bi-receipt-cutoff"></i>
                    </div>
                    <div>
                        <h4 class="modal-title fw-semibold mb-0" id="ocModalLabel">Overtime Claim</h4>
                        <small>Review the overtime details and submit your accomplishment.</small>
                    </div>
                </div>

                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <input type="hidden" id="claim_id">

                <div class="oc-layout">
                    <div class="oc-stack">
                        <div class="oc-card">
                            <div class="oc-card-head">
                                <div class="oc-card-head-icon">
                                    <i class="bi bi-person-badge"></i>
                                </div>
                                <div>
                                    <h6>Basic Information</h6>
                                    <small>Filing and employee details</small>
                                </div>
                            </div>

                            <div class="oc-card-body">
                                <div class="row g-3">
                                    <div class="col-md-4">
                                        <label class="form-label">Filing Date</label>
                                        <input type="date" class="form-control" id="filing_date" name="filing_date" required>
                                    </div>

                                    <div class="col-md-8">
                                        <label class="form-label">Name</label>
                                        <input type="text" class="form-control" id="employee_name" readonly>
                                    </div>

                                    <div class="col-md-6">
                                        <label class="form-label">Inclusive Date</label>
                                        <input type="text" class="form-control" id="inclusive_date" readonly>
                                    </div>

                                    <div class="col-md-6">
                                        <label class="form-label">Inclusive Hours</label>
                                        <input type="text" class="form-control" id="inclusive_hours" readonly>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="oc-card">
                            <div class="oc-card-head">
                                <div class="oc-card-head-icon">
                                    <i class="bi bi-diagram-3"></i>
                                </div>
                                <div>
                                    <h6>Approval Routing</h6>
                                    <small>Employees involved in this overtime claim</small>
                                </div>
                            </div>

                            <div class="oc-card-body">
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Filed By</label>
                                        <input type="text" class="form-control" id="filed_by" readonly>
                                    </div>

                                    <div class="col-md-6">
                                        <label class="form-label" id="claim_department_approver_label">Department Approver</label>
                                        <input type="text" class="form-control" id="immediate_superior" readonly>
                                    </div>

                                    <div class="col-md-6" id="claim_legacy_hrad_item">
                                        <label class="form-label">HRAD</label>
                                        <input type="text" class="form-control" id="hrad" readonly>
                                    </div>

                                    <div class="col-md-6" id="claim_legacy_approved_by_item">
                                        <label class="form-label">Approved By</label>
                                        <input type="text" class="form-control" id="approved_by" readonly>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="oc-stack">
                        <div class="oc-card">
                            <div class="oc-card-head">
                                <div class="oc-card-head-icon">
                                    <i class="bi bi-file-earmark-text"></i>
                                </div>
                                <div>
                                    <h6>Claim Details</h6>
                                    <small>Target and submitted accomplishment</small>
                                </div>
                            </div>

                            <div class="oc-card-body">
                                <div class="row g-3">
                                    <div class="col-12">
                                        <label class="form-label">Accomplishment</label>
                                        <textarea class="form-control" id="accomplishment" name="accomplishment" rows="5" required></textarea>
                                    </div>
                                </div>

                                <div class="alert alert-danger mt-3 d-none" id="ocErrorBox"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary modal-btn" data-bs-dismiss="modal">
                    <i class="bi bi-x-lg me-1"></i> Close
                </button>

                <button type="submit" class="btn btn-primary modal-btn" id="btnSubmitClaim">
                    <i class="bi bi-send me-1"></i> Submit
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
window.pageConfig = {
    routes: {
        list: @json(route('employee_page.filling.overtime_claim.list')),
        modal: @json(route('employee_page.filling.overtime_claim.modal', ['id' => '__ID__'])),
        claim: @json(route('employee_page.filling.overtime_claim.claim', ['id' => '__ID__'])),
        destroy: @json(route('employee_page.filling.overtime_claim.destroy', ['id' => '__ID__'])),
        print: @json(route('employee_page.filling.overtime_claim.print', ['id' => '__ID__']))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        view: @json(auth()->user()?->can('view employee overtime claim')),
        create: @json(auth()->user()?->can('claim employee overtime claim')),
        edit: @json(auth()->user()?->can('claim employee overtime claim')),
        delete: @json(auth()->user()?->can('delete employee overtime claim')),
        download: @json(auth()->user()?->can('employee overtime claim print'))
    },
    defaults: {
        today: @json(now()->format('Y-m-d'))
    }
};
</script>
<script src="{{ asset('js/employee_page/filling/overtime_claim/overtime_claim.js') }}?v={{ filemtime(public_path('js/employee_page/filling/overtime_claim/overtime_claim.js')) }}"></script>
@endpush
