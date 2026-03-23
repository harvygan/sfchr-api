@extends('layouts.app')

@section('title', 'Official Business Time')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/officialbusiness.css') }}">

<style>
  #obSearch{
    width:260px;
  }

  #employeeModalSearch{
    width:280px;
  }

  #employeeModalTable{
    width:100% !important;
    margin:0 !important;
  }

  #employeeModalTable th,
  #employeeModalTable td{
    white-space:nowrap;
    vertical-align:middle;
  }

  @media (max-width: 992px){
    #employeeModalSearch{
      width:100%;
    }
  }
</style>
@endpush

@section('content')
<div class="page-section" id="employeeOB" role="tabpanel">

  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Official Business Time</h5>
        <small class="text-muted">Manage official business requests and reflected DTR hours.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap">
        <input type="text" id="obSearch" class="form-control form-control-sm table-search" placeholder="Search official business...">

        @can('employee filling official business')
        <button type="button" class="btn btn-primary btn-sm px-3" id="btnAddOB">
          <i class="bi bi-plus-lg"></i> Add New
        </button>
        @endcan
      </div>
    </div>

    <div class="card-body p-3">
      <div class="page-filters mb-3">
        <div class="row g-3 align-items-end">
          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Filing Date From</label>
            <input type="date" class="form-control" id="dateFrom" value="{{ now()->format('Y-m-01') }}">
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">To</label>
            <input type="date" class="form-control" id="dateTo" value="{{ now()->format('Y-m-d') }}">
          </div>
        </div>
      </div>

      <div class="table-wrap">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0 w-100" id="obTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="70">No.</th>
                <th>Name</th>
                <th width="130">Filing Date</th>
                <th width="100" class="text-center">AM In</th>
                <th width="100" class="text-center">AM Out</th>
                <th width="100" class="text-center">PM In</th>
                <th width="100" class="text-center">PM Out</th>
                <th>Status</th>
                <th width="140" class="text-end">Action</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

</div>

