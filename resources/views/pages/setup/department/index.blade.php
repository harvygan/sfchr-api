@extends('layouts.app')

@section('title', 'Department')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
@endpush

@section('content')
<!-- =========================
     DEPARTMENT SECTION
========================== -->
<div id="dept" class="page-section">

    <div class="card border-0 shadow-sm">
        <!-- Header  -->
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <div>
                <h5 class="mb-0 fw-semibold">Departments</h5>
                <small class="text-muted">Manage company departments and heads</small>
            </div>

            <div class="d-flex align-items-center">
                <!-- Custom Search Input  -->
                <input type="text" id="departmentSearch" class="form-control form-control-sm me-2 table-search"
                       placeholder="Search departments..." style="width: 250px;">
                @canany(['create department', 'update department'])
                <button class="btn btn-primary btn-sm px-3" type="button" onclick="openDepartmentModal()">
                    <i class="fas fa-plus me-1"></i> New Department
                </button>
                @endcanany

            </div>
        </div>

        <!-- Table -->
        <div class="card-body p-3">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 w-100" id="departmentTable">
                    <thead class="table-light text-uppercase small">
                        <tr>
                            <th width="70">#</th>
                            <th width="160">Code</th>
                            <th>Department</th>
                            <th width="240">Department Head</th>
                            <th width="240">Substitute Head</th>
                            <th width="160" class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        {{-- Data populated dynamically --}}
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>

<!-- =========================
     DEPARTMENT MODAL
========================== -->
<div class="modal fade" id="departmentModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form id="departmentForm" class="modal-content border-0 shadow-lg rounded-3">
      <input type="hidden" name="id">

      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold">
            <i class="fas fa-building me-2 text-primary"></i>
            <span id="departmentModalTitle">Add Department</span>
          </h5>
          <small class="text-muted">Fill in the department details below</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body pt-4">
        <div class="row g-3">

          <div class="col-md-6">
            <label class="form-label">Department Code</label>
            <input type="text" class="form-control" name="code" placeholder="e.g. DEP-001" required>
            <div class="invalid-feedback">Department code is required</div>
          </div>

          <div class="col-md-6">
            <label class="form-label">Department Name</label>
            <input type="text" class="form-control" name="name" placeholder="Human Resources" required>
            <div class="invalid-feedback">Department name is required</div>
          </div>

          <div class="col-12">
            <label class="form-label">Department Head</label>
            <select class="form-select" name="department_head_employee_id">
              <option value="" selected>-- Select Department Head --</option>
            </select>
          </div>

          <div class="col-12">
            <label class="form-label">Substitute Head</label>
            <select class="form-select" name="substitute_head_employee_id">
              <option value="" selected>-- Select Substitute Head --</option>
            </select>
          </div>

        </div>
      </div>

      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
          Cancel
        </button>

        @canany(['create department', 'update department'])
        <button type="submit" class="btn btn-primary px-4" id="departmentModalSubmit">
          <i class="fas fa-save me-1"></i> Save Department
        </button>
        @endcanany
      </div>

    </form>
  </div>
</div>
@endsection

@section('scripts')
<script>
    window.departmentRoutes = {
        load: "{{ route('setup.department.load-department') }}",
        create: "{{ route('setup.department.create-department') }}",
        update: "{{ route('setup.department.update-department') }}",
        delete: "{{ route('setup.department.delete-department') }}"
    };

    window.departmentPermissions = {
        update: @can('update department') true @else false @endcan,
        delete: @can('delete department') true @else false @endcan
    };
</script>

<script src="{{ asset('js/setup/department.js') }}"></script>
@endsection
