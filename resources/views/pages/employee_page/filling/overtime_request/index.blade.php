@extends('layouts.app')

@section('title', 'Overtime Request')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employeetable.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/overtimerequest.css') }}">

@endpush

@section('content')
<div class="page-section" id="employeeOT" role="tabpanel">

  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Overtime Request</h5>
        <small class="text-muted">Manage employee overtime requests.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap">
        <input type="text" id="otSearch" class="form-control form-control-sm table-search" placeholder="Search overtime request...">

        <button type="button" class="btn btn-primary btn-sm px-3" onclick="openOTModal()">
          <i class="bi bi-plus-lg"></i> Add New
        </button>
      </div>
    </div>

    <div class="card-body p-3">
      <div class="page-filters mb-3">
        <div class="row g-3 align-items-end">
          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Filing Date</label>
            <input type="date" class="form-control" id="dateFrom" value="{{ now()->format('Y-m-d') }}">
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">To</label>
            <input type="date" class="form-control" id="dateTo" value="{{ now()->format('Y-m-d') }}">
          </div>
        </div>
      </div>

      <div class="table-wrap">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0 w-100" id="otTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="70">No.</th>
                <th width="130">Filing Date</th>
                <th>Inclusive Date</th>
                <th>Purpose</th>
                <th width="250">Action</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

</div>