<div class="modal fade" id="obModal" tabindex="-1" aria-labelledby="obModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
    <form id="obForm" class="modal-content">
      @csrf
      <input type="hidden" name="id" id="ob_id">

      <div class="modal-header">
        <div class="ob-modal-title">
          <div class="ob-modal-title-icon">
            <i class="bi bi-briefcase"></i>
          </div>
          <div>
            <h4 class="modal-title fw-semibold mb-0" id="obModalLabel">Official Business Time</h4>
            <small>Create or update an official business record.</small>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <div class="ob-layout">

          <div class="ob-stack">
            <div class="ob-card">
              <div class="ob-card-head">
                <div class="ob-card-head-icon">
                  <i class="bi bi-clock-history"></i>
                </div>
                <div>
                  <h6>Time Schedule</h6>
                  <small>Daily time entries reflected to DTR</small>
                </div>
              </div>

              <div class="ob-card-body">
                <div class="ob-inline-note">
                  <span class="ob-pill">24-hour format</span>
                  <span class="ob-note">Entered time will reflect to your DTR</span>
                </div>

                <div class="ob-time-box">
                  <div class="row g-3">
                    <div class="col-md-6">
                      <label class="form-label">AM In</label>
                      <input type="time" class="form-control" name="am_in" id="am_in" value="08:00" required>
                    </div>

                    <div class="col-md-6">
                      <label class="form-label">AM Out</label>
                      <input type="time" class="form-control" name="am_out" id="am_out" value="12:00" required>
                    </div>
                  </div>
                </div>

                <div class="ob-time-box">
                  <div class="row g-3">
                    <div class="col-md-6">
                      <label class="form-label">PM In</label>
                      <input type="time" class="form-control" name="pm_in" id="pm_in" value="13:00" required>
                    </div>

                    <div class="col-md-6">
                      <label class="form-label">PM Out</label>
                      <input type="time" class="form-control" name="pm_out" id="pm_out" value="17:00" required>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <div class="ob-card">
              <div class="ob-card-head">
                <div class="ob-card-head-icon">
                  <i class="bi bi-person-check"></i>
                </div>
                <div>
                  <h6>Approval Routing</h6>
                  <small>Assign employee who will note this request</small>
                </div>
              </div>

              <div class="ob-card-body">
                <div class="ob-routing-grid">
                  <div class="ob-input-block">
                    <label class="form-label">Noted By</label>
                    <div class="input-group ob-picker-group">
                      <input type="hidden" name="noted_by_id" id="noted_by_id" value="{{ $supervisorId ?? '' }}">
                      <input type="text"
                             class="form-control"
                             name="noted_by"
                             id="noted_by"
                             value="{{ $supervisorName ?? '' }}"
                             placeholder="Select employee..."
                             readonly>
                      <button class="btn btn-outline-primary" type="button" id="btnPickNotedBy">
                        <i class="bi bi-search"></i>
                      </button>
                      <button class="btn btn-outline-danger" type="button" id="btnClearNotedBy">
                        <i class="bi bi-x-lg"></i>
                      </button>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <div class="ob-stack">
            <div class="ob-card">
              <div class="ob-card-head">
                <div class="ob-card-head-icon">
                  <i class="bi bi-person-badge"></i>
                </div>
                <div>
                  <h6>Basic Information</h6>
                  <small>Employee and filing details</small>
                </div>
              </div>

              <div class="ob-card-body">
                <div class="row g-3">
                  <div class="col-lg-4">
                    <label class="form-label">Date</label>
                    <input type="date" class="form-control" name="filing_date" id="filing_date" value="{{ now()->format('Y-m-d') }}" required>
                  </div>

                  <div class="col-lg-8">
                    <label class="form-label">Name</label>
                    <input type="text"
                           class="form-control"
                           name="employee_name"
                           id="employee_name"
                           value="{{ $employeeName }}"
                           readonly>
                  </div>
                </div>
              </div>
            </div>

            <div class="ob-card">
              <div class="ob-card-head">
                <div class="ob-card-head-icon">
                  <i class="bi bi-file-earmark-text"></i>
                </div>
                <div>
                  <h6>Official Business Details</h6>
                  <small>Purpose, destination and date range</small>
                </div>
              </div>

              <div class="ob-card-body">
                <div class="row g-3">
                  <div class="col-12">
                    <label class="form-label">Purpose</label>
                    <textarea class="form-control" rows="3" name="purpose" id="purpose" placeholder="Enter purpose" required></textarea>
                  </div>

                  <div class="col-12">
                    <label class="form-label">Destination</label>
                    <textarea class="form-control" rows="3" name="destination" id="destination" placeholder="Enter destination" required></textarea>
                  </div>

                  <div class="col-12">
                    <div class="ob-date-grid">
                      <div>
                        <label class="form-label">Date From</label>
                        <input type="date" class="form-control" name="travel_from" id="travel_from" value="{{ now()->format('Y-m-d') }}" required>
                      </div>

                      <div>
                        <label class="form-label">Date To</label>
                        <input type="date" class="form-control" name="travel_to" id="travel_to" value="{{ now()->format('Y-m-d') }}" required>
                      </div>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>

        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary modal-btn" data-bs-dismiss="modal">
          <i class="bi bi-x-lg"></i> Cancel
        </button>

        <button type="button" class="btn btn-light border modal-btn" id="btnNewOB">
          <i class="bi bi-arrow-clockwise"></i> Reset
        </button>

        <button type="submit" class="btn btn-primary modal-btn">
          <i class="bi bi-check2-circle"></i> Save Official Business
        </button>
      </div>
    </form>
  </div>
</div>

