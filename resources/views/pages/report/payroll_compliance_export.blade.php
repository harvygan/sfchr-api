@extends('layouts.app')

@section('title', 'Payroll Compliance Export')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  #payrollComplianceSearch{
    width:280px;
    max-width:100%;
  }

  #payrollComplianceTable th,
  #payrollComplianceTable td{
    white-space:nowrap;
    vertical-align:middle;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="payrollComplianceExport" role="tabpanel">
  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Payroll Compliance Export</h5>
        <small class="text-muted">Separate compliance-ready payroll preview and CSV export from generated payroll records.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
        <input type="text" id="payrollComplianceSearch" class="form-control form-control-sm table-search" placeholder="Search preview...">
        <button class="btn btn-outline-primary btn-sm px-3" id="btnPayrollCompliancePreview" type="button">
          <i class="bi bi-eye"></i> Preview
        </button>
        <button class="btn btn-primary btn-sm px-3" id="btnPayrollComplianceExport" type="button">
          <i class="bi bi-download"></i> Export CSV
        </button>
      </div>
    </div>

    <div class="card-body p-3">
      <div class="page-filters mb-3">
        <div class="row g-3 align-items-end">
          <div class="col-xl-2 col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Payroll Month</label>
            <select id="pcMonth" class="form-select">
              @php
                $months = [
                  1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',6=>'June',
                  7=>'July',8=>'August',9=>'September',10=>'October',11=>'November',12=>'December'
                ];
                $monthNow = (int) date('n');
                $yearNow = (int) date('Y');
              @endphp
              @foreach($months as $monthId => $monthLabel)
                <option value="{{ $monthId }}" @selected($monthId === $monthNow)>{{ $monthLabel }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-xl-1 col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Year</label>
            <select id="pcYear" class="form-select">
              @for($year = $yearNow; $year >= $yearNow - 15; $year--)
                <option value="{{ $year }}" @selected($year === $yearNow)>{{ $year }}</option>
              @endfor
            </select>
          </div>

          <div class="col-xl-2 col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Payroll Period</label>
            <select id="pcPeriod" class="form-select">
              @foreach(($periods ?? []) as $periodId => $periodTitle)
                <option value="{{ $periodId }}">{{ $periodTitle }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-xl-2 col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Date From</label>
            <input type="date" class="form-control" id="pcDateFrom">
          </div>

          <div class="col-xl-2 col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Date To</label>
            <input type="date" class="form-control" id="pcDateTo">
          </div>

          <div class="col-xl-3 col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select id="pcBranch" class="form-select">
              <option value="">All Branch</option>
              @foreach(($branches ?? []) as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-xl-3 col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select id="pcDepartment" class="form-select">
              <option value="">All Department</option>
              @foreach(($departments ?? []) as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-xl-3 col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Employee</label>
            <select id="pcEmployee" class="form-select">
              <option value="">All Employees</option>
              @foreach(($employees ?? []) as $employee)
                <option value="{{ $employee['id'] }}">{{ $employee['name'] }} {{ $employee['code'] ? '(' . $employee['code'] . ')' : '' }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-xl-2 col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Employee Type</label>
            <select id="pcEmployeeType" class="form-select">
              <option value="">All Employee Types</option>
              <option value="regular">Regular</option>
              <option value="non_regularized">Non-Regularized</option>
              <option value="outsourced">Outsourced</option>
              <option value="key_personnel">Key Personnel</option>
            </select>
          </div>

          <div class="col-xl-2 col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Work Category</label>
            <select id="pcWorkCategory" class="form-select">
              <option value="">All Work Categories</option>
              <option value="office">Office</option>
              <option value="non_office">Non-Office</option>
            </select>
          </div>

          <div class="col-xl-2 col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Employment Status</label>
            <select id="pcEmploymentStatus" class="form-select">
              <option value="active">Active</option>
              <option value="inactive">Inactive</option>
              <option value="all">All</option>
            </select>
          </div>
        </div>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="payrollComplianceTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th width="120">Employee ID</th>
              <th>Employee Name</th>
              <th>Department</th>
              <th>Payroll Period</th>
              <th class="text-end">Basic Salary</th>
              <th class="text-end">Gross Pay</th>
              <th class="text-end">Total Deductions</th>
              <th class="text-end">Net Pay</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
window.pageConfig = {
    routes: {
        preview: @json(route('report.payroll.compliance.preview')),
        export: @json(route('report.payroll.compliance.export'))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        view: @json(auth()->user()?->can('report payroll compliance view') ?? false),
        export: @json(auth()->user()?->can('report payroll compliance export') ?? false)
    }
};
</script>
<script src="{{ asset('js/report/payroll_compliance_export.js') }}"></script>
@endpush
