@extends('layouts.app')

@section('title', 'Retention Filing')

@section('content')
<div class="page-section" id="employeeRetentionFilingPage">
    <div class="card shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <div>
                <h5 class="mb-0 fw-semibold">Retention Filing</h5>
                <small class="text-muted">File your voluntary retention savings request for Operations Manager approval.</small>
            </div>
            <button class="btn btn-primary btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#retentionFilingModal">
                <i class="bi bi-plus-circle"></i> New Retention Request
            </button>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover align-middle w-100" id="retentionFilingTable">
                    <thead>
                        <tr>
                            <th>Reference No.</th>
                            <th>Amount</th>
                            <th>Type</th>
                            <th>Duration</th>
                            <th>Operations Manager</th>
                            <th>Status</th>
                            <th>Date Requested</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="retentionFilingModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form class="modal-content" id="retentionFilingForm">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title fw-semibold">Retention Request Form</h5>
                    <small class="text-muted">Complete the details that will appear on the printable request form.</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Employee Name</label>
                        <input class="form-control" value="{{ $employee->full_name }}" readonly>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Company</label>
                        <input class="form-control" value="{{ $employee->branchDetail?->name ?? config('app.company_name', 'A&D GROUP INC.') }}" readonly>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Position</label>
                        <input class="form-control" value="{{ $employee->position?->title ?? $employee->designation ?? '' }}" readonly>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Date Requested</label>
                        <input class="form-control" value="{{ $today }}" readonly>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="deduction_amount">Retention Amount</label>
                        <input type="number" min="0.01" step="0.01" class="form-control" id="deduction_amount" name="deduction_amount" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="retention_type">Retention Type</label>
                        <select class="form-select" id="retention_type" name="retention_type" required>
                            <option value="">Select retention type</option>
                            <option value="mandatory">Mandatory</option>
                            <option value="discretionary">Discretionary</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="deduction_start_date">Deduction Start Date</label>
                        <input type="date" class="form-control" id="deduction_start_date" name="deduction_start_date" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="deduction_end_date">Deduction End Date</label>
                        <input type="date" class="form-control" id="deduction_end_date" name="deduction_end_date" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="deduction_frequency">Deduction Frequency</label>
                        <select class="form-select" id="deduction_frequency" name="deduction_frequency" required>
                            <option value="semi_monthly">Every Payroll — 15th and Month-End</option>
                            <option value="monthly_month_end">Monthly — Month-End Payroll Only</option>
                        </select>
                        <div class="form-text">The start date is an eligibility threshold, not a cutoff date.</div>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Department Approver</label>
                        <div class="input-group" style="display:none">
                            <input type="hidden" id="operations_manager_employee_id" name="operations_manager_employee_id">
                            <input class="form-control" id="operations_manager_name" placeholder="Select Operations Manager..." readonly required>
                            <button type="button" class="btn btn-outline-primary" id="btnPickOperationsManager">Select</button>
                            <button type="button" class="btn btn-outline-danger" id="btnClearOperationsManager">Clear</button>
                        </div>
                        <div class="department-approver-preview" data-department-approver data-department-approver-type="retention" data-employee-selector="#departmentApproverEmployee" data-from-selector="#deduction_start_date" data-to-selector="#deduction_start_date" data-preview-route="{{ route('approval.department-approver-preview') }}">
                            <input type="hidden" id="departmentApproverEmployee" value="{{ $employee->id }}"><input type="hidden" name="department_approver_employee_id"><div class="small text-muted" data-approver-mode></div><div class="form-control-plaintext" data-approver-display>Resolving Department approver…</div><select class="form-select" data-approver-fallback style="display:none"></select>
                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="purpose">Purpose / Remarks</label>
                        <textarea class="form-control" id="purpose" name="purpose" rows="3" placeholder="Optional remarks"></textarea>
                    </div>
                    <div class="col-12">
                        <div class="alert alert-light border mb-0">
                            <strong>Noted By:</strong> AR. ARMANDO S. TAN / EDINA L. TAN, PRESIDENT / VICE PRESIDENT
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                <button type="submit" class="btn btn-primary" id="btnSubmitRetentionFiling">Submit Request</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="retentionEmployeePickerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Select Operations Manager</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input class="form-control mb-3" id="retentionEmployeeSearch" placeholder="Search employee code or name...">
                <div class="table-responsive">
                    <table class="table table-hover align-middle" id="retentionEmployeePickerTable">
                        <thead><tr><th>Code</th><th>Employee</th><th class="text-end">Action</th></tr></thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
window.retentionFilingConfig = {
    employeeId: @json((int) $employee->id),
    routes: {
        list: @json(route('employee_page.filling.retention.list')),
        employees: @json(route('employee_page.filling.retention.employees')),
        store: @json(route('employee_page.filling.retention.store')),
        show: @json(route('employee_page.filling.retention.show', ['id' => '__ID__'])),
        print: @json(route('employee_page.filling.retention.print', ['id' => '__ID__']))
    },
    csrfToken: @json(csrf_token())
};
</script>
<script src="{{ asset('js/employee_page/filling/retention/employee_retention_filing.js') }}"></script>
@endpush