<div class="modal fade" id="employeeModal" tabindex="-1">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-3">

      <div class="modal-header">
        <div>
          <h5 class="modal-title fw-bold mb-0" id="employeeModalLabel">Employee List</h5>
          <small class="text-muted">Choose an employee for noted by</small>
        </div>

        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body">
        <div class="row g-3 align-items-end mb-3">
          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Branch</label>
            <select class="form-select" id="empFilterBranch">
              <option value="">All Branch</option>
              @foreach($branches as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold">Department</label>
            <select class="form-select" id="empFilterDepartment">
              <option value="">All Department</option>
              @foreach($departments as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-5 col-md-12 d-flex justify-content-end">
            <input type="text"
                   id="employeeModalSearch"
                   class="form-control form-control-sm table-search"
                   placeholder="Search employee...">
          </div>
        </div>

        <div class="table-responsive">
          <table class="table table-hover align-middle w-100" id="employeeModalTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="70">No.</th>
                <th width="140">Code</th>
                <th>Name</th>
                <th width="200">Designation</th>
                <th width="240">Department</th>
                <th width="200">Branch</th>
                <th width="120" class="text-center">Action</th>
              </tr>
            </thead>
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
let obTable = null;
let employeeModalTable = null;
let employeeModalInstance = null;
let obModalInstance = null;
let pickerTarget = null;

$(document).ready(function () {
    const listUrl = @json(route('employee_page.filling.official_business.list'));
    const storeUrl = @json(route('employee_page.filling.official_business.store'));
    const showUrl = @json(route('employee_page.filling.official_business.show', ['id' => '__ID__']));
    const deleteUrl = @json(route('employee_page.filling.official_business.delete', ['id' => '__ID__']));
    const employeeListUrl = @json(route('report.employee.list'));
    const defaultSupervisorId = @json($supervisorId ?? '');
    const defaultSupervisorName = @json($supervisorName ?? '');

    function escapeHtml(str){
        return String(str ?? '')
            .replaceAll('&','&amp;')
            .replaceAll('<','&lt;')
            .replaceAll('>','&gt;')
            .replaceAll('"','&quot;')
            .replaceAll("'","&#039;");
    }

    function decodeHtml(str){
        return $('<div>').html(str ?? '').text();
    }

    function time12(value){
        if(!value) return '';
        const parts = String(value).split(':');
        if(parts.length < 2) return value;
        let h = parseInt(parts[0], 10);
        const m = parts[1];
        const ampm = h >= 12 ? 'pm' : 'am';
        h = h % 12;
        if(h === 0) h = 12;
        return `${String(h).padStart(2,'0')}:${m} ${ampm}`;
    }

    function resetEmployeePickerFilters() {
        $('#employeeModalSearch').val('');
        $('#empFilterBranch').val('');
        $('#empFilterDepartment').val('');

        if ($.fn.select2) {
            $('#empFilterBranch').trigger('change.select2');
            $('#empFilterDepartment').trigger('change.select2');
        }
    }

    function initEmployeePickerFilters() {
        const s2 = { width: 'resolve', dropdownAutoWidth: false };

        if ($.fn.select2) {
            $('#empFilterBranch').select2({
                ...s2,
                placeholder: 'All Branch',
                allowClear: true,
                dropdownParent: $('#employeeModal')
            });

            $('#empFilterDepartment').select2({
                ...s2,
                placeholder: 'All Department',
                allowClear: true,
                dropdownParent: $('#employeeModal')
            });
        }
    }

    obTable = $('#obTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        dom:
          "<'dt-scroll'tr>" +
          "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        pageLength: 10,
        language: {
            emptyTable: 'No official business record found.'
        },
        columnDefs: [
            { targets: [3,4,5,6], className: 'text-center' },
            { targets: [8], orderable: false, searchable: false, className: 'text-end' }
        ]
    });

    employeeModalTable = $('#employeeModalTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: true,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        dom:
          "<'dt-scroll'tr>" +
          "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        pageLength: 10,
        language: {
            emptyTable: 'No employees found.'
        },
        columnDefs: [
            { targets: [6], orderable: false, searchable: false, className: 'text-center' }
        ]
    });

    employeeModalInstance = new bootstrap.Modal(document.getElementById('employeeModal'));
    obModalInstance = new bootstrap.Modal(document.getElementById('obModal'));

    $('#obSearch').on('keyup', function () {
        obTable.search(this.value).draw();
    });

    $('#employeeModalSearch').on('keyup', function(){
        employeeModalTable.search(this.value).draw();
    });

    $('#dateFrom, #dateTo').on('change', function(){
        loadOfficialBusiness();
    });

    $('#btnAddOB').on('click', function(){
        openOBModal();
    });

    $('#btnPickNotedBy').on('click', function(){
        pickerTarget = 'noted_by';
        resetEmployeePickerFilters();
        loadEmployees();
        employeeModalInstance.show();
    });

    $('#empFilterBranch, #empFilterDepartment').on('change', function(){
        loadEmployees();
    });

    $('#btnClearNotedBy').on('click', function(){
        $('#noted_by_id').val('');
        $('#noted_by').val('');
    });

    $('#btnNewOB').on('click', function(){
        resetOBForm();
        $('#purpose').focus();
    });

    $('#employeeModalTable tbody').on('click', 'button[data-pick="1"]', function(){
        const id   = $(this).data('id');
        const name = decodeHtml($(this).data('name'));

        if(pickerTarget === 'noted_by'){
            $('#noted_by_id').val(id);
            $('#noted_by').val(name);
        }

        employeeModalInstance.hide();
    });

    $('#obTable tbody').on('click', '.btn-edit-ob', function(){
        editOB($(this).data('id'));
    });

    $('#obTable tbody').on('click', '.btn-delete-ob', function(){
        deleteOB($(this).data('id'));
    });

    $('#obForm').on('submit', function(e){
        e.preventDefault();

        $.ajax({
            url: storeUrl,
            type: 'POST',
            data: $(this).serialize(),
            success: function(res){
                if(res.status || res.success){
                    Swal.fire({
                        icon: 'success',
                        title: res.message || 'Official business saved successfully.',
                        timer: 1200,
                        showConfirmButton: false
                    });

                    loadOfficialBusiness();
                    obModalInstance.hide();
                    resetOBForm();
                }else{
                    Swal.fire('Error', res.message || 'Failed to save official business.', 'error');
                }
            },
            error: function(xhr){
                if(xhr.status === 422 && xhr.responseJSON?.errors){
                    const errs = xhr.responseJSON.errors;
                    const firstKey = Object.keys(errs)[0];
                    Swal.fire('Validation Error', errs[firstKey][0], 'warning');
                    return;
                }

                Swal.fire('Error', xhr.responseJSON?.message || 'Failed to save official business.', 'error');
            }
        });
    });

    $(document.getElementById('employeeModal')).on('shown.bs.modal', function () {
        employeeModalTable.columns.adjust().draw(false);
    });

    initEmployeePickerFilters();
    loadOfficialBusiness();

    function loadOfficialBusiness() {
        $.ajax({
            url: listUrl,
            type: 'GET',
            data: {
                from: $('#dateFrom').val(),
                to: $('#dateTo').val()
            },
            success: function (res) {
                const rows = Array.isArray(res?.data) ? res.data : [];
                obTable.clear();

                rows.forEach((row, index) => {
                    obTable.row.add([
                        index + 1,
                        escapeHtml(row.employee_name ?? ''),
                        escapeHtml(row.filing_date ?? ''),
                        escapeHtml(time12(row.am_in ?? '')),
                        escapeHtml(time12(row.am_out ?? '')),
                        escapeHtml(time12(row.pm_in ?? '')),
                        escapeHtml(time12(row.pm_out ?? '')),
                        renderStatus(row.status),
                        renderActions(row)
                    ]);
                });

                obTable.draw();
            },
            error: function () {
                obTable.clear().draw();
                Swal.fire('Error', 'An error occurred while loading official business.', 'error');
            }
        });
    }

    function renderStatus(status){
        const raw = status ?? 'For approval of immediate superior';
        const value = String(raw).toLowerCase();

        if(value === 'approved'){
            return '<span class="badge bg-success">Approved</span>';
        }

        if(value === 'pending'){
            return '<span class="badge bg-warning text-dark">Pending</span>';
        }

        if(value === 'disapproved' || value === 'rejected'){
            return '<span class="badge bg-danger">Disapproved</span>';
        }

        return '<div class="status-text text-muted">' + escapeHtml(raw) + '</div>';
    }

    function renderActions(row){
        let buttons = '';

        if (row.can_edit) {
            buttons += `
                <button type="button"
                        class="btn btn-sm btn-outline-success ob-action-btn btn-edit-ob"
                        data-id="${row.id}"
                        title="Edit">
                  <i class="fas fa-edit"></i>
                </button>
            `;
        }

        if (row.can_delete) {
            buttons += `
                <button type="button"
                        class="btn btn-sm btn-outline-danger ob-action-btn btn-delete-ob"
                        data-id="${row.id}"
                        title="Delete">
                  <i class="fas fa-trash"></i>
                </button>
            `;
        }

        if (!buttons) {
            buttons = '<span class="text-muted small">No action</span>';
        }

        return `<div class="d-flex justify-content-end gap-1">${buttons}</div>`;
    }

    function loadEmployees(){
        $.ajax({
            url: employeeListUrl,
            type: 'GET',
            data: {
                branch_id: $('#empFilterBranch').val(),
                department_id: $('#empFilterDepartment').val()
            },
            success: function(res){
                renderEmployees(res.data || []);
            },
            error: function(){
                renderEmployees([]);
            }
        });
    }

    function renderEmployees(rows){
        employeeModalTable.clear();

        rows.forEach((r, i) => {
            const empId = r.id ?? r.employee_id ?? '';
            const code  = r.code ?? r.emp_code ?? r.id_number ?? '';
            const name  = r.employee_name ?? r.name ?? '';
            const desig = r.designation ?? r.position ?? '';
            const dept  = r.department_name ?? r.department ?? '';
            const br    = r.branch_name ?? r.branch ?? '';

            employeeModalTable.row.add([
                i + 1,
                escapeHtml(code),
                escapeHtml(name),
                escapeHtml(desig),
                escapeHtml(dept),
                escapeHtml(br),
                `<button type="button"
                         class="btn btn-sm btn-outline-primary fw-semibold"
                         data-pick="1"
                         data-id="${empId}"
                         data-name="${escapeHtml(name)}">
                    Select
                 </button>`
            ]);
        });

        employeeModalTable.draw(false);
        employeeModalTable.columns.adjust().draw(false);
    }

    function editOB(id){
        $.ajax({
            url: showUrl.replace('__ID__', id),
            type: 'GET',
            success: function(res){
                const row = res?.data;
                if(!row){
                    Swal.fire('Error', 'Record not found.', 'error');
                    return;
                }

                if(row.can_edit === false){
                    Swal.fire('Warning', 'This official business record can no longer be edited.', 'warning');
                    return;
                }

                $('#ob_id').val(row.id ?? '');
                $('#filing_date').val(row.filing_date ?? '');
                $('#purpose').val(row.purpose ?? '');
                $('#destination').val(row.destination ?? '');
                $('#travel_from').val(row.travel_from ?? '');
                $('#travel_to').val(row.travel_to ?? '');
                $('#am_in').val((row.am_in ?? '').slice(0,5));
                $('#am_out').val((row.am_out ?? '').slice(0,5));
                $('#pm_in').val((row.pm_in ?? '').slice(0,5));
                $('#pm_out').val((row.pm_out ?? '').slice(0,5));
                $('#noted_by_id').val(row.noted_by_id ?? '');
                $('#noted_by').val(row.noted_by ?? '');

                obModalInstance.show();
            },
            error: function(xhr){
                Swal.fire('Error', xhr.responseJSON?.message || 'Unable to load record.', 'error');
            }
        });
    }

    function deleteOB(id){
        Swal.fire({
            icon:'warning',
            title:'Delete record?',
            text:'This action cannot be undone.',
            showCancelButton:true,
            confirmButtonText:'Delete',
            cancelButtonText:'Cancel'
        }).then((result) => {
            if(!result.isConfirmed) return;

            $.ajax({
                url: deleteUrl.replace('__ID__', id),
                type: 'DELETE',
                data: { _token: '{{ csrf_token() }}' },
                success: function(res){
                    if(res.status || res.success){
                        Swal.fire({
                            icon:'success',
                            title:res.message || 'Deleted successfully.',
                            timer:1200,
                            showConfirmButton:false
                        });
                        loadOfficialBusiness();
                    }else{
                        Swal.fire('Error', res.message || 'Delete failed.', 'error');
                    }
                },
                error: function(xhr){
                    Swal.fire('Error', xhr.responseJSON?.message || 'Delete failed.', 'error');
                }
            });
        });
    }

    function resetOBForm(){
        $('#obForm')[0].reset();
        $('#ob_id').val('');
        $('#filing_date').val(@json(now()->format('Y-m-d')));
        $('#travel_from').val(@json(now()->format('Y-m-d')));
        $('#travel_to').val(@json(now()->format('Y-m-d')));
        $('#am_in').val('08:00');
        $('#am_out').val('12:00');
        $('#pm_in').val('13:00');
        $('#pm_out').val('17:00');
        $('#noted_by_id').val(defaultSupervisorId ?? '');
        $('#noted_by').val(defaultSupervisorName ?? '');
        $('#employee_name').val(@json($employeeName));
        resetEmployeePickerFilters();
    }

    function openOBModal(){
        resetOBForm();
        obModalInstance.show();
    }

    window.openOBModal = openOBModal;
});
</script>
@endpush