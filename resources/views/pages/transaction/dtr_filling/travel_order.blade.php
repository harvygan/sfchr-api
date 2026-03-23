@extends('layouts.app')

@section('title', 'Travel Order')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/transaction/dtr_filling/travelorder.css') }}">
@endpush

@section('content')
<div class="page-section" id="travelorder" role="tabpanel">
  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Travel Order</h5>
        <small class="text-muted">Legacy-aligned travel order transaction module.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
        <button class="btn btn-primary" type="button" onclick="openToModal()">
          <i class="bi bi-plus-lg"></i> Add New
        </button>

        <input
          type="text"
          id="toSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search Employee Name"
        >
      </div>
    </div>

    <div class="card-body p-3">
      @php $today = date('Y-m-d'); @endphp

      <div class="to-filters">
        <div class="to-row">
          <div class="filter-item">
            <label class="form-label mb-1">From</label>
            <input type="date" id="toFrom" class="form-control" value="{{ $today }}">
          </div>

          <div class="filter-item">
            <label class="form-label mb-1">To</label>
            <input type="date" id="toTo" class="form-control" value="{{ $today }}">
          </div>

          <div class="filter-item filter-note-wrap">
            <label class="form-label mb-1 d-none d-lg-block">&nbsp;</label>
            <div class="small text-muted filter-note-text">
              Auto-loads on date change.
            </div>
          </div>
        </div>
      </div>

      <div class="table-wrap">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-hover align-middle mb-0 w-100" id="toTable">
              <thead class="table-light text-uppercase small">
                <tr>
                  <th width="70">No.</th>
                  <th style="min-width:280px;">Name</th>
                  <th width="140">Filing Date</th>
                  <th width="140">Date From</th>
                  <th width="140">Date To</th>
                  <th width="120">Status</th>
                  <th width="180" class="text-end">Action</th>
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

<div class="modal fade" id="toModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <form id="toForm" class="modal-content travel-modal-content">
      @csrf
      <input type="hidden" name="id" id="to_id">
      <input type="hidden" name="employee_id" id="to_employee_id">
      <input type="hidden" id="picker_target">

      <div class="modal-header travel-modal-header">
        <div>
          <h5 class="modal-title fw-semibold">
            <i class="fas fa-route me-2 text-primary"></i>
            <span id="toModalTitle">Add Travel Order</span>
          </h5>
          <small class="text-muted">Fill in the travel order details below</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body travel-modal-body">
        <div class="travel-panel">
          <div class="row g-3">
            <div class="col-md-4">
              <label class="form-label">Date</label>
              <input type="date" class="form-control" name="filing_date" id="to_filing_date" required>
            </div>

            <div class="col-md-8">
              <label class="form-label">Employee</label>
              <div class="input-group">
                <input type="text" class="form-control" id="to_name" placeholder="Select employee..." readonly required>
                <button class="btn btn-outline-secondary" type="button" onclick="openEmployeePickerTO('employee')">
                  <i class="fas fa-search"></i>
                </button>
                <button class="btn btn-outline-danger" type="button" onclick="clearEmployeeTO()">
                  <i class="bi bi-x-lg"></i>
                </button>
              </div>
            </div>

            <div class="col-md-12">
              <label class="form-label">Purpose</label>
              <textarea class="form-control" name="purpose" id="to_purpose" placeholder="Purpose..." required></textarea>
            </div>

            <div class="col-md-6">
              <label class="form-label">From Date</label>
              <input type="date" class="form-control" name="date_from" id="to_date_from" required>
            </div>

            <div class="col-md-6">
              <label class="form-label">To Date</label>
              <input type="date" class="form-control" name="date_to" id="to_date_to" required>
            </div>

            <div class="col-12">
              <hr class="my-2">
              <label class="form-label fw-semibold">Hour (24-Hour Format)</label>
            </div>

            <div class="col-md-3">
              <label class="form-label">AM IN</label>
              <input type="time" class="form-control" name="am_in" id="to_am_in" required>
            </div>

            <div class="col-md-3">
              <label class="form-label">AM OUT</label>
              <input type="time" class="form-control" name="am_out" id="to_am_out" required>
            </div>

            <div class="col-md-3">
              <label class="form-label">PM IN</label>
              <input type="time" class="form-control" name="pm_in" id="to_pm_in" required>
            </div>

            <div class="col-md-3">
              <label class="form-label">PM OUT</label>
              <input type="time" class="form-control" name="pm_out" id="to_pm_out" required>
            </div>

            <div class="col-md-6">
              <label class="form-label">Checked By</label>
              <div class="input-group">
                <input type="hidden" name="checked_by_id" id="to_checked_by_id">
                <input type="text" class="form-control" id="to_checked_by" placeholder="Select employee..." readonly>
                <button class="btn btn-outline-secondary" type="button" onclick="openEmployeePickerTO('checked_by')">
                  <i class="fas fa-search"></i>
                </button>
                <button class="btn btn-outline-danger" type="button" onclick="clearCheckedByTO()">
                  <i class="bi bi-x-lg"></i>
                </button>
              </div>
            </div>

            <div class="col-md-6">
              <label class="form-label">Approved By</label>
              <div class="input-group">
                <input type="hidden" name="approved_by_id" id="to_approved_by_id">
                <input type="text" class="form-control" id="to_approved_by" placeholder="Select employee..." readonly>
                <button class="btn btn-outline-secondary" type="button" onclick="openEmployeePickerTO('approved_by')">
                  <i class="fas fa-search"></i>
                </button>
                <button class="btn btn-outline-danger" type="button" onclick="clearApprovedByTO()">
                  <i class="bi bi-x-lg"></i>
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="modal-footer travel-modal-footer">
        <button type="button" class="btn btn-outline-secondary modal-btn" data-bs-dismiss="modal">
          Cancel
        </button>
        <button type="submit" class="btn btn-primary modal-btn" id="toModalSubmit">
          <i class="fas fa-save me-1"></i> Save
        </button>
      </div>
    </form>
  </div>