{{-- OVERTIME MODAL --}}
<div class="modal fade" id="otModal" tabindex="-1" aria-labelledby="otModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
    <form id="otForm" class="modal-content">
      @csrf
      <input type="hidden" name="id" id="ot_id">

      <div class="modal-header">
        <div class="ot-modal-title">
          <div class="ot-modal-title-icon">
            <i class="bi bi-clock"></i>
          </div>
          <div>
            <h4 class="modal-title fw-semibold mb-0" id="otModalLabel">Overtime Request</h4>
            <small>Create or update an overtime request.</small>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <div class="ot-layout">

          {{-- LEFT SIDE --}}
          <div class="ot-stack">
            <div class="ot-card">
              <div class="ot-card-head">
                <div class="ot-card-head-icon">
                  <i class="bi bi-clock-history"></i>
                </div>
                <div>
                  <h6>Inclusive Hours</h6>
                  <small>Overtime schedule and covered time</small>
                </div>
              </div>

              <div class="ot-card-body">
                <div class="ot-inline-note">
                  <span class="ot-pill">24-hour format</span>
                  <span class="ot-note">Set the covered overtime hours clearly</span>
                </div>

                <div class="ot-time-box">
                  <div class="row g-3">
                    <div class="col-md-6">
                      <label class="form-label">AM In</label>
                      <input type="time" class="form-control" name="am_in" id="am_in" value="08:00">
                    </div>

                    <div class="col-md-6">
                      <label class="form-label">AM Out</label>
                      <input type="time" class="form-control" name="am_out" id="am_out" value="12:00">
                    </div>
                  </div>
                </div>

                <div class="ot-time-box">
                  <div class="row g-3">
                    <div class="col-md-6">
                      <label class="form-label">PM In</label>
                      <input type="time" class="form-control" name="pm_in" id="pm_in" value="13:00">
                    </div>

                    <div class="col-md-6">
                      <label class="form-label">PM Out</label>
                      <input type="time" class="form-control" name="pm_out" id="pm_out" value="17:00">
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <div class="ot-card">
              <div class="ot-card-head">
                <div class="ot-card-head-icon">
                  <i class="bi bi-person-check"></i>
                </div>
                <div>
                  <h6>Approval Routing</h6>
                  <small>Assign employees involved in the request flow</small>
                </div>
              </div>

              <div class="ot-card-body">
                <div class="ot-routing-grid">
                  <div class="ot-input-block">
                    <label class="form-label">Filed By</label>
                    <div class="input-group">
                      <input type="hidden" name="filed_by_id" id="filed_by_id" value="{{ auth()->id() }}">
                      <input type="text"
                             class="form-control"
                             name="filed_by"
                             id="filed_by"
                             value="{{ auth()->user()->name ?? '' }}"
                             readonly>
                      <button class="btn btn-outline-secondary" type="button" id="btnPickFiledBy">
                        <i class="bi bi-search"></i>
                      </button>
                      <button class="btn btn-outline-danger" type="button" id="btnClearFiledBy">
                        <i class="bi bi-x-lg"></i>
                      </button>
                    </div>
                  </div>

                  <div class="ot-input-block">
                    <label class="form-label">Immediate Superior</label>
                    <div class="input-group">
                      <input type="hidden" name="immediate_superior_id" id="immediate_superior_id">
                      <input type="text"
                             class="form-control"
                             name="immediate_superior"
                             id="immediate_superior"
                             placeholder="Select employee..."
                             readonly>
                      <button class="btn btn-outline-secondary" type="button" id="btnPickImmediateSuperior">
                        <i class="bi bi-search"></i>
                      </button>
                      <button class="btn btn-outline-danger" type="button" id="btnClearImmediateSuperior">
                        <i class="bi bi-x-lg"></i>
                      </button>
                    </div>
                  </div>

                  <div class="ot-input-block">
                    <label class="form-label">HRAD</label>
                    <div class="input-group">
                      <input type="hidden" name="hrad_id" id="hrad_id">
                      <input type="text"
                             class="form-control"
                             name="hrad"
                             id="hrad"
                             placeholder="Select employee..."
                             readonly>
                      <button class="btn btn-outline-secondary" type="button" id="btnPickHrad">
                        <i class="bi bi-search"></i>
                      </button>
                      <button class="btn btn-outline-danger" type="button" id="btnClearHrad">
                        <i class="bi bi-x-lg"></i>
                      </button>
                    </div>
                  </div>

                  <div class="ot-input-block">
                    <label class="form-label">Approved By</label>
                    <div class="input-group">
                      <input type="hidden" name="approved_by_id" id="approved_by_id">
                      <input type="text"
                             class="form-control"
                             name="approved_by"
                             id="approved_by"
                             placeholder="Select employee..."
                             readonly>
                      <button class="btn btn-outline-secondary" type="button" id="btnPickApprovedBy">
                        <i class="bi bi-search"></i>
                      </button>
                      <button class="btn btn-outline-danger" type="button" id="btnClearApprovedBy">
                        <i class="bi bi-x-lg"></i>
                      </button>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>

          {{-- RIGHT SIDE --}}
          <div class="ot-stack">
            <div class="ot-card">
              <div class="ot-card-head">
                <div class="ot-card-head-icon">
                  <i class="bi bi-person-badge"></i>
                </div>
                <div>
                  <h6>Basic Information</h6>
                  <small>Employee and filing details</small>
                </div>
              </div>

              <div class="ot-card-body">
                <div class="row g-3">
                  <div class="col-lg-4">
                    <label class="form-label">Filing Date</label>
                    <input type="date" class="form-control" name="filing_date" id="filing_date" value="{{ now()->format('Y-m-d') }}" required>
                  </div>

                  <div class="col-lg-8">
                    <label class="form-label">Name</label>
                    <input type="text"
                           class="form-control"
                           name="employee_name"
                           id="employee_name"
                           value="{{ auth()->user()->name ?? '' }}"
                           readonly>
                  </div>
                </div>
              </div>
            </div>

            <div class="ot-card">
              <div class="ot-card-head">
                <div class="ot-card-head-icon">
                  <i class="bi bi-file-earmark-text"></i>
                </div>
                <div>
                  <h6>Overtime Details</h6>
                  <small>Purpose, inclusive dates and target accomplishment</small>
                </div>
              </div>

              <div class="ot-card-body">
                <div class="row g-3">
                  <div class="col-12">
                    <label class="form-label">Purpose</label>
                    <textarea class="form-control" rows="3" name="purpose" id="purpose" placeholder="Enter purpose" required></textarea>
                  </div>

                  <div class="col-12">
                    <div class="ot-date-grid">
                      <div>
                        <label class="form-label">Date From</label>
                        <input type="date" class="form-control" name="inclusive_from" id="inclusive_from" value="{{ now()->format('Y-m-d') }}" required>
                      </div>

                      <div>
                        <label class="form-label">Date To</label>
                        <input type="date" class="form-control" name="inclusive_to" id="inclusive_to" value="{{ now()->format('Y-m-d') }}" required>
                      </div>
                    </div>
                  </div>

                  <div class="col-12">
                    <label class="form-label">Target Accomplishment</label>
                    <textarea class="form-control" rows="3" name="target_accomplishment" id="target_accomplishment" placeholder="Enter target accomplishment"></textarea>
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

        <button type="button" class="btn btn-light border modal-btn" id="btnNewOT">
          <i class="bi bi-arrow-clockwise"></i> Reset
        </button>

        <button type="submit" class="btn btn-primary modal-btn">
          <i class="bi bi-check2-circle"></i> Save Overtime Request
        </button>
      </div>
    </form>
  </div>
