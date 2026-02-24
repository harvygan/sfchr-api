@extends('layouts.app')

@section('title', 'Attendance')

@section('content')
<div class="tab-pane fade show active" id="employee" role="tabpanel">
    <!-- Page Header -->
    <div class="d-flex flex-wrap align-items-center justify-content-between mb-3 gap-2">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <label for="branch" class="form-label mb-0 me-1">Branch</label>
            <select class="form-select" id="branch" style="width: 250px;"></select>

            <label for="department" class="form-label mb-0 me-1">Department</label>
            <select class="form-select" id="department" style="width: 250px;"></select>

            <label for="filterType" class="form-label mb-0 me-1">Filter</label>
            <select class="form-select" id="filterType" style="width: 150px;">
                <option value="0"></option>
                <option value="1">Active</option>
                <option value="2">In-Active</option>
            </select>

            <select class="form-select" id="employeeRemark" style="width: 200px;"></select>
        </div>

        <div class="d-flex align-items-center gap-2">
            <input type="text" id="employeeSearch" class="form-control form-control-sm" 
                   placeholder="Search employees..." style="width: 250px;">
            <button class="btn btn-primary btn-sm" onclick="EmployeeModal()">
                <i class="fas fa-plus me-1"></i> New Employee
            </button>
        </div>
    </div>

    <!-- Employee Table -->
    <div class="card border-0 shadow-sm">
        <div class="card-body p-3">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" id="employeeTable">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>DTR ID</th>
                            <th>Em ID</th>
                            <th>Active</th>
                            <th>Name</th>
                            <th>Designation</th>
                            <th>Department</th>
                            <th>Branch</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        {{-- Dynamic rows --}}
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Employee Modal -->
<div class="modal fade" id="employeeModal" tabindex="-1" aria-labelledby="employeeModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <form id="EmployeeForm" class="modal-content border-0 shadow-lg rounded-4">

            <!-- Modal Header -->
            <div class="modal-header px-4 py-3">
                <div>
                    <h5 class="modal-title fw-semibold mb-0">
                        <i class="fas fa-user me-2 text-primary"></i>
                        <span id="employeeModalTitle">New Employee</span>
                    </h5>
                    <small class="text-muted">Manage employee information and records</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <!-- Modal Body -->
            <div class="modal-body px-4 py-3 bg-light">
                <!-- Tabs Navigation -->
                <ul class="nav nav-tabs mb-3" id="employeeTab" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#emp_info" type="button">
                            <i class="fas fa-briefcase me-1 text-primary"></i>
                            Employment Info
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#personal_info" type="button">
                            <i class="fas fa-user-circle me-1 text-success"></i>
                            Personal Info
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#dependent_name" type="button">
                            <i class="fas fa-users me-1 text-info"></i>
                            Dependent Name
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#designation" type="button">
                            <i class="fas fa-user-tie me-1 text-warning"></i>
                            Designation
                        </button>
                    </li>
                </ul>

                <!-- Tab Contents -->
                <div class="tab-content bg-white rounded-3 p-3 shadow-sm">
                    @include('pages.setup.employee.employee_tab.employee_information')

                    <div class="tab-pane fade" id="personal_info" role="tabpanel">
                        <!-- future content -->
                    </div>

                    <div class="tab-pane fade" id="dependent_name" role="tabpanel">
                        <!-- future content -->
                    </div>

                    <div class="tab-pane fade" id="designation" role="tabpanel">
                        <!-- future content -->
                    </div>
                </div>
            </div>

            <!-- Modal Footer -->
            <div class="modal-footer px-4 py-3 border-top">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                    Cancel
                </button>
                <button type="submit" class="btn btn-primary px-4">
                    <i class="fas fa-save me-1"></i>
                    Save Employee
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    $(document).ready(function () {
        // Initialize DataTable
        var table = $('#employeeTable').DataTable({
            pageLength: 10,
            lengthMenu: [5, 10, 25, 50],
            ordering: true,
            searching: true,
            responsive: true,
            autoWidth: false,
            columnDefs: [
                { orderable: false, targets: -1 }
            ],
            dom: 't<"d-flex justify-content-between mt-2"p>' // hide default search
        });

        // Custom search input
        $('#employeeSearch').on('keyup', function () {
            table.search(this.value).draw();
        });
    });

    function EmployeeModal(emp = null) {
        $('#employeeModal').modal('show');
    }
</script>
@endsection