</div>

<div class="modal fade" id="employeePickerModalTO" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-3">
      <div class="modal-header">
        <div>
          <h5 class="modal-title fw-bold mb-0">Employee List</h5>
          <small class="text-muted">Select employee</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <div class="row g-3 align-items-end mb-3">
          <div class="col-lg-12 d-flex justify-content-end">
            <input
              type="text"
              id="employeePickerSearchTO"
              class="form-control form-control-sm table-search"
              placeholder="Search employee..."
            >
          </div>
        </div>

        <div class="table-responsive">
          <table class="table table-hover align-middle w-100" id="employeePickerTableTO">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="70">No.</th>
                <th width="120">Code</th>
                <th>Name</th>
                <th>Designation</th>
                <th>Department</th>
                <th>Branch</th>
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

@push('scripts')
<script>
let toDT = null;
let employeePickerDT = null;
let toModalInstance = null;
let employeePickerModalInstance = null;

$(document).ready(function(){
    const loadUrl = @json(route('transaction.dtr_filling.travel_order.load'));
    const storeUrl = @json(route('transaction.dtr_filling.travel_order.store'));
    const deleteUrl = @json(route('transaction.dtr_filling.travel_order.delete'));
    const employeeListUrl = @json(route('transaction.dtr_filling.travel_order.employees'));
    const showUrl = @json(route('transaction.dtr_filling.travel_order.show', ['id' => '__ID__']));
    const dtDom =
      "<'dt-scroll'tr>" +
      "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

    function routeWithId(template, id) {
        return template.replace('__ID__', id);
    }

    function escapeHtml(str){
        return String(str ?? '')
            .replaceAll('&','&amp;')
            .replaceAll('<','&lt;')
            .replaceAll('>','&gt;')
            .replaceAll('"','&quot;')
            .replaceAll("'","&#039;");
    }

    toModalInstance = new bootstrap.Modal(document.getElementById('toModal'));
    employeePickerModalInstance = new bootstrap.Modal(document.getElementById('employeePickerModalTO'));

    toDT = $('#toTable').DataTable({
        deferRender:true,
        processing:true,
        paging:true,
        searching:true,
        ordering:false,
        lengthChange:true,
        autoWidth:false,
        responsive:false,
        scrollX:false,
        dom: dtDom,
        pageLength: 10,
        columnDefs: [
            { targets:[6], orderable:false, searchable:false, className:'text-end' }
        ],
        language:{
            emptyTable:'No travel orders found.'
        }
    });

    employeePickerDT = $('#employeePickerTableTO').DataTable({
        processing:true,
        paging:true,
        searching:true,
        ordering:false,
        lengthChange:true,
        autoWidth:false,
        responsive:false,
        scrollX:false,
        dom: dtDom,
        pageLength:10,
        columnDefs: [
            { targets:[6], orderable:false, searchable:false, className:'text-center' }
        ],
        language:{
            emptyTable:'No employees found.'
        }
    });

    $('#toSearch').on('keyup', function(){ toDT.search(this.value).draw(); });
    $('#employeePickerSearchTO').on('keyup', function(){ employeePickerDT.search(this.value).draw(); });

    $('#toFrom, #toTo').on('change', loadTO);

    $('#toForm').on('submit', function(e){
        e.preventDefault();
        saveTO();
    });

    $('#toTable tbody').on('click', '.btn-edit-to', function () {
        editTO($(this).data('id'));
    });

    $('#toTable tbody').on('click', '.btn-delete-to', function () {
        deleteTO($(this).data('id'));
    });

    $('#employeePickerTableTO tbody').on('click', 'button[data-pick="1"]', function () {
        const id = $(this).data('id');
        const name = $(this).data('name');
        const target = $('#picker_target').val();

        if (target === 'employee') {
            $('#to_employee_id').val(id);
            $('#to_name').val(name);
        } else if (target === 'checked_by') {
            $('#to_checked_by_id').val(id);
            $('#to_checked_by').val(name);
        } else if (target === 'approved_by') {
            $('#to_approved_by_id').val(id);
            $('#to_approved_by').val(name);
        }

        employeePickerModalInstance.hide();
    });

    loadTO();

    function loadTO(){
        $.ajax({
            url: loadUrl,
            type: 'GET',
            data: {
                from: $('#toFrom').val(),
                to: $('#toTo').val()
            },
            success: function(res){
                const list = res.data?.list || [];
                toDT.clear();

                list.forEach((r, idx) => {
                    toDT.row.add([
                        idx + 1,
                        escapeHtml(r.employee_name ?? ''),
                        escapeHtml(r.filing_date ?? ''),
                        escapeHtml(r.date_from ?? ''),
                        escapeHtml(r.date_to ?? ''),
                        renderStatus(r.status),
                        `
                        <div class="d-flex justify-content-end gap-1">
                            <button type="button" class="btn btn-sm btn-outline-warning btn-edit-to" data-id="${r.id}" title="Edit">
                                <i class="bi bi-pencil-square"></i>
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-danger btn-delete-to" data-id="${r.id}" title="Delete">
                                <i class="bi bi-trash"></i>
                            </button>
                        </div>
                        `
                    ]);
                });

                toDT.draw(false);
            },
            error:function(){
                toDT.clear().draw(false);
                Swal.fire('Error','Unable to load travel orders.','error');
            }
        });
    }

    function renderStatus(status) {
        const value = String(status ?? '').toLowerCase();

        if (value === 'approved') {
            return '<span class="badge bg-success">Approved</span>';
        }

        if (value.includes('disapproved')) {
            return '<span class="badge bg-danger">' + escapeHtml(status) + '</span>';
        }

        return '<span class="badge bg-warning text-dark">' + escapeHtml(status) + '</span>';
    }

    function saveTO(){
        const payload = {
            _token: "{{ csrf_token() }}",
            id: $('#to_id').val(),
            employee_id: $('#to_employee_id').val(),
            filing_date: $('#to_filing_date').val(),
            purpose: $('#to_purpose').val(),
            date_from: $('#to_date_from').val(),
            date_to: $('#to_date_to').val(),
            am_in: $('#to_am_in').val(),
            am_out: $('#to_am_out').val(),
            pm_in: $('#to_pm_in').val(),
            pm_out: $('#to_pm_out').val(),
            checked_by_id: $('#to_checked_by_id').val(),
            approved_by_id: $('#to_approved_by_id').val(),
        };

        $.ajax({
            url: storeUrl,
            type: 'POST',
            data: payload,
            success: function(res){
                Swal.fire('Saved', res.message || 'Travel order has been saved.', 'success');
                toModalInstance.hide();
                loadTO();
            },
            error: function(xhr) {
                if (xhr.status === 422 && xhr.responseJSON?.errors) {
                    const errors = xhr.responseJSON.errors;
                    const firstKey = Object.keys(errors)[0];
                    Swal.fire('Validation Error', errors[firstKey][0], 'warning');
                    return;
                }

                Swal.fire('Error', xhr.responseJSON?.message || 'Save failed.', 'error');
            }
        });
    }

    function editTO(id) {
        $.ajax({
            url: routeWithId(showUrl, id),
            type: 'GET',
            success: function (res) {
                const row = res?.data;
                if (!row) {
                    Swal.fire('Error', 'Record not found.', 'error');
                    return;
                }

                $('#to_id').val(row.id ?? '');
                $('#to_employee_id').val(row.employee_id ?? '');
                $('#to_name').val(row.employee_name ?? '');
                $('#to_filing_date').val(row.filing_date ?? '');
                $('#to_purpose').val(row.purpose ?? '');
                $('#to_date_from').val(row.date_from ?? '');
                $('#to_date_to').val(row.date_to ?? '');
                $('#to_am_in').val((row.am_in ?? '').slice(0, 5));
                $('#to_am_out').val((row.am_out ?? '').slice(0, 5));
                $('#to_pm_in').val((row.pm_in ?? '').slice(0, 5));
                $('#to_pm_out').val((row.pm_out ?? '').slice(0, 5));
                $('#to_checked_by_id').val(row.checked_by_id ?? '');
                $('#to_checked_by').val(row.checked_by ?? '');
                $('#to_approved_by_id').val(row.approved_by_id ?? '');
                $('#to_approved_by').val(row.approved_by ?? '');

                toModalInstance.show();
            },
            error: function () {
                Swal.fire('Error', 'Unable to load record.', 'error');
            }
        });
    }

    function deleteTO(id) {
        Swal.fire({
            title: 'Delete record?',
            text: 'This action cannot be undone.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Delete',
            cancelButtonText: 'Cancel'
        }).then((res) => {
            if (!res.isConfirmed) {
                return;
            }

            $.ajax({
                url: deleteUrl,
                type: 'DELETE',
                data: {
                    ids: [id],
                    _token: "{{ csrf_token() }}"
                },
                success: function(res){
                    Swal.fire('Deleted', res.message || 'Record deleted successfully.', 'success');
                    loadTO();
                },
                error: function(xhr){
                    Swal.fire('Error', xhr.responseJSON?.message || 'Delete failed.', 'error');
                }
            });
        });
    }

    function loadEmployeesTO() {
        $.ajax({
            url: employeeListUrl,
            type: 'GET',
            success: function (res) {
                const rows = Array.isArray(res?.data) ? res.data : [];
                employeePickerDT.clear();

                rows.forEach((row, index) => {
                    employeePickerDT.row.add([
                        index + 1,
                        escapeHtml(row.code ?? ''),
                        escapeHtml(row.employee_name ?? ''),
                        escapeHtml(row.designation ?? ''),
                        escapeHtml(row.department_name ?? ''),
                        escapeHtml(row.branch_name ?? ''),
                        `<button type="button"
                                class="btn btn-outline-primary btn-sm fw-semibold"
                                data-pick="1"
                                data-id="${row.id}"
                                data-name="${escapeHtml(row.employee_name ?? '')}">
                            Select
                        </button>`
                    ]);
                });

                employeePickerDT.draw(false);
            },
            error: function () {
                employeePickerDT.clear().draw(false);
            }
        });
    }

    window.openToModal = function(){
        resetTOForm();
        toModalInstance.show();
    };

    window.openEmployeePickerTO = function(target){
        $('#picker_target').val(target);
        loadEmployeesTO();
        employeePickerModalInstance.show();
    };

    window.clearEmployeeTO = function () {
        $('#to_employee_id').val('');
        $('#to_name').val('');
    };

    window.clearCheckedByTO = function () {
        $('#to_checked_by_id').val('');
        $('#to_checked_by').val('');
    };

    window.clearApprovedByTO = function () {
        $('#to_approved_by_id').val('');
        $('#to_approved_by').val('');
    };

    function resetTOForm(){
        $('#toForm')[0].reset();
        $('#to_id').val('');
        $('#to_employee_id').val('');
        $('#to_name').val('');
        $('#to_checked_by_id').val('');
        $('#to_checked_by').val('');
        $('#to_approved_by_id').val('');
        $('#to_approved_by').val('');
        $('#to_filing_date').val($('#toFrom').val());
        $('#to_date_from').val($('#toFrom').val());
        $('#to_date_to').val($('#toTo').val());
        $('#to_am_in').val('08:00');
        $('#to_am_out').val('12:00');
        $('#to_pm_in').val('13:00');
        $('#to_pm_out').val('17:00');
    }
});
</script>
@endpush
@endsection