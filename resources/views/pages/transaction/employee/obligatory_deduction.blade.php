@extends('layouts.app')

@section('title', 'Obligatory Deduction')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/transaction/employee/obligatorydeduction.css') }}?v={{ filemtime(public_path('assets/css/transaction/employee/obligatorydeduction.css')) }}">
@endpush

@section('content')
<div class="page-section" id="obligatory_deduction" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Obligatory Deduction</h5>
        <small class="text-muted">Use Exempt to choose contribution-specific exemptions. Additional entries still apply.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end od-toolbar">
        <div class="od-status" id="odStatus">Ready</div>

        <input
          type="text"
          id="odSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search employee..."
        >

        @can('update obligatory deduction')
        <button class="btn btn-outline-primary btn-sm px-3 fw-semibold" id="btnExempt" type="button">
          <i class="bi bi-check2-square"></i> Exempt
        </button>
        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnAdditional" type="button">
          <i class="bi bi-plus-circle"></i> Additional
        </button>
        @endcan
      </div>
    </div>

    <div class="card-body p-3">

      <div class="od-filters">
        <div class="row g-3 align-items-end">

           <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="filterBranch">
              <option value="">All Branch</option>
            </select>
          </div>

           <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value="">All Department</option>
            </select>
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Schedule Type</label>
            <select class="form-select" id="filterScheduleType">
              <option value="regular" selected>Regular Cut-Off</option>
              <option value="weekly">Weekly</option>
            </select>
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Post Period</label>
            <select class="form-select" id="filterPeriod">
              <option value="1" selected>15th of the Month</option>
              <option value="2">30th of the Month</option>
              <option value="3">15th &amp; 30th of the Month</option>
            </select>
          </div>

         </div>
      </div>

      <div class="table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-hover align-middle mb-0 obligatoryTable" id="obligTable">
              <thead>
                <tr id="obligHeadRow">
                  <th class="col-no text-center">No.</th>
                  <th class="col-name">Name</th>
                  <th class="col-bs text-center">BS</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="obligTable"></div>
      </div>

    </div>
  </div>

</div>

<div class="modal fade" id="exemptionModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-3">

      <div class="modal-header">
        <div>
          <h5 class="modal-title fw-bold mb-0">Exempt Obligatory Deduction</h5>
          <small class="text-muted">Check an employee's contribution to exempt only that automatic deduction.</small>
        </div>
        <div class="od-modal-tools">
          <input
            type="text"
            id="exemptionSearch"
            class="form-control form-control-sm table-search"
            placeholder="Search employee..."
          >
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
      </div>

      <div class="modal-body">
        <div class="od-filters mb-3">
          <div class="row g-3 align-items-end">
          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select form-select-sm" id="exemptionBranch">
              <option value="">All Branch</option>
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select form-select-sm" id="exemptionDepartment">
              <option value="">All Department</option>
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Schedule Type</label>
            <select class="form-select form-select-sm" id="exemptionScheduleType">
              <option value="regular" selected>Regular Cut-Off</option>
              <option value="weekly">Weekly</option>
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Post Period</label>
            <select class="form-select form-select-sm" id="exemptionPeriod"></select>
          </div>

          </div>
        </div>

        <div class="table-shell modal-table-shell">
          <div class="table-responsive">
            <div class="table-scroll">
              <table class="table table-hover align-middle mb-0 obligatoryTable" id="exemptionTable">
                <thead>
                  <tr id="exemptionHeadRow">
                    <th class="col-no text-center">No.</th>
                    <th class="col-name">Name</th>
                    <th class="col-bs text-center">BS</th>
                  </tr>
                </thead>
                <tbody></tbody>
              </table>
            </div>
          </div>
          <div class="dt-bottom-host" data-table-host="exemptionTable"></div>
        </div>
      </div>

      <div class="modal-footer">
        <button class="btn btn-danger fw-semibold" type="button" data-bs-dismiss="modal">
          <i class="bi bi-x-lg"></i> Close
        </button>
      </div>

    </div>
  </div>
</div>

<div class="modal fade" id="additionalModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-3">

      <div class="modal-header">
        <div>
          <h5 class="modal-title fw-bold mb-0">Additional Deduction</h5>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <div class="row g-3 align-items-end mb-3">
          <div class="col-lg-8 col-md-12"></div>

          <div class="col-lg-4 col-md-12 d-flex justify-content-end">
            <input
              type="text"
              id="additionalSearch"
              class="form-control form-control-sm table-search"
              placeholder="Search employee..."
            >
          </div>
        </div>

        <div class="table-shell modal-table-shell">
          <div class="table-responsive">
            <div class="table-scroll">
              <table class="table table-hover align-middle mb-0 obligatoryTable" id="additionalTable">
                <thead>
                  <tr id="additionalHeadRow">
                    <th class="col-no text-center">No.</th>
                    <th class="col-name">Name</th>
                  </tr>
                </thead>
                <tbody></tbody>
              </table>
            </div>
          </div>
          <div class="dt-bottom-host" data-table-host="additionalTable"></div>
        </div>
      </div>

      <div class="modal-footer">
        @can('update obligatory deduction')
        <button class="btn btn-warning fw-semibold" type="button" id="btnAdditionalSave">
          <i class="bi bi-save"></i> Save
        </button>
        @endcan
        <button class="btn btn-danger fw-semibold" type="button" data-bs-dismiss="modal">
          <i class="bi bi-x-lg"></i> Close
        </button>
      </div>

    </div>
  </div>
</div>

@endsection

@push('scripts')
<script>
window.pageConfig = {
    routes: {
        index: @json(route('transaction.employee.obligatory_deduction.index')),
        branches: @json(route('transaction.employee.obligatory_deduction.branches')),
        departments: @json(route('transaction.employee.obligatory_deduction.departments')),
        list: @json(route('transaction.employee.obligatory_deduction.list')),
        update: @json(route('transaction.employee.obligatory_deduction.update')),
        exemptionSave: @json(route('transaction.employee.obligatory_deduction.exemption.save')),
        additionalList: @json(route('transaction.employee.obligatory_deduction.additional.list')),
        additionalSave: @json(route('transaction.employee.obligatory_deduction.additional.save')),
        personalOptions: '',
        personalList: '',
        personalSave: '',
        personalDeactivate: ''
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        view: @json(auth()->user()?->can('view obligatory deduction') ?? false),
        create: false,
        edit: @json(auth()->user()?->can('update obligatory deduction') ?? false),
        delete: false,
        download: false
    }
};
</script>
<script src="{{ asset('js/transaction/employee/obligatory_deduction.js') }}?v={{ filemtime(public_path('js/transaction/employee/obligatory_deduction.js')) }}"></script>
@endpush