</div>

{{-- EMPLOYEE PICKER MODAL --}}
<div class="modal fade" id="employeeModal" tabindex="-1" aria-labelledby="employeeModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0">

      <div class="modal-header">
        <div class="leave-modal-title">
          <div class="leave-modal-title-icon">
            <i class="bi bi-people"></i>
          </div>
          <div>
            <h5 class="modal-title fw-bold mb-0" id="employeeModalLabel">Select Employee</h5>
            <small class="text-muted">Choose employee for overtime routing</small>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <div class="employee-modal-top">
          <div class="meta">
            <div class="fw-semibold">Employee List</div>
            <small>Search by code, name, designation, department, or branch.</small>
          </div>

          <div>
            <input type="text"
                   id="employeeModalSearch"
                   class="form-control form-control-sm table-search"
                   placeholder="Search employee...">
          </div>
        </div>

        <div class="employee-table-wrap">
          <div class="table-responsive">
            <table class="table table-hover align-middle w-100 mb-0" id="employeeModalTable">
              <thead class="table-light">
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
</div>
@endsection

@push('scripts')
<script>
let otTable = null;
let employeeModalTable = null;
let employeeModalInstance = null;
let pickerTarget = null;

$(document).ready(function () {
    const listUrl = @json(route('employee_page.filling.overtime_request.list'));
    const storeUrl = @json(route('employee_page.filling.overtime_request.store'));
    const showUrl = @json(route('employee_page.filling.overtime_request.show', ['id' => '__ID__']));
    const deleteUrl = @json(route('employee_page.filling.overtime_request.delete', ['id' => '__ID__']));
    const employeeListUrl = @json(route('report.employee.list'));

    function escapeHtml(str){
        return String(str ?? '')
            .replaceAll('&','&amp;')
            .replaceAll('<','&lt;')
            .replaceAll('>','&gt;')
            .replaceAll('"','&quot;')
            .replaceAll("'","&#039;");
    }

    otTable = $('#otTable').DataTable({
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
            emptyTable: 'No overtime request found.'
        },
        columnDefs: [
            { targets: [4], orderable: false, searchable: false }
        ]
    });

    employeeModalTable = $('#employeeModalTable').DataTable({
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
            emptyTable: 'No employees found.'
        },
        columnDefs: [
            { targets: [6], orderable: false, searchable: false, className: 'text-center' }
        ]
    });

    employeeModalInstance = new bootstrap.Modal(document.getElementById('employeeModal'));

    $('#otSearch').on('keyup', function () {
        otTable.search(this.value).draw();
    });

    $('#employeeModalSearch').on('keyup', function(){
        employeeModalTable.search(this.value).draw();
    });

    $('#dateFrom, #dateTo').on('change', function () {
        loadOTRequests();
    });

    $('#btnPickFiledBy').on('click', function(){
        pickerTarget = 'filed_by';
        loadEmployees();
        employeeModalInstance.show();
    });

    $('#btnPickImmediateSuperior').on('click', function(){
        pickerTarget = 'immediate_superior';
        loadEmployees();
        employeeModalInstance.show();
    });

    $('#btnPickHrad').on('click', function(){
        pickerTarget = 'hrad';
        loadEmployees();
        employeeModalInstance.show();
    });

    $('#btnPickApprovedBy').on('click', function(){
        pickerTarget = 'approved_by';
        loadEmployees();
        employeeModalInstance.show();
    });

    $('#btnClearFiledBy').on('click', function(){
        $('#filed_by_id').val('');
        $('#filed_by').val('');
    });

    $('#btnClearImmediateSuperior').on('click', function(){
        $('#immediate_superior_id').val('');
        $('#immediate_superior').val('');
    });

    $('#btnClearHrad').on('click', function(){
        $('#hrad_id').val('');
        $('#hrad').val('');
    });

    $('#btnClearApprovedBy').on('click', function(){
        $('#approved_by_id').val('');
        $('#approved_by').val('');
    });

    $('#btnNewOT').on('click', function(){
        resetOTForm();
        $('#purpose').focus();
    });

    $('#employeeModalTable tbody').on('click', 'button[data-pick="1"]', function(){
        const id   = $(this).data('id');
        const name = $(this).data('name');

        if(pickerTarget === 'filed_by'){
            $('#filed_by_id').val(id);
            $('#filed_by').val(name);
        }

        if(pickerTarget === 'immediate_superior'){
            $('#immediate_superior_id').val(id);
            $('#immediate_superior').val(name);
        }

        if(pickerTarget === 'hrad'){
            $('#hrad_id').val(id);
            $('#hrad').val(name);
        }

        if(pickerTarget === 'approved_by'){
            $('#approved_by_id').val(id);
            $('#approved_by').val(name);
        }

        employeeModalInstance.hide();
    });

    $('#otTable tbody').on('click', '.btn-edit-ot', function(){
        editOT($(this).data('id'));
    });

    $('#otTable tbody').on('click', '.btn-delete-ot', function(){
        deleteOT($(this).data('id'));
    });

    $('#otForm').on('submit', function(e){
        e.preventDefault();

        $.ajax({
            url: storeUrl,
            type: 'POST',
            data: $(this).serialize(),
            success: function(res){
                if(res.status || res.success){
                    Swal.fire({
                        icon: 'success',
                        title: res.message || 'Overtime request saved successfully.',
                        timer: 1200,
                        showConfirmButton: false
                    });

                    loadOTRequests();
                    $('#otModal').modal('hide');
                    resetOTForm();
                }else{
                    Swal.fire('Error', res.message || 'Failed to save overtime request.', 'error');
                }
            },
            error: function(xhr){
                if(xhr.status === 422 && xhr.responseJSON?.errors){
                    const errs = xhr.responseJSON.errors;
                    const firstKey = Object.keys(errs)[0];
                    Swal.fire('Validation Error', errs[firstKey][0], 'warning');
                    return;
                }

                Swal.fire('Error', xhr.responseJSON?.message || 'Failed to save overtime request.', 'error');
            }
        });
    });

    loadOTRequests();

    function loadOTRequests() {
        $.ajax({
            url: listUrl,
            type: 'GET',
            data: {
                from: $('#dateFrom').val(),
                to: $('#dateTo').val()
            },
            success: function (res) {
                const rows = Array.isArray(res?.data) ? res.data : [];
                otTable.clear();

                rows.forEach((row, index) => {
                    otTable.row.add([
                        index + 1,
                        escapeHtml(row.filing_date ?? ''),
                        escapeHtml((row.inclusive_from ?? '') + (row.inclusive_to ? ' - ' + row.inclusive_to : '')),
                        escapeHtml(row.purpose ?? ''),
                        renderActions(row)
                    ]);
                });

                otTable.draw();
            },
            error: function () {
                otTable.clear().draw();
                Swal.fire('Error', 'An error occurred while loading overtime requests.', 'error');
            }
        });
    }

    function renderActions(row){
        const statusText = escapeHtml(row.status ?? 'Please wait for the approval of your immediate superior!');

        return `
          <div class="d-flex align-items-center justify-content-between gap-2">
            <div class="status-text text-muted">${statusText}</div>
            <div class="d-flex gap-1">
              <button type="button"
                      class="btn btn-sm btn-outline-warning ot-action-btn btn-edit-ot"
                      data-id="${row.id}"
                      title="Edit">
                <i class="bi bi-pencil-square"></i>
              </button>

              <button type="button"
                      class="btn btn-sm btn-outline-success ot-action-btn"
                      title="Print">
                <i class="bi bi-printer"></i>
              </button>

              <button type="button"
                      class="btn btn-sm btn-outline-danger ot-action-btn btn-delete-ot"
                      data-id="${row.id}"
                      title="Delete">
                <i class="bi bi-x-lg"></i>
              </button>
            </div>
          </div>
        `;
    }

    function loadEmployees(){
        $.ajax({
            url: employeeListUrl,
            type: 'GET',
            data: {},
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
                         class="btn btn-primary btn-sm employee-pick-btn"
                         data-pick="1"
                         data-id="${empId}"
                         data-name="${escapeHtml(name)}">
                    <i class="bi bi-check2"></i> Select
                 </button>`
            ]);
        });

        employeeModalTable.draw();
    }

    function editOT(id){
        $.ajax({
            url: showUrl.replace('__ID__', id),
            type: 'GET',
            success: function(res){
                const row = res?.data;
                if(!row){
                    Swal.fire('Error', 'Record not found.', 'error');
                    return;
                }

                $('#ot_id').val(row.id ?? '');
                $('#filing_date').val(row.filing_date ?? '');
                $('#purpose').val(row.purpose ?? '');
                $('#inclusive_from').val(row.inclusive_from ?? '');
                $('#inclusive_to').val(row.inclusive_to ?? '');
                $('#am_in').val((row.am_in ?? '').slice(0,5));
                $('#am_out').val((row.am_out ?? '').slice(0,5));
                $('#pm_in').val((row.pm_in ?? '').slice(0,5));
                $('#pm_out').val((row.pm_out ?? '').slice(0,5));
                $('#target_accomplishment').val(row.target_accomplishment ?? '');
                $('#filed_by_id').val(row.filed_by_id ?? '');
                $('#filed_by').val(row.filed_by ?? '');
                $('#immediate_superior_id').val(row.immediate_superior_id ?? '');
                $('#immediate_superior').val(row.immediate_superior ?? '');
                $('#hrad_id').val(row.hrad_id ?? '');
                $('#hrad').val(row.hrad ?? '');
                $('#approved_by_id').val(row.approved_by_id ?? '');
                $('#approved_by').val(row.approved_by ?? '');

                $('#otModal').modal('show');
            },
            error: function(){
                Swal.fire('Error', 'Unable to load record.', 'error');
            }
        });
    }

    function deleteOT(id){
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
                        loadOTRequests();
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

    function resetOTForm(){
        $('#otForm')[0].reset();
        $('#ot_id').val('');
        $('#filing_date').val(@json(now()->format('Y-m-d')));
        $('#inclusive_from').val(@json(now()->format('Y-m-d')));
        $('#inclusive_to').val(@json(now()->format('Y-m-d')));
        $('#am_in').val('08:00');
        $('#am_out').val('12:00');
        $('#pm_in').val('13:00');
        $('#pm_out').val('17:00');
        $('#filed_by_id').val(@json(auth()->id()));
        $('#filed_by').val(@json(auth()->user()->name ?? ''));
        $('#immediate_superior_id').val('');
        $('#immediate_superior').val('');
        $('#hrad_id').val('');
        $('#hrad').val('');
        $('#approved_by_id').val('');
        $('#approved_by').val('');
    }

    window.openOTModal = function(){
        resetOTForm();
        $('#otModal').modal('show');
    };
});
</script>
@endpush